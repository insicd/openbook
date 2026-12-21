<?php

namespace App\Federation\Support;

/** FEP-e232: a qualified reference, independent of the message audience. */
final readonly class ObjectLink
{
    private const MEDIA_TYPE = 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    public function __construct(public string $uri, public string $label) {}

    /** @return array<string, string> */
    public function tag(): array
    {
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
     * A conversation message can display only one share. Never guess between distinct targets.
     *
     * @param  array<string, mixed>  $note
     */
    public static function fromNote(array $note): ?self
    {
        $tags = $note['tag'] ?? [];
        if (! is_array($tags)) {
            return null;
        }

        $link = null;
        foreach (array_is_list($tags) ? $tags : [$tags] as $tag) {
            if (! is_array($tag) || ! in_array('Link', (array) ($tag['type'] ?? null), true)
                || ! is_string($tag['mediaType'] ?? null) || ! is_string($tag['href'] ?? null)) {
                continue;
            }

            $media = trim($tag['mediaType']);
            if (strcasecmp($media, 'application/activity+json') !== 0
                && ! preg_match('~^application/ld\+json\s*;\s*profile\s*=\s*"https://www\.w3\.org/ns/activitystreams"$~iD', $media)) {
                continue;
            }

            $uri = $tag['href'];
            if (filter_var($uri, FILTER_VALIDATE_URL) === false
                || ! in_array(parse_url($uri, PHP_URL_SCHEME), ['http', 'https'], true)
                || parse_url($uri, PHP_URL_USER) !== null || ($link !== null && $link->uri !== $uri)) {
                return null;
            }

            $label = $tag['name'] ?? null;
            $link = new self($uri, is_string($label) && filter_var($label, FILTER_VALIDATE_URL) ? $label : $uri);
        }

        return $link;
    }
}
