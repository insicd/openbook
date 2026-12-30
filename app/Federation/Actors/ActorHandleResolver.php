<?php

namespace App\Federation\Actors;

final readonly class ActorHandleResolver
{
    public function __construct(
        private LocalActorResolver $local,
        private RemoteActorResolver $remote,
    ) {}

    public function resolve(string $username, string $domain): ?Actor
    {
        if (strcasecmp($domain, (string) config('openbook.domain')) === 0) {
            return $this->local->findByUsername($username);
        }

        return $this->remote->resolveByHandle($username.'@'.$domain);
    }
}
