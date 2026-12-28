<?php

namespace Tests\Feature;

use App\Application\Queries\ActorMediaQuery;
use App\Application\Services\ActorBlockManager;
use App\Application\Services\CommunityRegistrar;
use App\Application\Services\FollowManager;
use App\Application\Services\MessageComposer;
use App\Application\Services\PostComposer;
use App\Domain\Accounts\User;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostAttachment;
use App\Infrastructure\Media\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    public function test_bio_is_only_shown_on_posts_and_edit_profile_shares_the_toolbar(): void
    {
        $user = $this->createFullAccount('compactprofile');
        $user->profile->update(['bio' => 'Biography on the default tab', 'links' => [['label' => 'Local extra field', 'value' => 'Local extra value']]]);
        $html = $this->actingAs($user)->get(route('profile.show', $user->username))->assertOk()
            ->assertSee('Biography on the default tab')->assertSee('Local extra field')->assertSee('Local extra value')->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//div[@class="ob-profile-toolbar__actions"]/a[@href="'.route('settings.edit').'"]')->length);
        foreach (['profile.photos', 'profile.collections', 'profile.events'] as $route) {
            $this->get(route($route, $user->username))->assertOk()->assertDontSee('Biography on the default tab')->assertDontSee('Local extra field')->assertDontSee('Local extra value');
        }
    }

    public function test_the_canonical_profile_page_is_reachable(): void
    {
        $user = $this->createFullAccount('profilotest');

        $response = $this->get('/@profilotest');

        $response->assertOk();
        $response->assertSee('profilotest');
        $response->assertSee('@profilotest@'.config('openbook.domain'));
    }

    public function test_the_legacy_users_url_redirects_permanently_to_the_canonical_url(): void
    {
        $this->createFullAccount('vecchiourl');

        $response = $this->get('/users/vecchiourl');

        $response->assertRedirect('/@vecchiourl');
        $response->assertStatus(301);
    }

    public function test_unknown_username_returns_not_found(): void
    {
        $this->get('/@nessunoquiesiste')->assertNotFound();
    }

    public function test_username_lookup_is_case_insensitive_on_the_legacy_route(): void
    {
        $this->createFullAccount('maiuscole');

        $this->get('/users/MAIUSCOLE')->assertRedirect('/@maiuscole');
    }

    public function test_hashtags_in_the_bio_are_rendered_as_links(): void
    {
        $user = $this->createFullAccount('biotag');
        $user->profile->update(['bio' => 'Amo #openbook e le #piante']);

        $response = $this->get('/@biotag');

        $response->assertOk();
        $response->assertSee('class="hashtag"', false);
        $response->assertSee(route('hashtags.show', 'openbook'), false);
        $response->assertSee(route('hashtags.show', 'piante'), false);
        $response->assertDontSee('Amo #openbook e le #piante', false);
    }

    public function test_only_guest_profiles_use_the_wider_single_column(): void
    {
        $user = $this->createFullAccount('wideprofile');
        foreach (['profile.show', 'profile.photos'] as $route) {
            $this->get(route($route, $user->username))->assertOk()
                ->assertSee('ob-shell--guest-profile', false)
                ->assertDontSee('ob-shell--with-sidebars', false);
        }

        $this->get(route('login'))->assertOk()->assertDontSee('ob-shell--guest-profile', false);
        $this->actingAs($user)->get(route('profile.show', $user->username))->assertOk()
            ->assertSee('ob-shell--with-sidebars', false)
            ->assertDontSee('ob-shell--guest-profile', false);
    }

    public function test_reused_media_is_paged_once_by_its_latest_visible_post(): void
    {
        $user = $this->createFullAccount('gallery');
        $viewer = $this->createFullAccount('visitor');
        $first = $this->attachPhoto($user, 'https://cdn.example/a.jpg', 'First', now()->subHours(3));
        $second = $this->attachPhoto($user, 'https://cdn.example/b.jpg', 'Second', now()->subHours(2));
        $private = app(PostComposer::class)->compose($user->actor, [
            'body' => 'Private reuse',
            'visibility' => 'followers',
        ]);
        $message = app(MessageComposer::class)->send($user->actor, $viewer->actor, 'Private chat');
        $mediaId = $first->media()->firstOrFail()->id;
        foreach ([$private, $message] as $post) {
            PostAttachment::query()->create(['post_id' => $post->id, 'media_id' => $mediaId, 'position' => 0]);
        }

        $gallery = app(ActorMediaQuery::class);
        foreach ([null, $viewer->actor, $user->actor] as $actor) {
            $page = $gallery->forActor($user->actor, $actor, 2);
            $this->assertInstanceOf(Paginator::class, $page);
            $this->assertFalse($page->hasMorePages());
            $this->assertNotContains($message->id, $page->getCollection()->flatMap->posts->pluck('id'));
            $this->assertSame(
                $actor === $user->actor ? [$private->id, $second->id] : [$second->id, $first->id],
                $page->getCollection()->map(fn (Media $media) => $media->posts->first()->id)->all()
            );
        }
    }

    public function test_gallery_filters_private_and_deleted_posts_before_pagination_and_respects_blocks(): void
    {
        config(['openbook.profile.photos_per_page' => 1]);
        $owner = $this->createFullAccount('photographer');
        $viewer = $this->createFullAccount('reader');
        $community = app(CommunityRegistrar::class)->register($owner, [
            'name' => 'Private gallery', 'slug' => 'privategallery', 'is_private' => true,
        ]);
        $public = $this->attachPhoto($owner, 'https://cdn.example/public.jpg', 'Public', now()->subHours(3));
        $members = $this->attachPhoto($owner, 'https://cdn.example/members.jpg', 'Members', now()->subHours(2));
        $members->forceFill(['community_id' => $community->id])->save();
        $deleted = $this->attachPhoto($owner, 'https://cdn.example/deleted.jpg', 'Deleted');
        $deleted->forceFill(['status' => Post::STATUS_DELETED])->save();

        $url = route('profile.photos', $owner->username);
        foreach ([null, $viewer] as $visitor) {
            if ($visitor) {
                $this->actingAs($visitor);
            }
            $this->get($url)->assertOk()->assertSee(route('posts.show', $public), false)
                ->assertDontSee('members.jpg')->assertDontSee('deleted.jpg')->assertDontSee('data-next-url');
        }

        $follows = app(FollowManager::class);
        $follows->follow($viewer->actor, $community->actor);
        $follows->accept($community->actor, $viewer->actor);
        $this->get($url)->assertOk()->assertSee(route('posts.show', $members), false)->assertSee('data-next-url');
        $this->get($url.'?page=2')->assertOk()->assertSee(route('posts.show', $public), false);

        app(ActorBlockManager::class)->set($owner->actor, $viewer->actor, true);
        $this->get($url)->assertOk()->assertDontSee('ob-photo-grid')->assertDontSee('data-next-url');
    }

    public function test_the_photos_tab_lists_media_from_the_users_posts(): void
    {
        $user = $this->createFullAccount('fotografo');
        $post = app(PostComposer::class)->compose($user->actor, [
            'body' => 'Una foto al tramonto',
            'visibility' => 'public',
        ]);

        $media = Media::query()->create([
            'actor_id' => $user->actor->id,
            'disk' => 'remote',
            'path' => 'remote/test-photo',
            'remote_url' => 'https://cdn.example/tramonto.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 0,
            'alt_text' => 'Tramonto',
        ]);

        PostAttachment::query()->create([
            'post_id' => $post->id,
            'media_id' => $media->id,
            'position' => 0,
        ]);

        $this->get(route('profile.show', 'fotografo'))
            ->assertOk()
            ->assertSee(__('openbook.profile.tab_photos'))
            ->assertSee(route('profile.photos', 'fotografo'), false);

        $this->get(route('profile.photos', 'fotografo'))
            ->assertOk()
            ->assertSee('ob-photo-grid', false)
            ->assertSee('https://cdn.example/tramonto.jpg', false)
            ->assertSee('Tramonto')
            ->assertSee(route('posts.show', $post), false);
    }

    public function test_the_photos_tab_is_empty_without_attachments(): void
    {
        $this->createFullAccount('senzfoto');

        $this->get(route('profile.photos', 'senzfoto'))
            ->assertOk()
            ->assertSee(__('openbook.profile.no_photos_yet'));
    }

    public function test_the_photos_tab_exposes_infinite_scroll_markup_when_there_are_more_pages(): void
    {
        config(['openbook.profile.photos_per_page' => 2]);

        $user = $this->createFullAccount('fotopages');
        $this->attachPhoto($user, 'https://cdn.example/oldest.jpg', 'Piu vecchia', now()->subMinutes(3));
        $this->attachPhoto($user, 'https://cdn.example/middle.jpg', 'Di mezzo', now()->subMinutes(2));
        $this->attachPhoto($user, 'https://cdn.example/newest.jpg', 'Piu recente', now()->subMinutes(1));

        $response = $this->get(route('profile.photos', 'fotopages'));

        $response->assertOk();
        $response->assertSee('id="ob-photo-grid"', false);
        $response->assertSee('data-infinite-scroll', false);
        $response->assertSee('data-lightbox-group', false);
        $response->assertSee('data-next-url="'.url('/@fotopages/foto?page=2').'"', false);
        $response->assertSee('<noscript>', false);
        $response->assertSee('ob-pagination', false);
        $response->assertSee(__('openbook.profile.infinite_scroll.next'));
        $response->assertSee('https://cdn.example/newest.jpg', false);
        $response->assertSee('https://cdn.example/middle.jpg', false);
        $response->assertDontSee('https://cdn.example/oldest.jpg', false);
        $response->assertDontSee('Pagination Navigation', false);

        $pageTwo = $this->get(route('profile.photos', 'fotopages').'?page=2');
        $pageTwo->assertOk();
        $pageTwo->assertSee('id="ob-photo-grid"', false);
        $pageTwo->assertSee('data-infinite-scroll', false);
        $pageTwo->assertDontSee('data-next-url', false);
        $pageTwo->assertSee('https://cdn.example/oldest.jpg', false);
        $pageTwo->assertDontSee('https://cdn.example/newest.jpg', false);
    }

    public function test_the_photos_tab_has_no_next_page_url_when_every_photo_fits_on_one_page(): void
    {
        $user = $this->createFullAccount('fotouna');
        $this->attachPhoto($user, 'https://cdn.example/unica.jpg', 'Unica');

        $response = $this->get(route('profile.photos', 'fotouna'));

        $response->assertOk();
        $response->assertSee('data-infinite-scroll', false);
        $response->assertDontSee('data-next-url', false);
        $response->assertDontSee('<noscript>', false);
    }

    private function attachPhoto(User $user, string $url, string $alt, ?Carbon $publishedAt = null): Post
    {
        $post = app(PostComposer::class)->compose($user->actor, [
            'body' => $alt,
            'visibility' => 'public',
        ]);

        if ($publishedAt !== null) {
            $post->forceFill(['published_at' => $publishedAt])->save();
        }

        $media = Media::query()->create([
            'actor_id' => $user->actor->id,
            'disk' => 'remote',
            'path' => 'remote/'.md5($url),
            'remote_url' => $url,
            'mime_type' => 'image/jpeg',
            'byte_size' => 0,
            'alt_text' => $alt,
        ]);

        PostAttachment::query()->create([
            'post_id' => $post->id,
            'media_id' => $media->id,
            'position' => 0,
        ]);

        return $post;
    }
}
