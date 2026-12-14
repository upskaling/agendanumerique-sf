<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\EventRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class OrganizerController extends AbstractController
{
    #[Route('/organisateurs', name: 'app_organizer_index', methods: ['GET'])]
    public function index(EventRepository $eventRepository): Response
    {
        return $this->render('organizer/index.html.twig', [
            'organizers' => $eventRepository->findOrganizers(),
        ]);
    }

    #[Route('/organisateurs/{slug}', name: 'app_organizer_show', methods: ['GET'])]
    public function show(string $slug, EventRepository $eventRepository): Response
    {
        $organizer = null;
        foreach ($eventRepository->findOrganizers() as $candidate) {
            if ($candidate['slug'] === $slug) {
                $organizer = $candidate;
                break;
            }
        }

        if (null === $organizer) {
            throw new NotFoundHttpException('Organisateur introuvable.');
        }

        return $this->render('organizer/show.html.twig', [
            'organizer' => $organizer,
            'upcomingEvents' => $eventRepository->findByOrganizer($organizer['name'], upcomingOnly: true),
            'pastEvents' => $eventRepository->findByOrganizer($organizer['name'], upcomingOnly: false),
        ]);
    }
}
