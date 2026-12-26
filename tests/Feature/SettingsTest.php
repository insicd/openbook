<?php

namespace Tests\Feature;

use App\Application\Services\FollowManager;
use App\Domain\SocialGraph\Follow;
use App\Jobs\Federation\DeliverActivityJob;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    public function test_a_guest_cannot_view_the_settings_page(): void
    {
        $response = $this->get('/impostazioni');

        $response->assertRedirect(route('login'));
    }

    public function test_an_authenticated_user_can_view_the_settings_page(): void
    {
        $user = $this->createFullAccount('alice');

        $response = $this->actingAs($user)->get('/impostazioni');

        $response->assertOk();
        $response->assertSee(__('openbook.settings.title'));
    }

    public function test_settings_tabs_show_only_the_fields_for_the_selected_section(): void
    {
        $user = $this->createFullAccount('alice');
        $sections = [
            'profile' => ['settings-display-name', ['settings-locale', 'settings-alias', 'migration-destination', 'push-notification-settings']],
            'account' => ['settings-locale', ['settings-display-name', 'settings-alias', 'migration-destination', 'push-notification-settings']],
            'notifications' => ['push-notification-settings', ['settings-display-name', 'settings-locale', 'settings-alias', 'migration-destination']],
            'migration' => ['settings-alias', ['settings-display-name', 'settings-locale', 'push-notification-settings', 'following-csv']],
            'import_export' => ['following-csv', ['settings-display-name', 'settings-locale', 'settings-alias', 'push-notification-settings']],
        ];

        foreach ($sections as $tab => [$field, $absent]) {
            $response = $this->actingAs($user)->get(route('settings.edit', ['tab' => $tab]));
            $response->assertOk()->assertViewHas('activeTab', $tab)
                ->assertSee('id="'.$field.'"', false)
                ->assertSee('aria-current="page"', false);
            foreach ($absent as $name) {
                $response->assertDontSee('id="'.$name.'"', false);
            }
            foreach (['tab_profile', 'tab_account', 'tab_notifications', 'tab_migration', 'tab_import_export'] as $label) {
                $response->assertSee(__('openbook.settings.'.$label));
            }
        }
        $this->get(route('settings.edit', ['tab' => 'migration']))->assertSee('name="destination"', false);
    }

    public function test_migration_examples_are_localized_consistently_and_use_the_instance_name(): void
    {
        config(['app.name' => 'Punk Kitchen']);
        $user = $this->createFullAccount('alice');

        foreach (['it' => 'nome@example.org', 'en' => 'name@example.org', 'fi' => 'nimi@example.org'] as $locale => $example) {
            $user->settings->update(['locale' => $locale]);
            $response = $this->actingAs($user->fresh())->get(route('settings.edit', ['tab' => 'migration']));
            $response->assertOk()
                ->assertSee(__('openbook.settings.alias_help', ['app' => 'Punk Kitchen'], $locale))
                ->assertSee(__('openbook.settings.migration_help', ['app' => 'Punk Kitchen'], $locale))
                ->assertSee(__('openbook.settings.alias_input_help', ['example' => $example, 'max' => 10], $locale))
                ->assertSee(__('openbook.settings.migration_input_help', ['example' => $example], $locale));
            $this->assertSame(2, substr_count($response->getContent(), 'placeholder="'.$example.'"'));
            $response->assertDontSee(':app')->assertDontSee(':example');
        }
    }

    public function test_only_the_notifications_tab_loads_the_browser_notification_controls_and_script(): void
    {
        $user = $this->createFullAccount('alice');
        $this->actingAs($user)->get(route('settings.edit', ['tab' => 'notifications']))->assertOk()
            ->assertSee('data-push-enable', false)->assertSee('data-push-disable', false)
            ->assertSee('assets/js/push-notifications.js', false)
            ->assertDontSee('settings-account-form', false)
            ->assertSeeInOrder([
                __('openbook.settings.tab_profile'), __('openbook.settings.tab_account'),
                __('openbook.settings.tab_notifications'), __('openbook.settings.tab_migration'),
            ]);
        $this->get(route('settings.edit', ['tab' => 'account']))->assertOk()
            ->assertDontSee('data-push-enable', false)->assertDontSee('assets/js/push-notifications.js', false);
    }

    public function test_the_profile_tab_is_the_default_and_handles_unknown_tab_values(): void
    {
        $user = $this->createFullAccount('alice');
        $this->actingAs($user)->get(route('settings.edit'))->assertOk()->assertViewHas('activeTab', 'profile');
        $this->get(route('settings.edit', ['tab' => 'unknown']))->assertOk()->assertViewHas('activeTab', 'profile');
        $this->get(route('settings.edit', ['tab' => ['account']]))->assertOk()->assertViewHas('activeTab', 'profile');
    }

    public function test_account_and_privacy_cards_share_one_form_with_accessible_choices(): void
    {
        $user = $this->createFullAccount('alice');
        $response = $this->actingAs($user)->get(route('settings.edit', ['tab' => 'account']))->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $form = $page->getElementById('settings-account-form');
        $this->assertCount(2, $form->querySelectorAll('section.ob-card'));
        $this->assertCount(1, $form->querySelectorAll('button[type="submit"]'));
        $this->assertNotNull($form->querySelector('[aria-labelledby="settings-account-title"] #settings-timezone'));
        $this->assertNotNull($form->querySelector('[aria-labelledby="settings-privacy-title"] #settings-visibility'));
        foreach (['account' => ['delete', 'settings.account.delete'], 'privacy' => ['blocks', 'blocks.index']] as $section => [$id, $route]) {
            $link = $form->querySelector('[aria-labelledby="settings-'.$section.'-title"] #settings-'.$id);
            $this->assertSame(route($route), $link->getAttribute('href'));
            $this->assertSame('settings-'.$id.'-help', $link->getAttribute('aria-describedby'));
        }
        foreach ($form->querySelectorAll('input[type="checkbox"]') as $choice) {
            $this->assertNotNull($form->querySelector('label[for="'.$choice->id.'"]'));
        }
        $this->assertSame('settings-exif-help', $page->getElementById('settings-share_photo_exif')->getAttribute('aria-describedby'));
        foreach ($form->querySelectorAll('[aria-describedby]') as $control) {
            $this->assertNotNull($page->getElementById($control->getAttribute('aria-describedby')));
        }
    }

    public function test_account_validation_returns_to_the_account_tab_with_errors_and_entered_values(): void
    {
        $user = $this->createFullAccount('alice');
        $response = $this->actingAs($user)->from(route('settings.edit', ['tab' => 'profile']))
            ->put(route('settings.account.update'), [
                'locale' => 'it', 'timezone' => 'Invalid/Zone', 'default_post_visibility' => 'followers',
                'discoverable' => '0', 'manually_approves_followers' => '1',
            ]);
        $response->assertRedirect(route('settings.edit', ['tab' => 'account']))->assertSessionHasErrors('timezone');
        $form = $this->get($response->headers->get('Location'))->assertOk()->assertViewHas('activeTab', 'account')
            ->assertSee('ob-field__error', false)->assertSee('value="followers" selected', false);
        $page = HTMLDocument::createFromString($form->getContent(), LIBXML_NOERROR);
        $this->assertFalse($page->getElementById('settings-discoverable')->hasAttribute('checked'));
        $this->assertTrue($page->getElementById('settings-manually_approves_followers')->hasAttribute('checked'));
    }

    public function test_profile_validation_returns_to_the_profile_tab_with_entered_values(): void
    {
        $user = $this->createFullAccount('alice');
        $response = $this->actingAs($user)->from(route('settings.edit', ['tab' => 'account']))
            ->put(route('settings.profile.update'), ['display_name' => '', 'bio' => 'Unsaved biography']);
        $response->assertRedirect(route('settings.edit'))->assertSessionHasErrors('display_name');
        $this->get($response->headers->get('Location'))->assertOk()->assertViewHas('activeTab', 'profile')
            ->assertSee('Unsaved biography')->assertSee('ob-field__error', false);
    }

    #[DataProvider('emailVerificationStates')]
    public function test_a_user_can_update_their_display_name_bio_and_links(bool $verified): void
    {
        $user = $this->createFullAccount('alice');
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        $response = $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice Wonderland',
            'bio' => 'Curiouser and curiouser.',
            'links' => [
                ['label' => 'Sito', 'url' => 'https://example.test'],
                ['label' => '', 'url' => ''],
            ],
        ]);

        $response->assertRedirect(route('settings.edit'));

        $response->assertSessionHas('status', __('openbook.settings.profile_updated'));
        $this->get(route('settings.edit'))->assertOk()
            ->assertSee(__('openbook.settings.profile_updated'));

        $user->profile->refresh();
        $this->assertSame('Alice Wonderland', $user->profile->display_name);
        $this->assertSame('Curiouser and curiouser.', $user->profile->bio);
        $this->assertSame([['label' => 'Sito', 'value' => 'https://example.test']], $user->profile->links);
    }

    public function test_updating_the_display_name_also_updates_the_federated_actor_name(): void
    {
        $user = $this->createFullAccount('alice');

        $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice Wonderland',
        ]);

        $this->assertSame('Alice Wonderland', $user->actor->fresh()->name);
    }

    public function test_updating_the_profile_notifies_remote_followers_with_an_update_activity(): void
    {
        Queue::fake();
        $user = $this->createFullAccount('alice');
        $remoteFollower = $this->createRemoteActor('marco');
        app(FollowManager::class)->follow($remoteFollower, $user->actor);

        $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice Wonderland',
            'bio' => 'Nuova biografia.',
        ]);

        Queue::assertPushed(DeliverActivityJob::class, function (DeliverActivityJob $job) use ($user, $remoteFollower): bool {
            return $job->inboxUrl === $remoteFollower->endpoints->shared_inbox
                && $job->signingActorId === $user->actor->id
                && $job->activity['type'] === 'Update'
                && $job->activity['object']['type'] === 'Person'
                && $job->activity['object']['name'] === 'Alice Wonderland';
        });
    }

    public function test_profile_link_changes_and_removal_are_federated_to_remote_followers(): void
    {
        Queue::fake();
        $user = $this->createFullAccount('alice');
        $remoteFollower = $this->createRemoteActor('marco');
        app(FollowManager::class)->follow($remoteFollower, $user->actor);
        $user->profile->update(['links' => [['label' => 'Vecchio', 'url' => 'https://old.example.test']]]);

        $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice',
            'links' => [['label' => 'Sito', 'url' => 'https://new.example.test']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'));

        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'
            && $job->activity['object']['attachment'] === [[
                'type' => 'PropertyValue',
                'name' => 'Sito',
                'value' => '<a href="https://new.example.test" rel="me nofollow noopener" target="_blank">https://new.example.test</a>',
            ]]);

        Queue::fake();
        $this->actingAs($user->fresh())->put(route('settings.profile.update'), [
            'display_name' => 'Alice',
            'links' => [],
        ])->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'));

        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'
            && $job->activity['object']['attachment'] === []);
        $this->get('/users/alice', ['Accept' => 'application/activity+json'])
            ->assertOk()->assertJsonPath('attachment', []);
    }

    #[DataProvider('emailVerificationStates')]
    public function test_a_user_can_upload_an_avatar_and_the_previous_one_is_removed(bool $verified): void
    {
        Storage::fake('public');
        $user = $this->createFullAccount('alice');
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice',
            'avatar' => UploadedFile::fake()->image('avatar.jpg', 800, 800),
        ]);

        $user->profile->refresh();
        $firstPath = $user->profile->avatar_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice',
            'avatar' => UploadedFile::fake()->image('avatar2.jpg', 800, 800),
        ]);

        $user->profile->refresh();
        $this->assertNotSame($firstPath, $user->profile->avatar_path);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($user->profile->avatar_path);
    }

    public function test_it_rejects_a_non_image_file_as_avatar(): void
    {
        Storage::fake('public');
        $user = $this->createFullAccount('alice');

        $response = $this->actingAs($user)->put(route('settings.profile.update'), [
            'display_name' => 'Alice',
            'avatar' => UploadedFile::fake()->create('script.php', 5, 'application/x-httpd-php'),
        ]);

        $response->assertSessionHasErrors('avatar');
        $this->assertNull($user->profile->fresh()->avatar_path);
    }

    #[DataProvider('emailVerificationStates')]
    public function test_a_user_can_update_their_interface_language(bool $verified): void
    {
        $user = $this->createFullAccount('alice');
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        $response = $this->actingAs($user)->put(route('settings.account.update'), [
            'locale' => 'en',
            'default_post_visibility' => 'public',
        ]);

        $response->assertRedirect(route('settings.edit', ['tab' => 'account']));
        $this->assertSame('en', $user->settings->fresh()->locale);

        $response = $this->actingAs($user)->get(route('settings.edit', ['tab' => 'account']));
        $response->assertSee(__('openbook.settings.title', [], 'en'));
    }

    public function test_a_user_can_change_their_default_post_visibility(): void
    {
        $user = $this->createFullAccount('alice');

        $this->actingAs($user)->put(route('settings.account.update'), [
            'locale' => 'it',
            'default_post_visibility' => 'followers',
        ]);

        $this->assertSame('followers', $user->settings->fresh()->default_post_visibility);

        $response = $this->actingAs($user)->get(route('feed.index'));
        $response->assertSeeInOrder([
            'data-mark="strong"',
            'data-mark="em"',
            'data-mark="strike"',
            'data-mark="code"',
            'data-emoji-target="composer-body"',
            'class="ob-composer__visibility"',
            'name="visibility"',
            '>Tutti</option>',
            '>Tutti (fuori da Mondo)</option>',
            'value="followers" selected',
            '>Solo menzionati</option>',
            'data-composer-body',
            'data-composer-toggle="composer-panel-media"',
            'data-composer-toggle="composer-panel-poll"',
            'data-composer-toggle="composer-panel-title"',
            'data-composer-toggle="composer-panel-cw"',
        ], false)->assertDontSee('panel-visibility', false)
            ->assertDontSee('ob-composer__tip', false);
        $this->assertSame(1, substr_count($response->getContent(), 'vendor/composer/editor.min.js'));
    }

    public function test_post_visibility_labels_match_in_settings_and_composer_in_each_language(): void
    {
        $user = $this->createFullAccount('alice');
        $labels = [
            'it' => ['Tutti', 'Tutti (fuori da Mondo)', 'Solo follower', 'Solo menzionati'],
            'en' => ['Everyone', 'Everyone (not in World)', 'Followers only', 'Mentioned people only'],
            'fi' => ['Kaikille', 'Kaikille (ei Maailmassa)', 'Vain seuraajille', 'Vain mainituille'],
        ];

        foreach ($labels as $locale => $expected) {
            $user->settings->update(['locale' => $locale]);
            $response = $this->actingAs($user->fresh())->get(route('settings.edit', ['tab' => 'account']))->assertOk();
            $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);

            foreach (['settings-visibility', 'modal_composer-visibility'] as $id) {
                $actual = [];
                foreach ($page->getElementById($id)->querySelectorAll('option') as $option) {
                    $actual[$option->getAttribute('value')] = trim($option->textContent);
                }
                $this->assertSame(array_combine(['public', 'unlisted', 'followers', 'direct'], $expected), $actual, "$locale $id");
            }
        }
    }

    public function test_enabling_the_protected_account_option_makes_new_follow_requests_pending(): void
    {
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');

        $this->actingAs($alice)->put(route('settings.account.update'), [
            'locale' => 'it',
            'default_post_visibility' => 'public',
            'manually_approves_followers' => '1',
        ]);

        $this->assertTrue($alice->actor->fresh()->manually_approves_followers);
        $this->assertTrue($alice->settings->fresh()->manually_approves_followers);

        $follow = app(FollowManager::class)->follow($bob->actor, $alice->actor->fresh());

        $this->assertTrue($follow->status === Follow::STATUS_PENDING);
    }

    public function test_changing_the_protected_account_option_notifies_remote_followers_with_an_update_activity(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $remoteFollower = $this->createRemoteActor('marco');
        app(FollowManager::class)->follow($remoteFollower, $alice->actor);

        $this->actingAs($alice)->put(route('settings.account.update'), [
            'locale' => 'it',
            'default_post_visibility' => 'public',
            'manually_approves_followers' => '1',
        ]);

        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'
            && $job->activity['object']['manuallyApprovesFollowers'] === true);
    }

    public function test_changing_discoverable_or_indexable_notifies_remote_followers_with_an_update_activity(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $remoteFollower = $this->createRemoteActor('marco');
        app(FollowManager::class)->follow($remoteFollower, $alice->actor);

        $this->actingAs($alice)->put(route('settings.account.update'), [
            'locale' => 'it',
            'default_post_visibility' => 'public',
            'discoverable' => '1',
            'indexable' => '1',
        ]);

        $this->assertTrue($alice->settings->fresh()->indexable);
        $this->assertTrue($alice->actor->fresh()->indexable);

        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'
            && $job->activity['object']['discoverable'] === true
            && $job->activity['object']['indexable'] === true);
    }

    public function test_changing_only_local_preferences_does_not_notify_remote_followers(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $remoteFollower = $this->createRemoteActor('marco');
        app(FollowManager::class)->follow($remoteFollower, $alice->actor);

        $this->actingAs($alice)->put(route('settings.account.update'), [
            'locale' => 'en',
            'default_post_visibility' => 'followers',
            'discoverable' => '1',
        ]);

        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    public function test_disabling_discoverable_removes_the_account_from_suggestions(): void
    {
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');

        $this->actingAs($bob)->put(route('settings.account.update'), [
            'locale' => 'it',
            'default_post_visibility' => 'public',
            'discoverable' => '0',
        ]);

        $this->assertFalse($bob->settings->fresh()->discoverable);

        $response = $this->actingAs($alice)->get(route('feed.index'));
        $response->assertDontSee($bob->actor->fresh()->displayName());
    }

    public function test_photo_exif_preference_is_local_and_requires_an_explicit_choice(): void
    {
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        app(FollowManager::class)->follow($this->createRemoteActor('marco'), $alice->actor);
        Queue::fake();
        $settings = $alice->settings;
        $this->assertFalse($settings->share_photo_exif);
        $account = $settings->only(['locale', 'default_post_visibility', 'discoverable', 'indexable', 'manually_approves_followers']);
        $url = route('settings.account.update');
        $this->actingAs($alice);
        foreach (['1', '0'] as $value) {
            $this->put($url, $account + ['share_photo_exif' => $value])->assertSessionHasNoErrors();
            $this->assertSame((bool) $value, $settings->refresh()->share_photo_exif);
            $this->assertFalse($bob->settings->fresh()->share_photo_exif);

            $response = $this->get(route('settings.edit', ['tab' => 'account']))->assertOk()
                ->assertSee(__('openbook.settings.share_photo_exif_label'));
            $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
            $checkbox = $page->querySelector('input[type="checkbox"][name="share_photo_exif"]');
            $this->assertSame((bool) $value, $checkbox->hasAttribute('checked'));

            // A form opened before the new setting was introduced has no such field.
            $this->put($url, $account)->assertSessionHasNoErrors();
            $this->assertSame((bool) $value, $settings->refresh()->share_photo_exif);
        }
        $this->put($url, $account + ['share_photo_exif' => 'yes'])->assertSessionHasErrors('share_photo_exif');
        $this->assertFalse($settings->refresh()->share_photo_exif);
        $response = $this->get(route('settings.edit', ['tab' => 'account']))->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertFalse($page->getElementById('settings-share_photo_exif')->hasAttribute('checked'));
        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    public function test_settings_page_exposes_indexable_consent(): void
    {
        $user = $this->createFullAccount('alice');

        $this->actingAs($user)->get(route('settings.edit', ['tab' => 'account']))
            ->assertOk()
            ->assertSee(__('openbook.settings.indexable_label'));
    }
}
