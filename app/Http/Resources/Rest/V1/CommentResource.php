<?php

namespace App\Http\Resources\Rest\V1;

use App\Application\Services\ActorBlocks;
use App\Federation\Serialization\NoteSerializer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $comment = $this->resource;
        $data = [
            'commentId' => $comment->id,
            'commentPostId' => $comment->post_id,
            'commentParentId' => $comment->parent_comment_id,
            'commentPublishedAt' => $comment->created_at->toISOString(),
        ];
        if (ActorBlocks::between($request->user()->actor, $comment->actor)) {
            // A remote canonical URI can contain the author's handle.
            return $data + [
                'commentHidden' => true,
                'commentUri' => route('comments.show', $comment),
                'commentAuthor' => [
                    'personId' => '00000000-0000-0000-0000-000000000000',
                    'personUsername' => '',
                    'personDomain' => '',
                    'personName' => __('openbook.comments.hidden_author'),
                    'personStatus' => 'inactive',
                ],
                'commentContent' => __('openbook.comments.hidden'),
                'commentCounters' => ['commentLikesCount' => 0, 'commentRepliesCount' => 0],
                'commentMyInteractions' => ['commentLiked' => false],
            ];
        }

        $data += [
            'commentUri' => NoteSerializer::commentUri($comment),
            'commentAuthor' => (new PersonReferenceResource($comment->actor))->resolve($request),
            'commentContent' => $comment->body,
            'commentCounters' => [
                'commentLikesCount' => $comment->likes_count,
                'commentRepliesCount' => $comment->replies_count,
            ],
            'commentMyInteractions' => ['commentLiked' => (bool) $comment->liked_by_viewer],
        ];
        if ($comment->edited_at !== null) {
            $data['commentEditedAt'] = $comment->edited_at->toISOString();
        }
        if (filled($comment->language)) {
            $data['commentLanguage'] = $comment->language;
        }
        if (! empty($comment->custom_emojis)) {
            $data['commentCustomEmojis'] = (object) $comment->custom_emojis;
        }
        if ($comment->media->isNotEmpty()) {
            $data['commentAttachments'] = MediaResource::collection($comment->media)->resolve($request);
        }

        return $data;
    }
}
