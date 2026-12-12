<?php

declare(strict_types=1);

namespace App\Twig;

use App\Storage\Storages;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Serves a resized WebP copy of an uploaded image, created once in the media storage (local disk or Blob) and
 * remembered in the cache, so a page view costs no storage call. Falls back to the original if anything fails.
 */
final readonly class ImageExtension
{
    private const string VARIANTS_DIR = 'assets/media/variants';

    private const int MAX_PIXELS = 30_000_000;

    public function __construct(
        private Storages $storages,
        private CacheInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /** @return string|null the URL (or public path) of the copy, or of the original; what asset() expects */
    #[AsTwigFunction('image_webp')]
    public function webp(?string $path, int $maxWidth): ?string
    {
        if (!$path || str_contains($path, '..') || str_contains($path, '://')) {
            return $path;
        }
        $key = ltrim(str_replace('\\', '/', $path), '/');
        $cloud = $this->storages->usesCloud();
        $chosen = $this->cache->get(
            'image_webp_' . hash('xxh128', $key . '|' . $maxWidth . '|' . ($cloud ? 'azure' : 'local')),
            fn (ItemInterface $item): string => $this->resolve($key, $maxWidth, $item),
        );

        return $this->storages->mediaUrl($chosen);
    }

    private function resolve(string $key, int $maxWidth, ItemInterface $item): string
    {
        $media = $this->storages->media();
        $variant = \sprintf('%s/%s-%d.webp', self::VARIANTS_DIR, hash('xxh128', $key), $maxWidth);
        try {
            if ($media->fileExists($variant) || ($media->fileExists($key) && $this->create($media, $key, $variant, $maxWidth))) {
                return $variant;
            }
        } catch (FilesystemException $e) {
            $this->logger->warning('Image storage unavailable', ['image' => $key, 'error' => $e->getMessage()]);
        }
        $item->expiresAfter(300); // try again in a few minutes
        $this->logger->warning('WebP copy not created, original image served', [
            'image' => $key,
            'webp' => \function_exists('imagewebp'),
            'error' => error_get_last()['message'] ?? null,
        ]);

        return $key;
    }

    private function create(FilesystemOperator $media, string $key, string $variant, int $maxWidth): bool
    {
        if (!\function_exists('imagewebp')) {
            return false;
        }
        $data = $media->read($key);
        $size = @getimagesizefromstring($data);
        if (!$size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }
        $image = @imagecreatefromstring($data);
        if (!$image) {
            return false;
        }
        imagepalettetotruecolor($image);
        if ($size[0] > $maxWidth) {
            $image = imagescale($image, $maxWidth) ?: $image;
        }
        imagesavealpha($image, true);
        $temporary = tempnam(sys_get_temp_dir(), 'webp');
        if ($temporary === false || !@imagewebp($image, $temporary, 80)) {
            return false;
        }
        try {
            // Written in one call: a visitor never gets a half-written file (Blob commits on completion).
            $media->write($variant, (string) file_get_contents($temporary), ['mimetype' => 'image/webp']);
        } finally {
            @unlink($temporary);
        }

        return true;
    }
}
