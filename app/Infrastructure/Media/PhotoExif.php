<?php

namespace App\Infrastructure\Media;

/** Technical fields shared by uploads, REST and FEP-ee3a. */
final class PhotoExif
{
    public const TAGS = [
        'make' => 'Make',
        'model' => 'Model',
        'lensMake' => 'LensMake',
        'lensModel' => 'LensModel',
        'focalLength' => 'FocalLength',
        'focalLengthIn35mmFilm' => 'FocalLengthIn35mmFilm',
        'fNumber' => 'FNumber',
        'exposureTime' => 'ExposureTime',
        'iso' => 'PhotographicSensitivity',
        'exposureBiasValue' => 'ExposureBiasValue',
        'flash' => 'Flash',
    ];

    public const MAX_LENGTH = 128;

    public const UNSAFE_TEXT = '/[<>\p{Cc}\p{Cf}]/u';

    /** @return array<string, string> */
    public static function fromTags(array $tags): array
    {
        $tags['PhotographicSensitivity'] ??= $tags['ISOSpeedRatings'] ?? null;
        $result = [];
        foreach (self::TAGS as $field => $tag) {
            $value = $tags[$tag] ?? null;
            if (! is_string($value) && ! is_int($value) && ! (is_float($value) && is_finite($value))) {
                continue;
            }

            $text = trim((string) $value);
            if ($text !== '' && preg_match(self::UNSAFE_TEXT, $text) === 0 && mb_strlen($text) <= self::MAX_LENGTH) {
                $result[$field] = $text;
            }
        }

        return $result;
    }

    /** @return array<string, string> */
    public static function fromActivityPub(mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return [];
        }

        $tags = [];
        foreach (array_slice($items, 0, 64) as $item) {
            if (is_array($item) && ($item['@type'] ?? $item['type'] ?? null) === 'PropertyValue' && is_string($item['name'] ?? null)) {
                $tags[$item['name']] ??= $item['value'] ?? null;
            }
        }

        return self::fromTags($tags);
    }

    public static function toActivityPub(array $fields): array
    {
        $items = [];
        foreach (self::TAGS as $field => $tag) {
            if (isset($fields[$field])) {
                $items[] = ['@type' => 'PropertyValue', 'name' => $tag, 'value' => $fields[$field]];
            }
        }

        return $items;
    }
}
