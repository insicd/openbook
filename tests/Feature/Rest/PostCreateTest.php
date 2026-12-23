<?php

namespace Tests\Feature\Rest;

use App\Application\Services\CommunityRegistrar;
use App\Domain\Accounts\User;
use App\Domain\Locations\GeoCity;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class PostCreateTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $this->author = $this->createFullAccount('apiauthor');
        Passport::actingAs($this->author, ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
        Queue::fake();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['postContent' => 'Hello **OpenBook**!', 'postVisibility' => 'public'], $overrides);
    }

    public function test_quoting_requires_a_public_or_unlisted_original_outside_private_communities_even_for_its_author(): void
    {
        $community = app(CommunityRegistrar::class)->register($this->author, [
            'slug' => 'privaterestquotes', 'name' => 'Private', 'is_private' => true,
        ]);
        $post = Post::create(['actor_id' => $this->author->actor->id, 'body' => 'Source',
            'visibility' => 'public', 'community_id' => $community->id, 'status' => 'published', 'published_at' => now()]);
        $payload = $this->payload(['postQuotedPostId' => $post->id]);
        $this->postJson('/rest/v1/posts', $payload)->assertUnprocessable()->assertJsonValidationErrors('postQuotedPostId');
        $post->update(['community_id' => null, 'visibility' => 'followers']);
        $this->postJson('/rest/v1/posts', $payload)->assertUnprocessable()->assertJsonValidationErrors('postQuotedPostId');

        $post->update(['visibility' => 'unlisted']);
        $quote = $this->postJson('/rest/v1/posts', $payload)->assertCreated()->assertJsonPath('postQuotedPost.postId', $post->id);
        $post->update(['community_id' => $community->id]);
        $this->getJson('/rest/v1/posts/'.$quote->json('postId'))->assertOk()->assertJsonMissingPath('postQuotedPost');
    }

    public function test_creation_embeds_only_the_immediate_quote_and_records_an_implicit_share(): void
    {
        $id = $this->postJson('/rest/v1/posts', $this->payload())->assertCreated()
            ->assertJsonMissingPath('postQuotedPost')->json('postId');

        foreach (['First quote', 'Second quote'] as $content) {
            $quote = $this->postJson('/rest/v1/posts', $this->payload([
                'postContent' => $content, 'postQuotedPostId' => $id,
            ]))->assertCreated()->assertJsonPath('postQuotedPost.postId', $id)
                ->assertJsonPath('postQuotedPost.postMyInteractions.postAnnounced', true)
                ->assertJsonPath('postQuotedPost.postMyInteractions.postDirectAnnounced', false)
                ->assertJsonMissingPath('postQuotedPost.postQuotedPost')->assertJsonMissingPath('postQuotedPostId');

            $this->assertDatabaseHas('posts', ['id' => $quote->json('postId'), 'quoted_post_id' => $id]);
            $id = $quote->json('postId');
        }
    }

    public function test_invalid_or_inaccessible_quotes_do_not_publish_a_post(): void
    {
        $author = $this->createFullAccount('privateauthor')->actor;
        $original = Post::create(['actor_id' => $author->id, 'body' => 'Private', 'visibility' => 'followers',
            'status' => 'published', 'published_at' => now()]);
        foreach ([null, 'invalid', (string) Str::uuid(), $original->id] as $id) {
            $this->postJson('/rest/v1/posts', $this->payload(['postQuotedPostId' => $id]))
                ->assertUnprocessable()->assertJsonValidationErrors('postQuotedPostId');
        }
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_direct_posts_and_suspended_remote_authors_cannot_be_quoted(): void
    {
        $direct = Post::create(['actor_id' => $this->author->actor->id, 'body' => 'Private',
            'visibility' => Post::VISIBILITY_DIRECT, 'status' => 'published', 'published_at' => now()]);
        $remote = $this->createRemoteActor('suspended', overrides: ['remote_suspended' => true]);
        $public = Post::create(['actor_id' => $remote->id, 'body' => 'Remote', 'uri' => $remote->uri.'/statuses/1',
            'visibility' => 'public', 'status' => 'published', 'published_at' => now()]);
        foreach ([$direct, $public] as $post) {
            $this->postJson('/rest/v1/posts', $this->payload(['postQuotedPostId' => $post->id]))
                ->assertUnprocessable()->assertJsonValidationErrors('postQuotedPostId');
        }
        $this->assertDatabaseCount('posts', 2);
    }

    public function test_creation_returns_the_full_post_with_server_identity_location_and_no_store(): void
    {
        $response = $this->withHeader('Origin', 'https://client.example')->withHeader('If-None-Match', '*')
            ->postJson('/rest/v1/posts', $this->payload())->assertCreated()
            ->assertJsonPath('postContent', 'Hello **OpenBook**!')->assertJsonPath('postVisibility', 'public')
            ->assertJsonPath('postAuthor.personId', $this->author->actor->id)
            ->assertJsonPath('postCounters', ['postLikesCount' => 0, 'postCommentsCount' => 0, 'postAnnouncesCount' => 0])
            ->assertJsonPath('postMyInteractions', ['postLiked' => false, 'postAnnounced' => false, 'postDirectAnnounced' => false, 'postBookmarked' => false])
            ->assertJsonPath('postAttributes.postLocation', null)->assertJsonPath('postCW', false)
            ->assertJsonMissingPath('postGenerator')->assertJsonMissingPath('data')->assertJsonMissingPath('postAttachments')
            ->assertJsonMissingPath('postAnnounce')->assertJsonMissingPath('postTimelineAt')
            ->assertHeaderMissing('ETag')->assertHeader('Content-Type', 'application/json');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertStringContainsString('Location', $response->headers->get('Access-Control-Expose-Headers'));
        $post = Post::findOrFail($response->json('postId'));
        $this->assertSame($this->author->actor->id, $post->actor_id);
        $this->assertSame('published', $post->status);
        $this->assertNull($post->conversation_id);
        $this->assertNull($post->generator);
        $this->assertNull($post->community_id);
        $this->assertSame($post->published_at->toISOString(), $response->json('postPublishedAt'));
        $location = route('rest.v1.posts.show', ['postId' => $post->id]);
        $response->assertHeader('Location', $location);
        $this->withoutHeader('If-None-Match')->getJson($location)->assertOk()->assertExactJson($response->json());
        Http::assertNothingSent();
    }

    public function test_generator_is_optional_immutable_and_never_returns_the_version(): void
    {
        $visible = ['name' => 'ImagoBook', 'platform' => 'iOS'];
        $response = $this->postJson('/rest/v1/posts', $this->payload([
            'postGenerator' => $visible + ['version' => '0.1.0', 'unknown' => 'ignored'],
        ]))->assertCreated()->assertJsonPath('postGenerator', $visible);

        $id = $response->json('postId');
        $this->patchJson('/rest/v1/posts/'.$id, [
            'postContent' => 'Edited', 'postGenerator' => ['name' => 'Other', 'version' => '1.0'],
        ])->assertOk()->assertJsonPath('postGenerator', $visible);
        $this->getJson('/rest/v1/posts/'.$id)->assertOk()->assertJsonPath('postGenerator', $visible);
        $this->get(route('posts.show', $id), ['Accept' => 'application/activity+json'])->assertOk()
            ->assertJsonPath('generator.type', 'Application')
            ->assertJsonPath('generator.name', 'ImagoBook')
            ->assertJsonPath('generator.softwareVersion', '0.1.0')
            ->assertJsonPath('generator.operatingSystem', 'iOS');
        $this->assertDatabaseHas('post_generators', [
            'post_id' => $id, 'software' => 'ImagoBook', 'platform' => 'iOS', 'version' => '0.1.0',
        ]);
    }

    public function test_empty_and_version_only_generators_do_not_appear_in_responses(): void
    {
        foreach ([(object) [], ['name' => ' ', 'platform' => null], ['other' => true]] as $generator) {
            $this->postJson('/rest/v1/posts', $this->payload(['postGenerator' => $generator]))
                ->assertCreated()->assertJsonMissingPath('postGenerator');
        }
        $this->assertDatabaseCount('post_generators', 0);
        $response = $this->postJson('/rest/v1/posts', $this->payload(['postGenerator' => ['version' => '0']]))
            ->assertCreated()->assertJsonMissingPath('postGenerator');
        $this->assertDatabaseHas('post_generators', ['post_id' => $response->json('postId'), 'version' => '0']);
        $this->postJson('/rest/v1/posts', $this->payload(['postGenerator' => ['platform' => 'Web']]))
            ->assertCreated()->assertJsonPath('postGenerator', ['platform' => 'Web']);
    }

    public function test_generator_must_be_an_object_with_bounded_string_fields(): void
    {
        foreach ([[], 'app', ['name' => 42], ['platform' => false], ['version' => []],
            ['name' => str_repeat('a', 65)], ['platform' => str_repeat('p', 33)], ['version' => str_repeat('v', 33)]] as $generator) {
            $this->postJson('/rest/v1/posts', $this->payload(['postGenerator' => $generator]))
                ->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');
        }
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_all_supported_audiences_use_existing_visibility_rules(): void
    {
        $ids = [];
        foreach (['public', 'unlisted', 'followers'] as $visibility) {
            $response = $this->postJson('/rest/v1/posts', $this->payload(['postVisibility' => $visibility]))
                ->assertCreated()->assertJsonPath('postVisibility', $visibility);
            $ids[$visibility] = $response->json('postId');
        }
        $outsider = $this->createFullAccount('outsideviewer');
        Passport::actingAs($outsider, ['api'], 'rest');
        $this->getJson('/rest/v1/posts/'.$ids['public'])->assertOk();
        $this->getJson('/rest/v1/posts/'.$ids['unlisted'])->assertOk();
        $this->getJson('/rest/v1/posts/'.$ids['followers'])->assertNotFound();
        Follow::create(['follower_id' => $outsider->actor->id, 'following_id' => $this->author->actor->id,
            'status' => 'accepted', 'requested_at' => now(), 'accepted_at' => now()]);
        $this->getJson('/rest/v1/posts/'.$ids['followers'])->assertOk();
    }

    public function test_coordinates_are_replaced_with_the_catalogue_city_and_its_coordinates(): void
    {
        GeoCity::create([
            'geoname_id' => 658225, 'name' => 'Helsinki', 'ascii_name' => 'Helsinki',
            'latitude' => 60.1695, 'longitude' => 24.9354, 'latitude_bucket' => 60, 'longitude_bucket' => 24,
            'country_code' => 'FI', 'country_name' => 'Finland', 'admin1_name' => 'Uusimaa',
            'feature_code' => 'PPLC', 'population' => 658864, 'catalog_batch' => 'test',
        ]);
        foreach (['public', 'unlisted', 'followers'] as $visibility) {
            $response = $this->postJson('/rest/v1/posts', $this->payload([
                'postVisibility' => $visibility,
                'postAttributes' => ['futureAttribute' => true, 'postLocation' => ['locationLatitude' => 60.1708, 'locationLongitude' => 24.9375, 'locationName' => 'Ignored']],
            ]))->assertCreated()->assertJsonPath('postAttributes.postLocation', [
                'locationName' => 'Helsinki', 'locationRegion' => 'Uusimaa',
                'locationCountryCode' => 'FI', 'locationCountryName' => 'Finland',
                'locationLatitude' => 60.1695, 'locationLongitude' => 24.9354,
            ]);
            $this->assertDatabaseHas('post_locations', [
                'post_id' => $response->json('postId'), 'geo_city_id' => 658225,
                'latitude' => 60.1695, 'longitude' => 24.9354, 'source' => 'local',
            ]);
            $this->getJson('/rest/v1/posts/'.$response->json('postId'))->assertOk()
                ->assertJsonPath('postAttributes.postLocation', $response->json('postAttributes.postLocation'));
        }
        Http::assertNothingSent();
    }

    public function test_location_requires_an_object_with_both_numeric_coordinates(): void
    {
        foreach ([null, [], 'Helsinki', (object) [],
            ['locationLatitude' => 60], ['locationLongitude' => 24],
            ['locationLatitude' => null, 'locationLongitude' => 24],
            ['locationLatitude' => '60.17', 'locationLongitude' => 24],
            ['locationLatitude' => 60, 'locationLongitude' => false],
            ['locationLatitude' => 90.01, 'locationLongitude' => 24],
            ['locationLatitude' => -90.01, 'locationLongitude' => 24],
            ['locationLatitude' => 60, 'locationLongitude' => 180.01],
            ['locationLatitude' => 60, 'locationLongitude' => -180.01],
        ] as $location) {
            $this->postJson('/rest/v1/posts', $this->payload(['postAttributes' => ['postLocation' => $location]]))
                ->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');
        }
        foreach ([null, [], 'invalid'] as $attributes) {
            $this->postJson('/rest/v1/posts', $this->payload(['postAttributes' => $attributes]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_locations', 0);
        Queue::assertNothingPushed();
    }

    public function test_coordinates_without_a_nearby_city_create_the_post_without_a_location(): void
    {
        $this->postJson('/rest/v1/posts', $this->payload([
            'postAttributes' => ['postLocation' => ['locationLatitude' => 0, 'locationLongitude' => 0]],
        ]))->assertCreated()->assertJsonPath('postAttributes.postLocation', null);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('post_locations', 0);
        $this->postJson('/rest/v1/posts', $this->payload(['postAttributes' => (object) []]))
            ->assertCreated()->assertJsonPath('postAttributes.postLocation', null);
    }

    public function test_required_fields_types_audience_and_the_configured_text_limit_are_validated(): void
    {
        config(['openbook.posts.max_length' => 20]);
        foreach ([[], ['postContent' => 'Hello'], ['postVisibility' => 'public'],
            $this->payload(['postContent' => null]), $this->payload(['postContent' => '']),
            $this->payload(['postContent' => " \n\t"]), $this->payload(['postContent' => "\u{00a0}"]),
            $this->payload(['postContent' => ['text']]), $this->payload(['postContent' => 42]),
            $this->payload(['postContent' => str_repeat('x', 21)]),
            $this->payload(['postVisibility' => null]), $this->payload(['postVisibility' => 'direct']),
            $this->payload(['postVisibility' => 'Public']), $this->payload(['postVisibility' => ['public']]),
        ] as $payload) {
            $this->postJson('/rest/v1/posts', $payload)->assertStatus(422)
                ->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('status', 422)
                ->assertJsonStructure(['errors']);
        }
        $this->assertDatabaseCount('posts', 0);
        $this->postJson('/rest/v1/posts', $this->payload(['postContent' => str_repeat('x', 20)]))->assertCreated();
    }

    public function test_unknown_and_read_only_fields_are_ignored_without_changing_internal_post_data(): void
    {
        $response = $this->postJson('/rest/v1/posts', $this->payload([
            'postId' => 'client-id', 'postAuthor' => ['personId' => 'another-author'],
            'postCounters' => ['postLikesCount' => 999], 'postPublishedAt' => '2000-01-01',
            'actor_id' => 'another-author', 'body' => 'Injected body', 'visibility' => 'direct',
            'images' => ['invalid'], 'prepared_media' => ['invalid'], 'poll' => ['invalid'],
            'community_id' => 'missing', 'addressed_group_actor_id' => 'missing',
            'quoted_post_id' => 'missing', 'location_id' => 123, 'postAttachments' => ['ignored'],
            'futureField' => ['anything' => true], 'postAttributes' => ['futureAttribute' => true],
        ]))->assertCreated()->assertJsonPath('postContent', 'Hello **OpenBook**!')
            ->assertJsonPath('postVisibility', 'public')->assertJsonPath('postCounters.postLikesCount', 0)
            ->assertJsonPath('postAttributes.postLocation', null)->assertJsonMissingPath('futureField');
        $post = Post::findOrFail($response->json('postId'));
        $this->assertNotSame('client-id', $post->id);
        $this->assertSame($this->author->actor->id, $post->actor_id);
        $this->assertNull($post->community_id);
        $this->assertNull($post->quoted_post_id);
        $this->assertNull($post->conversation_id);
        $this->assertSame(0, $post->media()->count());
        $this->assertNull($post->poll);
    }

    public function test_json_format_and_authentication_are_checked_before_creation(): void
    {
        $this->post('/rest/v1/posts', $this->payload())->assertStatus(415);
        $this->call('POST', '/rest/v1/posts', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer test-token'], content: '{invalid')
            ->assertStatus(400)->assertJsonPath('status', 400);
        foreach (['[]', 'null', '"text"', '123'] as $json) {
            $this->call('POST', '/rest/v1/posts', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer test-token'], content: $json)->assertStatus(422);
        }
        $this->author->forceFill(['email_verified_at' => null])->save();
        $this->postJson('/rest/v1/posts', $this->payload())->assertForbidden()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'emailVerificationRequired');
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();
        $this->author->forceFill(['email_verified_at' => now()])->save();

        $this->withoutHeader('Authorization')->postJson('/rest/v1/posts', $this->payload())->assertUnauthorized();
        $this->withToken('test-token');
        $this->author->actor->update(['status' => 'suspended']);
        $this->postJson('/rest/v1/posts', $this->payload())->assertForbidden();
        $this->assertDatabaseCount('posts', 0);
        Http::assertNothingSent();
    }

    public function test_the_composer_handles_hashtags_mentions_notifications_and_federated_create(): void
    {
        $mentioned = $this->createFullAccount('mentionedperson');
        $follower = $this->createRemoteActor('remotefollower');
        Follow::create(['follower_id' => $follower->id, 'following_id' => $this->author->actor->id,
            'status' => 'accepted', 'requested_at' => now(), 'accepted_at' => now()]);
        $response = $this->postJson('/rest/v1/posts', $this->payload([
            'postContent' => 'Hello @mentionedperson! #OpenBook #openbook',
        ]))->assertCreated();
        $post = Post::findOrFail($response->json('postId'));
        $this->assertSame(['openbook'], $post->hashtags()->pluck('name')->all());
        $this->assertSame([$mentioned->actor->id], $post->mentions()->pluck('actor_id')->all());
        $this->assertDatabaseHas('notifications', ['recipient_id' => $mentioned->id, 'actor_id' => $this->author->actor->id,
            'type' => Notification::TYPE_MENTION, 'notifiable_id' => $post->id]);
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job) => $job->activity['type'] === 'Create'
            && $job->activity['object']['id'] === $response->json('postUri')
            && $job->signingActorId === $this->author->actor->id);
        Http::assertNothingSent();
    }
}
