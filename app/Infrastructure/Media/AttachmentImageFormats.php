<?php

namespace App\Infrastructure\Media;

final class AttachmentImageFormats
{
    public const WEBP_QUALITY = 91;

    public const AVIF_THUMBNAIL_QUALITY = 80;

    public const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];

    public static function canWriteAvif(): bool
    {
        return function_exists('imageavif') && (imagetypes() & IMG_AVIF) !== 0;
    }

    public static function refreshUploadTypes(): void
    {
        $types = config('openbook.media.allowed_mime_types', []);
        // Cached configuration may have been built by another PHP runtime.
        $types = array_values(array_diff($types, ['image/avif']));
        if (config('openbook.media.vips_enabled') || function_exists('imagecreatefromavif')) {
            $types[] = 'image/avif';
        }

        config(['openbook.media.allowed_mime_types' => $types]);
    }

    /** @return array{int, int} */
    public static function dimensions(string $path, string $mime): array
    {
        $size = @getimagesize($path);
        if ($size !== false) {
            return [$size[0], $size[1]];
        }

        // PHP can miss the dimensions of tiled AVIFs produced by Apple ImageIO.
        if ($mime === 'image/avif' && config('openbook.media.vips_enabled')) {
            $dimensions = app(VipsImageProcessor::class)->readDimensions($path);
            if ($dimensions !== null) {
                return $dimensions;
            }
        }

        $image = $mime === 'image/avif' ? self::decodeAvif($path) : null;
        if ($image === null) {
            throw new \InvalidArgumentException("Il file non è un'immagine valida.");
        }

        return [imagesx($image), imagesy($image)];
    }

    public static function decodeAvif(string $path): ?\GdImage
    {
        return function_exists('imagecreatefromavif') ? (@imagecreatefromavif($path) ?: null) : null;
    }

    /** @return list<string> */
    public static function allowedImages(): array
    {
        return array_values(array_intersect(config('openbook.media.allowed_mime_types'), array_keys(self::EXTENSIONS)));
    }

    public static function allows(string $mime): bool
    {
        return in_array($mime, self::allowedImages(), true);
    }

    public static function mimeForPath(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return array_search($extension === 'jpeg' ? 'jpg' : $extension, self::EXTENSIONS, true) ?: null;
    }
}
