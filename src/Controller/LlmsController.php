<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\EventRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LlmsController extends AbstractController
{
    #[Route('/llms.txt', name: 'app_llms_txt', methods: ['GET'])]
    public function __invoke(EventRepository $eventRepository): Response
    {
        $response = $this->render('llms.txt.twig', [
            'events' => $eventRepository->findLatest(),
        ]);
        $response->headers->set('Content-Type', 'text/plain; charset=UTF-8');

        return $response;
    }
}
