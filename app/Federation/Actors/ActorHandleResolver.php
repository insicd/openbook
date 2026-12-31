<?php

namespace App\Federation\Actors;

use App\Application\Services\DomainBlockManager;

final readonly class ActorHandleResolver
{
    public function __construct(
        private DomainBlockManager $blocks,
        private LocalActorResolver $local,
        private RemoteActorResolver $remote,
    ) {}

    public function resolve(string $username, string $domain): ?Actor
    {
        $local = strcasecmp($domain, (string) config('openbook.domain')) === 0;
        $known = $local
            ? $this->local->findByUsernameOrFeed($username)
            : Actor::query()
                ->where('preferred_username', $username)
                ->where('domain', mb_strtolower($domain))
                ->where('is_local', false)
                ->first();

        if ($known === null) {
            return $local ? null : $this->remote->resolveByHandle($username.'@'.$domain);
        }

        // A case-insensitive database collation may also ignore accents.
        if (mb_strtolower($known->preferred_username) !== mb_strtolower($username)
            || ! $known->isActive() || $known->isRemotelySuspended()) {
            return null;
        }

        if (! $known->isLocal() && ($this->blocks->isBlockedHost($domain) || $this->blocks->isBlockedUrl($known->uri))) {
            return null;
        }

        return $known;
    }
}
