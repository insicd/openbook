<?php

namespace Tests\Feature\Rest;

use App\Application\Services\PostComposer;
use App\Domain\Posts\Hashtag;
use App\Federation\Actors\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class HashtagTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    private Actor $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $user = $this->createFullAccount('tagviewer');
        $this->viewer = $user->actor;
        Passport::actingAs($user, ['api'], 'rest');
        $this->withToken('test-token');
    }

    public function test_detail_requires_a_known_tag_and_revalidates_viewer_state(): void
    {
        $url = '/rest/v1/hashtags/%23Foto';
        $this->getJson($url)->assertNotFound();
        $this->getJson('/rest/v1/hashtags/bad-tag')->assertNotFound();
        $this->assertDatabaseCount('hashtags', 0);
        Hashtag::create(['name' => 'foto']);
        $etag = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')
            ->assertExactJson(['hashtagName' => 'foto', 'followStatus' => 'none'])->headers->get('ETag');
        $this->getJson($url, ['If-None-Match' => $etag])->assertStatus(304);
        $this->putJson($url.'/follow')->assertCreated();
        $this->getJson($url, ['If-None-Match' => $etag])->assertOk()
            ->assertExactJson(['hashtagName' => 'foto', 'followStatus' => 'accepted']);
        Hashtag::create(['name' => 'trending']);
        $this->getJson('/rest/v1/hashtags/%23trending')->assertOk()->assertJsonPath('hashtagName', 'trending');
        $this->getJson('/rest/v1/hashtags/trending')->assertOk()->assertExactJson([]);
        $this->getJson('/rest/v1/hashtags')->assertNotFound();
    }

    public function test_followed_tags_are_private_sorted_and_paginated_even_without_posts(): void
    {
        $url = '/rest/v1/me/hashtags';
        $this->createFullAccount('another')->actor->followedHashtags()->attach(Hashtag::create(['name' => 'abc']));
        $this->getJson($url)->assertExactJson([]);
        foreach (['zeta', 'beta', 'alfa'] as $name) {
            $this->putJson('/rest/v1/hashtags/'.$name.'/follow')->assertCreated();
        }
        $first = $this->getJson($url.'?limit=2')->assertOk()->assertExactJson([
            ['hashtagName' => 'alfa', 'followStatus' => 'accepted'],
            ['hashtagName' => 'beta', 'followStatus' => 'accepted'],
        ])->assertHeader('Link', '<'.url($url).'?limit=2&after=beta>; rel="next"');
        $this->getJson($url.'?limit=2', ['If-None-Match' => $first->headers->get('ETag')])->assertStatus(304);
        $this->getJson($url.'?limit=2&after=beta')->assertOk()->assertHeaderMissing('Link')
            ->assertExactJson([['hashtagName' => 'zeta', 'followStatus' => 'accepted']]);
        $this->deleteJson('/rest/v1/hashtags/beta/follow')->assertNoContent();
        foreach (['after=beta', 'after=abc', 'after=bad-tag', 'limit=101', 'direction=desc', 'page=1'] as $invalid) {
            $this->getJson($url.'?'.$invalid)->assertUnprocessable();
        }
    }

    public function test_search_groups_tags_and_prioritizes_exact_matches_with_personal_state(): void
    {
        config(['openbook.search.per_section' => 2]);
        foreach (['afoto', 'foto', 'fotografia'] as $name) {
            Hashtag::create(['name' => $name]);
        }
        $this->putJson('/rest/v1/hashtags/foto/follow')->assertCreated();
        $tags = [
            ['hashtagName' => 'foto', 'followStatus' => 'accepted'],
            ['hashtagName' => 'afoto', 'followStatus' => 'none'],
            ['hashtagName' => 'fotografia', 'followStatus' => 'none'],
        ];
        $url = '/rest/v1/search?q=%23Foto';
        $this->getJson($url)->assertOk()->assertExactJson(['profiles' => [], 'hashtags' => $tags, 'posts' => [], 'hasMore' => ['profiles' => false, 'hashtags' => false, 'posts' => false]])->assertHeaderMissing('Link');
        $this->getJson($url.'&type=hashtag&limit=1')->assertOk()
            ->assertExactJson(['hashtags' => [$tags[0]], 'hasMore' => ['hashtags' => true]])
            ->assertHeader('Link', '<'.url('/rest/v1/search').'?limit=1&q=%23Foto&type=hashtag&after=foto>; rel="next"');
        $this->getJson($url.'&type=hashtag&limit=2&after=foto')->assertOk()->assertHeaderMissing('Link')
            ->assertExactJson(['hashtags' => [$tags[1], $tags[2]], 'hasMore' => ['hashtags' => false]]);
        $this->getJson($url.'&type=profile')->assertOk()->assertExactJson(['profiles' => [], 'hasMore' => ['profiles' => false]]);
        $this->getJson('/rest/v1/search?q=missing&type=hashtag')->assertOk()->assertExactJson(['hashtags' => [], 'hasMore' => ['hashtags' => false]]);
    }

    public function test_trending_uses_web_counts_window_and_order_and_revalidates_for_another_viewer(): void
    {
        config(['openbook.hashtags.trending_days' => 2]);
        $composer = app(PostComposer::class);
        $this->travel(-3)->days();
        $composer->compose($this->viewer, ['body' => '#old', 'visibility' => 'public']);
        $this->travelBack();
        $composer->compose($this->viewer, ['body' => '#sole #alba', 'visibility' => 'public']);
        $composer->compose($this->viewer, ['body' => '#sole', 'visibility' => 'unlisted']);
        $this->putJson('/rest/v1/hashtags/sole/follow')->assertCreated();
        $url = '/rest/v1/hashtags/trending';
        $etag = $this->getJson($url)->assertOk()->assertExactJson([
            ['hashtagName' => 'sole', 'followStatus' => 'accepted', 'hashtagUsageCount' => 2],
            ['hashtagName' => 'alba', 'followStatus' => 'none', 'hashtagUsageCount' => 1],
        ])->headers->get('ETag');
        Passport::actingAs($this->createFullAccount('other'), ['api'], 'rest');
        $this->getJson($url, ['If-None-Match' => $etag])->assertOk()->assertJsonPath('0.followStatus', 'none');
    }

    public function test_bearer_is_required_before_conditional_reads(): void
    {
        $this->withoutToken();
        foreach (['hashtags/foto', 'hashtags/trending', 'me/hashtags', 'search?q=foto&type=hashtag'] as $path) {
            $this->getJson('/rest/v1/'.$path, ['If-None-Match' => '*'])->assertUnauthorized();
        }
    }
}
