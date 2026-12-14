<?php

declare(strict_types=1);

namespace App\Organizer;

/**
 * Profils statiques des organisations connues : logo (dans public/img/organizers)
 * et courte description, affichés sur les pages organisateurs.
 * La clé est le slug de l'organisateur (voir EventRepository::slugify()).
 */
final class OrganizerCatalog
{
    /**
     * @var array<string, array{selectionId: int, logo: string, description: string, onDark?: bool}>
     */
    private const PROFILES = [
        'cobalt-poitiers' => [
            'selectionId' => 1,
            'logo' => '/img/organizers/cobalt.png',
            'onDark' => true,
            'description' => 'Tiers-lieu et espace de coworking au cœur de Poitiers (5 rue Victor-Hugo), lieu de rencontre de l\'écosystème numérique poitevin : événements, coworking et location d\'espaces.',
        ],
        'emf' => [
            'selectionId' => 3,
            'logo' => '/img/organizers/emf.png',
            'description' => 'L\'Espace Mendès France est un centre de culture scientifique, technique et industrielle situé à Poitiers : animations, expositions, conférences, planétarium et ateliers numériques.',
        ],
        'pwn' => [
            'selectionId' => 2,
            'logo' => '/img/organizers/pwn.png',
            'description' => 'Poitiers Web Nerdz (PWN) est une association loi 1901 qui propose, tous les mois, une conférence sur un sujet lié à la réalisation web.',
        ],
        'afup-poitiers' => [
            'selectionId' => 4,
            'logo' => '/img/organizers/afup-poitiers.png',
            'onDark' => true,
            'description' => 'Antenne poitevine de l\'AFUP (Association Française des Utilisateurs de PHP) : conférences et rencontres autour de PHP et de son écosystème.',
        ],
        'poitiers-aws-user-group' => [
            'selectionId' => 5,
            'logo' => '/img/organizers/poitiers-aws-user-group.png',
            'description' => 'Groupe pour les passionnés d\'AWS (Amazon Web Services) : développeurs, DevOps, architectes, étudiants… On y échange sur les nouveautés AWS, les bonnes pratiques et les retours d\'expérience.',
        ],
        'codingup' => [
            'selectionId' => 6,
            'logo' => '/img/organizers/codingup.png',
            'description' => 'c0d1ng UP est un challenge de programmation organisé à Poitiers, ouvert aux étudiants et aux passionnés de code.',
        ],
    ];

    /**
     * Noms d'affichage canoniques des organisations référencées.
     *
     * @var array<string, string>
     */
    private const NAMES = [
        'cobalt-poitiers' => 'Cobalt Poitiers',
        'emf' => 'EMF',
        'pwn' => 'PWN',
        'afup-poitiers' => 'Afup Poitiers',
        'poitiers-aws-user-group' => 'Poitiers AWS User Group',
        'codingup' => 'codingup',
    ];

    /**
     * Slug canonique d'une organisation référencée, ou null si l'organisateur
     * n'en fait pas partie (il n'est alors ni listé ni accessible).
     */
    public static function canonicalSlug(string $slug): ?string
    {
        if (isset(self::PROFILES[$slug])) {
            return $slug;
        }

        // Les événements Cobalt portent des organisateurs composés (« Cobalt ; SPN », …).
        if (str_starts_with($slug, 'cobalt')) {
            return 'cobalt-poitiers';
        }

        // Même organisation que codingup (ancienne valeur en base).
        if ('c0d1ngup' === $slug) {
            return 'codingup';
        }

        return null;
    }

    public static function displayName(string $canonicalSlug): string
    {
        return self::NAMES[$canonicalSlug] ?? $canonicalSlug;
    }

    /**
     * @return array{selectionId: int, logo: string, description: string, onDark?: bool}|null
     */
    public static function findBySlug(string $slug): ?array
    {
        $canonical = self::canonicalSlug($slug);

        return null !== $canonical ? self::PROFILES[$canonical] : null;
    }
}
