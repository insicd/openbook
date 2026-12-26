<?php

namespace App\Jobs\Federation;

use App\Application\Services\DomainBlockManager;
use App\Domain\Federation\Relay;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Delivery\ActorDeletionDelivery;
use App\Federation\Polls\PollResultsDeliveryGuard;
use App\Federation\Polls\PollVoteDeliveryGuard;
use App\Federation\Quotes\QuoteAuthorization;
use App\Federation\Serialization\CollectionFeatureSerializer;
use App\Federation\Serialization\QuoteSerializer;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use App\Infrastructure\Security\HttpSignatureSigner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Consegna una singola attivita' ActivityStreams a una singola inbox remota,
 * firmata con la chiave dell'Actor locale che l'ha originata. Un job per
 * ogni inbox di destinazione: {@see ActivityDelivery}
 * si occupa gia' di calcolare l'insieme di inbox uniche (deduplicate sulla
 * "sharedInbox" quando piu' follower vivono sullo stesso server remoto).
 *
 * Il numero di tentativi e gli intervalli di backoff vengono letti da
 * "config('openbook.delivery')" cosi' da restare configurabili senza
 * toccare il codice. Un fallimento definitivo (tutti i tentativi esauriti)
 * finisce nella tabella "failed_jobs" standard di Laravel: non blocca ne'
 * rallenta il resto della coda.
 */
final class DeliverActivityJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var list<int>
     */
    public array $backoff;

    public int $tries;

    public readonly ?string $localPollPostId;

    public readonly bool $pollResultsDelivery;

    /**
     * @param  array<string, mixed>  $activity
     */
    public function __construct(
        public readonly string $inboxUrl,
        public readonly array $activity,
        public readonly string $signingActorId,
        public readonly ?string $relayId = null,
        public readonly ?string $pollVoteChoiceId = null,
        public readonly ?string $pollRecipientActorId = null,
        ?string $pollPostId = null,
    ) {
        $this->onQueue('delivery');

        $object = $activity['object'] ?? null;
        $postPrefix = rtrim(url('/posts'), '/').'/';
        $this->pollResultsDelivery = $pollPostId !== null;
        $this->localPollPostId = $pollPostId ?? (in_array($activity['type'] ?? null, ['Create', 'Update'], true)
            && is_array($object) && ($object['type'] ?? null) === 'Question'
            && is_string($object['id'] ?? null) && str_starts_with($object['id'], $postPrefix)
                ? substr($object['id'], strlen($postPrefix)) : null);

        $this->tries = max(1, (int) config('openbook.delivery.max_attempts', 10));

        $this->backoff = array_map(
            static fn (int $minutes): int => $minutes * 60,
            config('openbook.delivery.retry_intervals_minutes', [1, 5, 15, 60, 360, 1440])
        );
    }

    public function handle(SafeHttpClient $client, DomainBlockManager $domainBlocks): void
    {
        // Keep the queued identity even if APP_URL changes before delivery.
        if (($this->localPollPostId ?? null) !== null) {
            if (! Post::query()->whereKey($this->localPollPostId)
                ->where('status', Post::STATUS_PUBLISHED)->whereHas('poll')
                ->when(! ($this->pollResultsDelivery ?? false), fn (Builder $query): Builder => $query->where('actor_id', $this->signingActorId))->exists()) {
                return;
            }
        }
        if ($this->shouldSkipRelayDelivery($domainBlocks)) {
            return;
        }

        $actor = Actor::query()->with('key')->find($this->signingActorId);

        $deletingActorUri = null;
        if ($actor?->status === Actor::STATUS_PENDING_DELETE) {
            if (! $this->isActorDelete() || ActorDeletionDelivery::expired($actor)
                || ! ActorDeletionDelivery::pending($actor->id, $this->inboxUrl, $this->activity)->exists()) {
                return;
            }
            if ($domainBlocks->isBlockedUrl($this->inboxUrl)) {
                $this->finishActorDelete();

                return;
            }
            $deletingActorUri = $this->activity['actor'];
        } elseif ($actor?->isDeleted() || $this->isActorDelete()) {
            return;
        }

        if (($this->localPollPostId ?? null) !== null
            && ($actor === null || ! $actor->isActive() || ($actor->isPerson() && ! $actor->user?->isActive()))) {
            return;
        }

        if ($actor === null || $actor->key === null || ! $actor->key->hasPrivateKey()) {
            // Non e' un errore transitorio (nessun retry ha senso: la chiave
            // non comparira' magicamente al prossimo tentativo).
            $this->fail(new RuntimeException(
                "Impossibile firmare la consegna: chiave privata assente per l'Actor {$this->signingActorId}."
            ));

            return;
        }

        $activity = $this->activity;
        $activityType = $activity['type'] ?? null;
        if ($activityType === 'Accept' && str_contains($activity['id'] ?? '', QuoteSerializer::RESPONSE_PATH)) {
            $grant = QuoteAuthorization::query()->find(basename($activity['result']));
            if (! $grant?->isValid() || $grant->post->actor_id !== $actor->id
                || $grant->uri() !== $activity['result'] || $grant->request_uri !== $activity['object']) {
                return;
            }
        }

        if (($activityType === 'FeatureRequest' || (in_array($activityType, ['Add', 'Remove', 'Update'], true)
            && str_contains($activity['id'] ?? '', CollectionFeatureSerializer::CHANGE_PATH)))) {
            $activity = app(CollectionFeatureFederation::class)->prepareDelivery($activity, $actor);
            if ($activity === null) {
                return;
            }
            if ($activity !== $this->activity) {
                $activity = app(ActivityDelivery::class)->signedActivity($actor, $activity);
            }
        }

        // Older queued jobs predate this optional property.
        if (($this->pollVoteChoiceId ?? null) !== null
            && ! app(PollVoteDeliveryGuard::class)->allows($this->pollVoteChoiceId, $actor, $this->inboxUrl)) {
            $this->fail(new RuntimeException('Poll vote delivery stopped by current access or moderation rules.'));

            return;
        }

        $inboxUrl = $this->inboxUrl;
        if (($this->pollRecipientActorId ?? null) !== null) {
            $recipient = Actor::query()->find($this->pollRecipientActorId);
            if ($recipient === null || ! $recipient->isActive() || $recipient->isRemotelySuspended()
                || $domainBlocks->isBlockedUrl($recipient->uri)) {
                return;
            }
            $inboxUrl = app(ActivityDelivery::class)->remoteActorInbox($recipient);
            if (blank($inboxUrl)) {
                throw new RuntimeException('Poll recipient inbox is awaiting resolution.');
            }
        }
        if (($this->pollResultsDelivery ?? false)
            && ! app(PollResultsDeliveryGuard::class)->allows($this->localPollPostId, $inboxUrl, $this->signingActorId, $this->activity)) {
            return;
        }

        if ($this->pollResultsDelivery ?? false) {
            $activity = app(ActivityDelivery::class)->signedActivity($actor, $activity);
        }
        $body = json_encode($activity, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = (new HttpSignatureSigner)->authorizationHeaders(
            'POST',
            $inboxUrl,
            $actor,
            $body,
            deletingActorUri: $deletingActorUri,
        );

        try {
            $response = $client->post($inboxUrl, $body, $headers);
        } catch (SsrfViolationException $exception) {
            // Un'inbox che non risolve piu' a un indirizzo pubblico non e'
            // un problema temporaneo di rete: non ha senso ritentare.
            $this->fail($exception);

            return;
        }

        if (! $response->successful()) {
            Log::channel('single')->info('federation.delivery_rejected', [
                'inbox' => $inboxUrl,
                'activity_type' => $this->activity['type'] ?? null,
                'activity_id' => $this->activity['id'] ?? null,
                'http_status' => $response->status,
                'body' => mb_substr($response->body, 0, 500),
            ]);

            throw new RuntimeException(
                "Consegna a {$inboxUrl} fallita con HTTP {$response->status}."
            );
        }

        Log::channel('single')->info('federation.delivery_ok', [
            'inbox' => $inboxUrl,
            'activity_type' => $this->activity['type'] ?? null,
            'activity_id' => $this->activity['id'] ?? null,
            'http_status' => $response->status,
        ]);

        $this->finishActorDelete();
        $this->markRelayDeliverySucceeded();

        $this->scheduleOutgoingFollowConfirmation();
    }

    /**
     * tags.pub e altri bot possono accettare il Follow senza consegnare
     * l'Accept: dopo un 2xx si verifica la collection followers.
     */
    private function scheduleOutgoingFollowConfirmation(): void
    {
        if (($this->activity['type'] ?? null) !== 'Follow') {
            return;
        }

        $activityId = $this->activity['id'] ?? null;

        if (! is_string($activityId) || $activityId === '') {
            return;
        }

        // id = …/activities/follows/{uuid}
        if (preg_match('#/activities/follows/([0-9a-fA-F-]{36})\s*$#', $activityId, $matches) !== 1) {
            return;
        }

        ConfirmOutgoingFollowJob::dispatch($matches[1])
            ->delay(now()->addSeconds(15));
    }

    public function failed(?Throwable $exception): void
    {
        $this->finishActorDelete();
        Log::channel('single')->warning('federation.delivery_failed', [
            'inbox' => $this->inboxUrl,
            'activity_type' => $this->activity['type'] ?? null,
            'activity_id' => $this->activity['id'] ?? null,
            'error' => $exception?->getMessage(),
        ]);

        if ($this->relayId !== null) {
            $relay = Relay::query()->find($this->relayId);

            if ($relay !== null) {
                $updates = [
                    'last_failure_at' => now(),
                    'last_error' => mb_substr($exception?->getMessage() ?? 'Consegna fallita.', 0, 1000),
                ];

                if (($this->activity['type'] ?? null) === 'Follow' && $relay->state === Relay::STATE_PENDING) {
                    $updates['state'] = Relay::STATE_FAILED;
                }

                $relay->forceFill($updates)->save();
            }
        }
    }

    private function markRelayDeliverySucceeded(): void
    {
        if ($this->relayId === null) {
            return;
        }

        Relay::query()->whereKey($this->relayId)->update([
            'last_success_at' => now(),
            'last_failure_at' => null,
            'last_error' => null,
        ]);
    }

    private function isActorDelete(): bool
    {
        return ($this->activity['type'] ?? null) === 'Delete'
            && is_string($this->activity['actor'] ?? null)
            && $this->activity['actor'] === ($this->activity['object'] ?? null);
    }

    private function finishActorDelete(): void
    {
        if ($this->isActorDelete()) {
            ActorDeletionDelivery::pending($this->signingActorId, $this->inboxUrl, $this->activity)->delete();
        }
    }

    private function shouldSkipRelayDelivery(DomainBlockManager $domainBlocks): bool
    {
        if ($this->relayId === null) {
            return false;
        }

        $reason = null;

        if ($domainBlocks->isBlockedUrl($this->inboxUrl)) {
            $reason = 'domain_blocked';
        } elseif (in_array($this->activity['type'] ?? null, ['Create', 'Update', 'Delete', 'Announce'], true)) {
            $relay = Relay::query()->find($this->relayId);

            if ($relay === null) {
                $reason = 'relay_removed';
            } elseif (! $relay->publishesOutgoingActivities()) {
                $reason = $relay->state === Relay::STATE_ACCEPTED
                    ? 'relay_publish_disabled'
                    : 'relay_inactive';
            }
        }

        if ($reason === null) {
            return false;
        }

        Log::channel('single')->info('federation.delivery_skipped', [
            'reason' => $reason,
            'relay_id' => $this->relayId,
            'inbox' => $this->inboxUrl,
            'activity_type' => $this->activity['type'] ?? null,
            'activity_id' => $this->activity['id'] ?? null,
        ]);

        return true;
    }
}
