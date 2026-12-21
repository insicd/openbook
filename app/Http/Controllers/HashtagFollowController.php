<?php

namespace App\Http\Controllers;

use App\Application\Services\HashtagFollowService;
use App\Http\Controllers\Concerns\ValidatesHashtag;
use Illuminate\Http\RedirectResponse;

class HashtagFollowController extends Controller
{
    use ValidatesHashtag;

    public function store(string $name, HashtagFollowService $follows): RedirectResponse
    {
        $follows->follow(auth()->user()->actor, $this->hashtagName($name));

        return back();
    }

    public function destroy(string $name, HashtagFollowService $follows): RedirectResponse
    {
        $follows->unfollow(auth()->user()->actor, $this->hashtagName($name));

        return back();
    }
}
