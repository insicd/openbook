<?php

namespace App\Infrastructure\Media;

final class AttachmentAudioFormats
{
    public const EXTENSIONS = [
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

    /** @return list<string> */
    public static function allowedAudio(): array
    {
        return array_values(array_intersect(config('openbook.media.allowed_mime_types'), array_keys(self::EXTENSIONS)));
    }

    public static function allows(string $mime): bool
    {
        return in_array($mime, self::allowedAudio(), true);
    }
}
