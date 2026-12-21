<?php

namespace App\Application\Services;

use App\Domain\Posts\Hashtag;
use App\Federation\Actors\Actor;
use Illuminate\Validation\ValidationException;

final class MessageShareResolver
{
    public function __construct(
        private readonly QuotedPostResolver $posts,
        private readonly QuotedActorResolver $people,
        private readonly QuotedEventResolver $events,
    ) {}

    /**
     * @param  array<string, string|null>  $ids
     * @return array<string, string> Solo il riferimento verificato, se presente.
     */
    public function resolve(Actor $sender, Actor $recipient, array $ids): array
    {
        $ids = array_filter($ids, fn ($id) => $id !== null);
        if ($ids === []) {
            return [];
        }

        $field = array_key_first($ids);
        if (count($ids) !== 1) {
            throw ValidationException::withMessages([$field => __('openbook.messages.errors.multiple_shares')]);
        }

        $id = $ids[$field];
        [$share, $error] = match ($field) {
            'quoted_post_id' => [$this->posts->resolveForShare($sender, $id), 'openbook.composer.quote_unavailable'],
            'quoted_actor_id' => [$this->people->resolveForShare($sender, $id), 'openbook.messages.errors.profile_unavailable'],
            'quoted_event_id' => [$this->events->resolveForShare($sender, $id, $recipient), 'openbook.messages.errors.event_unavailable'],
            'hashtag_name', 'quoted_hashtag_id' => [
                Hashtag::query()->where($field === 'hashtag_name' ? 'name' : 'id', $id)->first(),
                'openbook.messages.errors.hashtag_unavailable',
            ],
            default => throw new \InvalidArgumentException('Unknown message share field.'),
        };

        // An accent-insensitive database collation can match a different tag.
        if ($share === null || ($field === 'hashtag_name' && $share->name !== $id)) {
            throw ValidationException::withMessages([$field => __($error)]);
        }

        $column = $share instanceof Hashtag ? 'quoted_hashtag_id' : $field;

        return [$column => $share->id];
    }
}
