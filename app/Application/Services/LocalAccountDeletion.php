<?php

namespace App\Application\Services;

use App\Domain\Accounts\User;
use App\Domain\Posts\PendingPostPublication;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\ActorErasure;
use App\Federation\Delivery\ActorDeletionDelivery;
use App\Infrastructure\Media\AssetStorage;
use App\Infrastructure\Media\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use Throwable;

final class LocalAccountDeletion
{
    public function __construct(
        private readonly ActorErasure $erasure,
        private readonly ActorDeletionDelivery $delivery,
        private readonly AssetStorage $assets,
        private readonly AuditLogger $audit,
    ) {}

    public function delete(User $operator, User $target): void
    {
        DB::transaction(function () use ($operator, $target): void {
            $users = User::whereKey([$operator->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $acting = $users->get($operator->id);
            $user = $users->get($target->id);
            abort_unless($acting?->isActive(), 403);
            abort_if(! $user, 404);
            // Do not honor a confirmation made before a concurrent credentials change.
            abort_if($acting->email !== $operator->email || $acting->getAuthPassword() !== $operator->getAuthPassword(), 403);
            abort_unless($acting->is($user) || ($acting->canAdminister() && ! $user->is_admin), 403);

            $actor = $user->actor()->lockForUpdate()->firstOrFail();
            abort_unless($actor->isLocal() && $actor->isPerson() && ! $actor->isDeleted(), 409);

            $this->transferCommunities($user);
            if (! $acting->is($user)) {
                $this->audit->log($acting, 'user.delete', $user);
            }

            $pendingDelete = $this->delivery->enqueue($actor);
            $this->removeFiles($user, $actor);
            $this->removeAccess($user);
            DB::table('notifications')->where('actor_id', $actor->id)->delete();
            DB::table('actor_blocks')->where('blocker_id', $actor->id)->orWhere('blocked_id', $actor->id)->delete();
            DB::table('hashtag_follows')->where('actor_id', $actor->id)->delete();
            DB::table('collection_actors')->where('actor_id', $actor->id)->delete();
            DB::table('collection_features')->where('target_id', $actor->id)->orWhere('curator_id', $actor->id)->delete();
            DB::table('event_recipients')->where('actor_id', $actor->id)->delete();
            DB::table('quote_authorizations')->where('requester_id', $actor->id)->delete();
            $this->erasure->erase($actor, $pendingDelete);
            // Cascades remove profile, preferences, push subscriptions and read positions.
            $user->delete();
        }, 3);
    }

    private function transferCommunities(User $user): void
    {
        $owned = DB::table('communities')->where('owner_user_id', $user->id);
        if (! $user->is_admin && ! $owned->exists()) {
            return;
        }

        // Lock only the chosen successor. A locking scan here can block every active user.
        $eligible = User::where('is_admin', true)->where('status', User::STATUS_ACTIVE)->whereKeyNot($user->id);
        $id = (clone $eligible)->oldest()->orderBy('id')->value('id');
        $successor = $id ? $eligible->lockForUpdate()->find($id) : null;
        if (! $successor?->actor?->isActive()) {
            throw ValidationException::withMessages(['account' => __('deletion.admin_required')]);
        }

        foreach ((clone $owned)->lockForUpdate()->get(['id', 'actor_id']) as $community) {
            $membership = Follow::firstOrNew(['follower_id' => $successor->actor->id, 'following_id' => $community->actor_id]);
            if ($membership->status !== Follow::STATUS_ACCEPTED) {
                $membership->fill(['status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()])->save();
                DB::table('communities')->where('id', $community->id)->increment('members_count');
            }
        }
        $owned->update(['owner_user_id' => $successor->id]);
    }

    private function removeAccess(User $user): void
    {
        $tokens = Passport::token()->newQuery()->where('user_id', $user->id);
        Passport::refreshToken()->newQuery()->whereIn('access_token_id', (clone $tokens)->select('id'))->delete();
        $tokens->delete();
        $connection = Passport::token()->getConnection();
        foreach (['oauth_auth_codes', 'oauth_device_codes'] as $table) {
            $connection->table($table)->where('user_id', $user->id)->delete();
        }
        DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
        DB::table(config('session.table'))->where('user_id', $user->id)->delete();
    }

    private function removeFiles(User $user, Actor $actor): void
    {
        $profile = $user->profile;
        foreach (['avatar', 'cover'] as $slot) {
            if ($path = $profile?->{$slot.'_path'}) {
                $this->assets->removeAfterCommit($profile->{$slot.'_disk'} ?? 'public', [$path]);
            }
        }

        Media::where('actor_id', $actor->id)->whereNull('remote_url')->with('variants')
            ->chunkById(100, function ($items): void {
                $paths = [];
                foreach ($items as $item) {
                    foreach ($item->storedFiles() as [$disk, $path]) {
                        $paths[$disk][] = $path;
                    }
                }
                foreach ($paths as $disk => $files) {
                    $this->assets->removeAfterCommit($disk, $files);
                }
            });

        $pending = PendingPostPublication::where('actor_id', $actor->id);
        $ids = (clone $pending)->lockForUpdate()->pluck('id');
        DB::afterCommit(static function () use ($ids): void {
            foreach ($ids as $id) {
                try {
                    PostPublicationCanceller::removeFiles($id);
                } catch (Throwable) {
                    Log::warning('Staged publication cleanup failed.', ['publication_id' => $id]);
                }
            }
        });
        $pending->delete();
    }
}
