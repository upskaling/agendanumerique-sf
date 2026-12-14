<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Repository\EventRepository;
use App\Service\OgImageGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class OgImageController extends AbstractController
{
    #[Route('/event/{slug:event}/og-image.jpg', name: 'app_event_og_image', methods: ['GET'])]
    public function __invoke(Event $event, OgImageGenerator $generator, Request $request): Response
    {
        $response = new BinaryFileResponse($generator->generate($event));
        $response->headers->set('Content-Type', 'image/jpeg');
        $response->headers->set('Cache-Control', 'public, max-age=86400');
        $response->setAutoEtag();
        if ($response->isNotModified($request)) {
            return new Response(status: Response::HTTP_NOT_MODIFIED);
        }

        return $response;
    }

    #[Route('/organisateurs/{slug}/og-image.jpg', name: 'app_organizer_og_image', methods: ['GET'])]
    public function organizer(string $slug, EventRepository $eventRepository, OgImageGenerator $generator, Request $request): Response
    {
        $organizer = null;
        foreach ($eventRepository->findOrganizers() as $candidate) {
            if ($candidate['slug'] === $slug) {
                $organizer = $candidate;
                break;
            }
        }

        if (null === $organizer) {
            throw $this->createNotFoundException('Organisateur introuvable.');
        }

        $response = new BinaryFileResponse($generator->generateForOrganizer($organizer));
        $response->headers->set('Content-Type', 'image/jpeg');
        $response->headers->set('Cache-Control', 'public, max-age=86400');
        $response->setAutoEtag();
        if ($response->isNotModified($request)) {
            return new Response(status: Response::HTTP_NOT_MODIFIED);
        }

        return $response;
    }
}
