<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Posts\Hashtag;

trait ValidatesHashtag
{
    private function hashtagName(string $tag): string
    {
        $name = Hashtag::normalize($tag);
        abort_unless(Hashtag::isValidName($name), 404);

        return $name;
    }
}
