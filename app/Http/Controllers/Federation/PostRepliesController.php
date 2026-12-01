<?php

namespace App\Http\Controllers\Federation;

use App\Domain\Posts\Post;
use App\Federation\Replies\PostRepliesCollection;
use App\Http\Controllers\Controller;
use App\Http\Support\ActivityPubNegotiation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PostRepliesController extends Controller
{
    public function __invoke(Request $request, string $post): JsonResponse
    {
        $post = Post::query()->whereNull('uri')->availableTo(null)->findOrFail($post);

        $page = $request->query('page');
        if ($page === null) {
            return ActivityPubNegotiation::response(PostRepliesCollection::summary($post));
        }

        $page = filter_var($page, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => 1,
            'max_range' => intdiv(PHP_INT_MAX, PostRepliesCollection::PAGE_SIZE),
        ]]);
        abort_if($page === false, 404);

        return ActivityPubNegotiation::response(PostRepliesCollection::page($post, $page));
    }
}
