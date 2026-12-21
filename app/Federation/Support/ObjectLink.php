<?php

namespace App\Federation\Support;

use App\Domain\Posts\Hashtag;

/** A qualified reference, independent of the message audience. */
final readonly class ObjectLink
{
    private const MEDIA_TYPE = 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    public function __construct(public string $uri, public string $label, public ?string $hashtag = null) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        if ($this->hashtag !== null) {
            return ['type' => 'Hashtag', 'href' => $this->uri, 'name' => '#'.$this->hashtag];
        }

        return ['type' => 'Link', 'mediaType' => self::MEDIA_TYPE, 'href' => $this->uri, 'name' => $this->label];
    }

    /** Remove only a standalone trailing URL. An inline reference is part of the author's text. */
    public function withoutFallback(string $body): string
    {
        $lastLine = strrchr($body, "\n");
        $url = trim($lastLine === false ? $body : $lastLine);
        if ($url !== $this->uri && $url !== $this->label) {
            return $body;
        }

        return $lastLine === false ? '' : rtrim(substr($body, 0, -strlen($lastLine)));
    }

    /**
     * Stop at the first conflict. Only an empty list allows the legacy quote pipeline.
     *
     * @param  array<string, mixed>  $note
     * @return list<self>
     */
    public static function messageReferences(array $note): array
    {
        $first = null;
        foreach (['attachment', 'tag'] as $field) {
            $items = $note[$field] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach (array_is_list($items) ? $items : [$items] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $link = self::parse($item, $field === 'attachment');
                if ($link === null) {
                    continue;
                }
                if ($first !== null && ($first->uri !== $link->uri || $first->hashtag !== $link->hashtag)) {
                    return [$first, $link];
                }

                // A duplicate may also supply the web URL used in the text.
                if ($first === null || $first->label === $first->uri) {
                    $first = $link;
                }
            }
        }

        return $first === null ? [] : [$first];
    }

    /** @param array<string, mixed> $item */
    private static function parse(array $item, bool $attachment): ?self
    {
        $types = (array) ($item['type'] ?? []);
        $uri = $item['href'] ?? null;
        if (! is_string($uri) || ! filter_var($uri, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($uri, PHP_URL_SCHEME), ['http', 'https'], true)
            || parse_url($uri, PHP_URL_USER) !== null) {
            return null;
        }

        $name = $item['name'] ?? null;
        if (in_array('Hashtag', $types, true)) {
            if (! $attachment || ! is_string($name)) {
                return null;
            }
            $tag = Hashtag::normalize($name);

            return Hashtag::isValidName($tag) ? new self($uri, $uri, $tag) : null;
        }

        if (! in_array('Link', $types, true) || ! is_string($item['mediaType'] ?? null)) {
            return null;
        }
        $media = trim($item['mediaType']);
        if (strcasecmp($media, 'application/activity+json') !== 0
            && ! preg_match('~^application/ld\+json\s*;\s*profile\s*=\s*"https://www\.w3\.org/ns/activitystreams"$~iD', $media)) {
            return null;
        }

        return new self($uri, is_string($name) && filter_var($name, FILTER_VALIDATE_URL) ? $name : $uri);
    }
}
