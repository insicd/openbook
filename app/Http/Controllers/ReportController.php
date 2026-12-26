<?php

namespace App\Http\Controllers;

use App\Application\Services\ActorBlocks;
use App\Application\Services\ReportManager;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Http\Requests\Moderation\StoreReportRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportManager $reportManager,
    ) {}

    public function create(Post $post): View
    {
        $this->authorizePostReport($post);

        $post->loadMissing('actor.user.profile');

        return view('reports.create', [
            'post' => $post,
            'comment' => null,
        ]);
    }

    public function store(StoreReportRequest $request, Post $post): RedirectResponse
    {
        $this->authorizePostReport($post);

        $this->reportManager->reportPost($request->user(), $post, $request->validated());

        return redirect()
            ->route('posts.show', $post)
            ->with('status', __('openbook.reports.submitted'));
    }

    public function createForComment(Comment $comment): View
    {
        $this->authorizeCommentReport($comment);
        $comment->loadMissing('actor.user.profile');

        return view('reports.create', [
            'post' => null,
            'comment' => $comment,
        ]);
    }

    public function storeForComment(StoreReportRequest $request, Comment $comment): RedirectResponse
    {
        $this->authorizeCommentReport($comment);

        $this->reportManager->reportComment($request->user(), $comment, $request->validated());

        return redirect()
            ->route('posts.show', $comment->post)
            ->with('status', __('openbook.reports.submitted'));
    }

    private function authorizePostReport(Post $post): void
    {
        Gate::authorize('report', $post);
        abort_unless(Post::query()->whereKey($post->id)->availableTo(auth()->user()->actor)->exists(), 404);
    }

    private function authorizeCommentReport(Comment $comment): void
    {
        $comment->load(['post' => fn ($query) => $query->availableTo(auth()->user()->actor)]);
        abort_if($comment->post === null || ActorBlocks::between(auth()->user()->actor, $comment->actor), 404);
        Gate::authorize('report', $comment);
    }
}
