<?php

namespace App\Application\Services;

use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Serialization\ActivitySerializer;
use App\Federation\Support\ActivityPubUri;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ActorBlockManager
{
    public function __construct(
        private ActorBlocks $blocks,
        private FollowManager $follows,
        private ActivityDelivery $delivery,
    ) {}

    public function set(Actor $source, Actor $target, bool $enabled, ?string $remoteUri = null): void
    {
        abort_if($source->is($target) || ! $source->supportsPersonalBlocks() || ! $target->supportsPersonalBlocks(), 422);
        abort_unless($source->isLocal() ? $remoteUri === null : ($target->isLocal() && $remoteUri !== null), 403);

        DB::transaction(function () use ($source, $target, $enabled, $remoteUri) {
            $pair = ['blocker_id' => $source->id, 'blocked_id' => $target->id];
            $available = ActorBlocks::lockPair($source, $target);
            abort_if($enabled && ! $available, 404);

            $query = DB::table('actor_blocks')->where($pair);
            $previous = $query->lockForUpdate()->value('activity_uri');
            if ($enabled) {
                if ($previous !== null) {
                    if ($remoteUri !== null && $remoteUri !== $previous) {
                        $query->update(['activity_uri' => $remoteUri, 'updated_at' => now()]);
                    }

                    return;
                }
                $uri = $remoteUri ?? url('/activities/blocks/'.Str::uuid());
                $query->insert($pair + ['activity_uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                if ($previous === null || ($remoteUri !== null && $remoteUri !== $previous)) {
                    return;
                }
                $uri = $previous;
                $query->delete();
            }
            $this->blocks->forget($source->id, $target->id);
            if ($enabled) {
                $this->follows->unfollow($source, $target);
                $this->follows->unfollow($target, $source);
            }
            foreach ([$source, $target] as $actor) {
                if ($actor->isLocal()) {
                    $actor->user?->bumpNotificationsRevision();
                }
            }
            if ($available && $source->isLocal() && ! $target->isLocal() && filled($target->endpoints?->inbox)) {
                $this->delivery->deliverToInbox($source, $target->endpoints->inbox,
                    ActivitySerializer::block($source, $target, $uri, $enabled));
            }
        }, 3);
    }

    public function receive(array $activity, Actor $source, ?Actor $inbox): bool
    {
        if (! in_array($activity['type'] ?? null, ['Block', 'Undo'], true)) {
            return false;
        }
        $enabled = $activity['type'] === 'Block';
        $object = $enabled ? $activity : ($activity['object'] ?? null);
        $uri = ActivityPubUri::id($object);
        if (! $source->supportsPersonalBlocks() || $source->isLocal() || ! $uri || ! ActivityPubUri::sameOrigin($source->uri, $uri)
            || ActivityPubUri::id($activity['actor'] ?? null) !== $source->uri) {
            return false;
        }
        if (is_array($object)) {
            if (($object['type'] ?? null) !== 'Block' || ActivityPubUri::id($object['actor'] ?? null) !== $source->uri) {
                return false;
            }
            $targetUri = ActivityPubUri::id($object['object'] ?? null);
            if (! $targetUri) {
                return false;
            }
            $target = Actor::where('uri', $targetUri)->first();
        } else {
            $id = DB::table('actor_blocks')->where('blocker_id', $source->id)->where('activity_uri', $uri)->value('blocked_id');
            $target = $id ? Actor::find($id) : null;
        }
        if (! $target?->isLocal() || ! $target->supportsPersonalBlocks() || $target->isDeleted() || ($inbox && ! $inbox->isApplication() && ! $inbox->is($target))) {
            return false;
        }
        $this->set($source, $target, $enabled, $uri);

        return true;
    }
}
