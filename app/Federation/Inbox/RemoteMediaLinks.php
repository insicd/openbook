<?php

namespace App\Federation\Inbox;

use App\Infrastructure\Media\AttachmentImageFormats;

final class RemoteMediaLinks
{
    /** @var array<string, true> URLs already represented by another encoding in this document. */
    private array $alternatives = [];

    public function isAlternative(string $url): bool
    {
        return isset($this->alternatives[$url]);
    }

    /** FEP-1311: select one representation without fetching the linked files. */
    public function select(array $object): array
    {
        $urls = $object['url'] ?? null;
        if (! is_array($urls) || ! array_is_list($urls)) {
            return $object;
        }

        $family = self::family($object);
        $best = null;
        $rank = null;
        foreach ($urls as $index => $link) {
            if (! is_array($link) || ! RemotePostObject::hasType($link['type'] ?? null, 'Link')) {
                continue;
            }

            // Keep untyped links for the legacy parser, but never retry rejected typed links.
            if (! isset($link['mediaType'])) {
                continue;
            }

            unset($object['url'][$index]);
            $mime = self::mime($link['mediaType']);
            if ($mime === null) {
                continue;
            }

            $kind = explode('/', $mime, 2)[0];
            if (! in_array($kind, ['image', 'video', 'audio'], true)
                || ($kind === 'image' && ! isset(AttachmentImageFormats::EXTENSIONS[$mime]))) {
                continue;
            }

            $url = self::https($link['href'] ?? null);
            if ($url === null) {
                continue;
            }

            $family ??= $kind;
            if ($family !== $kind) {
                continue;
            }

            $this->alternatives[$url] = true;
            $score = [self::area($link), $mime === 'image/avif'];
            if ($rank === null || $score > $rank) {
                $rank = $score;
                $best = ['url' => $url, 'mediaType' => $mime];
            }
        }

        if ($best === null) {
            return $object;
        }

        unset($this->alternatives[$best['url']]);

        return $best + $object;
    }

    public function avifEncoding(array $object, string $primary): ?string
    {
        $value = $object['schema:encoding'] ?? null;
        if (! is_array($value)) {
            return null;
        }

        foreach (array_is_list($value) ? $value : [$value] as $encoding) {
            if (! is_array($encoding) || self::mime($encoding['schema:encodingFormat'] ?? null) !== 'image/avif') {
                continue;
            }
            if (isset($encoding['type']) && ! in_array($encoding['type'], ['schema:ImageObject', 'schema:MediaObject'], true)) {
                continue;
            }

            $url = self::https($encoding['schema:contentUrl'] ?? null);
            if ($url !== null && $url !== $primary) {
                $this->alternatives[$primary] = true;

                return $url;
            }
        }

        return null;
    }

    private static function family(array $object): ?string
    {
        foreach (['Image', 'Video', 'Audio'] as $type) {
            if (RemotePostObject::hasType($object['type'] ?? null, $type)) {
                return strtolower($type);
            }
        }

        $mime = self::mime($object['mediaType'] ?? null);

        return $mime === null ? null : explode('/', $mime, 2)[0];
    }

    private static function mime(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 100 || ! preg_match('~^[\w.+-]+/[\w.+-]+$~D', $value)) {
            return null;
        }

        return strtolower($value);
    }

    private static function area(array $link): int
    {
        $width = $link['width'] ?? null;
        $height = $link['height'] ?? null;

        return is_int($width) && is_int($height) && $width > 0 && $height > 0 && $width <= 100000 && $height <= 100000
            ? $width * $height : 0;
    }

    private static function https(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return strtolower(parse_url($url, PHP_URL_SCHEME)) === 'https' && parse_url($url, PHP_URL_USER) === null ? $url : null;
    }
}
