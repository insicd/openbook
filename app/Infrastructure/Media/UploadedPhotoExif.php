<?php

namespace App\Infrastructure\Media;

use App\Domain\Accounts\UserSetting;
use App\Federation\Actors\Actor;
use Illuminate\Http\UploadedFile;

final class UploadedPhotoExif
{
    public static function enabled(Actor $author): bool
    {
        return $author->isLocal() && $author->user_id !== null
            && (bool) UserSetting::where('user_id', $author->user_id)->value('share_photo_exif');
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, array<string, string>>  $overrides
     * @return array<int, array<string, string>>
     */
    public static function collect(Actor $author, array $files, array $overrides = []): array
    {
        if ($files === [] || ! self::enabled($author)) {
            return [];
        }

        $result = [];
        foreach (array_values($files) as $position => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $mime = (string) $file->getMimeType();
            if (! AttachmentImageFormats::allows($mime)) {
                continue;
            }

            $client = array_map('trim', array_intersect_key($overrides[$position] ?? [], PhotoExif::TAGS));
            $fields = $client + self::read($file->getPathname(), $mime);
            if ($fields !== []) {
                $result[$position] = $fields;
            }
        }

        return $result;
    }

    private static function read(string $path, string $mime): array
    {
        if (! function_exists('exif_read_data') || $mime === 'image/gif') {
            return [];
        }

        if ($mime === 'image/jpeg') {
            $sections = @exif_read_data($path, 'IFD0,EXIF', true);
        } else {
            if (! config('openbook.media.vips_enabled')) {
                return [];
            }

            $bytes = app(VipsImageProcessor::class)->readExif($path);
            if ($bytes === null) {
                return [];
            }

            $stream = fopen('php://memory', 'w+');
            fwrite($stream, $bytes);
            rewind($stream);
            $sections = @exif_read_data($stream, 'IFD0,EXIF', true);
            fclose($stream);
        }

        $tags = ($sections['EXIF'] ?? []) + ($sections['IFD0'] ?? []);
        foreach (['ExposureTime', 'FocalLength', 'FNumber', 'ExposureBiasValue'] as $name) {
            $value = $tags[$name] ?? null;
            if (! is_string($value) || ! preg_match('~^(-?\d+)/(\d+)$~D', $value, $parts)) {
                continue;
            }
            if ((int) $parts[2] === 0) {
                unset($tags[$name]);

                continue;
            }
            $number = $parts[1] / $parts[2];
            $tags[$name] = match ($name) {
                'ExposureTime' => $number > 0 && $number < 1 ? $value : (string) round($number, 3),
                'FNumber' => 'f/'.round($number, 2),
                default => (string) round($number, 2),
            };
        }

        return PhotoExif::fromTags($tags);
    }
}
