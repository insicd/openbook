<?php

namespace Tests\Feature\Collections;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\PublicWebVisibility;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Infrastructure\Database\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class CollectionActorsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    public function test_profile_menu_uses_the_shared_picker_to_create_add_and_remove_an_actor(): void
    {
        $owner = $this->createFullAccount('collector');
        $profile = $this->createFullAccount('collected');
        $actor = $profile->actor;
        $picker = route('collections.actors.picker', $actor);
        $this->actingAs($owner)->get(route('profile.show', $profile->username))
            ->assertOk()->assertSee($picker)->assertSee(__('openbook.collections.add_actor'))
            ->assertDontSee(__('openbook.collections.actor_bookmarked'));
        $this->get($picker, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertViewIs('collections._picker')->assertSee('name="actor_id"', false);
        $this->post(route('collections.store'), ['name' => 'People', 'visibility' => 'private', 'actor_id' => $actor->id])->assertRedirect();
        $collection = Collection::sole();
        $this->assertSame($actor->id, $collection->actors()->sole()->id);
        $this->get($picker)->assertOk()->assertSee('aria-pressed="true"', false)
            ->assertSee('title="'.__('openbook.collections.private_help').'"', false);
        $this->get(route('profile.show', $profile->username))->assertSee(__('openbook.collections.actor_bookmarked'));
        $this->post(route('collections.actors.save', [$collection, $actor]))->assertRedirect();
        $this->assertSame(1, $collection->actors()->count());
        $this->delete(route('collections.actors.remove', [$collection, $actor]))->assertRedirect();
        $this->assertSame(0, $collection->actors()->count());
        $this->get(route('profile.show', $profile->username))->assertDontSee(__('openbook.collections.actor_bookmarked'));
    }

    public function test_public_collection_shows_profiles_above_posts_with_the_viewers_follow_state(): void
    {
        $owner = $this->createFullAccount('collector');
        $viewer = $this->createFullAccount('viewer');
        $followed = $this->createFullAccount('followed');
        $pending = $this->createFullAccount('pending');
        $remote = $this->createRemoteActor('remoteprofile');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Mix', 'visibility' => 'public']);
        $collection->actors()->attach([$followed->actor->id, $pending->actor->id, $remote->id]);
        $collection->posts()->create([
            'actor_id' => $owner->actor->id, 'body' => 'Post shown below the profiles',
            'visibility' => Post::VISIBILITY_PUBLIC, 'status' => Post::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        foreach ([$followed->actor->id => Follow::STATUS_ACCEPTED, $pending->actor->id => Follow::STATUS_PENDING] as $id => $status) {
            Follow::create(['follower_id' => $viewer->actor->id, 'following_id' => $id, 'status' => $status, 'requested_at' => now()]);
        }
        $url = route('collections.show', $collection);
        $this->actingAs($viewer)->get($url)->assertOk()
            ->assertSeeInOrder(['@remoteprofile@'.$remote->domain, 'Post shown below the profiles'])
            ->assertSee('>'.__('openbook.follow.already_following').'</button>', false)->assertSee(__('openbook.follow.requested'))
            ->assertSee('action="'.route('actors.follow', $remote).'"', false)
            ->assertDontSee('action="'.route('actors.follow', $followed->actor).'"', false)
            ->assertDontSee('action="'.route('actors.follow', $pending->actor).'"', false);
        auth()->forgetGuards();
        SystemSetting::put(PublicWebVisibility::KEY_MODE, PublicWebVisibility::LOCAL);
        $this->get($url)->assertOk()->assertSee('@followed@'.config('openbook.domain'))
            ->assertDontSee('@remoteprofile@'.$remote->domain)->assertDontSee('>'.__('openbook.follow.already_following').'</button>', false);
    }

    public function test_actor_collection_writes_require_ownership_and_only_visible_profiles_are_listed(): void
    {
        $owner = $this->createFullAccount('collector');
        $viewer = $this->createFullAccount('viewer');
        $actor = $this->createRemoteActor('collected');
        $privateGroup = app(CommunityRegistrar::class)->register($owner, ['name' => 'Private group', 'slug' => 'privategroup', 'is_private' => true])->actor;
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'People', 'visibility' => 'private']);
        $collection->actors()->attach($actor);
        $this->actingAs($viewer)->get(route('collections.show', $collection))->assertNotFound();
        $this->post(route('collections.actors.save', [$collection, $viewer->actor]))->assertForbidden();
        $this->delete(route('collections.actors.remove', [$collection, $actor]))->assertForbidden();
        $this->actingAs($owner)->post(route('collections.actors.save', [$collection, $privateGroup]))->assertNotFound();
        $this->get(route('collections.actors.picker', $privateGroup))->assertNotFound();
        $this->post(route('collections.store'), ['name' => 'Rejected', 'visibility' => 'public', 'actor_id' => $privateGroup->id])->assertNotFound();
        $this->assertSame(1, Collection::count());
        $this->get(route('collections.show', $collection))->assertSee('@collected@'.$actor->domain);
        $actor->update(['remote_suspended' => true]);
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('@collected@'.$actor->domain);
        $this->delete(route('collections.actors.remove', [$collection, $actor]))->assertRedirect();
        $this->assertSame(0, $collection->actors()->count());
    }
}
