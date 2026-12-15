<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Event;
use Doctrine\ORM\EntityManagerInterface;
use League\Glide\Signatures\SignatureFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class OrganizerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $connection = $this->entityManager->getConnection();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    public function testIndexListsOrganizerWithUpcomingEvent(): void
    {
        $this->createEvent('Événement à venir', 'evt-a-venir', '+1 day');
        $this->createEvent('Événement passé', 'evt-passe', '-1 day');

        $this->client->request('GET', '/organisateurs');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Cobalt Poitiers');
        $this->assertSelectorTextContains('main', '1 événement à venir');
    }

    public function testShowDisplaysUpcomingAndPastEvents(): void
    {
        $this->createEvent('Événement à venir', 'evt-a-venir-show', '+1 day');
        $this->createEvent('Événement passé', 'evt-passe-show', '-1 day');

        $this->client->request('GET', '/organisateurs/cobalt-poitiers');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Événement à venir');
        $this->assertSelectorTextContains('main', 'Événement passé');
        // Pas d'organisateur dans les cartes de sa propre page.
        $this->assertCount(0, $this->client->getCrawler()->filter('article.event-card a[href="/organisateurs/cobalt-poitiers"]'));
    }

    public function testShowDisplaysLogoAndDescription(): void
    {
        $this->createEvent('Événement à venir', 'evt-logo', '+1 day');

        $this->client->request('GET', '/organisateurs/cobalt-poitiers');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('img.organizer-logo.organizer-logo--on-dark[src="/img/organizers/cobalt.png"]');
        $this->assertSelectorTextContains('main', 'Tiers-lieu et espace de coworking');
        $this->assertSelectorExists('a[href="/event/feed.xml?selection%5B0%5D=1"]');
        $this->assertSelectorExists('a[href="/event.ics?selection%5B0%5D=1"]');
    }

    public function testShowDisplaysOpenGraphAndJsonLd(): void
    {
        $this->createEvent('Événement à venir', 'evt-og', '+1 day');

        $this->client->request('GET', '/organisateurs/cobalt-poitiers');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="Cobalt Poitiers"', $content);
        $this->assertStringContainsString('<meta property="og:type" content="website"', $content);
        $this->assertStringContainsString('<meta property="og:image" content="http', $content);
        $this->assertStringContainsString('/organisateurs/cobalt-poitiers/og-image.jpg', $content);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image"', $content);
        $this->assertStringContainsString('"@type":"Organization"', $content);
        $this->assertStringContainsString('"name":"Cobalt Poitiers"', $content);
        $this->assertStringContainsString('"logo":"http', $content);

        $this->client->request('GET', '/organisateurs/cobalt-poitiers/og-image.jpg');

        $this->assertResponseIsSuccessful();
        $this->assertSame('image/jpeg', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testPastEventDetailOrganizerIsClickable(): void
    {
        $event = $this->createEvent('Événement passé détail', 'evt-passe-detail', '-1 day');

        $this->client->request('GET', '/event/'.$event->getSlug());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/organisateurs/cobalt-poitiers"]');

        $this->client->request('GET', '/organisateurs/cobalt-poitiers');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Événement passé détail');
    }

    public function testNonReferencedOrganizerIsNotListed(): void
    {
        $this->createEvent('Événement hors référentiel', 'evt-hors-ref', '+1 day', organizer: 'Silver Geek');

        $this->client->request('GET', '/organisateurs');

        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('Silver Geek', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/organisateurs/silver-geek');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testCodingupVariantsAreGrouped(): void
    {
        $this->createEvent('Événement codingup', 'evt-codingup', '+1 day', organizer: 'codingup', source: 'codingup');
        $this->createEvent('Événement c0d1ngUP', 'evt-c0d1ngup', '+2 day', organizer: 'c0d1ngUP', source: 'codingup');

        $this->client->request('GET', '/organisateurs/codingup');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Événement codingup');
        $this->assertSelectorTextContains('main', 'Événement c0d1ngUP');

        $this->client->request('GET', '/event/feed.xml?selection[]=6');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Événement codingup', (string) $this->client->getResponse()->getContent());
    }

    public function testShowReturns404ForUnknownOrganizer(): void
    {
        $this->client->request('GET', '/organisateurs/inconnu');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnpublishedEventsAreNotListed(): void
    {
        $this->createEvent('Événement non publié', 'evt-non-publie', '+1 day', published: false);

        $this->client->request('GET', '/organisateurs/cobalt-poitiers');

        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('Événement non publié', (string) $this->client->getResponse()->getContent());
    }

    public function testHomepageCardOrganizerIsClickable(): void
    {
        $this->createEvent('Événement accueil', 'evt-accueil', '+1 day');

        $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/organisateurs/cobalt-poitiers"]');
    }

    public function testOrganizerNameCaseVariantsAreGrouped(): void
    {
        $this->createEvent('Événement AFUP majuscules', 'evt-afup-maj', '-2 day', organizer: 'AFUP Poitiers');
        $this->createEvent('Événement Afup minuscules', 'evt-afup-min', '-1 day', organizer: 'Afup Poitiers');

        $this->client->request('GET', '/organisateurs/afup-poitiers');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Événement AFUP majuscules');
        $this->assertSelectorTextContains('main', 'Événement Afup minuscules');
    }

    public function testUnavailableSourceImageReturns404(): void
    {
        $parameters = [
            'url' => 'https://www.cobaltpoitiers.fr/obj/20230531121144_afup-poitiers.png',
            'w' => 200,
            'h' => 100,
        ];
        $parameters['s'] = SignatureFactory::create(static::getContainer()->getParameter('kernel.secret'))->generateSignature('', $parameters);

        $this->client->request('GET', '/_image?'.http_build_query($parameters));

        $this->assertResponseStatusCodeSame(404);
    }

    private function createEvent(string $title, string $slug, string $dateModifier, bool $published = true, string $organizer = 'Cobalt Poitiers', string $source = 'cobaltpoitiers'): Event
    {
        $event = new Event();
        $event->setTitle($title);
        $event->setSlug($slug);
        $event->setLink('https://example.com/'.$slug);
        $event->setDescription('Description de '.$title);
        $event->setOrganizer($organizer);
        $event->setOrganizerUrl('https://example.com/cobalt');
        $event->setSource($source);
        $event->setStartAt(new \DateTimeImmutable($dateModifier));
        if ($published) {
            $event->setPublished(new \DateTimeImmutable('-1 hour'));
        }

        $this->entityManager->persist($event);
        $this->entityManager->flush();

        return $event;
    }
}
