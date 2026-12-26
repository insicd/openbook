<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Services\ActorBlocks;
use App\Application\Services\ReportManager;
use App\Domain\Comments\Comment;
use App\Http\Controllers\Concerns\ResolvesRestPostContent;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Moderation\StoreReportRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ReportController extends Controller
{
    use ResolvesRestPostContent;
    use ValidatesRestInput;

    public function __invoke(Request $request, ReportManager $reports, string $postId, ?string $commentId = null): Response
    {
        $post = $this->visiblePost($request, $postId);
        $target = $commentId === null ? $post : $this->comment($request, $post, $commentId);
        abort_if($target instanceof Comment && ActorBlocks::between($request->user()->actor, $target->actor), 404);
        Gate::authorize('report', $target);
        $data = $this->validatedJson($request, StoreReportRequest::reportRules());

        if ($target instanceof Comment) {
            $reports->reportComment($request->user(), $target, $data);
        } else {
            $reports->reportPost($request->user(), $target, $data);
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
