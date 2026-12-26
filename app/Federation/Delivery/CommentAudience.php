<?php

namespace App\Federation\Delivery;

use App\Application\Services\ActorBlocks;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Actors\LocalActorUrls;
use App\Federation\Serialization\NoteSerializer;
use Illuminate\Support\Collection;

/** The same audience drives the ActivityPub representation and its delivery. */
final readonly class CommentAudience
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  Collection<int, Actor>  $directActors
     */
    private function __construct(
        public array $to,
        public array $cc,
        public Collection $directActors,
        public ?Actor $followersOf,
        public ?Actor $replyTarget,
    ) {}

    /** @param iterable<Actor> $previousRecipients */
    public static function forComment(Comment $comment, iterable $previousRecipients = []): self
    {
        $comment->loadMissing('actor.endpoints', 'post.actor', 'post.community.actor', 'parent.actor', 'mentions.actor');
        $author = $comment->actor;
        $post = $comment->post;
        $replyTarget = $comment->parent?->actor ?? $post->actor;
        $replyTarget = $replyTarget->id === $author->id ? null : $replyTarget;
        $mentioned = $comment->mentions->pluck('actor')->filter();
        $privateCommunity = $post->isInPrivateCommunity();
        $direct = collect([$replyTarget]);
        if (! $privateCommunity) {
            $direct = $direct->push($post->actor)->concat($mentioned)->concat($previousRecipients);
        }
        $direct = $direct->filter(fn (?Actor $actor): bool => $actor !== null && $actor->id !== $author->id && ! ActorBlocks::between($author, $actor))
            ->unique('id')->values();
        $directUris = $direct->map(fn (Actor $actor): string => $actor->activityPubId())->filter()->values()->all();
        $followersOf = $privateCommunity ? $post->community->actor : $author;
        $followers = $followersOf->isLocal()
            ? LocalActorUrls::forUsername($followersOf->preferred_username, $followersOf->isGroup())['followers']
            : $followersOf->endpoints?->followers;
        $followersUris = array_values(array_filter([$followers]));

        if ($privateCommunity) {
            $to = array_merge([$followersOf->activityPubId()], $followersUris, $directUris);
            $cc = [];
        } else {
            [$to, $cc] = match ($post->visibility) {
                Post::VISIBILITY_PUBLIC => [[NoteSerializer::PUBLIC_STREAM], array_merge($followersUris, $directUris)],
                Post::VISIBILITY_UNLISTED => [$followersUris, array_merge([NoteSerializer::PUBLIC_STREAM], $directUris)],
                Post::VISIBILITY_FOLLOWERS => [array_merge($followersUris, $directUris), []],
                Post::VISIBILITY_DIRECT => [$directUris, []],
            };
        }

        return new self(array_values(array_unique($to)), array_values(array_unique($cc)), $direct,
            $post->visibility === Post::VISIBILITY_DIRECT && ! $privateCommunity ? null : $followersOf, $replyTarget);
    }

    /** @return Collection<int, Actor> */
    public static function suggestedMentions(Comment $parent, Actor $author): Collection
    {
        $parent->loadMissing('actor', 'mentions.actor');

        return collect([$parent->actor])->concat($parent->mentions->pluck('actor'))
            ->filter(fn (?Actor $target): bool => $target !== null && $target->id !== $author->id && ! ActorBlocks::between($author, $target))
            ->unique('id')->values();
    }
}
