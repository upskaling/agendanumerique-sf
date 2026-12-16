<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Entity\User;
use App\Form\EventType;
use App\Repository\EventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/event')]
class EventController extends AbstractController
{
    #[Route('/', name: 'app_event_index', methods: ['GET'])]
    public function index(
        EventRepository $eventRepository,
        Request $request,
    ): Response {
        $page = (int) $request->query->getInt('page', 1);
        if ($page < 1) {
            $page = 1;
        }

        $perPage = 25;

        $paginator = (new OffsetPaginator(true))
            ->paginate($eventRepository->createListQueryBuilder(), Window::fromPageNumberAndSize($page, $perPage));
        $totalPages = $paginator->getPageCount();

        return $this->render('event/index.html.twig', [
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'perPage' => $perPage,
            'paginator' => $paginator,
        ]);
    }

    #[Route('/feed.xml', name: 'app_event_feed', methods: ['GET'])]
    public function indexFeed(
        Request $request,
        EventRepository $eventRepository,
    ): Response {
        /** @var int[]|null $selection */
        $selection = $request->query->all()['selection'] ?? null;

        return $this->render(
            'event/index.xml.twig',
            [
                'events' => $eventRepository->findLatest($selection),
            ],
            new Response(headers: ['Content-Type' => 'application/xml'])
        );
    }

    #[Route('/new', name: 'app_event_new', methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $event = new Event();
        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($event);
            $entityManager->flush();

            return $this->redirectToRoute('app_event_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('event/new.html.twig', [
            'event' => $event,
            'form' => $form,
        ]);
    }

    #[Route('/{slug:event}.md', name: 'app_event_show_markdown', methods: ['GET'])]
    public function showMarkdown(Event $event): Response
    {
        return new Response(
            $this->renderView('event/show.md.twig', [
                'event' => $event,
            ]),
            Response::HTTP_OK,
            ['Content-Type' => 'text/markdown; charset=UTF-8'],
        );
    }

    #[Route('/{id:event}', name: 'app_event_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[Route('/{slug:event}', name: 'app_event_show_slug', methods: ['GET'])]
    public function show(Event $event, Request $request): Response
    {
        if (str_contains($request->headers->get('Accept', ''), 'text/markdown')) {
            return $this->showMarkdown($event);
        }

        return $this->render('event/show.html.twig', [
            'event' => $event,
        ]);
    }

    #[Route('/{id:event}/edit', name: 'app_event_edit', methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function edit(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_event_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('event/edit.html.twig', [
            'event' => $event,
            'form' => $form,
        ]);
    }

    #[Route('/{id:event}', name: 'app_event_delete', methods: ['POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function delete(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        /** @var string|null $token */
        $token = $request->request->get('_token');

        if ($this->isCsrfTokenValid('delete'.$event->getId(), $token)) {
            $entityManager->remove($event);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_event_index', [], Response::HTTP_SEE_OTHER);
    }
}
