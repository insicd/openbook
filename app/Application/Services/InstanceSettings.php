<?php

namespace App\Application\Services;

use App\Domain\Accounts\User;
use App\Infrastructure\Appearance\CustomCssSanitizer;
use App\Infrastructure\Database\SystemSetting;
use App\Infrastructure\Locations\GeoNamesCityImporter;
use App\Infrastructure\Media\AssetStorage;
use App\Infrastructure\Media\AttachmentImageFormats;
use App\Infrastructure\Media\HomeBackgroundUploader;
use App\Infrastructure\Media\InstanceIconUploader;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Impostazioni istanza gestibili dal pannello admin: source of truth in
 * {@see SystemSetting}. I valori in .env/config restano default di bootstrap
 * (installazione); a runtime {@see applyToRuntimeConfig()} applica gli override
 * salvati in DB. Il pannello admin non scrive mai su .env.
 */
final class InstanceSettings
{
    public const KEY_SITE_NAME = 'site_name';

    public const KEY_SITE_DESCRIPTION = 'site_description';

    public const KEY_CONTACT_EMAIL = 'contact_email';

    public const KEY_CONTACT_ACCOUNT_ID = 'contact_account_id';

    public const KEY_REGISTRATION_OPEN = 'registration_open';

    public const KEY_INSTANCE_RULES = 'instance_rules';

    public const KEY_PRIVACY_POLICY = 'privacy_policy';

    public const KEY_POST_MAX_LENGTH = 'post_max_length';

    public const KEY_COMMENT_MAX_LENGTH = 'comment_max_length';

    public const KEY_MEDIA_MAX_SIZE_KB = 'media_max_size_kb';

    public const KEY_MEDIA_MAX_ATTACHMENTS = 'media_max_attachments';

    public const KEY_VIPS_ENABLED = 'vips_enabled';

    public const KEY_VIPS_PATH = 'vips_path';

    public const KEY_VIDEO_ENABLED = 'video_enabled';

    public const KEY_VIDEO_FFMPEG_PATH = 'video_ffmpeg_path';

    public const KEY_VIDEO_FFPROBE_PATH = 'video_ffprobe_path';

    public const KEY_VIDEO_MAX_UPLOAD_MB = 'video_max_upload_mb';

    public const KEY_VIDEO_PASSTHROUGH_MAX_MB = 'video_passthrough_max_mb';

    public const KEY_VIDEO_MAX_DURATION_SECONDS = 'video_max_duration_seconds';

    public const KEY_VIDEO_MAX_DIMENSION = 'video_max_dimension';

    public const KEY_VIDEO_MAX_FRAME_RATE = 'video_max_frame_rate';

    public const KEY_TRENDING_DAYS = 'trending_days';

    public const KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS = 'remote_post_pertinent_retention_days';

    public const KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS = 'remote_post_non_pertinent_retention_days';

    public const KEY_SHOW_HOME_STAFF = 'show_home_staff';

    public const KEY_WORLD_HIDE_CONTENT_WARNINGS = 'world_hide_content_warnings';

    public const KEY_FORCED_CONTENT_WARNING_HASHTAGS = 'forced_content_warning_hashtags';

    public const KEY_INSTANCE_ICON_DIR = 'instance_icon_dir';

    public const KEY_HOME_BACKGROUND_DIR = 'home_background_dir';

    public const KEY_CUSTOM_CSS = 'custom_css';

    public const KEY_GUEST_HOME_FEED = 'guest_home_feed';

    public const KEY_LOCATIONS_CATALOG_READY = GeoNamesCityImporter::READY_SETTING_KEY;

    public const CUSTOM_CSS_MAX_LENGTH = 50000;

    public const FORCED_CONTENT_WARNING_HASHTAGS_MAX = 100;

    /**
     * Favicon di default (SVG inline) usata finche' l'amministratore non
     * carica un'icona personalizzata.
     */
    public const DEFAULT_FAVICON_HREF = "data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='20' fill='%231877f2'/><text x='50' y='68' font-size='56' text-anchor='middle' fill='white' font-family='system-ui,sans-serif' font-weight='700'>O</text></svg>";

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CustomCssSanitizer $cssSanitizer,
    ) {}

    /**
     * Applica i valori salvati in DB sopra la config runtime (dopo installazione).
     */
    public function applyToRuntimeConfig(): void
    {
        if (! config('openbook.installed')) {
            return;
        }

        $siteName = SystemSetting::get(self::KEY_SITE_NAME);
        if (filled($siteName)) {
            Config::set('app.name', $siteName);
        }

        $registration = SystemSetting::get(self::KEY_REGISTRATION_OPEN);
        if ($registration !== null) {
            Config::set('openbook.registration.open', filter_var($registration, FILTER_VALIDATE_BOOLEAN));
        }

        $this->applyIntSetting(self::KEY_POST_MAX_LENGTH, 'openbook.posts.max_length');
        $this->applyIntSetting(self::KEY_COMMENT_MAX_LENGTH, 'openbook.comments.max_length');
        $this->applyIntSetting(self::KEY_MEDIA_MAX_SIZE_KB, 'openbook.media.max_size_kb');
        $this->applyIntSetting(self::KEY_MEDIA_MAX_ATTACHMENTS, 'openbook.media.max_attachments_per_post');
        $this->applyImageSettings();
        Config::set('openbook.video.enabled', $this->videoEnabled());
        Config::set('openbook.video.ffmpeg_path', $this->videoFfmpegPath());
        Config::set('openbook.video.ffprobe_path', $this->videoFfprobePath());
        $this->applyIntSetting(self::KEY_VIDEO_MAX_UPLOAD_MB, 'openbook.video.max_upload_mb');
        $this->applyIntSetting(self::KEY_VIDEO_PASSTHROUGH_MAX_MB, 'openbook.video.passthrough_max_mb');
        $this->applyIntSetting(self::KEY_VIDEO_MAX_DURATION_SECONDS, 'openbook.video.max_duration_seconds');
        $this->applyIntSetting(self::KEY_VIDEO_MAX_DIMENSION, 'openbook.video.max_dimension');
        $this->applyIntSetting(self::KEY_VIDEO_MAX_FRAME_RATE, 'openbook.video.max_frame_rate');
        $this->applyIntSetting(self::KEY_TRENDING_DAYS, 'openbook.hashtags.trending_days');
        Config::set('openbook.moderation.hide_content_warnings_from_world', $this->worldHidesContentWarnings());
        Config::set('openbook.moderation.forced_content_warning_hashtags', $this->forcedContentWarningHashtags());
        Config::set('openbook.locations.catalog_ready', $this->locationsCatalogReady());
    }

    public function siteName(): string
    {
        return SystemSetting::get(self::KEY_SITE_NAME) ?: (string) config('app.name');
    }

    public function siteDescription(): string
    {
        return trim((string) (SystemSetting::get(self::KEY_SITE_DESCRIPTION) ?? ''));
    }

    public function contactEmail(): string
    {
        return trim((string) (SystemSetting::get(self::KEY_CONTACT_EMAIL) ?? ''));
    }

    public function contactAccountId(): ?string
    {
        return SystemSetting::get(self::KEY_CONTACT_ACCOUNT_ID) ?: null;
    }

    public function contactAccount(): ?User
    {
        $id = $this->contactAccountId();

        return $id === null ? null : User::query()
            ->whereKey($id)
            ->where('status', User::STATUS_ACTIVE)
            ->where('is_admin', true)
            ->whereHas('actor')
            ->with(['profile', 'actor'])
            ->first();
    }

    public function registrationOpen(): bool
    {
        $stored = SystemSetting::get(self::KEY_REGISTRATION_OPEN);

        if ($stored === null) {
            return (bool) config('openbook.registration.open');
        }

        return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
    }

    public function instanceRules(): string
    {
        return (string) (SystemSetting::get(self::KEY_INSTANCE_RULES) ?? '');
    }

    public function privacyPolicy(): string
    {
        return (string) (SystemSetting::get(self::KEY_PRIVACY_POLICY) ?? '');
    }

    public function postMaxLength(): int
    {
        return $this->intSetting(self::KEY_POST_MAX_LENGTH, (int) config('openbook.posts.max_length'));
    }

    public function commentMaxLength(): int
    {
        return $this->intSetting(self::KEY_COMMENT_MAX_LENGTH, (int) config('openbook.comments.max_length', 2000));
    }

    public function mediaMaxSizeKb(): int
    {
        return $this->intSetting(self::KEY_MEDIA_MAX_SIZE_KB, (int) config('openbook.media.max_size_kb'));
    }

    public function mediaMaxAttachments(): int
    {
        return $this->intSetting(self::KEY_MEDIA_MAX_ATTACHMENTS, (int) config('openbook.media.max_attachments_per_post'));
    }

    public function applyImageSettings(): void
    {
        $enabled = $this->vipsEnabled();
        Config::set('openbook.media.vips_path', $this->vipsPath());
        if ($enabled !== config('openbook.media.vips_enabled')) {
            Config::set('openbook.media.vips_enabled', $enabled);
            AttachmentImageFormats::refreshUploadTypes();
        }
    }

    public function vipsEnabled(): bool
    {
        return SystemSetting::getBool(self::KEY_VIPS_ENABLED, (bool) config('openbook.media.vips_enabled', false));
    }

    public function vipsPath(): string
    {
        return SystemSetting::get(self::KEY_VIPS_PATH) ?: (string) config('openbook.media.vips_path', 'vips');
    }

    public function videoEnabled(): bool
    {
        return SystemSetting::getBool(self::KEY_VIDEO_ENABLED, (bool) config('openbook.video.enabled', false));
    }

    public function videoFfmpegPath(): string
    {
        return SystemSetting::get(self::KEY_VIDEO_FFMPEG_PATH) ?: (string) config('openbook.video.ffmpeg_path', 'ffmpeg');
    }

    public function videoFfprobePath(): string
    {
        return SystemSetting::get(self::KEY_VIDEO_FFPROBE_PATH) ?: (string) config('openbook.video.ffprobe_path', 'ffprobe');
    }

    /** @return array{max_upload_mb: int, passthrough_max_mb: int, max_duration_seconds: int, max_dimension: int, max_frame_rate: int} */
    public function videoLimits(): array
    {
        return [
            'max_upload_mb' => $this->intSetting(self::KEY_VIDEO_MAX_UPLOAD_MB, (int) config('openbook.video.max_upload_mb', 40)),
            'passthrough_max_mb' => $this->intSetting(self::KEY_VIDEO_PASSTHROUGH_MAX_MB, (int) config('openbook.video.passthrough_max_mb', 8)),
            'max_duration_seconds' => $this->intSetting(self::KEY_VIDEO_MAX_DURATION_SECONDS, (int) config('openbook.video.max_duration_seconds', 180)),
            'max_dimension' => $this->intSetting(self::KEY_VIDEO_MAX_DIMENSION, (int) config('openbook.video.max_dimension', 1080)),
            'max_frame_rate' => $this->intSetting(self::KEY_VIDEO_MAX_FRAME_RATE, (int) config('openbook.video.max_frame_rate', 60)),
        ];
    }

    public function remotePostPertinentRetentionDays(): int
    {
        return max(0, $this->intSetting(self::KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS, 0));
    }

    public function remotePostNonPertinentRetentionDays(): int
    {
        return max(0, $this->intSetting(self::KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS, 0));
    }

    /**
     * Giorni considerati per gli hashtag in tendenza (sidebar e pagina).
     * Default 7 se la chiave non e' ancora in DB.
     */
    public function trendingDays(): int
    {
        return max(1, $this->intSetting(
            self::KEY_TRENDING_DAYS,
            (int) config('openbook.hashtags.trending_days', 7),
        ));
    }

    public function locationsCatalogReady(): bool
    {
        return SystemSetting::getBool(self::KEY_LOCATIONS_CATALOG_READY, false);
    }

    /**
     * Blocco "Amministrazione" sulla home guest (elenco admin/moderatori).
     * Default true: comportamento storico se la chiave non e' ancora in DB.
     */
    public function showHomeStaff(): bool
    {
        $stored = SystemSetting::get(self::KEY_SHOW_HOME_STAFF);

        if ($stored === null) {
            return true;
        }

        return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
    }

    public function worldHidesContentWarnings(): bool
    {
        return SystemSetting::getBool(self::KEY_WORLD_HIDE_CONTENT_WARNINGS, false);
    }

    /** @return list<string> */
    public function forcedContentWarningHashtags(): array
    {
        $decoded = json_decode((string) SystemSetting::get(
            self::KEY_FORCED_CONTENT_WARNING_HASHTAGS,
            '[]',
        ), true);

        return is_array($decoded) ? $this->normalizeHashtags($decoded) : [];
    }

    public function iconDirectory(): ?string
    {
        $directory = SystemSetting::get(self::KEY_INSTANCE_ICON_DIR);

        return InstanceIconUploader::isValidDirectory($directory) ? $directory : null;
    }

    public function iconDisk(): string
    {
        return SystemSetting::get('instance_icon_disk') ?: 'public';
    }

    public function homeBackgroundDisk(): string
    {
        return SystemSetting::get('home_background_disk') ?: 'public';
    }

    public function hasCustomIcons(): bool
    {
        return $this->iconDirectory() !== null;
    }

    public function faviconUrl(): ?string
    {
        return $this->iconPublicUrl('favicon-32.png');
    }

    public function appleTouchIconUrl(): ?string
    {
        return $this->iconPublicUrl('apple-touch-icon.png');
    }

    public function androidIconUrl(int $size): ?string
    {
        return $this->iconPublicUrl('icon-'.$size.'.png');
    }

    public function maskableIconUrl(int $size): ?string
    {
        return $this->iconPublicUrl('icon-'.$size.'-maskable.png');
    }

    public function homeBackgroundDirectory(): ?string
    {
        $directory = SystemSetting::get(self::KEY_HOME_BACKGROUND_DIR);

        return HomeBackgroundUploader::isValidDirectory($directory) ? $directory : null;
    }

    public function homeBackgroundUrl(): ?string
    {
        $directory = $this->homeBackgroundDirectory();

        if ($directory === null) {
            return null;
        }

        return app(AssetStorage::class)->url($this->homeBackgroundDisk(), $directory.'/'.HomeBackgroundUploader::FILENAME, 'instance', 'site', 'background');
    }

    public function customCss(): string
    {
        return $this->cssSanitizer->sanitize((string) (SystemSetting::get(self::KEY_CUSTOM_CSS) ?? ''));
    }

    /**
     * Home guest a due colonne con flusso di post pubblici ammessi
     * dalla visibilità pubblica. Default false: senza la chiave in DB resta il layout attuale.
     */
    public function guestHomeFeed(): bool
    {
        return SystemSetting::getBool(self::KEY_GUEST_HOME_FEED, false);
    }

    public function updateCustomCss(string $css, ?User $actor = null): void
    {
        $css = $this->cssSanitizer->sanitize($css);

        if (mb_strlen($css) > self::CUSTOM_CSS_MAX_LENGTH) {
            $css = mb_substr($css, 0, self::CUSTOM_CSS_MAX_LENGTH);
        }

        SystemSetting::put(self::KEY_CUSTOM_CSS, $css);

        if ($actor !== null) {
            $this->auditLogger->log($actor, 'appearance.update', null, [
                'css_length' => mb_strlen($css),
            ]);
        }
    }

    public function updateRemotePostRetention(int $nonPertinentDays, int $pertinentDays, User $actor): void
    {
        if ($nonPertinentDays < 0 || $pertinentDays < 0
            || ($nonPertinentDays > 0 && $pertinentDays > 0 && $pertinentDays < $nonPertinentDays)) {
            throw new \InvalidArgumentException('Invalid remote post retention periods.');
        }

        DB::transaction(function () use ($nonPertinentDays, $pertinentDays, $actor): void {
            SystemSetting::put(self::KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS, (string) $nonPertinentDays);
            SystemSetting::put(self::KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS, (string) $pertinentDays);
            $this->auditLogger->log($actor, 'settings.retention.update', null, [
                self::KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS => $nonPertinentDays,
                self::KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS => $pertinentDays,
            ]);
        });
    }

    /** Update only the submitted settings; other admin screens keep their values.
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, ?User $actor = null): void
    {
        $booleans = [PublicWebVisibility::KEY_HASHTAGS, self::KEY_GUEST_HOME_FEED, self::KEY_REGISTRATION_OPEN, self::KEY_SHOW_HOME_STAFF, self::KEY_VIPS_ENABLED, self::KEY_VIDEO_ENABLED, self::KEY_WORLD_HIDE_CONTENT_WARNINGS];
        $integers = [self::KEY_POST_MAX_LENGTH, self::KEY_COMMENT_MAX_LENGTH, self::KEY_MEDIA_MAX_SIZE_KB,
            self::KEY_MEDIA_MAX_ATTACHMENTS, self::KEY_VIDEO_MAX_UPLOAD_MB, self::KEY_VIDEO_PASSTHROUGH_MAX_MB,
            self::KEY_VIDEO_MAX_DURATION_SECONDS, self::KEY_VIDEO_MAX_DIMENSION, self::KEY_VIDEO_MAX_FRAME_RATE, self::KEY_TRENDING_DAYS];
        $strings = [PublicWebVisibility::KEY_MODE, self::KEY_SITE_NAME, self::KEY_SITE_DESCRIPTION, self::KEY_CONTACT_EMAIL, self::KEY_CONTACT_ACCOUNT_ID,
            self::KEY_INSTANCE_RULES, self::KEY_PRIVACY_POLICY, self::KEY_VIPS_PATH, self::KEY_VIDEO_FFMPEG_PATH, self::KEY_VIDEO_FFPROBE_PATH,
            self::KEY_INSTANCE_ICON_DIR, 'instance_icon_disk', self::KEY_HOME_BACKGROUND_DIR, 'home_background_disk'];
        $runtime = [
            self::KEY_SITE_NAME => 'app.name', self::KEY_REGISTRATION_OPEN => 'openbook.registration.open',
            self::KEY_POST_MAX_LENGTH => 'openbook.posts.max_length', self::KEY_COMMENT_MAX_LENGTH => 'openbook.comments.max_length',
            self::KEY_MEDIA_MAX_SIZE_KB => 'openbook.media.max_size_kb', self::KEY_MEDIA_MAX_ATTACHMENTS => 'openbook.media.max_attachments_per_post',
            self::KEY_VIPS_ENABLED => 'openbook.media.vips_enabled', self::KEY_VIPS_PATH => 'openbook.media.vips_path',
            self::KEY_VIDEO_ENABLED => 'openbook.video.enabled', self::KEY_VIDEO_FFMPEG_PATH => 'openbook.video.ffmpeg_path',
            self::KEY_VIDEO_FFPROBE_PATH => 'openbook.video.ffprobe_path', self::KEY_VIDEO_MAX_UPLOAD_MB => 'openbook.video.max_upload_mb',
            self::KEY_VIDEO_PASSTHROUGH_MAX_MB => 'openbook.video.passthrough_max_mb', self::KEY_VIDEO_MAX_DURATION_SECONDS => 'openbook.video.max_duration_seconds',
            self::KEY_VIDEO_MAX_DIMENSION => 'openbook.video.max_dimension', self::KEY_VIDEO_MAX_FRAME_RATE => 'openbook.video.max_frame_rate',
            self::KEY_TRENDING_DAYS => 'openbook.hashtags.trending_days', self::KEY_WORLD_HIDE_CONTENT_WARNINGS => 'openbook.moderation.hide_content_warnings_from_world',
            self::KEY_FORCED_CONTENT_WARNING_HASHTAGS => 'openbook.moderation.forced_content_warning_hashtags',
        ];
        $changed = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $booleans, true)) {
                $value = (bool) $value;
                SystemSetting::putBool($key, $value);
            } elseif (in_array($key, $integers, true)) {
                $value = $key === self::KEY_TRENDING_DAYS ? max(1, (int) $value) : (int) $value;
                SystemSetting::put($key, (string) $value);
            } elseif ($key === self::KEY_FORCED_CONTENT_WARNING_HASHTAGS) {
                $value = $this->normalizeHashtags(preg_split('/[\s,;]+/u', (string) $value) ?: []);
                SystemSetting::put($key, json_encode($value, JSON_THROW_ON_ERROR));
            } elseif (in_array($key, $strings, true)) {
                if (in_array($key, [self::KEY_SITE_NAME, self::KEY_SITE_DESCRIPTION, self::KEY_CONTACT_EMAIL, self::KEY_VIPS_PATH, self::KEY_VIDEO_FFMPEG_PATH, self::KEY_VIDEO_FFPROBE_PATH], true)) {
                    $value = trim((string) $value);
                }
                SystemSetting::put($key, $value);
            } else {
                continue;
            }
            $changed[] = $key;
            if (isset($runtime[$key])) {
                Config::set($runtime[$key], $value);
            }
        }
        if (isset($data[self::KEY_VIPS_ENABLED])) {
            AttachmentImageFormats::refreshUploadTypes();
        }
        if ($actor !== null) {
            $this->auditLogger->log($actor, 'settings.update', null, [
                'fields' => $changed, 'site_name' => $this->siteName(),
                'has_site_description' => $this->siteDescription() !== '',
                'has_contact_email' => $this->contactEmail() !== '',
                'has_contact_account' => $this->contactAccountId() !== null,
                'registration_open' => $this->registrationOpen(), 'show_home_staff' => $this->showHomeStaff(),
                'trending_days' => $this->trendingDays(), 'world_hide_content_warnings' => $this->worldHidesContentWarnings(),
                'forced_content_warning_hashtags_count' => count($this->forcedContentWarningHashtags()),
                'video_enabled' => $this->videoEnabled(), 'has_custom_icons' => $this->hasCustomIcons(),
                'has_home_background' => $this->homeBackgroundDirectory() !== null,
            ]);
        }
    }

    private function iconPublicUrl(string $filename): ?string
    {
        $directory = $this->iconDirectory();

        if ($directory === null) {
            return null;
        }

        return app(AssetStorage::class)->url($this->iconDisk(), $directory.'/'.$filename, 'instance', 'site', $filename);
    }

    private function applyIntSetting(string $key, string $configKey): void
    {
        $stored = SystemSetting::get($key);

        if ($stored !== null && is_numeric($stored)) {
            Config::set($configKey, (int) $stored);
        }
    }

    private function intSetting(string $key, int $fallback): int
    {
        $stored = SystemSetting::get($key);

        if ($stored !== null && is_numeric($stored)) {
            return (int) $stored;
        }

        return $fallback;
    }

    /**
     * @param  array<int, mixed>  $hashtags
     * @return list<string>
     */
    private function normalizeHashtags(array $hashtags): array
    {
        return collect($hashtags)
            ->filter(fn (mixed $hashtag): bool => is_string($hashtag))
            ->map(fn (string $hashtag): string => mb_strtolower(ltrim(trim($hashtag), '#')))
            ->filter(fn (string $hashtag): bool => $hashtag !== '' && preg_match('/^[\pL\pN_]+$/u', $hashtag) === 1)
            ->unique()
            ->take(self::FORCED_CONTENT_WARNING_HASHTAGS_MAX)
            ->values()
            ->all();
    }
}
