<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Event;
use Imagine\Gd\Font;
use Imagine\Gd\Imagine;
use Imagine\Image\Box;
use Imagine\Image\ImageInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Image\Point;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Génère l'image Open Graph (1200x630) d'un événement : photo de l'événement
 * recadrée en couverture, assombrie en bas, avec le titre et la date par-dessus.
 * Sans photo (ou si elle est illisible), génère une carte texte sur fond uni.
 */
class OgImageGenerator
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    private const FONT_BOLD = 'assets/fonts/DejaVuSans-Bold.ttf';
    private const FONT_REGULAR = 'assets/fonts/DejaVuSans.ttf';
    private const MARGIN = 60;
    private const BAND_HEIGHT = 280;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%app.image_dir%')]
        private readonly string $imageDir,
        #[Autowire('%app.image_cache_dir%')]
        private readonly string $imageCacheDir,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Retourne le chemin du fichier JPEG généré (mis en cache sur disque).
     */
    public function generate(Event $event): string
    {
        $ogDir = \dirname($this->imageCacheDir).'/og';
        if (!is_dir($ogDir)) {
            mkdir($ogDir, 0775, true);
        }

        $key = md5(implode('|', [
            (string) $event->getTitle(),
            $event->getStartAt()?->format('Y-m-d H:i') ?? '',
            $event->getEndAt()?->format('Y-m-d H:i') ?? '',
            (string) $event->getImage(),
        ]));
        $path = $ogDir.'/'.$key.'.jpg';

        if (!file_exists($path)) {
            $this->build($event)->save($path, ['jpeg_quality' => 85]);
        }

        return $path;
    }

    /**
     * Image Open Graph d'une page organisateur (1200x630) : logo centré sur
     * fond clair (ou sombre pour les logos blancs), nom et description en dessous.
     *
     * @param array{name: string, slug: string, description?: ?string, logo?: ?string, logoOnDark?: bool} $organizer
     */
    public function generateForOrganizer(array $organizer): string
    {
        $ogDir = \dirname($this->imageCacheDir).'/og';
        if (!is_dir($ogDir)) {
            mkdir($ogDir, 0775, true);
        }

        $logoPath = $organizer['logo'] ?? null;
        $logoFile = null !== $logoPath && '' !== $logoPath ? $this->projectDir.'/public'.$logoPath : null;
        $key = md5(implode('|', [
            $organizer['slug'],
            $organizer['name'],
            $organizer['description'] ?? '',
            null !== $logoFile && file_exists($logoFile) ? (string) filemtime($logoFile) : '',
        ]));
        $path = $ogDir.'/organizer-'.$key.'.jpg';

        if (!file_exists($path)) {
            $this->buildOrganizer($organizer, $logoFile)->save($path, ['jpeg_quality' => 85]);
        }

        return $path;
    }

    /**
     * @param array{name: string, slug: string, description?: ?string, logo?: ?string, logoOnDark?: bool} $organizer
     */
    private function buildOrganizer(array $organizer, ?string $logoFile): ImageInterface
    {
        $imagine = new Imagine();
        $onDark = $organizer['logoOnDark'] ?? false;
        $palette = new RGB();
        $image = $imagine->create(
            new Box(self::WIDTH, self::HEIGHT),
            $palette->color($onDark ? [37, 47, 62] : [245, 247, 250]),
        );

        $y = 60;
        if (null !== $logoFile && file_exists($logoFile)) {
            try {
                $logo = $imagine->open($logoFile);
                [$w, $h] = [$logo->getSize()->getWidth(), $logo->getSize()->getHeight()];
                $scale = min(760 / $w, 280 / $h, 1.0);
                if ($scale < 1.0) {
                    $logo->resize(new Box((int) ceil($w * $scale), (int) ceil($h * $scale)));
                }
                $image->paste($logo, new Point((int) ((self::WIDTH - $logo->getSize()->getWidth()) / 2), $y));
                $y += $logo->getSize()->getHeight() + 30;
            } catch (\Throwable $e) {
                $this->logger->warning('Logo OG illisible pour {slug} : {error}', ['slug' => $organizer['slug'], 'error' => $e->getMessage()]);
            }
        }

        $primary = $palette->color($onDark ? [255, 255, 255] : [15, 42, 67]);
        $secondary = $palette->color($onDark ? [180, 190, 205] : [90, 100, 115]);
        $available = self::WIDTH - 240;

        $nameFont = new Font($this->projectDir.'/'.self::FONT_BOLD, 56, $primary);
        $nameX = (int) ((self::WIDTH - $nameFont->box($organizer['name'])->getWidth()) / 2);
        $image->draw()->text($organizer['name'], $nameFont, new Point(max(0, $nameX), $y));
        $y += 85;

        $description = $organizer['description'] ?? null;
        if (null !== $description && '' !== $description) {
            $descFont = new Font($this->projectDir.'/'.self::FONT_REGULAR, 30, $secondary);
            foreach (explode("\n", $descFont->wrapText($description, $available)) as $line) {
                if ($y > self::HEIGHT - 70) {
                    break;
                }
                $lineX = (int) ((self::WIDTH - $descFont->box($line)->getWidth()) / 2);
                $image->draw()->text($line, $descFont, new Point(max(0, $lineX), $y));
                $y += 42;
            }
        }

        return $image;
    }

    private function build(Event $event): ImageInterface
    {
        $imagine = new Imagine();
        $image = $this->coverImage($imagine, $event)
            ?? $imagine->create(new Box(self::WIDTH, self::HEIGHT), (new RGB())->color([15, 42, 67]));

        $this->drawBand($image);
        $this->drawText($image, $event);

        return $image;
    }

    /**
     * Photo d'origine recadrée en mode "cover" sur 1200x630, ou null si
     * absente/illisible (on retombe alors sur le fond uni).
     */
    private function coverImage(Imagine $imagine, Event $event): ?ImageInterface
    {
        $url = $event->getImage();
        if (!$url) {
            return null;
        }

        try {
            // Réutilise le fichier déjà téléchargé par ImageController (miroir Glide)
            $cached = $this->imageDir.'/'.md5($url);
            $source = file_exists($cached)
                ? $cached
                : 'data://image;base64,'.base64_encode($this->httpClient->request('GET', $url, ['timeout' => 10])->getContent());

            $photo = $imagine->open($source);
            [$w, $h] = [$photo->getSize()->getWidth(), $photo->getSize()->getHeight()];
            $scale = max(self::WIDTH / $w, self::HEIGHT / $h);
            $photo->resize(new Box((int) ceil($w * $scale), (int) ceil($h * $scale)));
            $photo->crop(
                new Point((int) (($photo->getSize()->getWidth() - self::WIDTH) / 2), (int) (($photo->getSize()->getHeight() - self::HEIGHT) / 2)),
                new Box(self::WIDTH, self::HEIGHT),
            );

            return $photo;
        } catch (\Throwable $e) {
            $this->logger->warning('OG image illisible pour {slug} : {error}', ['slug' => $event->getSlug(), 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Dégradé noir en bas de l'image pour garantir la lisibilité du texte.
     */
    private function drawBand(ImageInterface $image): void
    {
        $draw = $image->draw();
        $steps = 50;
        $stepH = (int) ceil(self::BAND_HEIGHT / $steps);
        for ($i = 0; $i < $steps; ++$i) {
            $y = self::HEIGHT - self::BAND_HEIGHT + $i * $stepH;
            $alpha = (int) (85 * ($i + 1) / $steps);
            $draw->rectangle(
                new Point(0, $y),
                new Point(self::WIDTH, min(self::HEIGHT, $y + $stepH)),
                (new RGB())->color([0, 0, 0], $alpha), true,
            );
        }
    }

    private function drawText(ImageInterface $image, Event $event): void
    {
        $white = (new RGB())->color([255, 255, 255]);
        $available = self::WIDTH - 2 * self::MARGIN;
        $y = self::HEIGHT - self::BAND_HEIGHT + 35;

        // Titre : on réduit la taille jusqu'à tenir sur 3 lignes maximum
        $title = (string) $event->getTitle();
        $size = 44;
        $font = new Font($this->projectDir.'/'.self::FONT_BOLD, $size, $white);
        $lines = mb_substr_count($font->wrapText($title, $available), "\n") + 1;
        while ($lines > 3 && $size > 24) {
            --$size;
            $font = new Font($this->projectDir.'/'.self::FONT_BOLD, $size, $white);
            $lines = mb_substr_count($font->wrapText($title, $available), "\n") + 1;
        }

        $image->draw()->text($title, $font, new Point(self::MARGIN, $y), 0, $available);
        $y += $lines * (int) ($size * 1.3) + 15;

        $date = $this->formatDate($event);
        if ('' !== $date) {
            // Même principe : réduire jusqu'à ce que la date tienne sur une ligne
            $dateSize = 32;
            $dateFont = new Font($this->projectDir.'/'.self::FONT_REGULAR, $dateSize, (new RGB())->color([255, 210, 63]));
            while ($dateFont->box($date)->getWidth() > $available && $dateSize > 18) {
                --$dateSize;
                $dateFont = new Font($this->projectDir.'/'.self::FONT_REGULAR, $dateSize, (new RGB())->color([255, 210, 63]));
            }
            $image->draw()->text($date, $dateFont, new Point(self::MARGIN, $y));
        }
    }

    private function formatDate(Event $event): string
    {
        $start = $event->getStartAt();
        if (null === $start) {
            return '';
        }

        $formatter = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $start->getTimezone(), pattern: 'EEEE d MMMM yyyy');
        $date = $formatter->format($start) ?: '';

        $end = $event->getEndAt();
        if (null !== $end && $end->format('Y-m-d') !== $start->format('Y-m-d')) {
            $date .= ' → '.$formatter->format($end);
        }

        if ('00:00' !== $start->format('H:i')) {
            $date .= ' · '.$start->format('H').'h'.$start->format('i');
        }

        return ucfirst($date);
    }
}
