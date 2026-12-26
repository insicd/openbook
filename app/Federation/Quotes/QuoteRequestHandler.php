<?php

namespace App\Federation\Quotes;

use App\Application\Services\ActorBlocks;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Inbox\RemotePostObject;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Serialization\NoteSerializer;
use App\Federation\Serialization\QuoteSerializer;
use App\Federation\Support\ActivityPubUri;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class QuoteRequestHandler
{
    public function __construct(
        private readonly ObjectResolver $objects,
        private readonly SafeHttpClient $http,
        private readonly ActivityDelivery $delivery,
    ) {}

    public function receive(array $activity, Actor $signer, ?Actor $target): bool
    {
        $request = $activity['id'] ?? null;
        $original = ActivityPubUri::id($activity['object'] ?? null);
        $instrument = $activity['instrument'] ?? null;
        $quote = ActivityPubUri::id($instrument);
        if (! $signer->isActive() || $signer->isRemotelySuspended()
            || ActivityPubUri::id($activity['actor'] ?? null) !== $signer->uri
            || ! $this->belongsToOrigin($request, $signer) || ! $this->belongsToOrigin($quote, $signer)
            || $original === null || ! str_starts_with($original, url('/posts').'/')) {
            return false;
        }

        $post = $this->objects->resolvePost($original);
        if ($post === null || $post->isRemote() || NoteSerializer::postUri($post) !== $original
            || ! $post->actor?->isLocal() || ! $post->actor->isActive()
            || ($target !== null && ! $target->isApplication() && $target->id !== $post->actor_id)) {
            return false;
        }

        if (ActorBlocks::between($signer, $post->actor) || ! QuoteAuthorization::allows($post)) {
            // A shared inbox must not disclose a private post's author through a signed rejection.
            if ($target?->id !== $post->actor_id && ($post->visibility !== Post::VISIBILITY_UNLISTED || $post->isInPrivateCommunity())) {
                return false;
            }

            $this->delivery->deliverTo($post->actor, $signer, QuoteSerializer::response($post->actor, $signer, $request, null));

            return true;
        }

        // Do not hold a database lock during a remote fetch or import the instrument as a post.
        $note = is_array($instrument) && isset($instrument['attributedTo'])
            ? $instrument : $this->fetch($quote, $post->actor);
        if ($note === null || ! RemotePostObject::isPostable($note['type'] ?? null)
            || ($note['id'] ?? null) !== $quote || ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $signer->uri)
            || RemotePostObject::quoteUri($note) !== $original) {
            return false;
        }

        return DB::transaction(function () use ($post, $signer, $request, $quote): bool {
            $locked = Post::query()->lockForUpdate()->find($post->id);
            if ($locked === null || $locked->actor_id !== $post->actor_id || ! QuoteAuthorization::allows($locked)) {
                return false;
            }

            $grant = QuoteAuthorization::query()->firstOrCreate(['request_hash' => hash('sha256', $request)], [
                'request_uri' => $request,
                'post_id' => $post->id,
                'requester_id' => $signer->id,
                'quote_uri' => $quote,
            ]);
            if ($grant->request_uri !== $request || $grant->requester_id !== $signer->id
                || $grant->post_id !== $post->id || $grant->quote_uri !== $quote || $grant->revoked_at !== null) {
                return false;
            }

            $this->delivery->deliverTo($locked->actor, $signer, QuoteSerializer::response($locked->actor, $signer, $request, $grant));

            return true;
        });
    }

    private function belongsToOrigin(mixed $uri, Actor $signer): bool
    {
        return is_string($uri) && strlen($uri) <= 2048 && filter_var($uri, FILTER_VALIDATE_URL)
            && parse_url($uri, PHP_URL_USER) === null && ActivityPubUri::sameOrigin($uri, $signer->uri);
    }

    private function fetch(string $uri, Actor $author): ?array
    {
        try {
            $response = $this->http->get($uri, ['Accept' => 'application/activity+json'], $author, followRedirects: false);
        } catch (SsrfViolationException) {
            return null;
        }

        if ($response->status === 429 || $response->status >= 500) {
            throw new RuntimeException('Quote instrument temporarily unavailable.');
        }

        return $response->successful() ? $response->json() : null;
    }

    public function revokeIfUnavailable(Post $post): void
    {
        if ($post->wasChanged('community_id')) {
            $post->unsetRelation('community');
        }
        if (QuoteAuthorization::allows($post)) {
            return;
        }

        QuoteAuthorization::query()->where('post_id', $post->id)->whereNull('revoked_at')
            ->with('requester')->chunkById(100, function ($grants) use ($post): void {
                foreach ($grants as $grant) {
                    $grant->setRelation('post', $post);
                    $grant->update(['revoked_at' => now()]);
                    $this->delivery->deliverTo($post->actor, $grant->requester, QuoteSerializer::revoke($grant));
                }
            });
    }
}
