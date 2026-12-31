<?php

namespace App\Application\Services;

use App\Infrastructure\Media\AttachmentAudioFormats;
use App\Infrastructure\Media\AttachmentImageFormats;

class InstanceUploadLimits
{
    /** @return array{instanceCapabilities: array<string, bool>, instanceUploadLimits: array<string, int|list<string>|null>} */
    public function forInstance(InstanceSettings $settings): array
    {
        $uploadsEnabled = filter_var($this->phpSetting('file_uploads'), FILTER_VALIDATE_BOOL);
        $fileLimit = $uploadsEnabled ? ($this->positiveBytes('upload_max_filesize') ?? PHP_INT_MAX) : 0;
        $attachmentBytes = min($fileLimit, max(0, $settings->mediaMaxSizeKb()) * 1024);
        $video = $settings->videoEnabled() ? $settings->videoLimits() : null;
        $videoBytes = $video === null ? null : min($fileLimit, max(0, $video['max_upload_mb']) * 1024 * 1024);
        $count = $uploadsEnabled
            ? min(max(0, $settings->mediaMaxAttachments()), max(0, (int) $this->phpSetting('max_file_uploads')))
            : 0;

        $allowMedia = $count > 0 && $attachmentBytes > 0;
        $images = $allowMedia ? AttachmentImageFormats::allowedImages() : [];
        $audio = $allowMedia ? AttachmentAudioFormats::allowedAudio() : [];
        $videos = $count > 0 && $videoBytes > 0
            ? array_values(config('openbook.video.allowed_mime_types'))
            : [];

        return [
            'instanceCapabilities' => [
                'video' => $videos !== [],
                'audio' => $audio !== [],
                'avif' => in_array('image/avif', $images, true),
                'hdr' => array_intersect($images, ['image/jpeg', 'image/avif']) !== [] && $settings->vipsEnabled(),
                'geotagging' => $settings->locationsCatalogReady(),
                'exif' => $images !== [],
            ],
            'instanceUploadLimits' => [
                'maxAttachmentsPerPost' => $count,
                'maxAttachmentBytes' => $attachmentBytes,
                'maxVideoAttachmentBytes' => $videoBytes,
                // The whole multipart body includes JSON and boundaries, not just file bytes.
                'maxRequestBytes' => $this->positiveBytes('post_max_size'),
                'maxVideoDurationSeconds' => $videos !== [] ? $video['max_duration_seconds'] : null,
                'acceptedImageMimeTypes' => $images,
                'acceptedAudioMimeTypes' => $audio,
                'acceptedVideoMimeTypes' => $videos,
            ],
        ];
    }

    private function positiveBytes(string $setting): ?int
    {
        $bytes = ini_parse_quantity($this->phpSetting($setting));

        return $bytes > 0 ? $bytes : null;
    }

    protected function phpSetting(string $name): string
    {
        return (string) ini_get($name);
    }
}
