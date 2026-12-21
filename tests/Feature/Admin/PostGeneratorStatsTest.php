<?php

namespace Tests\Feature\Admin;

use App\Domain\Communities\Community;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class PostGeneratorStatsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private function publish(Actor $actor, array $generator, array $attributes = []): void
    {
        $post = Post::create($attributes + [
            'actor_id' => $actor->id, 'body' => 'Body excluded from statistics',
            'visibility' => 'public', 'status' => 'published', 'published_at' => now(),
        ]);
        if ($generator !== []) {
            $post->generator()->create($generator);
        }
    }

    public function test_only_administrators_can_see_the_page_and_navigation_link(): void
    {
        $url = route('admin.generators.index');
        $this->get($url)->assertRedirect(route('login'));
        $user = $this->createFullAccount('statsreader');
        $this->actingAs($user)->get($url)->assertForbidden();
        $user->forceFill(['is_moderator' => true])->save();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();
        $user->forceFill(['is_admin' => true])->save();
        $this->get(route('admin.dashboard'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee(__('openbook.admin.generators.empty'));
        $this->getJson($url.'?days=365&group=invalid')->assertUnprocessable()->assertJsonValidationErrors(['days', 'group']);
    }

    public function test_counts_by_application_platform_and_version_respect_author_origin_and_time(): void
    {
        $this->freezeSecond();
        $admin = $this->createFullAccount('statsadmin');
        $admin->forceFill(['is_admin' => true])->save();
        $remote = $this->createRemoteActor('publisher');
        $app = ['software' => 'ImagoBook', 'platform' => 'iOS', 'version' => '0.1'];
        $this->publish($admin->actor, $app);
        $this->publish($remote, $app);
        $this->publish($remote, ['version' => '0.2'] + $app, ['published_at' => now()->subDays(10)]);
        $this->publish($admin->actor, ['software' => 'Other'], ['published_at' => now()->subDays(31)]);
        $this->publish($remote, ['platform' => 'iOS']);
        $url = route('admin.generators.index');
        $response = $this->actingAs($admin)->get($url)->assertOk()->assertSee('ImagoBook')
            ->assertDontSee('Other')->assertDontSee('Body excluded from statistics');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $rows = $response->viewData('rows');
        $this->assertCount(2, $rows);
        $this->assertSame('ImagoBook', $rows->first()->software);
        $this->assertEquals(3, $rows->first()->total);
        $this->assertEquals(1, $rows->first()->local_count);
        $this->assertNull($rows->last()->software);

        $platforms = $this->get($url.'?group=platform')->assertOk()->viewData('rows');
        $this->assertSame('iOS', $platforms->sole()->platform);
        $this->assertEquals(4, $platforms->sole()->total);
        $versions = $this->get($url.'?group=version&days=7')->assertOk()->assertSee('0.1')->viewData('rows');
        $this->assertCount(2, $versions);
        $this->assertSame('0.1', $versions->first()->version);
        $this->assertEquals(2, $versions->first()->total);
        $this->get($url.'?days=90&group=version')->assertOk()->assertSee('Other')->assertSee('0.2');
    }

    public function test_ineligible_posts_are_excluded_and_client_values_are_escaped(): void
    {
        $admin = $this->createFullAccount('appstats');
        $admin->forceFill(['is_admin' => true])->save();
        config(['openbook.moderation.hide_content_warnings_from_world' => true]);
        $suspended = $this->createRemoteActor('suspended', 'remote.example', ['remote_suspended' => true]);
        $this->publish($suspended, ['software' => 'ExcludedApp']);
        $private = Community::create(['actor_id' => $this->createRemoteActor('privategroup', 'group.example', ['type' => 'group'])->id,
            'owner_user_id' => $admin->id, 'slug' => 'privategroup', 'is_private' => true]);
        foreach ([['visibility' => 'direct'], ['visibility' => 'followers'], ['visibility' => 'unlisted'],
            ['community_id' => $private->id], ['status' => 'deleted'], ['content_warning' => 'Hidden'],
            ['published_at' => now()->addDay()]] as $attributes) {
            $this->publish($admin->actor, ['software' => 'ExcludedApp'], $attributes);
        }
        $this->publish($admin->actor, []);
        $this->publish($admin->actor, ['software' => '<App>', 'platform' => 'A & B', 'version' => '<build>']);
        $rows = $this->actingAs($admin)->get(route('admin.generators.index', ['group' => 'version']))
            ->assertOk()->assertDontSee('ExcludedApp')->assertSee('<App>')->assertSee('A & B')
            ->assertSee('<build>')->assertDontSee('<build>', false)->viewData('rows');
        $this->assertEquals(1, $rows->sole()->total);
    }

    public function test_paging_preserves_the_period_and_group_with_stable_ties(): void
    {
        $admin = $this->createFullAccount('pagingadmin');
        $admin->forceFill(['is_admin' => true])->save();
        foreach (range(26, 1) as $i) {
            $this->publish($admin->actor, ['platform' => sprintf('OS%02d', $i)]);
        }
        $rows = $this->actingAs($admin)->get(route('admin.generators.index', ['group' => 'platform', 'days' => 7]))
            ->assertOk()->assertSee('OS01')->assertDontSee('OS26')->viewData('rows');
        $this->assertCount(25, $rows);
        $this->get($rows->nextPageUrl())->assertOk()->assertSee('OS26')->assertDontSee('OS25')
            ->assertViewHas('days', 7)->assertViewHas('group', 'platform');
    }
}
