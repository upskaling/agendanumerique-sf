<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Event;
use App\Organizer\OrganizerCatalog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Event>
 *
 * @method Event|null find(mixed $id, int|null $lockMode = null, int|null $lockVersion = null)
 * @method Event|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method Event[]    findAll()
 * @method Event[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, int|null $limit = null, int|null $offset = null)
 */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    /**
     * Retourne un QueryBuilder pour lister les événements ordonnés (utilisé pour la pagination).
     */
    public function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->orderBy('e.startAt', \SortDirection::Descending);
    }

    /**
     * @param array<int>|null $source
     *
     * @return array<Event>
     */
    public function findLatest(
        ?array $source = null,
    ): array {
        $qb = $this->createQueryBuilder('e')
        ->where('e.startAt >= :now')
        ->setParameter('now', new \DateTime())
        ->andWhere('e.published IS NOT NULL')
        ->orderBy('e.startAt', \SortDirection::Ascending)
        ;

        if (null !== $source && [] !== $source) {
            $sourceList = [
                1 => 'cobaltpoitiers',
                2 => 'pwn',
                3 => 'emf',
                4 => 'afup-poitiers',
                5 => 'poitiers-aws-user-group',
                6 => 'codingup',
            ];

            $source = array_values(array_filter(array_map(
                static function ($id) use ($sourceList) {
                    return $sourceList[$id] ?? null;
                },
                $source
            )));

            if ([] !== $source) {
                $qb
                    ->andWhere('e.source IN (:source)')
                    ->setParameter('source', $source)
                ;
            }
        }

        /** @var Event[] $result */
        $result = $qb
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Organisateurs (publiés) avec nombre d'événements à venir et prochain événement.
     *
     * @return array<int, array{name: string, slug: string, url: ?string, upcomingCount: int, nextAt: ?\DateTimeImmutable, logo: ?string, logoOnDark: bool, description: ?string, selectionId: ?int}>
     */
    public function findOrganizers(): array
    {
        $rows = $this->createQueryBuilder('e')
            ->select('e.organizer AS name', 'e.organizerUrl AS url', 'e.startAt AS startAt')
            ->andWhere('e.published IS NOT NULL')
            ->andWhere('e.organizer IS NOT NULL')
            ->orderBy('e.organizer', \SortDirection::Ascending)
            ->addOrderBy('e.startAt', \SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        $now = new \DateTimeImmutable();
        /** @var array<string, array{name: string, slug: string, url: ?string, upcomingCount: int, nextAt: ?\DateTimeImmutable, logo: ?string, logoOnDark: bool, description: ?string, selectionId: ?int}> $bySlug */
        $bySlug = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $name = $row['name'] ?? null;
            if (!\is_string($name)) {
                continue;
            }

            // Seules les organisations référencées sont listées ; leurs variantes
            // de casse ou de nom (« AFUP Poitiers », « Cobalt ; SPN », « codingup »…) sont regroupées.
            $slug = OrganizerCatalog::canonicalSlug(self::slugify($name));
            if (null === $slug) {
                continue;
            }
            $startAt = $row['startAt'] ?? null;
            $startAt = $startAt instanceof \DateTimeImmutable ? $startAt : (\is_string($startAt) ? \DateTimeImmutable::createFromInterface(new \DateTime($startAt)) : null);

            if (!isset($bySlug[$slug])) {
                $profile = OrganizerCatalog::findBySlug($slug);
                $bySlug[$slug] = [
                    'name' => OrganizerCatalog::displayName($slug),
                    'slug' => $slug,
                    'logo' => $profile['logo'] ?? null,
                    'logoOnDark' => $profile['onDark'] ?? false,
                    'selectionId' => $profile['selectionId'] ?? null,
                    'description' => $profile['description'] ?? null,
                    'url' => null,
                    'upcomingCount' => 0,
                    'nextAt' => null,
                ];
            }
            if (null === $bySlug[$slug]['url'] && \is_string($row['url'] ?? null)) {
                $bySlug[$slug]['url'] = $row['url'];
            }
            if (null !== $startAt && $startAt >= $now) {
                ++$bySlug[$slug]['upcomingCount'];
                $bySlug[$slug]['nextAt'] ??= $startAt;
            }
        }

        return array_values($bySlug);
    }

    /**
     * @return array<Event>
     */
    public function findByOrganizer(string $organizer, bool $upcomingOnly = true): array
    {
        $qb = $this->createQueryBuilder('e')
            ->andWhere('e.published IS NOT NULL');

        $canonical = OrganizerCatalog::canonicalSlug(self::slugify($organizer));
        if ('cobalt-poitiers' === $canonical) {
            $qb->andWhere('LOWER(e.organizer) LIKE :pattern')
                ->setParameter('pattern', 'cobalt%');
        } elseif ('codingup' === $canonical) {
            $qb->andWhere('LOWER(e.organizer) IN (:names)')
                ->setParameter('names', ['codingup', 'c0d1ngup']);
        } elseif (null !== $canonical) {
            $qb->andWhere('LOWER(e.organizer) = :name')
                ->setParameter('name', mb_strtolower(OrganizerCatalog::displayName($canonical)));
        } else {
            $qb->andWhere('LOWER(e.organizer) = LOWER(:organizer)')
                ->setParameter('organizer', $organizer);
        }

        if ($upcomingOnly) {
            $qb->andWhere('e.startAt >= :now')
                ->setParameter('now', new \DateTime())
                ->orderBy('e.startAt', \SortDirection::Ascending);
        } else {
            $qb->andWhere('e.startAt < :now')
                ->setParameter('now', new \DateTime())
                ->orderBy('e.startAt', \SortDirection::Descending)
                ->setMaxResults(10);
        }

        /** @var Event[] $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    public static function slugify(string $value): string
    {
        $value = mb_strtolower(mb_trim($value));
        $value = strtr($value, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'æ' => 'ae', 'œ' => 'oe',
        ]);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $value);

        return mb_trim($slug, '-');
    }
}
