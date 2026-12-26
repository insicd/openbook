<?php

namespace App\Federation\Delivery;

use App\Application\Services\DomainBlockManager;
use App\Federation\Actors\Actor;
use App\Federation\Serialization\ActivitySerializer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ActorDeletionDelivery
{
    private const MAX_DAYS = 7;

    public function __construct(private ActivityDelivery $delivery, private DomainBlockManager $blocks) {}

    /** Snapshot cached destinations before the social graph is erased. */
    public function enqueue(Actor $actor): bool
    {
        $contacts = DB::table('follows')->select('follower_id as contact_id')->where('following_id', $actor->id)
            ->unionAll(DB::table('follows')->select('following_id')->where('follower_id', $actor->id))
            ->unionAll(DB::table('conversations')->select('participant_low_id')->where('participant_high_id', $actor->id))
            ->unionAll(DB::table('conversations')->select('participant_high_id')->where('participant_low_id', $actor->id));

        $targets = Actor::joinSub($contacts, 'contacts', 'contacts.contact_id', '=', 'actors.id')
            ->select('actors.id', 'actors.uri')->where('is_local', false)->where('status', Actor::STATUS_ACTIVE)
            ->where('remote_suspended', false)->with('endpoints:actor_id,inbox,shared_inbox')->lazyById(250, 'actors.id', 'id');
        $activity = null;
        $seen = [];
        foreach ($targets as $target) {
            $inbox = $target->deliveryInboxUrl();
            if (! $inbox || isset($seen[$inbox]) || $this->blocks->isBlockedUrl($target->uri) || $this->blocks->isBlockedUrl($inbox)) {
                continue;
            }

            $activity ??= $this->delivery->signedActivity($actor, ActivitySerializer::deleteActor($actor));
            DB::table('actor_deletion_deliveries')->insert([
                'actor_id' => $actor->id,
                'digest' => self::digest($inbox, $activity),
            ]);
            $this->delivery->enqueueDirectInTransaction($actor, $inbox, $activity);
            $seen[$inbox] = true;
        }

        return $seen !== [];
    }

    private static function digest(string $inbox, array $activity): string
    {
        return hash('sha256', json_encode([$inbox, $activity], JSON_THROW_ON_ERROR));
    }

    public static function pending(string $id, string $inbox, array $activity): Builder
    {
        return DB::table('actor_deletion_deliveries')->where('actor_id', $id)->where('digest', self::digest($inbox, $activity));
    }

    public static function expired(Actor $actor): bool
    {
        return $actor->deleted_at === null || $actor->deleted_at->lte(now()->subDays(self::MAX_DAYS));
    }

    public static function finalize(): void
    {
        Actor::where('status', Actor::STATUS_PENDING_DELETE)
            ->where(function ($query) {
                $query->whereNull('deleted_at')->orWhere('deleted_at', '<=', now()->subDays(self::MAX_DAYS))
                    ->orWhereNotExists(DB::table('actor_deletion_deliveries')->whereColumn('actor_id', 'actors.id'));
            })->select('id')->eachById(function (Actor $candidate) {
                DB::transaction(function () use ($candidate) {
                    $actor = Actor::whereKey($candidate->id)->where('status', Actor::STATUS_PENDING_DELETE)->lockForUpdate()->first();
                    if (! $actor) {
                        return;
                    }
                    $actor->key()->delete();
                    DB::table('actor_deletion_deliveries')->where('actor_id', $actor->id)->delete();
                    $actor->updateQuietly(['status' => Actor::STATUS_DELETED]);
                });
            });
    }
}
