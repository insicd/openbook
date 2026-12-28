<?php

namespace Tests\Feature\Rest;

use App\Application\Services\InstanceSettings;
use App\Application\Services\InstanceUploadLimits;
use App\Domain\Accounts\User;
use App\Infrastructure\Database\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class InstanceTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    private User $viewer;

    private const ICON_DIRECTORY = 'instance-icons/00000000-0000-0000-0000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $this->viewer = $this->createFullAccount('instanceviewer');
        Passport::actingAs($this->viewer, ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
        config(['app.url' => 'https://social.example/', 'openbook.domain' => 'social.example']);
        $this->phpUploadSettings();
        config(['openbook.media.max_size_kb' => 8192, 'openbook.media.max_attachments_per_post' => 4,
            'openbook.media.allowed_mime_types' => ['image/jpeg', 'audio/mpeg', 'image/png'],
            'openbook.media.vips_enabled' => false,
            'openbook.video.allowed_mime_types' => ['video/mp4', 'application/mp4'],
            'openbook.video.enabled' => false, 'openbook.video.max_upload_mb' => 40,
            'openbook.video.max_duration_seconds' => 180]);
    }

    private function phpUploadSettings(array $overrides = []): void
    {
        $ini = array_merge(['file_uploads' => '1', 'max_file_uploads' => '20',
            'upload_max_filesize' => '64M', 'post_max_size' => '128M'], $overrides);
        $limits = $this->getMockBuilder(InstanceUploadLimits::class)->onlyMethods(['phpSetting'])->getMock();
        $limits->method('phpSetting')->willReturnCallback(fn (string $key): string => $ini[$key]);
        $this->app->instance(InstanceUploadLimits::class, $limits);
    }

    private function defaultUploadLimits(): array
    {
        return ['maxAttachmentsPerPost' => 4, 'maxAttachmentBytes' => 8388608,
            'maxVideoAttachmentBytes' => null, 'maxRequestBytes' => 134217728,
            'maxVideoDurationSeconds' => null, 'acceptedImageMimeTypes' => ['image/jpeg', 'image/png'],
            'acceptedAudioMimeTypes' => ['audio/mpeg'], 'acceptedVideoMimeTypes' => []];
    }

    private function defaultCapabilities(): array
    {
        return ['video' => false, 'audio' => true, 'avif' => false, 'hdr' => false,
            'geotagging' => false, 'exif' => true];
    }

    #[DataProvider('uploadLimitCases')]
    public function test_upload_limits_combine_the_instance_and_php_settings(array $ini, bool $videoEnabled, array $expected): void
    {
        $this->phpUploadSettings($ini);
        config(['openbook.video.enabled' => $videoEnabled]);
        $uploads = $expected['maxAttachmentsPerPost'] > 0;
        $video = $uploads && $videoEnabled;
        $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceUploadLimits', $expected + [
                'maxVideoDurationSeconds' => $video ? 180 : null,
                'acceptedImageMimeTypes' => $uploads ? ['image/jpeg', 'image/png'] : [],
                'acceptedAudioMimeTypes' => $uploads ? ['audio/mpeg'] : [],
                'acceptedVideoMimeTypes' => $video ? ['video/mp4', 'application/mp4'] : [],
            ])
            ->assertJsonPath('instanceCapabilities.video', $video)
            ->assertJsonPath('instanceCapabilities.audio', $uploads)
            ->assertJsonPath('instanceCapabilities.exif', $uploads);
    }

    public static function uploadLimitCases(): array
    {
        return [
            'application limits win' => [[], true, ['maxAttachmentsPerPost' => 4, 'maxAttachmentBytes' => 8388608,
                'maxVideoAttachmentBytes' => 41943040, 'maxRequestBytes' => 134217728]],
            'PHP limits win' => [['max_file_uploads' => '2', 'upload_max_filesize' => '2M', 'post_max_size' => '6M'], true,
                ['maxAttachmentsPerPost' => 2, 'maxAttachmentBytes' => 2097152,
                    'maxVideoAttachmentBytes' => 2097152, 'maxRequestBytes' => 6291456]],
            'video is disabled' => [[], false, ['maxAttachmentsPerPost' => 4, 'maxAttachmentBytes' => 8388608,
                'maxVideoAttachmentBytes' => null, 'maxRequestBytes' => 134217728]],
            'unlimited PHP byte limits' => [['upload_max_filesize' => '0', 'post_max_size' => '0'], true,
                ['maxAttachmentsPerPost' => 4, 'maxAttachmentBytes' => 8388608,
                    'maxVideoAttachmentBytes' => 41943040, 'maxRequestBytes' => null]],
            'PHP units and separate request limit' => [['upload_max_filesize' => '1G', 'post_max_size' => '512K'], true,
                ['maxAttachmentsPerPost' => 4, 'maxAttachmentBytes' => 8388608,
                    'maxVideoAttachmentBytes' => 41943040, 'maxRequestBytes' => 524288]],
            'PHP uploads disabled' => [['file_uploads' => 'Off'], true,
                ['maxAttachmentsPerPost' => 0, 'maxAttachmentBytes' => 0,
                    'maxVideoAttachmentBytes' => 0, 'maxRequestBytes' => 134217728]],
            'zero file count disables attachments' => [['max_file_uploads' => '0'], false,
                ['maxAttachmentsPerPost' => 0, 'maxAttachmentBytes' => 8388608,
                    'maxVideoAttachmentBytes' => null, 'maxRequestBytes' => 134217728]],
        ];
    }

    public function test_avif_input_does_not_imply_hdr_and_exif_is_independent_of_account_preferences(): void
    {
        config(['openbook.media.allowed_mime_types' => ['image/avif', 'audio/unknown', 'image/jpeg']]);
        $this->viewer->settings->update(['share_photo_exif' => false]);
        $first = $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceCapabilities.avif', true)
            ->assertJsonPath('instanceCapabilities.hdr', false)
            ->assertJsonPath('instanceCapabilities.exif', true)
            ->assertJsonPath('instanceCapabilities.audio', false)
            ->assertJsonPath('instanceUploadLimits.acceptedAudioMimeTypes', [])
            ->assertJsonPath('instanceUploadLimits.acceptedImageMimeTypes', ['image/avif', 'image/jpeg']);
        $this->viewer->settings->update(['share_photo_exif' => true]);
        $this->withHeader('If-None-Match', $first->headers->get('ETag'))->getJson('/rest/v1/instance')->assertNotModified();
    }

    public function test_capabilities_and_video_duration_follow_admin_changes_and_invalidate_the_etag(): void
    {
        $settings = app(InstanceSettings::class);
        $first = $this->getJson('/rest/v1/instance')->assertOk();
        $settings->update([InstanceSettings::KEY_VIPS_ENABLED => true]);
        $hdr = $this->withHeader('If-None-Match', $first->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceCapabilities.hdr', true)
            ->assertJsonPath('instanceCapabilities.avif', true)
            ->assertJsonPath('instanceUploadLimits.acceptedImageMimeTypes', ['image/jpeg', 'image/png', 'image/avif']);
        SystemSetting::put(InstanceSettings::KEY_LOCATIONS_CATALOG_READY, '1');
        $geo = $this->withHeader('If-None-Match', $hdr->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceCapabilities.geotagging', true);
        SystemSetting::put(InstanceSettings::KEY_VIDEO_ENABLED, '1');
        $video = $this->withHeader('If-None-Match', $geo->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceCapabilities.video', true);
        SystemSetting::put(InstanceSettings::KEY_VIDEO_MAX_DURATION_SECONDS, '45');
        $this->withHeader('If-None-Match', $video->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceUploadLimits.maxVideoDurationSeconds', 45);
        Http::assertNothingSent();
    }

    public function test_disabling_uploads_hides_all_attachment_capabilities_but_keeps_geotagging(): void
    {
        app(InstanceSettings::class)->update([
            InstanceSettings::KEY_VIPS_ENABLED => true,
            InstanceSettings::KEY_VIDEO_ENABLED => true,
        ]);
        SystemSetting::put(InstanceSettings::KEY_LOCATIONS_CATALOG_READY, '1');
        $enabled = $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceCapabilities', [
                'video' => true, 'audio' => true, 'avif' => true,
                'hdr' => true, 'geotagging' => true, 'exif' => true,
            ]);

        $this->phpUploadSettings(['max_file_uploads' => '0']);
        $this->withHeader('If-None-Match', $enabled->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceCapabilities', [
                'video' => false, 'audio' => false, 'avif' => false,
                'hdr' => false, 'geotagging' => true, 'exif' => false,
            ])
            ->assertJsonPath('instanceUploadLimits.maxVideoDurationSeconds', null)
            ->assertJsonPath('instanceUploadLimits.acceptedImageMimeTypes', [])
            ->assertJsonPath('instanceUploadLimits.acceptedAudioMimeTypes', [])
            ->assertJsonPath('instanceUploadLimits.acceptedVideoMimeTypes', []);
    }

    public function test_administrator_overrides_and_php_limit_changes_invalidate_the_etag(): void
    {
        $first = $this->getJson('/rest/v1/instance')->assertOk();
        $etag = $first->headers->get('ETag');
        foreach ([InstanceSettings::KEY_MEDIA_MAX_ATTACHMENTS => '2', InstanceSettings::KEY_MEDIA_MAX_SIZE_KB => '1024',
            InstanceSettings::KEY_VIDEO_ENABLED => '1', InstanceSettings::KEY_VIDEO_MAX_UPLOAD_MB => '16'] as $key => $value) {
            SystemSetting::put($key, $value);
            $changed = $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertOk();
            $this->assertNotSame($etag, $changed->headers->get('ETag'));
            $etag = $changed->headers->get('ETag');
        }
        $changed->assertJsonPath('instanceUploadLimits.maxAttachmentsPerPost', 2)
            ->assertJsonPath('instanceUploadLimits.maxAttachmentBytes', 1048576)
            ->assertJsonPath('instanceUploadLimits.maxVideoAttachmentBytes', 16777216);
        $this->phpUploadSettings(['post_max_size' => '32M']);
        $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceUploadLimits.maxRequestBytes', 33554432);
    }

    public function test_configured_metadata_uses_instance_settings_and_does_not_reflect_request_host(): void
    {
        config(['app.name' => 'Bootstrap name']);
        SystemSetting::put(InstanceSettings::KEY_SITE_NAME, 'Example Social');
        SystemSetting::put(InstanceSettings::KEY_SITE_DESCRIPTION, '  A friendly instance.  ');
        SystemSetting::put(InstanceSettings::KEY_CONTACT_EMAIL, '  contact@example.test  ');
        SystemSetting::put(InstanceSettings::KEY_PRIVACY_POLICY, 'Privacy policy');
        SystemSetting::put(InstanceSettings::KEY_INSTANCE_RULES, 'Rules');
        SystemSetting::put(InstanceSettings::KEY_INSTANCE_ICON_DIR, self::ICON_DIRECTORY);
        config(['filesystems.disks.public.url' => '/storage']);
        Storage::forgetDisk('public');
        $this->withHeader('Host', 'untrusted.example')->getJson('/rest/v1/instance')->assertOk()->assertExactJson([
            'instanceName' => 'Example Social', 'instanceDomain' => 'social.example',
            'instanceUrl' => 'https://social.example', 'instanceDescription' => 'A friendly instance.',
            'instanceContactEmail' => 'contact@example.test',
            'instancePrivacyPolicyUrl' => 'https://social.example/privacy',
            'instanceRulesUrl' => 'https://social.example/regole',
            'instanceCapabilities' => $this->defaultCapabilities(),
            'instanceSoftware' => 'OpenBook', 'instanceVersion' => config('openbook.version'),
            'instanceUploadLimits' => $this->defaultUploadLimits(),
            'instanceIcon' => 'https://social.example/storage/'.self::ICON_DIRECTORY.'/icon-512.png',
        ])->assertHeader('Content-Type', 'application/json');
        Http::assertNothingSent();
    }

    public function test_defaults_and_missing_icon_are_explicit_without_statistics_or_private_settings(): void
    {
        config(['app.name' => 'Fallback Social']);
        SystemSetting::put(InstanceSettings::KEY_CONTACT_EMAIL, '  ');
        SystemSetting::put(InstanceSettings::KEY_PRIVACY_POLICY, '  ');
        SystemSetting::put('cron_token', 'not-a-real-secret');
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->getJson('/rest/v1/instance')->assertOk()->assertExactJson([
            'instanceName' => 'Fallback Social', 'instanceDomain' => 'social.example',
            'instanceUrl' => 'https://social.example', 'instanceDescription' => '',
            'instanceCapabilities' => $this->defaultCapabilities(),
            'instanceSoftware' => 'OpenBook', 'instanceVersion' => config('openbook.version'),
            'instanceUploadLimits' => $this->defaultUploadLimits(),
        ]);
        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/\b(count|sum|avg)\s*\(/i', $sql);
        }
        Http::assertNothingSent();
    }

    public function test_an_absolute_icon_storage_url_is_preserved(): void
    {
        SystemSetting::put(InstanceSettings::KEY_INSTANCE_ICON_DIR, self::ICON_DIRECTORY);
        config(['filesystems.disks.public.url' => 'https://cdn.example/assets']);
        Storage::forgetDisk('public');
        $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceIcon', 'https://cdn.example/assets/'.self::ICON_DIRECTORY.'/icon-512.png');
    }

    public function test_public_contact_is_a_person_reference_without_private_email_and_tracks_eligibility(): void
    {
        $admin = $this->createFullAccount('support', ['is_admin' => true]);
        SystemSetting::put(InstanceSettings::KEY_CONTACT_ACCOUNT_ID, $admin->id);
        $response = $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonMissingPath('instanceContactEmail')
            ->assertDontSee($admin->email)
            ->assertJsonPath('instanceContactPerson.personId', $admin->actor->id)
            ->assertJsonPath('instanceContactPerson.personUsername', 'support')
            ->assertJsonPath('instanceContactPerson.personStatus', 'active');

        $admin->actor->update(['status' => 'suspended']);
        $this->withHeader('If-None-Match', $response->headers->get('ETag'))
            ->getJson('/rest/v1/instance')->assertOk()->assertJsonMissingPath('instanceContactPerson');

        SystemSetting::put(InstanceSettings::KEY_CONTACT_ACCOUNT_ID, $this->viewer->id);
        $this->getJson('/rest/v1/instance')->assertOk()->assertJsonMissingPath('instanceContactPerson');
    }

    public function test_private_cache_revalidation_tracks_changes_to_every_exposed_setting(): void
    {
        $first = $this->getJson('/rest/v1/instance')->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language');
        $this->assertTrue($first->headers->hasCacheControlDirective('private'));
        $this->assertTrue($first->headers->hasCacheControlDirective('no-cache'));
        $first->assertHeaderMissing('Last-Modified');
        $etag = $first->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertStatus(304)->assertContent('');
        foreach ([InstanceSettings::KEY_SITE_NAME => 'New name', InstanceSettings::KEY_SITE_DESCRIPTION => 'New description',
            InstanceSettings::KEY_CONTACT_EMAIL => 'help@example.test', InstanceSettings::KEY_PRIVACY_POLICY => 'Privacy',
            InstanceSettings::KEY_INSTANCE_RULES => 'Rules',
            InstanceSettings::KEY_INSTANCE_ICON_DIR => self::ICON_DIRECTORY] as $key => $value) {
            SystemSetting::put($key, $value);
            $changed = $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertOk();
            $this->assertNotSame($etag, $changed->headers->get('ETag'));
            $etag = $changed->headers->get('ETag');
        }
        SystemSetting::put(InstanceSettings::KEY_INSTANCE_ICON_DIR, null);
        $withoutIcon = $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertOk()->assertJsonMissingPath('instanceIcon');
        $etag = $withoutIcon->headers->get('ETag');
        foreach (['app.url' => 'https://new.example/openbook/', 'openbook.domain' => 'new.example'] as $key => $value) {
            config([$key => $value]);
            $changed = $this->withHeader('If-None-Match', $etag)->getJson('/rest/v1/instance')->assertOk();
            $this->assertNotSame($etag, $changed->headers->get('ETag'));
            $etag = $changed->headers->get('ETag');
        }
        $changed->assertJsonPath('instancePrivacyPolicyUrl', 'https://new.example/openbook/privacy')
            ->assertJsonPath('instanceRulesUrl', 'https://new.example/openbook/regole');
    }

    public function test_software_version_is_independent_of_site_branding_and_invalidates_the_etag(): void
    {
        config(['openbook.version' => '26.48.rc1', 'openbook.release_label' => '26.48.rc1 - Example']);
        SystemSetting::put(InstanceSettings::KEY_SITE_NAME, 'Example Social');
        $first = $this->getJson('/rest/v1/instance')->assertOk()
            ->assertJsonPath('instanceName', 'Example Social')
            ->assertJsonPath('instanceSoftware', 'OpenBook')
            ->assertJsonPath('instanceVersion', '26.48.rc1');

        config(['openbook.version' => '26.48']);
        $this->withHeader('If-None-Match', $first->headers->get('ETag'))->getJson('/rest/v1/instance')
            ->assertOk()->assertJsonPath('instanceVersion', '26.48');
    }

    public function test_authentication_and_scope_checks_precede_304(): void
    {
        $etag = $this->getJson('/rest/v1/instance')->assertOk()->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)->withoutHeader('Authorization')
            ->getJson('/rest/v1/instance')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $this->withToken('test-token');
        Passport::actingAs($this->viewer, [], 'rest');
        $this->getJson('/rest/v1/instance')->assertForbidden();
        Passport::actingAs($this->viewer, ['api'], 'rest');
        $this->viewer->actor->update(['status' => 'suspended']);
        $this->getJson('/rest/v1/instance')->assertForbidden()->assertJsonPath('status', 403);
    }

    public function test_authenticated_instance_metadata_is_available_in_production(): void
    {
        $this->app->instance('env', 'production');
        $this->getJson('/rest/v1/instance')->assertOk()->assertJsonStructure(['instanceName', 'instanceDomain', 'instanceUrl']);
    }
}
