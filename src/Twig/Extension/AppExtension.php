<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Organizer\OrganizerCatalog;
use App\Repository\EventRepository;
use App\Twig\Runtime\AppJsonLdRuntime;
use App\Twig\Runtime\AppMarkdownRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('event_description_markdown', [AppMarkdownRuntime::class, 'htmlToMarkdown']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('encodeJsonLd', [AppJsonLdRuntime::class, 'encodeJsonLd'], ['is_safe' => ['html']]),
            new TwigFunction('encodeEventListJsonLd', [AppJsonLdRuntime::class, 'encodeEventListJsonLd'], ['is_safe' => ['html']]),
            new TwigFunction('encodeOrganizerJsonLd', [AppJsonLdRuntime::class, 'encodeOrganizerJsonLd'], ['is_safe' => ['html']]),
            new TwigFunction('slugify', static fn (string $value): string => OrganizerCatalog::canonicalSlug(EventRepository::slugify($value)) ?? EventRepository::slugify($value)),
        ];
    }
}
