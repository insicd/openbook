<?php

namespace App\Infrastructure\Media;

use App\Federation\Actors\Actor;
use App\Infrastructure\Media\Concerns\ManipulatesImagesWithGd;
use App\Infrastructure\Media\Concerns\NormalizesPublicDiskPermissions;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Gestisce il caricamento di un allegato media (immagine o audio) legato a un
 * post: valida il tipo effettivo del file (mai la sola estensione), genera
 * un nome casuale e, per le immagini, rimuove i metadati EXIF sensibili e
 * produce una miniatura in modo sincrono con GD o libvips.
 */
final class MediaUploader
{
    use ManipulatesImagesWithGd, NormalizesPublicDiskPermissions;

    private const AUDIO_EXTENSIONS = [
        'audio/mpeg' => 'mp3',
        'audio/ogg' => 'ogg',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/flac' => 'flac',
        'audio/webm' => 'webm',
        'audio/aac' => 'aac',
    ];

    public function __construct(private readonly int $previewSize = Media::PREVIEW_SIZE) {}

    public function store(UploadedFile $file, Actor $actor, ?string $altText = null): Media
    {
        $mimeType = (string) $file->getMimeType();

        if (str_starts_with($mimeType, 'audio/')) {
            return $this->storeAudio($file, $actor, $mimeType, $altText);
        }

        return $this->storeImage($file, $actor, $mimeType, $altText);
    }

    public function storePrepared(PreparedMedia $prepared, Actor $actor): Media
    {
        if (! str_starts_with($prepared->mimeType, 'video/')) {
            $file = new UploadedFile(
                Storage::disk($prepared->disk)->path($prepared->path),
                $prepared->originalName,
                $prepared->mimeType,
                UPLOAD_ERR_OK,
                true,
            );

            return $this->store($file, $actor, $prepared->altText);
        }

        $source = Storage::disk($prepared->disk);

        if (! $source->exists($prepared->path)) {
            throw new InvalidArgumentException('Il file video preparato non esiste.');
        }

        $disk = app(MediaStorage::class)->uploadDisk();
        $directory = 'media/'.date('Y/m');
        $path = $directory.'/'.Str::uuid().'.mp4';
        $thumbnailPath = $prepared->thumbnailPath === null ? null : $directory.'/'.Str::uuid().'_thumb.jpg';

        return $this->storeFiles($disk, array_values(array_filter([$path, $thumbnailPath])), function () use ($source, $prepared, $actor, $disk, $directory, $path, $thumbnailPath): Media {
            $this->copyFile($prepared->disk, $prepared->path, $disk, $path);
            if ($disk === 'public') {
                $this->ensurePublicDirectoryIsTraversable($directory);
                $this->ensurePublicFileIsReadable($path);
            }
            $media = Media::query()->create([
                'actor_id' => $actor->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $prepared->originalName,
                'mime_type' => 'video/mp4',
                'byte_size' => $source->size($prepared->path),
                'width' => $prepared->width,
                'height' => $prepared->height,
                'alt_text' => $prepared->altText,
            ]);
            if ($thumbnailPath !== null) {
                $dimensions = @getimagesize($source->path($prepared->thumbnailPath));
                if ($dimensions === false) {
                    throw new \RuntimeException;
                }
                $this->copyFile($prepared->disk, $prepared->thumbnailPath, $disk, $thumbnailPath);
                if ($disk === 'public') {
                    $this->ensurePublicFileIsReadable($thumbnailPath);
                }
                MediaVariant::query()->create([
                    'media_id' => $media->id,
                    'type' => MediaVariant::TYPE_THUMBNAIL,
                    'disk' => $disk,
                    'path' => $thumbnailPath,
                    'width' => $dimensions[0],
                    'height' => $dimensions[1],
                ]);
            }

            return $media;
        });
    }

    private function storeImage(UploadedFile $file, Actor $actor, string $mimeType, ?string $altText): Media
    {
        if (! AttachmentImageFormats::allows($mimeType)) {
            throw new InvalidArgumentException("Tipo di file non consentito: {$mimeType}.");
        }

        $maxBytes = (int) config('openbook.media.max_size_kb') * 1024;

        if ($file->getSize() === false || $file->getSize() > $maxBytes) {
            throw new InvalidArgumentException('Il file supera la dimensione massima consentita.');
        }

        [$mimeType, $contents, $width, $height, $variants] = $this->prepareImage($file->getRealPath(), $mimeType);

        $disk = app(MediaStorage::class)->uploadDisk();
        $directory = 'media/'.date('Y/m');
        $base = $directory.'/'.Str::uuid();
        $path = $base.'.'.AttachmentImageFormats::EXTENSIONS[$mimeType];
        $paths = [];
        foreach ($variants as $type => $variant) {
            $suffix = $type === MediaVariant::TYPE_THUMBNAIL ? 'thumb' : $type;
            $paths[$type] = $base.'_'.$suffix.'.'.AttachmentImageFormats::EXTENSIONS[$variant['mime']];
        }

        return $this->storeFiles($disk, [$path, ...array_values($paths)], function () use ($file, $actor, $disk, $directory, $path, $paths, $contents, $mimeType, $width, $height, $altText, $variants): Media {
            if (! Storage::disk($disk)->put($path, $contents)) {
                throw new \RuntimeException;
            }
            if ($disk === 'public') {
                $this->ensurePublicDirectoryIsTraversable($directory);
                $this->ensurePublicFileIsReadable($path);
            }

            $media = Media::query()->create([
                'actor_id' => $actor->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mimeType,
                'byte_size' => strlen($contents),
                'width' => $width,
                'height' => $height,
                'alt_text' => $altText,
            ]);
            foreach ($variants as $type => $variant) {
                $variantPath = $paths[$type];
                if (! Storage::disk($disk)->put($variantPath, $variant['contents'])) {
                    throw new \RuntimeException;
                }
                if ($disk === 'public') {
                    $this->ensurePublicFileIsReadable($variantPath);
                }
                $media->variants()->create([
                    'type' => $type,
                    'disk' => $disk,
                    'path' => $variantPath,
                    'width' => $variant['width'],
                    'height' => $variant['height'],
                ]);
            }

            return $media;
        });
    }

    /** @return array{string, string, int, int, array} */
    private function prepareImage(string $sourcePath, string $mimeType): array
    {
        $useVips = config('openbook.media.vips_enabled');
        if ($mimeType === 'image/gif' || (! $useVips && ! extension_loaded('gd'))) {
            [$width, $height] = AttachmentImageFormats::dimensions($sourcePath, $mimeType);
            $contents = file_get_contents($sourcePath);
            if ($contents === false) {
                throw new InvalidArgumentException('Impossibile leggere il file immagine.');
            }

            return [$mimeType, $contents, $width, $height, []];
        }

        if ($useVips) {
            $converted = app(VipsImageProcessor::class)->convert($sourcePath, $mimeType, $this->previewSize);
            if ($converted !== null) {
                return $converted;
            }
        }

        $image = extension_loaded('gd') ? $this->loadImage($sourcePath, $mimeType) : null;
        if ($image === null) {
            throw new InvalidArgumentException('Impossibile decodificare il file immagine.');
        }
        if ($mimeType === 'image/jpeg') {
            $image = $this->orientJpeg($image, JpegExifOrientation::read($sourcePath));
        } else {
            imagesavealpha($image, true);
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $encoded = $this->encodeImage($image, $mimeType);
        if ($encoded === null) {
            throw new InvalidArgumentException('Impossibile codificare il file immagine.');
        }

        $thumbnail = $this->generateThumbnail($image, $mimeType);

        return [$encoded[0], $encoded[1], $width, $height, $thumbnail ? [MediaVariant::TYPE_THUMBNAIL => $thumbnail] : []];
    }

    private function storeAudio(UploadedFile $file, Actor $actor, string $mimeType, ?string $altText): Media
    {
        $allowedMimeTypes = (array) config('openbook.media.allowed_mime_types');

        if (! in_array($mimeType, $allowedMimeTypes, true) || ! isset(self::AUDIO_EXTENSIONS[$mimeType])) {
            throw new InvalidArgumentException("Tipo di file non consentito: {$mimeType}.");
        }

        $maxBytes = (int) config('openbook.media.max_size_kb') * 1024;

        if ($file->getSize() === false || $file->getSize() > $maxBytes) {
            throw new InvalidArgumentException('Il file supera la dimensione massima consentita.');
        }

        $extension = self::AUDIO_EXTENSIONS[$mimeType];
        $randomName = Str::uuid()->toString().'.'.$extension;
        $directory = 'media/'.date('Y/m');
        $path = $directory.'/'.$randomName;
        $disk = app(MediaStorage::class)->uploadDisk();

        return $this->storeFiles($disk, [$path], function () use ($file, $actor, $mimeType, $altText, $disk, $directory, $path): Media {
            $stream = fopen($file->getRealPath(), 'rb');
            if ($stream === false) {
                throw new \RuntimeException;
            }
            try {
                if (! Storage::disk($disk)->put($path, $stream)) {
                    throw new \RuntimeException;
                }
            } finally {
                fclose($stream);
            }
            if ($disk === 'public') {
                $this->ensurePublicDirectoryIsTraversable($directory);
                $this->ensurePublicFileIsReadable($path);
            }

            return Media::query()->create([
                'actor_id' => $actor->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mimeType,
                'byte_size' => filesize($file->getRealPath()),
                'width' => null,
                'height' => null,
                'alt_text' => $altText,
            ]);
        });
    }

    /** @param list<string> $paths */
    private function storeFiles(string $disk, array $paths, \Closure $store): Media
    {
        return app(MediaStorage::class)->storeFiles($disk, $paths, $store);
    }

    private function copyFile(string $sourceDisk, string $sourcePath, string $disk, string $path): void
    {
        $stream = Storage::disk($sourceDisk)->readStream($sourcePath);
        if (! is_resource($stream)) {
            throw new \RuntimeException;
        }
        try {
            if (! Storage::disk($disk)->put($path, $stream)) {
                throw new \RuntimeException;
            }
        } finally {
            fclose($stream);
        }
    }

    private function orientJpeg(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated === false) {
                return $image;
            }
            $image = $rotated;
        }

        $flip = match ($orientation) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            3 => IMG_FLIP_BOTH,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };
        if ($flip !== null) {
            imageflip($image, $flip);
        }

        return $image;
    }

    /** @return array{string, string}|null Actual MIME and encoded bytes, without EXIF. */
    private function encodeImage(GdImage $image, string $source, bool $thumbnail = false): ?array
    {
        $formats = [];
        if ($thumbnail && AttachmentImageFormats::canWriteAvif()) {
            $formats['image/avif'] = AttachmentImageFormats::AVIF_THUMBNAIL_QUALITY;
        }
        if (($thumbnail || $source !== 'image/png') && function_exists('imagewebp')) {
            $formats['image/webp'] = $thumbnail ? 88 : AttachmentImageFormats::WEBP_QUALITY;
        }
        // Keep alpha when WebP is unavailable or encoding fails.
        $formats[$source === 'image/jpeg' ? 'image/jpeg' : 'image/png'] = 88;

        foreach ($formats as $mime => $quality) {
            ob_start();
            try {
                // GD can report success with an empty buffer on encoder failure.
                if (@$this->outputImage($image, $mime, $quality) && ob_get_length() > 0) {
                    return [$mime, ob_get_contents()];
                }
            } finally {
                ob_end_clean();
            }
        }

        return null;
    }

    /** @return array{mime:string, contents:string, width:int, height:int}|null */
    private function generateThumbnail(GdImage $image, string $source): ?array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);
        if ($longest <= $this->previewSize) {
            return null;
        }

        $ratio = $this->previewSize / $longest;
        $thumbWidth = max(1, (int) round($width * $ratio));
        $thumbHeight = max(1, (int) round($height * $ratio));
        $thumbnail = $this->resizeImage($image, $width, $height, $thumbWidth, $thumbHeight, $source);
        $encoded = $this->encodeImage($thumbnail, $source, thumbnail: true);
        if ($encoded === null) {
            return null;
        }

        return ['mime' => $encoded[0], 'contents' => $encoded[1], 'width' => $thumbWidth, 'height' => $thumbHeight];
    }
}
