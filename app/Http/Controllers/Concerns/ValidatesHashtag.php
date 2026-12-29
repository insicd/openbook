<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Posts\Hashtag;
use Closure;

trait ValidatesHashtag
{
    private function hashtagCursorRules(): array
    {
        return ['bail', 'sometimes', 'required', 'string', 'lowercase', static function (string $attribute, string $value, Closure $fail): void {
            if (! Hashtag::isValidName($value)) {
                $fail('Use the canonical hashtag name.');
            }
        }];
    }

    private function hashtagName(string $tag): string
    {
        $name = Hashtag::normalize($tag);
        abort_unless(Hashtag::isValidName($name), 404);

        return $name;
    }
}
