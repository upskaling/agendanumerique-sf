<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Event;
use App\Service\OgImageGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class OgImageGeneratorTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir().'/og-test-'.uniqid();
        mkdir($this->tmpDir.'/images', 0777, true);
        mkdir($this->tmpDir.'/cache', 0777, true);
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->tmpDir);
    }

    public function testGeneratesImageWithEventPhoto(): void
    {
        $photo = $this->makeJpeg(300, 200);
        $generator = $this->generator(new MockHttpClient(new MockResponse($photo)));

        $path = $generator->generate($this->event('https://example.com/photo.jpg'));

        self::assertFileExists($path);
        self::assertSame([1200, 630], $this->sizeOf($path));
        // deuxième appel : sert le cache
        self::assertSame($path, $generator->generate($this->event('https://example.com/photo.jpg')));
        self::assertCount(1, glob($this->tmpDir.'/og/*.jpg') ?: []);
    }

    public function testGeneratesTextCardWithoutPhoto(): void
    {
        $generator = $this->generator(new MockHttpClient());

        $path = $generator->generate($this->event(null));

        self::assertFileExists($path);
        self::assertSame([1200, 630], $this->sizeOf($path));
    }

    public function testFallsBackToTextCardWhenPhotoUnreachable(): void
    {
        $generator = $this->generator(new MockHttpClient(new MockResponse('not an image', ['http_code' => 500])));

        $path = $generator->generate($this->event('https://example.com/broken.jpg'));

        self::assertSame([1200, 630], $this->sizeOf($path));
    }

    private function generator(MockHttpClient $httpClient): OgImageGenerator
    {
        return new OgImageGenerator(
            \dirname(__DIR__, 2),
            $this->tmpDir.'/images',
            $this->tmpDir.'/cache',
            $httpClient,
            new \Psr\Log\NullLogger(),
        );
    }

    private function event(?string $image): Event
    {
        $event = (new Event())
            ->setTitle('Un événement avec un titre suffisamment long pour passer à la ligne sur l\'image Open Graph')
            ->setSlug('evenement-test')
            ->setStartAt(new \DateTimeImmutable('2026-09-18 18:30'));
        if ($image) {
            $event->setImage($image);
        }

        return $event;
    }

    /** @return array{int, int} */
    private function sizeOf(string $path): array
    {
        $size = getimagesize($path);
        self::assertNotFalse($size);

        return [$size[0], $size[1]];
    }

    /**
     * @param positive-int $w
     * @param positive-int $h
     */
    private function makeJpeg(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        $color = imagecolorallocate($img, 40, 120, 200);
        self::assertNotFalse($color);
        imagefill($img, 0, 0, $color);
        ob_start();
        imagejpeg($img);
        $bytes = ob_get_clean();

        return $bytes;
    }
}
