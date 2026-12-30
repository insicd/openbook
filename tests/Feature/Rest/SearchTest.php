<?php

namespace Tests\Feature\Rest;

use App\Application\Services\CommunityRegistrar;
use App\Domain\Messaging\Conversation;
use App\Domain\Moderation\DomainBlock;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\RemoteAttachmentIngester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        Passport::actingAs($this->createFullAccount('searchviewer'), ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
    }

    public function test_explicit_lookup_finds_an_unknown_remote_person_without_listing_them_in_autocomplete(): void
    {
        $key = $this->createRemoteActor('key')->key->public_key;
        $uri = 'https://social.example/users/hidden';
        Http::fake([
            'https://social.example/.well-known/webfinger?resource='.urlencode('acct:hidden@social.example') => [
                'links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => $uri]],
            ],
            $uri => [
                '@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $uri,
                'type' => 'Person', 'preferredUsername' => 'hidden', 'inbox' => $uri.'/inbox',
                'discoverable' => false,
                'publicKey' => ['id' => $uri.'#key', 'owner' => $uri, 'publicKeyPem' => $key],
            ],
        ]);
        $url = '/rest/v1/search?q='.rawurlencode('@hidden@social.example');
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertNothingSent();
        $this->getJson($url.'&resolve=true')->assertOk()->assertJsonCount(1, 'profiles')
            ->assertJsonPath('profiles.0.personUsername', 'hidden')->assertJsonPath('hasMore.profiles', false)
            ->assertJsonStructure(['hashtags', 'posts']);
        Http::assertSentCount(2);
        $actor = Actor::where('uri', $uri)->firstOrFail();
        $this->getJson($url.'&resolve=false')->assertOk()->assertJsonCount(0, 'profiles');
        $this->getJson($url.'&type=profile&resolve=true')->assertOk()->assertHeaderMissing('Link')
            ->assertJsonPath('profiles.0.personId', $actor->id);
        $actor->update(['remote_suspended' => true]);
        $this->getJson($url.'&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertSentCount(2);
    }

    public function test_known_remote_profile_does_not_depend_on_webfinger_availability(): void
    {
        $actor = $this->remoteActor('alex', Actor::TYPE_PERSON);
        Http::fake(['*' => Http::response([], 503)]);
        $url = '/rest/v1/search?q=alex@social.example&type=profile';

        $this->getJson($url)->assertOk()->assertJsonPath('profiles.0.personId', $actor->id);
        $this->getJson($url.'&resolve=true')->assertOk()->assertJsonPath('profiles.0.personId', $actor->id);
        Http::assertNothingSent();
    }

    public function test_exact_lookup_respects_domain_blocks_for_cached_profiles(): void
    {
        DomainBlock::query()->create(['domain' => 'social.example']);
        $this->remoteActor('alex', Actor::TYPE_PERSON);
        $feed = $this->remoteActor('news', Actor::TYPE_FEED);
        $feed->update(['domain' => config('openbook.domain')]);
        $this->getJson('/rest/v1/search?q=news@'.$feed->domain.'&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        $this->getJson('/rest/v1/search?q=alex@social.example&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertNothingSent();
    }

    public function test_exact_lookup_finds_active_feeds_on_the_instance_domain(): void
    {
        $feed = $this->remoteActor('news', Actor::TYPE_FEED);
        $feed->update(['domain' => config('openbook.domain'), 'discoverable' => false]);
        $url = '/rest/v1/search?type=profile&resolve=true&q=news@'.$feed->domain;
        $this->getJson($url)->assertOk()->assertJsonPath('profiles.0.personId', $feed->id);
        $feed->update(['status' => Actor::STATUS_SUSPENDED]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertNothingSent();
    }

    public function test_invalid_webfinger_link_fields_return_an_empty_profile_section(): void
    {
        $link = ['rel' => 'self', 'type' => 'application/activity+json', 'href' => 'https://social.example/users/alex'];
        Http::fake(['https://social.example/.well-known/webfinger*' => ['links' => [
            ['type' => ['application/activity+json']] + $link,
            ['rel' => ['self']] + $link,
            ['href' => []] + $link,
        ]]]);
        $this->getJson('/rest/v1/search?q=alex@social.example&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertSentCount(1);
    }

    public function test_explicit_local_lookup_preserves_private_group_visibility(): void
    {
        $owner = $this->createFullAccount('hiddenowner');
        $owner->settings->update(['discoverable' => false]);
        app(CommunityRegistrar::class)->register($owner, ['slug' => 'secretgarden', 'name' => 'Secret', 'is_private' => true]);
        $url = '/rest/v1/search?type=profile&resolve=true&q=';
        $domain = '@'.config('openbook.domain');
        $this->getJson($url.'hiddenowner'.$domain)->assertOk()->assertJsonPath('profiles.0.personId', $owner->actor->id);
        $this->getJson($url.'secretgarden'.$domain)->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertNothingSent();
    }

    public function test_only_explicit_exact_profile_lookups_use_federation(): void
    {
        Http::fake(['*' => Http::response([], 404)]);
        $url = '/rest/v1/search?q=missing@social.example';
        $this->getJson($url.'&resolve=maybe')->assertUnprocessable();
        $this->getJson($url.'&type=profile&resolve=true&after='.fake()->uuid())->assertUnprocessable();
        foreach (['post', 'hashtag'] as $type) {
            $this->getJson($url.'&resolve=true&type='.$type)->assertOk();
        }
        DomainBlock::query()->create(['domain' => 'blocked.example']);
        $this->getJson('/rest/v1/search?q=user@blocked.example&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        foreach (['garden', '@user@', 'https://social.example/@user', 'user@social.example/path'] as $term) {
            $this->getJson('/rest/v1/search?resolve=true&q='.rawurlencode($term))->assertOk();
        }
        Http::assertNothingSent();
        $this->getJson($url.'&resolve=true')->assertOk()->assertJsonCount(0, 'profiles');
        Http::assertSentCount(1);
    }

    public function test_search_includes_all_searchable_profile_types_in_web_search_order(): void
    {
        $person = $this->createFullAccount('garden');
        $person->profile->update(['display_name' => 'Garden Person']);
        $bot = $this->remoteActor('gardenbot', Actor::TYPE_APPLICATION);
        $feed = $this->remoteActor('gardenfeed', Actor::TYPE_FEED);
        $community = app(CommunityRegistrar::class)->register($person, [
            'slug' => 'gardengroup',
            'name' => 'Garden Group',
        ]);

        $response = $this->get('/rest/v1/search?q=garden')->assertOk()->assertJsonCount(4, 'profiles');
        $this->assertSame(
            [$person->actor->id, $bot->id, $feed->id, $community->actor_id],
            array_column($response->json('profiles'), 'personId'),
        );

        $this->get('/rest/v1/search?q=garden&type=profile')->assertOk()->assertExactJson(['profiles' => $response->json('profiles'), 'hasMore' => ['profiles' => false]]);
        $this->get('/rest/v1/search?q='.rawurlencode('@gardenbot@social.example'))->assertOk()
            ->assertExactJson(['hasMore' => ['profiles' => false, 'hashtags' => false, 'posts' => false], 'posts' => [], 'hashtags' => [], 'profiles' => [[
                'personId' => $bot->id,
                'personUsername' => 'gardenbot',
                'personDomain' => 'social.example',
                'personName' => 'Gardenbot', 'personStatus' => 'active',
            ]]]);
        Http::assertNothingSent();
    }

    public function test_search_omits_hidden_profiles_and_posts_from_remotely_suspended_authors(): void
    {
        $hidden = $this->createFullAccount('gardener');
        $hidden->settings->update(['discoverable' => false]);
        $remote = $this->remoteActor('gardenhidden', Actor::TYPE_PERSON);
        $remote->update(['discoverable' => false]);
        $suspended = $this->remoteActor('gardensuspended', Actor::TYPE_PERSON);
        $suspended->update(['remote_suspended' => true]);
        $this->searchPost($suspended, ['body' => 'Garden tour']);
        app(CommunityRegistrar::class)->register($hidden, [
            'slug' => 'gardensecret',
            'name' => 'Garden Secret',
            'is_private' => true,
        ]);

        $this->get('/rest/v1/search?q=garden')->assertOk()->assertExactJson(['profiles' => [], 'hashtags' => [], 'hasMore' => ['profiles' => false, 'hashtags' => false, 'posts' => false], 'posts' => []]);
    }

    public function test_community_avatars_are_loaded_in_a_single_query(): void
    {
        $owner = $this->createFullAccount('communityowner');
        foreach (['gardenalpha', 'gardenbeta', 'gardengamma'] as $slug) {
            $community = app(CommunityRegistrar::class)->register($owner, ['slug' => $slug, 'name' => ucfirst($slug)]);
            $community->actor->update(['icon_url' => 'https://openbook.test/avatars/'.$slug.'.png']);
        }

        DB::enableQueryLog();
        try {
            $response = $this->get('/rest/v1/search?q=garden')->assertOk();
            $communityReads = collect(DB::getQueryLog())->filter(fn (array $entry) => str_starts_with($entry['query'], 'select * from "communities"'));
        } finally {
            DB::disableQueryLog();
        }

        $response->assertJsonCount(3, 'profiles')
            ->assertJsonPath('profiles.0.personAvatar', 'https://openbook.test/avatars/gardenalpha.png')
            ->assertJsonPath('profiles.2.personAvatar', 'https://openbook.test/avatars/gardengamma.png');
        $this->assertCount(1, $communityReads);
    }

    public function test_search_respects_minimum_length_but_ignores_the_web_result_limit(): void
    {
        config(['openbook.search.min_length' => 3, 'openbook.search.per_section' => 1]);
        $first = $this->remoteActor('garden', Actor::TYPE_PERSON);
        $this->remoteActor('gardener', Actor::TYPE_PERSON);

        $this->get('/rest/v1/search?q=garden')->assertOk()->assertJsonCount(2, 'profiles')
            ->assertJsonPath('profiles.0.personId', $first->id);
        foreach (['' => 'q', '?q=%20%20' => 'q', '?q=ab' => 'q', '?q[]=garden' => 'q', '?q=garden&type=person' => 'type'] as $query => $field) {
            $this->get('/rest/v1/search'.$query)->assertUnprocessable()
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 422)
                ->assertJsonStructure(['errors' => [$field]]);
        }
    }

    public function test_search_revalidates_visibility_and_requires_bearer_credentials(): void
    {
        $person = $this->remoteActor('garden', Actor::TYPE_PERSON);
        $url = '/rest/v1/search?q=garden';

        $etag = $this->get($url)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')
            ->assertJsonPath('profiles.0.personId', $person->id)->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->withHeader('If-None-Match', $etag)->get($url)->assertNotModified();

        $person->update(['discoverable' => false]);
        $this->get($url)->assertOk()->assertExactJson(['profiles' => [], 'hashtags' => [], 'hasMore' => ['profiles' => false, 'hashtags' => false, 'posts' => false], 'posts' => []]);
        $this->withoutHeader('Authorization')->get($url)->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer');
    }

    public function test_preview_caps_each_section_independently_and_typed_search_uses_collection_limits(): void
    {
        config(['openbook.search.per_section' => 1500]);
        $viewer = auth('rest')->user()->actor;
        for ($i = 0; $i < 20; $i++) {
            $this->remoteActor('garden'.$i, Actor::TYPE_PERSON);
            Hashtag::create(['name' => 'garden'.$i]);
            $this->searchPost($viewer, ['body' => 'Garden '.$i]);
        }
        Hashtag::create(['name' => 'gardenextra']);
        $this->searchPost($viewer, ['body' => 'Garden extra']);
        $url = '/rest/v1/search?q=garden';
        $this->getJson($url)->assertOk()->assertHeaderMissing('Link')
            ->assertJsonCount(20, 'profiles')->assertJsonCount(20, 'hashtags')->assertJsonCount(20, 'posts')
            ->assertJsonPath('hasMore.profiles', false)->assertJsonPath('hasMore.hashtags', true)
            ->assertJsonPath('hasMore.posts', true);
        foreach (['profile' => 'profiles', 'hashtag' => 'hashtags', 'post' => 'posts'] as $type => $section) {
            $this->getJson($url.'&type='.$type)->assertOk()->assertJsonCount(20, $section)
                ->assertJsonPath('hasMore.'.$section, $type !== 'profile');
        }
        $this->getJson($url.'&type=hashtag&limit=100')->assertOk()->assertJsonCount(21, 'hashtags')
            ->assertJsonPath('hasMore.hashtags', false)->assertHeaderMissing('Link');
    }

    public function test_profile_pages_follow_rank_and_recheck_anchor_visibility(): void
    {
        $exact = $this->remoteActor('garden', Actor::TYPE_PERSON);
        $sameRank = $this->remoteActor('gardenbot', Actor::TYPE_PERSON);
        $prefix = $this->remoteActor('gardens', Actor::TYPE_PERSON);
        $other = $this->remoteActor('agarden', Actor::TYPE_PERSON);
        $url = '/rest/v1/search?q=garden&type=profile&limit=1';
        foreach ([$exact, $sameRank, $prefix] as $actor) {
            $response = $this->getJson($url)->assertOk()->assertJsonPath('profiles.0.personId', $actor->id)
                ->assertJsonPath('hasMore', ['profiles' => true])->assertJsonMissingPath('hashtags');
            $this->assertMatchesRegularExpression('/^<(.+)>; rel="next"$/', $response->headers->get('Link'));
            $url = explode('>', substr($response->headers->get('Link'), 1))[0];
            $this->assertStringContainsString('after='.$actor->id, $url);
        }
        $this->getJson($url)->assertOk()->assertJsonPath('profiles.0.personId', $other->id)
            ->assertJsonPath('hasMore', ['profiles' => false])->assertHeaderMissing('Link');
        $prefix->update(['discoverable' => false]);
        $this->getJson($url)->assertUnprocessable()->assertJsonStructure(['errors' => ['after']]);
    }

    public function test_matching_usernames_on_different_domains_paginate_and_revalidate_the_next_link(): void
    {
        $first = $this->remoteActor('garden', Actor::TYPE_PERSON);
        $second = $this->remoteActor('other', Actor::TYPE_PERSON);
        $second->update(['preferred_username' => 'garden', 'domain' => 'social.example.org']);
        $url = '/rest/v1/search?q=garden%40social.example&type=profile&limit=1';
        $page = $this->getJson($url)->assertOk()->assertJsonPath('profiles.0.personId', $first->id)
            ->assertJsonPath('hasMore.profiles', true)->assertHeader('Link');
        $headers = ['If-None-Match' => $page->headers->get('ETag')];
        $this->getJson($url, $headers)->assertNotModified()->assertHeader('Link', $page->headers->get('Link'));
        $this->getJson($url.'&after='.$first->id)->assertOk()->assertJsonPath('profiles.0.personId', $second->id)
            ->assertJsonPath('hasMore.profiles', false)->assertHeaderMissing('Link');

        $second->update(['discoverable' => false]);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('hasMore.profiles', false)->assertHeaderMissing('Link');
    }

    public function test_invalid_parameters_and_unrelated_anchors_are_rejected(): void
    {
        $other = $this->remoteActor('other', Actor::TYPE_PERSON);
        Hashtag::create(['name' => 'other']);
        foreach (['limit=1', 'after=garden', 'type=profile&limit=101', 'type=hashtag&limit=0',
            'type=profile&after=invalid', 'type=profile&after='.$other->id, 'type=hashtag&after=other',
            'type=hashtag&after[]=garden', 'type=hashtag&after=bad-tag', 'type=hashtag&after=Garden'] as $query) {
            $this->getJson('/rest/v1/search?q=garden&'.$query)->assertUnprocessable();
        }
    }

    public function test_post_search_pages_match_the_web_order_across_ties_titles_and_warnings(): void
    {
        config(['openbook.search.per_section' => 1]);
        $viewer = auth('rest')->user()->actor;
        $remote = $this->remoteActor('author', Actor::TYPE_PERSON);
        $body = $this->searchPost($remote, ['body' => 'Garden diary', 'published_at' => today()->subDays(2),
            'uri' => 'https://social.example/notes/1']);
        $title = $this->searchPost($viewer, ['title' => 'Garden plants']);
        $warning = $this->searchPost($viewer, ['content_warning' => 'Garden spiders', 'sensitive' => true]);
        $url = '/rest/v1/search?q=garden';
        $this->getJson($url)->assertOk()->assertHeaderMissing('Link')
            ->assertJsonCount(3, 'posts')->assertJsonPath('posts.0.postId', $warning->id)
            ->assertJsonPath('hasMore.posts', false)->assertJsonPath('posts.0.postCWText', 'Garden spiders');

        $this->getJson($url.'&type=post&limit=1&after='.$warning->id)->assertOk()
            ->assertJsonPath('posts.0.postId', $title->id)->assertJsonPath('hasMore.posts', true);
        $url .= '&type=post&limit=2';
        $page = $this->getJson($url)->assertOk()->assertJsonMissingPath('profiles')->assertJsonMissingPath('hashtags')
            ->assertJsonCount(2, 'posts')->assertJsonPath('hasMore', ['posts' => true])
            ->assertJsonPath('posts.0.postCW', true)->assertJsonPath('posts.1.postName', 'Garden plants')
            ->assertJsonPath('posts.1.postId', $title->id)->assertHeader('Link');
        $next = explode('>', substr($page->headers->get('Link'), 1))[0];
        $this->getJson($next)->assertOk()->assertHeaderMissing('Link')->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.postId', $body->id)->assertJsonPath('hasMore', ['posts' => false]);
        $title->update(['title' => 'Unrelated']);
        $this->getJson($next)->assertUnprocessable()->assertJsonStructure(['errors' => ['after']]);
    }

    public function test_post_search_respects_indexing_blocks_visibility_and_private_conversations(): void
    {
        $viewer = auth('rest')->user()->actor;
        $author = $this->createFullAccount('writer')->actor;
        $author->update(['indexable' => false]);
        $hidden = $this->searchPost($author);
        $own = $this->searchPost($viewer, ['visibility' => Post::VISIBILITY_FOLLOWERS, 'published_at' => now()]);
        $thread = Conversation::create(['participant_low_id' => $viewer->id, 'participant_high_id' => $author->id]);
        $this->searchPost($viewer, ['conversation_id' => $thread->id, 'visibility' => Post::VISIBILITY_DIRECT]);
        $this->searchPost($viewer, ['status' => Post::STATUS_DELETED]);
        $remote = $this->remoteActor('outsider', Actor::TYPE_PERSON);
        $this->searchPost($remote, ['visibility' => Post::VISIBILITY_UNLISTED]);
        $this->searchPost($remote, ['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $blocked = $this->remoteActor('blocked', Actor::TYPE_PERSON);
        DB::table('actor_blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $blocked->id,
            'activity_uri' => 'https://openbook.test/blocks/1']);
        $this->searchPost($blocked);

        $url = '/rest/v1/search?q=orchid&type=post&limit=1';
        $page = $this->getJson($url)->assertOk()->assertJsonPath('posts.0.postId', $own->id)
            ->assertJsonPath('hasMore.posts', false)->assertHeaderMissing('Link');
        $this->getJson($url.'&after='.$hidden->id)->assertUnprocessable();
        $author->update(['indexable' => true]);
        $this->getJson($url, ['If-None-Match' => $page->headers->get('ETag')])->assertOk()
            ->assertJsonPath('hasMore.posts', true)->assertHeader('Link');
    }

    public function test_private_community_posts_are_excluded_from_results_cursors_and_quotes_for_non_members(): void
    {
        $owner = $this->createFullAccount('groupowner');
        $owner->actor->update(['indexable' => true]);
        $community = app(CommunityRegistrar::class)->register($owner, [
            'slug' => 'privateclub', 'name' => 'Private club', 'is_private' => true,
        ]);
        $hidden = $this->searchPost($owner->actor, ['community_id' => $community->id]);
        $visible = $this->searchPost($owner->actor, ['quoted_post_id' => $hidden->id]);

        $url = '/rest/v1/search?q=orchid&type=post';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.postId', $visible->id)->assertJsonMissingPath('posts.0.postQuotedPost');
        $this->getJson($url.'&after='.$hidden->id)->assertUnprocessable();
    }

    public function test_multiple_matching_remote_attachments_return_one_visible_post_and_no_spurious_next_page(): void
    {
        $actor = $this->remoteActor('photographer', Actor::TYPE_PERSON);
        $post = $this->searchPost($actor, ['uri' => 'https://social.example/notes/42']);
        $hidden = $this->searchPost($actor, ['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $ingester = app(RemoteAttachmentIngester::class);
        $image = ['type' => 'Image', 'mediaType' => 'image/jpeg', 'name' => 'Alpine waterfall'];
        $ingester->sync($post, $actor, ['attachment' => [
            $image + ['url' => 'https://social.example/first.jpg'],
            $image + ['url' => 'https://social.example/second.jpg'],
        ]]);
        $ingester->sync($hidden, $actor, ['attachment' => [$image + ['url' => 'https://social.example/private.jpg']]]);
        $url = '/rest/v1/search?q=waterfall';
        foreach ([$url, $url.'&type=post&limit=1'] as $path) {
            $this->getJson($path)->assertOk()->assertJsonCount(1, 'posts')
                ->assertJsonPath('posts.0.postId', $post->id)->assertJsonPath('hasMore.posts', false)
                ->assertJsonPath('posts.0.postAttachments.1.mediaAltText', 'Alpine waterfall')
                ->assertHeaderMissing('Link');
        }
        $this->getJson($url.'&type=post&after='.$hidden->id)->assertUnprocessable();
        Http::assertNothingSent();
    }

    private function searchPost(Actor $actor, array $attributes = []): Post
    {
        return Post::create($attributes + [
            'actor_id' => $actor->id, 'body' => 'Orchid', 'visibility' => Post::VISIBILITY_PUBLIC,
            'status' => Post::STATUS_PUBLISHED, 'published_at' => today()->subHour(),
        ]);
    }

    private function remoteActor(string $username, string $type): Actor
    {
        return Actor::query()->create([
            'type' => $type,
            'is_local' => false,
            'preferred_username' => $username,
            'domain' => 'social.example',
            'uri' => 'https://social.example/users/'.$username,
            'name' => ucfirst($username),
            'discoverable' => true,
            'status' => Actor::STATUS_ACTIVE,
        ]);
    }
}
