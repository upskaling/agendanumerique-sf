<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Organizer\OrganizerCatalog;
use App\Repository\EventRepository;
use App\Twig\Runtime\AppJsonLdRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            // If your filter generates SAFE HTML, you should add a third
            // parameter: ['is_safe' => ['html']]
            // Reference: https://twig.symfony.com/doc/3.x/advanced.html#automatic-escaping
            // new TwigFilter('encodeJsonLd', [AppRuntime::class, 'doSomething']),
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
