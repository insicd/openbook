<?php

namespace Tests\Feature\Rest;

use App\Application\Services\CommunityRegistrar;
use App\Domain\Posts\Hashtag;
use App\Federation\Actors\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        Passport::actingAs($this->createFullAccount('searchviewer'), ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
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
            ->assertExactJson(['hasMore' => ['profiles' => false, 'hashtags' => false], 'hashtags' => [], 'profiles' => [[
                'personId' => $bot->id,
                'personUsername' => 'gardenbot',
                'personDomain' => 'social.example',
                'personName' => 'Gardenbot', 'personStatus' => 'active',
            ]]]);
        Http::assertNothingSent();
    }

    public function test_search_only_exposes_profiles_visible_in_the_web_search(): void
    {
        $hidden = $this->createFullAccount('gardener');
        $hidden->settings->update(['discoverable' => false]);
        $remote = $this->remoteActor('gardenhidden', Actor::TYPE_PERSON);
        $remote->update(['discoverable' => false]);
        $suspended = $this->remoteActor('gardensuspended', Actor::TYPE_PERSON);
        $suspended->update(['remote_suspended' => true]);
        app(CommunityRegistrar::class)->register($hidden, [
            'slug' => 'gardensecret',
            'name' => 'Garden Secret',
            'is_private' => true,
        ]);

        $this->get('/rest/v1/search?q=garden')->assertOk()->assertExactJson(['profiles' => [], 'hashtags' => [], 'hasMore' => ['profiles' => false, 'hashtags' => false]]);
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
            $communityReads = collect(DB::getQueryLog())->filter(fn (array $entry) => str_contains($entry['query'], 'from "communities"'));
        } finally {
            DB::disableQueryLog();
        }

        $response->assertJsonCount(3, 'profiles')
            ->assertJsonPath('profiles.0.personAvatar', 'https://openbook.test/avatars/gardenalpha.png')
            ->assertJsonPath('profiles.2.personAvatar', 'https://openbook.test/avatars/gardengamma.png');
        $this->assertCount(1, $communityReads);
    }

    public function test_search_uses_the_instance_limits_and_validates_query_parameters(): void
    {
        config(['openbook.search.min_length' => 3, 'openbook.search.per_section' => 1]);
        $first = $this->remoteActor('garden', Actor::TYPE_PERSON);
        $this->remoteActor('gardener', Actor::TYPE_PERSON);

        $this->get('/rest/v1/search?q=garden')->assertOk()->assertJsonCount(1, 'profiles')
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
        $this->get($url)->assertOk()->assertExactJson(['profiles' => [], 'hashtags' => [], 'hasMore' => ['profiles' => false, 'hashtags' => false]]);
        $this->withoutHeader('Authorization')->get($url)->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer');
    }

    public function test_preview_caps_each_section_independently_and_typed_search_uses_collection_limits(): void
    {
        config(['openbook.search.per_section' => 1500]);
        for ($i = 0; $i < 25; $i++) {
            $this->remoteActor('garden'.$i, Actor::TYPE_PERSON);
            Hashtag::create(['name' => 'garden'.$i]);
        }
        Hashtag::create(['name' => 'gardenextra']);
        $url = '/rest/v1/search?q=garden';
        $this->getJson($url)->assertOk()->assertHeaderMissing('Link')
            ->assertJsonCount(25, 'profiles')->assertJsonCount(25, 'hashtags')
            ->assertJsonPath('hasMore.profiles', false)->assertJsonPath('hasMore.hashtags', true);
        $this->getJson($url.'&type=profile')->assertOk()->assertJsonCount(20, 'profiles')
            ->assertJsonPath('hasMore.profiles', true)->assertHeader('Link');
        $this->getJson($url.'&type=hashtag&limit=100')->assertOk()->assertJsonCount(26, 'hashtags')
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
