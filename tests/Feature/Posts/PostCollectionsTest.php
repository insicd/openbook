<?php

namespace Tests\Feature\Posts;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\MessageComposer;
use App\Application\Services\PublicWebVisibility;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Infrastructure\Database\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class PostCollectionsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private function postFor(Actor $author, string $body, string $visibility = Post::VISIBILITY_PUBLIC): Post
    {
        return Post::query()->create([
            'actor_id' => $author->id, 'body' => $body, 'visibility' => $visibility,
            'status' => Post::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
    }

    public function test_create_save_and_visibility_change_follow_the_web_flow(): void
    {
        $owner = $this->createFullAccount('collector');
        $post = $this->postFor($owner->actor, 'Saved example');
        $this->actingAs($owner)->get(route('posts.show', $post))->assertOk()
            ->assertSee('data-collection-picker', false);
        $this->get(route('collections.picker', $post), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('name="name"', false)->assertDontSee('<!DOCTYPE', false);
        $this->post(route('collections.store'), ['name' => 'My collection', 'visibility' => 'private', 'post_id' => $post->id])
            ->assertRedirect();
        $collection = Collection::sole();
        $this->assertSame($owner->actor->id, $collection->actor_id);
        $this->assertSame(1, $collection->posts()->count());
        $this->post(route('collections.save', [$collection, $post]))->assertRedirect()->assertSessionHas('status', __('openbook.collections.saved'));
        $this->assertSame(1, $collection->posts()->count());
        $this->get(route('collections.picker', $post))->assertOk()->assertSee('aria-pressed="true"', false)
            ->assertSee('title="'.__('openbook.collections.private_help').'"', false);
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Saved example')
            ->assertSee(__('openbook.collections.private_help'))->assertDontSee(__('openbook.collections.public_help'));
        $this->patch(route('collections.update', $collection), ['visibility' => 'public'])->assertRedirect();
        $this->assertSame('public', $collection->fresh()->visibility);
        $this->get(route('collections.picker', $post))->assertOk()->assertDontSee('ob-collection-option__privacy', false);
        $this->get(route('collections.show', $collection))->assertOk()
            ->assertSee(__('openbook.collections.public_help'))->assertDontSee(__('openbook.collections.private_help'));
        $this->get(route('profile.collections', $owner->username))->assertOk()->assertSee('My collection');
    }

    public function test_owner_can_edit_and_clear_a_markdown_description_without_changing_visibility(): void
    {
        $owner = $this->createFullAccount('descriptionowner');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Described collection', 'visibility' => 'public']);
        $this->assertNull($collection->description);
        $description = "**Reading list** #books @descriptionowner\n\n> A quotation\n\n<strong>Raw HTML</strong>";
        $this->actingAs($owner)->patch(route('collections.update', $collection), ['description' => $description])->assertRedirect();
        $this->assertSame($description, $collection->fresh()->description);
        $this->assertSame('public', $collection->fresh()->visibility);
        $this->get(route('collections.show', $collection))->assertOk()
            ->assertSee('name="description"', false)->assertSee($description)
            ->assertSee('<strong>Reading list</strong>', false)
            ->assertSee('<blockquote>', false)
            ->assertSee('href="'.e(route('hashtags.show', 'books')).'"', false)
            ->assertSee('>@descriptionowner</a>', false)
            ->assertDontSee('<strong>Raw HTML</strong>', false);
        $this->get(route('profile.collections', $owner->username))->assertOk()
            ->assertSeeInOrder(['Described collection', '<strong>Reading list</strong>'], false)
            ->assertSee('href="'.e(route('hashtags.show', 'books')).'"', false)
            ->assertDontSee('<strong>Raw HTML</strong>', false);
        $this->patch(route('collections.update', $collection), ['visibility' => 'private'])->assertRedirect();
        $this->assertSame($description, $collection->fresh()->description);
        $this->patch(route('collections.update', $collection), ['description' => ''])->assertRedirect();
        $this->assertNull($collection->fresh()->description);
        $this->assertSame('private', $collection->fresh()->visibility);
    }

    public function test_description_is_visible_to_visitors_but_only_the_owner_can_modify_it(): void
    {
        $owner = $this->createFullAccount('descriptionauthor');
        $other = $this->createFullAccount('descriptionvisitor');
        $collection = Collection::create([
            'actor_id' => $owner->actor->id, 'name' => 'Description access',
            'visibility' => 'public', 'description' => 'Visible collection description',
        ]);
        $this->get(route('collections.show', $collection))->assertOk()
            ->assertSee('Visible collection description')->assertDontSee('name="description"', false);
        $this->actingAs($other)->patch(route('collections.update', $collection), ['description' => 'Not allowed'])->assertForbidden();
        $this->get(route('profile.collections', $owner->username))->assertOk()
            ->assertSeeInOrder(['Visible collection description', '<p>'.__('openbook.collections.public').'</p>'], false);
        $this->assertSame('Visible collection description', $collection->fresh()->description);
        $collection->update(['visibility' => 'private']);
        $this->get(route('collections.show', $collection))->assertNotFound()->assertDontSee('Visible collection description');
        $this->get(route('profile.collections', $owner->username))->assertOk()->assertDontSee('Visible collection description');
        auth()->forgetGuards();
        $this->patch(route('collections.update', $collection), ['description' => 'Guest'])->assertRedirect(route('login'));
    }

    public function test_description_rejects_invalid_values_and_accepts_the_length_limit(): void
    {
        $owner = $this->createFullAccount('descriptionlimit');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Description limits', 'visibility' => 'private']);
        foreach ([str_repeat('a', 2001), ['not a string']] as $invalid) {
            $this->actingAs($owner)->patch(route('collections.update', $collection), ['description' => $invalid])
                ->assertSessionHasErrors('description');
            $this->assertNull($collection->fresh()->description);
        }
        $description = str_repeat('è', 2000);
        $this->patch(route('collections.update', $collection), ['description' => $description])->assertRedirect();
        $this->assertSame($description, $collection->fresh()->description);
    }

    public function test_removing_a_post_only_turns_off_the_bookmark_after_the_last_collection(): void
    {
        $owner = $this->createFullAccount('removecollector');
        $other = $this->createFullAccount('removeother');
        $post = $this->postFor($owner->actor, 'Removable saved example');
        $collections = collect([$owner, $owner, $other])->map(function ($user) use ($post) {
            $collection = Collection::create(['actor_id' => $user->actor->id, 'name' => 'Saved', 'visibility' => 'private']);
            $collection->posts()->attach($post);

            return $collection;
        });
        $this->actingAs($other)->delete(route('collections.remove', [$collections[0], $post]))->assertForbidden();
        $this->assertSame(1, $collections[0]->posts()->count());
        $this->actingAs($owner)->get(route('collections.picker', $post), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('name="_method" value="DELETE"', false)->assertDontSee('disabled', false);
        $this->delete(route('collections.remove', [$collections[0], $post]))->assertRedirect()
            ->assertSessionHas('status', __('openbook.collections.removed'));
        $this->assertSame(0, $collections[0]->posts()->count());
        $this->get(route('posts.show', $post))->assertOk()
            ->assertViewHas('post', fn (Post $card) => $card->collected_by_viewer === true);
        $this->delete(route('collections.remove', [$collections[1], $post]))->assertRedirect();
        $this->delete(route('collections.remove', [$collections[1], $post]))->assertRedirect();
        $this->get(route('posts.show', $post))->assertOk()
            ->assertViewHas('post', fn (Post $card) => $card->collected_by_viewer === false);
        $this->assertSame(1, $collections[2]->posts()->count());
    }

    public function test_collection_detail_uses_the_owners_profile_and_active_collections_tab(): void
    {
        $owner = $this->createFullAccount('profilecollection');
        $owner->profile->update(['bio' => 'The collection owner biography']);
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Profile collection', 'visibility' => 'public']);
        $collection->posts()->attach($this->postFor($owner->actor, 'Profile saved example'));
        $this->get(route('collections.show', $collection))->assertOk()
            ->assertViewIs('profile.show')->assertViewHas('activeTab', 'collections')
            ->assertViewHas('profileUser', fn ($user) => $user->id === $owner->id)
            ->assertDontSee('The collection owner biography')->assertSee('Profile collection')
            ->assertSee('Profile saved example')->assertSee('ob-profile-tabs__tab is-active', false);
        $this->actingAs($owner)->get(route('collections.show', $collection))->assertOk()
            ->assertSee('collection-visibility', false);
    }

    public function test_bookmark_state_only_counts_the_viewers_collections(): void
    {
        $owner = $this->createFullAccount('bookmarkowner');
        $other = $this->createFullAccount('bookmarkother');
        $post = $this->postFor($owner->actor, 'Bookmark example');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Bookmarks', 'visibility' => 'private']);
        $collection->posts()->attach($post);
        $this->actingAs($owner)->get(route('posts.show', $post))->assertOk()
            ->assertSee('aria-label="'.__('openbook.collections.saved').'"', false)
            ->assertViewHas('post', fn (Post $card) => $card->collected_by_viewer === true);
        $this->actingAs($other)->get(route('posts.show', $post))->assertOk()
            ->assertDontSee('aria-label="'.__('openbook.collections.saved').'"', false)
            ->assertViewHas('post', fn (Post $card) => $card->collected_by_viewer === false);
        Post::annotateViewerState([$post], null);
        $this->assertFalse($post->collected_by_viewer);
    }

    public function test_private_collections_and_mutations_are_owner_only(): void
    {
        $owner = $this->createFullAccount('privateowner');
        $other = $this->createFullAccount('othercollector');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Hidden collection', 'visibility' => 'private']);
        $public = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Visible collection', 'visibility' => 'public']);
        $post = $this->postFor($owner->actor, 'Public example');
        $this->get(route('collections.show', $collection))->assertNotFound();
        $this->get(route('profile.collections', $owner->username))->assertOk()->assertDontSee('Hidden collection')->assertSee('Visible collection');
        $this->get(route('collections.show', $public))->assertOk();
        $this->actingAs($other)->get(route('collections.show', $collection))->assertNotFound();
        $this->patch(route('collections.update', $collection), ['visibility' => 'public'])->assertForbidden();
        $this->post(route('collections.save', [$collection, $post]))->assertForbidden();
        $this->get(route('collections.picker', $post))->assertOk()->assertDontSee('Hidden collection');
        $this->post(route('collections.store'), ['name' => '', 'visibility' => 'followers'])->assertSessionHasErrors(['name', 'visibility']);
    }

    public function test_owner_can_save_readable_nonpublic_posts_but_visitors_only_see_permitted_public_posts(): void
    {
        $owner = $this->createFullAccount('policies');
        $author = $this->createRemoteActor('policy');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Examples', 'visibility' => 'public']);
        $public = $this->postFor($author, 'Public permitted');
        $unlisted = $this->postFor($owner->actor, 'Unlisted saved', Post::VISIBILITY_UNLISTED);
        $followers = $this->postFor($owner->actor, 'Followers saved', Post::VISIBILITY_FOLLOWERS);
        $inaccessible = $this->postFor($author, 'Not readable', Post::VISIBILITY_FOLLOWERS);
        foreach ([$public, $unlisted, $followers] as $post) {
            $this->actingAs($owner)->post(route('collections.save', [$collection, $post]))->assertRedirect();
        }
        $this->post(route('collections.save', [$collection, $inaccessible]))->assertNotFound();
        $this->post(route('collections.store'), ['name' => 'Denied', 'visibility' => 'private', 'post_id' => $inaccessible->id])->assertNotFound();
        $this->assertSame(1, Collection::count());
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Unlisted saved')->assertSee('Followers saved');
        auth()->forgetGuards();
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Public permitted')->assertDontSee('Unlisted saved')->assertDontSee('Followers saved');
        $author->update(['can_collect' => 'nobody']);
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('Public permitted');
        $this->actingAs($owner)->get(route('collections.show', $collection))->assertOk()->assertSee('Public permitted');
        $author->update(['can_collect' => 'followers']);
        auth()->forgetGuards();
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('Public permitted');
        Follow::create(['follower_id' => $owner->actor->id, 'following_id' => $author->id, 'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now()]);
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Public permitted');
        $author->update(['can_collect' => 'everyone']);
        Follow::query()->delete();
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Public permitted');
    }

    public function test_conversation_messages_are_not_saved_or_displayed_as_collection_posts(): void
    {
        $owner = $this->createFullAccount('chatcollector');
        $recipient = $this->createFullAccount('chatrecipient');
        $message = app(MessageComposer::class)->send($owner->actor, $recipient->actor, 'Conversation only');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Private collection', 'visibility' => 'private']);

        $this->actingAs($owner)->get(route('collections.picker', $message))->assertNotFound();
        $this->post(route('collections.save', [$collection, $message]))->assertNotFound();
        $this->post(route('collections.store'), ['name' => 'Rejected', 'visibility' => 'private', 'post_id' => $message->id])->assertNotFound();
        $this->assertSame(0, $collection->posts()->count());
        $this->assertSame(1, Collection::count());

        $collection->posts()->attach($message);
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('Conversation only');
    }

    public function test_public_collection_does_not_expose_private_community_posts(): void
    {
        $owner = $this->createFullAccount('communitycollector');
        $community = app(CommunityRegistrar::class)->register($owner, [
            'slug' => 'collectionprivate', 'name' => 'Private community', 'is_private' => true,
        ]);
        $post = $this->postFor($owner->actor, 'Private community saved');
        $post->update(['community_id' => $community->id]);
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Community examples', 'visibility' => 'public']);
        $this->actingAs($owner)->post(route('collections.save', [$collection, $post]))->assertRedirect();
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Private community saved');
        auth()->forgetGuards();
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('Private community saved');
    }

    public function test_guest_access_respects_the_instance_policy(): void
    {
        $owner = $this->createFullAccount('guestcollections');
        $remote = $this->createRemoteActor('guestremote');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Guest examples', 'visibility' => 'public']);
        $collection->posts()->attach($this->postFor($owner->actor, 'Local saved example'));
        $collection->posts()->attach($this->postFor($remote, 'Remote saved example'));
        SystemSetting::put(PublicWebVisibility::KEY_MODE, 'local');
        $this->get(route('collections.show', $collection))->assertOk()->assertSee('Local saved example')->assertDontSee('Remote saved example');
        SystemSetting::put(PublicWebVisibility::KEY_MODE, 'closed');
        $this->get(route('collections.show', $collection))->assertRedirect(route('login'));
        $this->get(route('profile.collections', $owner->username))->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('collections.show', $collection))->assertOk()->assertSee('Remote saved example');
    }

    public function test_saved_posts_disappear_when_deleted_or_no_longer_readable_and_lists_are_paginated(): void
    {
        $owner = $this->createFullAccount('pages');
        $remote = $this->createRemoteActor('pagesremote');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Pages', 'visibility' => 'public']);
        for ($i = 0; $i < 22; $i++) {
            $post = $this->postFor($remote, 'Page example '.$i);
            $collection->posts()->attach($post);
        }
        $post->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $response = $this->actingAs($owner)->get(route('collections.show', $collection))->assertOk();
        $posts = $response->viewData('posts');
        $this->assertCount(20, $posts);
        $this->assertTrue($posts->hasMorePages());
        $second = $this->get($posts->nextPageUrl())->assertOk()->viewData('posts');
        $this->assertCount(1, $second);
        $this->assertEmpty($posts->getCollection()->pluck('id')->intersect($second->getCollection()->pluck('id')));
        $post->update(['status' => Post::STATUS_DELETED, 'visibility' => Post::VISIBILITY_PUBLIC]);
        $this->get(route('collections.show', $collection))->assertOk()->assertDontSee('Page example 21');
    }
}
