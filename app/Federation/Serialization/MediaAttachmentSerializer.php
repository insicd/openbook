<?php

namespace App\Federation\Serialization;

use App\Infrastructure\Media\Media;
use App\Infrastructure\Media\PhotoExif;
use Illuminate\Database\Eloquent\Collection;

final class MediaAttachmentSerializer
{
    /**
     * @param  Collection<int, Media>  $items
     * @return list<array<string, mixed>>
     */
    public static function serialize(Collection $items): array
    {
        return $items->map(static function (Media $media): array {
            $attachment = [
                'type' => $media->isVideo() || $media->isAudio() ? 'Document' : 'Image',
                'mediaType' => $media->mime_type,
                'url' => $media->url(),
                'name' => $media->alt_text ?: '',
            ];

            if ($media->isVideo() && $media->thumbnail !== null) {
                $attachment['icon'] = [
                    'type' => 'Image',
                    'mediaType' => 'image/jpeg',
                    'url' => $media->thumbnailUrl(),
                ];
            }

            $hdrUrl = $media->hdrUrl();
            $exif = $media->photoExif();
            if ($exif !== null) {
                $attachment['@context'] = [
                    'schema' => 'https://schema.org/',
                    'exifData' => 'schema:exifData',
                    'PropertyValue' => 'schema:PropertyValue',
                    'value' => 'schema:value',
                ];
                $attachment['exifData'] = PhotoExif::toActivityPub($exif);
            }

            if ($hdrUrl !== null) {
                $attachment['@context'] ??= ['schema' => 'https://schema.org/'];
                $attachment['schema:encoding'] = [
                    'type' => 'schema:ImageObject',
                    'schema:encodingFormat' => 'image/avif',
                    'schema:contentUrl' => url($hdrUrl),
                ];
            }

            return $attachment;
        })->values()->all();
    }
}
