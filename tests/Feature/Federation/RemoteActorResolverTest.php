<?php

namespace Tests\Feature\Federation;

use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class RemoteActorResolverTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    private const ACTOR_URI = 'https://remoto.example/users/walt';

    private function fakeActorDocument(array $overrides = []): array
    {
        return array_merge([
            'id' => self::ACTOR_URI,
            'type' => 'Person',
            'preferredUsername' => 'walt',
            'name' => 'Walt',
            'inbox' => self::ACTOR_URI.'/inbox',
            'outbox' => self::ACTOR_URI.'/outbox',
            'followers' => self::ACTOR_URI.'/followers',
            'endpoints' => ['sharedInbox' => 'https://remoto.example/inbox'],
            'publicKey' => [
                'id' => self::ACTOR_URI.'#main-key',
                'owner' => self::ACTOR_URI,
                'publicKeyPem' => '-----BEGIN PUBLIC KEY-----test-----END PUBLIC KEY-----',
            ],
        ], $overrides);
    }

    public function test_collect_policy_is_updated_with_the_remote_profile(): void
    {
        $resolver = app(RemoteActorResolver::class);
        foreach ([
            [null, null],
            [false, 'nobody'],
            [true, 'everyone'],
            [['automaticApproval' => ['https://www.w3.org/ns/activitystreams#Public']], 'everyone'],
            [['automaticApproval' => [self::ACTOR_URI.'/followers']], 'followers'],
            [['automaticApproval' => [self::ACTOR_URI]], 'nobody'],
            [['automaticApproval' => []], 'nobody'],
            [null, null],
        ] as [$policy, $expected]) {
            $document = $this->fakeActorDocument();
            if ($policy !== null) {
                $document['interactionPolicy'] = ['canCollect' => $policy];
            }
            $actor = $resolver->applyRemoteDocument($document, self::ACTOR_URI);
            $this->assertNotNull($actor);
            $this->assertSame($expected, $actor->fresh()->can_collect);
        }
    }

    public function test_a_feature_policy_takes_precedence_over_other_policy_representations(): void
    {
        $resolver = app(RemoteActorResolver::class);
        $policy = ['https://w3id.org/fep/7aa9#canFeature' => []];

        foreach ([
            ['interactionPolicy' => [], 'https://gotosocial.org/ns#interactionPolicy' => [$policy]],
            ['interactionPolicy' => [null, $policy]],
            ['gts:interactionPolicy' => $policy],
        ] as $properties) {
            $actor = $resolver->applyRemoteDocument($this->fakeActorDocument($properties), self::ACTOR_URI);

            $this->assertTrue($actor->endpoints->declares_feature_policy);
        }

        $actor = $resolver->applyRemoteDocument($this->fakeActorDocument(['interactionPolicy' => null]), self::ACTOR_URI);
        $this->assertNull($actor->endpoints->declares_feature_policy);
    }

    public function test_it_fetches_and_caches_a_remote_actor(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertFalse($actor->is_local);
        $this->assertSame('walt', $actor->preferred_username);
        $this->assertSame('remoto.example', $actor->domain);
        $this->assertSame(self::ACTOR_URI.'/inbox', $actor->endpoints->inbox);
        $this->assertSame('https://remoto.example/inbox', $actor->endpoints->shared_inbox);
        $this->assertTrue($actor->discoverable);
        $this->assertFalse($actor->indexable);
    }

    public function test_it_fetches_profile_fields_and_replaces_or_clears_them_on_refresh(): void
    {
        $resolver = app(RemoteActorResolver::class);
        Http::fake([self::ACTOR_URI => Http::sequence()
            ->push($this->fakeActorDocument([
                'attachment' => [
                    ['type' => 'PropertyValue', 'name' => 'Professione', 'value' => '<p>Insegnante</p>'],
                    ['type' => 'PropertyValue', 'name' => 'Sito', 'value' => '<a href="https://example.test">Visita</a>'],
                ],
            ]))
            ->push($this->fakeActorDocument([
                'attachment' => [['type' => 'PropertyValue', 'name' => 'Professione', 'value' => 'Sviluppatore']],
            ]))
            ->push($this->fakeActorDocument()),
        ]);

        $actor = $resolver->resolveByUri(self::ACTOR_URI);
        $this->assertSame([
            ['label' => 'Professione', 'value' => 'Insegnante'],
            ['label' => 'Sito', 'value' => '[Visita](https://example.test)'],
        ], $actor?->fresh()->links);

        $actor->refresh()->update(['last_fetched_at' => now()->subDays(2)]);
        $resolver->resolveByUri(self::ACTOR_URI);
        $this->assertSame([['label' => 'Professione', 'value' => 'Sviluppatore']], $actor->fresh()->links);

        $actor->refresh()->update(['last_fetched_at' => now()->subDays(2)]);
        $resolver->resolveByUri(self::ACTOR_URI);
        $this->assertSame([], $actor->fresh()->links);
    }

    public function test_remote_profile_fields_cannot_overwrite_a_local_actor(): void
    {
        $user = $this->createFullAccount('localfields');
        $user->profile->update(['links' => [['label' => 'Locale', 'url' => 'https://local.example.test']]]);
        $document = $this->fakeActorDocument([
            'id' => $user->actor->uri,
            'attachment' => [['type' => 'PropertyValue', 'name' => 'Falso', 'value' => 'Esterno']],
        ]);

        $this->assertNull(app(RemoteActorResolver::class)->applyRemoteDocument($document, $user->actor->uri));
        $this->assertNull($user->actor->fresh()->links);
        $this->assertSame([['label' => 'Locale', 'url' => 'https://local.example.test']], $user->profile->fresh()->links);
    }

    #[DataProvider('technicalActorTypes')]
    public function test_it_preserves_remote_technical_actor_types(string $remoteType): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'type' => $remoteType,
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertTrue($actor->isApplication());
    }

    /** @return array<string, array{string}> */
    public static function technicalActorTypes(): array
    {
        return [
            'application' => ['Application'],
            'service' => ['Service'],
        ];
    }

    public function test_it_stores_the_remote_event_collection_endpoint(): void
    {
        $eventsUrl = 'https://remoto.example/@walt/events';
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'events' => $eventsUrl,
            'endpoints' => [
                'sharedInbox' => 'https://remoto.example/inbox',
                'events' => $eventsUrl,
            ],
        ]))]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertSame($eventsUrl, $actor->endpoints->events);
    }

    public function test_it_stores_custom_emojis_declared_by_the_remote_actor(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'name' => 'Walt :blobcat:',
            'summary' => '<p>Bio :blobcat:</p>',
            'tag' => [[
                'type' => 'Emoji',
                'name' => ':blobcat:',
                'icon' => ['type' => 'Image', 'url' => 'https://remoto.example/emoji/blobcat.png'],
            ]],
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertSame(
            [':blobcat:' => 'https://remoto.example/emoji/blobcat.png'],
            $actor->custom_emojis,
        );
    }

    public function test_it_stores_mastodon_discoverable_and_indexable_flags(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'discoverable' => false,
            'indexable' => true,
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertFalse($actor->discoverable);
        $this->assertTrue($actor->indexable);
    }

    public function test_it_stores_published_and_optional_collection_counts_from_the_actor_document(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'published' => '2018-04-01T12:00:00Z',
            'followersCount' => 1234,
            'followingCount' => 56,
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertSame('2018-04-01 12:00:00', $actor->published_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1234, $actor->followers_count);
        $this->assertSame(56, $actor->following_count);
    }

    #[DataProvider('actorDatesOutsideMysqlTimestampRange')]
    public function test_it_ignores_actor_dates_outside_the_mysql_timestamp_range(string $published): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'published' => $published,
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertNull($actor->published_at);
    }

    public static function actorDatesOutsideMysqlTimestampRange(): iterable
    {
        yield 'before 1970' => ['1916-08-14T00:00:00Z'];
        yield 'after 2038' => ['2040-01-01T00:00:00Z'];
    }

    public function test_it_stores_json_ld_and_created_at_join_dates(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'published' => ['@value' => '2019-02-03T00:00:00Z'],
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertSame('2019-02-03 00:00:00', $actor->published_at?->utc()->format('Y-m-d H:i:s'));
    }

    public function test_it_stores_created_at_when_published_is_absent(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument([
            'createdAt' => '2020-07-15T08:01:02.388375Z',
        ]), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNotNull($actor);
        $this->assertSame('2020-07-15 08:01:02', $actor->published_at?->utc()->format('Y-m-d H:i:s'));
    }

    public function test_it_reuses_the_cache_within_the_ttl_without_a_second_http_call(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json'])]);

        $resolver = app(RemoteActorResolver::class);
        $first = $resolver->resolveByUri(self::ACTOR_URI);
        $second = $resolver->resolveByUri(self::ACTOR_URI);

        $this->assertSame($first->id, $second->id);
        Http::assertSentCount(1);
    }

    public function test_it_refetches_once_the_cache_has_expired(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(['name' => 'Walt Aggiornato']), 200, ['Content-Type' => 'application/activity+json'])]);

        $resolver = app(RemoteActorResolver::class);
        $resolver->resolveByUri(self::ACTOR_URI);

        Actor::query()->where('uri', self::ACTOR_URI)->update(['last_fetched_at' => now()->subDays(2)]);

        $refreshed = $resolver->resolveByUri(self::ACTOR_URI);

        $this->assertSame('Walt Aggiornato', $refreshed->name);
        Http::assertSentCount(2);
    }

    public function test_it_refuses_a_document_that_declares_a_different_id(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(['id' => 'https://altro.example/qualcunaltro']), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI);

        $this->assertNull($actor);
        $this->assertDatabaseCount('actors', 0);
    }

    public function test_it_accepts_a_same_host_profile_alias_with_canonical_actor_id(): void
    {
        $profileUrl = 'https://remoto.example/@walt';

        Http::fake([
            $profileUrl => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $actor = app(RemoteActorResolver::class)->resolveByUri($profileUrl);

        $this->assertNotNull($actor);
        $this->assertSame(self::ACTOR_URI, $actor->uri);
        $this->assertSame('walt', $actor->preferred_username);
    }

    public function test_it_refuses_to_treat_a_local_uri_as_a_remote_actor(): void
    {
        $local = $this->createFullAccount('localenonremoto');

        $actor = app(RemoteActorResolver::class)->resolveByUri($local->actor->uri);

        $this->assertNull($actor);
    }

    public function test_resolve_by_handle_performs_a_webfinger_lookup_then_fetches_the_actor(): void
    {
        Http::fake([
            'https://remoto.example/.well-known/webfinger*' => Http::response([
                'subject' => 'acct:walt@remoto.example',
                'links' => [
                    ['rel' => 'self', 'type' => ['application/activity+json'], 'href' => self::ACTOR_URI],
                    ['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::ACTOR_URI],
                ],
            ], 200, ['Content-Type' => 'application/jrd+json']),
            self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $actor = app(RemoteActorResolver::class)->resolveByHandle('@walt@remoto.example');

        $this->assertNotNull($actor);
        $this->assertSame(self::ACTOR_URI, $actor->uri);
    }

    public function test_resolve_by_handle_returns_null_for_a_local_domain(): void
    {
        $domain = config('openbook.domain');

        $actor = app(RemoteActorResolver::class)->resolveByHandle("chiunque@{$domain}");

        $this->assertNull($actor);
    }

    public function test_resolve_by_handle_returns_null_when_webfinger_does_not_resolve(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $actor = app(RemoteActorResolver::class)->resolveByHandle('nessuno@remoto.example');

        $this->assertNull($actor);
    }

    public function test_resolve_by_key_id_with_fragment_uses_the_actor_uri(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json'])]);

        $actor = app(RemoteActorResolver::class)->resolveByKeyId(self::ACTOR_URI.'#main-key');

        $this->assertNotNull($actor);
        $this->assertSame(self::ACTOR_URI, $actor->uri);
        Http::assertSentCount(1);
    }

    public function test_resolve_by_key_id_refetches_a_fresh_cached_actor_when_its_key_is_missing(): void
    {
        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json'])]);

        $resolver = app(RemoteActorResolver::class);
        $cached = $resolver->resolveByUri(self::ACTOR_URI);
        $this->assertNotNull($cached);
        $cached->key()->delete();

        Http::fake([self::ACTOR_URI => Http::response($this->fakeActorDocument(), 200, ['Content-Type' => 'application/activity+json'])]);

        // Il profilo resta disponibile dalla cache senza introdurre rete nel
        // percorso visuale, anche se la PEM non e' presente.
        $profile = $resolver->resolveByUri(self::ACTOR_URI);
        $this->assertNotNull($profile);
        $this->assertNull($profile->key);
        Http::assertNothingSent();

        // Il percorso crittografico richiede invece la chiave e forza il fetch.
        $signer = $resolver->resolveByKeyId(self::ACTOR_URI.'#main-key');
        $this->assertNotNull($signer);
        $this->assertSame(
            $this->fakeActorDocument()['publicKey']['publicKeyPem'],
            $signer->key?->public_key,
        );
        Http::assertSentCount(1);
    }

    public function test_resolve_by_key_id_follows_a_cryptographic_key_document_to_its_owner(): void
    {
        // Come tags.pub / activitypub-bot: keyId e' un URL di CryptographicKey,
        // non l'URI Actor con frammento #main-key.
        $keyId = self::ACTOR_URI.'/publickey';
        $pem = "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAtest\n-----END PUBLIC KEY-----\n";

        Http::fake([
            $keyId => Http::response([
                'id' => $keyId,
                'type' => 'CryptographicKey',
                'owner' => self::ACTOR_URI,
                'publicKeyPem' => $pem,
            ], 200, ['Content-Type' => 'application/activity+json']),
            self::ACTOR_URI => Http::response($this->fakeActorDocument([
                'publicKey' => [
                    'id' => $keyId,
                    'owner' => self::ACTOR_URI,
                    'publicKeyPem' => $pem,
                ],
            ]), 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $actor = app(RemoteActorResolver::class)->resolveByKeyId($keyId);

        $this->assertNotNull($actor);
        $this->assertSame(self::ACTOR_URI, $actor->uri);
        $this->assertSame($pem, $actor->key?->public_key);
        Http::assertSent(fn ($request): bool => $request->url() === $keyId);
        Http::assertSent(fn ($request): bool => $request->url() === self::ACTOR_URI);
        // Documento chiave: GET pubblico, senza Signature (authorized fetch).
        Http::assertSent(fn ($request): bool => $request->url() === $keyId && ! $request->hasHeader('Signature'));
    }

    public function test_resolve_by_key_id_uses_cached_owner_without_fetching_the_key_document(): void
    {
        $keyId = self::ACTOR_URI.'/publickey';
        $pem = '-----BEGIN PUBLIC KEY-----cached-----END PUBLIC KEY-----';

        Http::fake([
            self::ACTOR_URI => Http::response($this->fakeActorDocument([
                'publicKey' => [
                    'id' => $keyId,
                    'owner' => self::ACTOR_URI,
                    'publicKeyPem' => $pem,
                ],
            ]), 200, ['Content-Type' => 'application/activity+json']),
            $keyId => Http::response(['error' => 'should not be fetched'], 500),
        ]);

        // Simula il Follow: Actor gia' in cache con PEM dal documento Person.
        $this->assertNotNull(app(RemoteActorResolver::class)->resolveByUri(self::ACTOR_URI));
        Http::fake(); // nessun'altra richiesta consentita

        $actor = app(RemoteActorResolver::class)->resolveByKeyId($keyId);

        $this->assertNotNull($actor);
        $this->assertSame(self::ACTOR_URI, $actor->uri);
        $this->assertSame($pem, $actor->key?->public_key);
        Http::assertNothingSent();
    }

    public function test_resolve_by_key_id_rejects_a_cryptographic_key_whose_owner_is_on_another_host(): void
    {
        $keyId = self::ACTOR_URI.'/publickey';

        Http::fake([
            $keyId => Http::response([
                'id' => $keyId,
                'type' => 'CryptographicKey',
                'owner' => 'https://altro.example/users/impostore',
                'publicKeyPem' => '-----BEGIN PUBLIC KEY-----x-----END PUBLIC KEY-----',
            ], 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $actor = app(RemoteActorResolver::class)->resolveByKeyId($keyId);

        $this->assertNull($actor);
        $this->assertDatabaseCount('actors', 0);
    }

    public function test_it_stores_wordpress_style_preferred_username_with_dots(): void
    {
        $uri = 'https://thesnowmeltssomewhere.wordpress.com/?author=0';
        $preferredUsername = 'thesnowmeltssomewhere.wordpress.com';

        Http::fake([
            $uri => Http::response($this->fakeActorDocument([
                'id' => $uri,
                'preferredUsername' => $preferredUsername,
                'name' => 'The Snow Melts Somewhere',
                'inbox' => 'https://thesnowmeltssomewhere.wordpress.com/wp-json/activitypub/1.0/users/0/inbox',
            ]), 200, ['Content-Type' => 'application/activity+json']),
        ]);

        $actor = app(RemoteActorResolver::class)->resolveByUri($uri);

        $this->assertNotNull($actor);
        $this->assertSame($preferredUsername, $actor->preferred_username);
        $this->assertSame('thesnowmeltssomewhere.wordpress.com', $actor->domain);
    }
}
