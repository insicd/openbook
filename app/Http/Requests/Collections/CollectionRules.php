<?php

namespace App\Http\Requests\Collections;

use Illuminate\Validation\Rule;

final class CollectionRules
{
    public static function create(string $name = 'name', string $visibility = 'visibility'): array
    {
        return [
            $name => ['required', 'string', 'max:100'],
            $visibility => self::visibility(),
        ];
    }

    public static function update(string $description = 'description', string $visibility = 'visibility'): array
    {
        return [
            $visibility => ['sometimes', ...self::visibility()],
            $description => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    private static function visibility(): array
    {
        return ['required', Rule::in(['public', 'private'])];
    }
}
