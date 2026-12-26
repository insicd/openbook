<?php

namespace Tests\Feature;

use App\Application\Queries\StatsQuery;
use App\Application\Services\InstanceSettings;
use App\Application\Services\StatsDataset;
use App\Domain\Communities\Community;
use App\Domain\Events\Event;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Domain\Reactions\Announce;
use App\Infrastructure\Database\SystemSetting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class StatsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_guests_cannot_read_the_page_or_datasets(): void
    {
        $this->get('/stats')->assertRedirect(route('login'));
        $this->getJson('/stats/ritmo')->assertUnauthorized();
        $this->getJson('/stats/lingue')->assertUnauthorized();
        $this->getJson('/stats/domini')->assertUnauthorized();
        $this->getJson('/stats/settimane')->assertUnauthorized();
        $this->getJson('/stats/hashtag')->assertUnauthorized();
        $this->getJson('/stats/geografia')->assertUnauthorized();
        $this->getJson('/stats/eventi')->assertUnauthorized();
        $this->getJson('/stats/community')->assertUnauthorized();
        $this->getJson('/stats/allegati')->assertUnauthorized();
        $this->getJson('/stats/sondaggi')->assertUnauthorized();
        $this->getJson('/stats/provenienza')->assertUnauthorized();
    }

    public function test_an_ordinary_user_can_read_stats_without_aggregates_in_the_html_response(): void
    {
        $user = $this->createFullAccount('statsviewer');
        $this->assertFalse($user->isStaff());
        $aggregates = [];
        DB::listen(function ($query) use (&$aggregates): void {
            if (str_contains($query->sql, ' AS bucket') || str_contains($query->sql, ' AS week')) {
                $aggregates[] = $query->sql;
            }
        });
        $this->actingAs($user)->get('/stats')->assertOk()
            ->assertSee('data-stats-card="rhythm"', false)
            ->assertSee('data-stats-card="languages"', false);
        $this->assertSame([], $aggregates);
        $this->getJson('/stats/ritmo')->assertOk()->assertJsonPath('metric', 'rhythm');
        $this->getJson('/stats/lingue')->assertOk()->assertJsonPath('metric', 'languages');
        $this->getJson('/stats/domini')->assertOk()->assertJsonPath('metric', 'domains');
        $this->getJson('/stats/settimane')->assertOk()->assertJsonPath('metric', 'weekly');
        $this->getJson('/stats/hashtag')->assertOk()->assertJsonPath('metric', 'hashtags');
        $this->getJson('/stats/geografia')->assertOk()->assertJsonPath('metric', 'geography');
        $this->getJson('/stats/eventi')->assertOk()->assertJsonPath('metric', 'eventCalendar');
        $this->getJson('/stats/community')->assertOk()->assertJsonPath('metric', 'communityActivity');
        $this->getJson('/stats/allegati')->assertOk()->assertJsonPath('metric', 'media');
        $this->getJson('/stats/sondaggi')->assertOk()->assertJsonPath('metric', 'polls');
        $this->getJson('/stats/provenienza')->assertOk()->assertJsonPath('metric', 'acquisition')->assertJsonPath('unit', 'content_deliveries');
    }

    public function test_the_stats_page_exposes_only_the_configured_retention_durations(): void
    {
        $user = $this->createFullAccount('statsretention');
        SystemSetting::put(InstanceSettings::KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS, '90');
        SystemSetting::put(InstanceSettings::KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS, '30');
        $this->actingAs($user)->get('/stats')->assertOk()
            ->assertViewHas('retention', ['pertinent' => 90, 'non_pertinent' => 30]);

        SystemSetting::put(InstanceSettings::KEY_REMOTE_POST_PERTINENT_RETENTION_DAYS, '0');
        SystemSetting::put(InstanceSettings::KEY_REMOTE_POST_NON_PERTINENT_RETENTION_DAYS, '0');
        $this->get('/stats')->assertOk()
            ->assertViewHas('retention', ['pertinent' => 0, 'non_pertinent' => 0]);
    }

    public function test_hourly_buckets_are_complete_utc_hours_and_raw_datasets_are_fresh(): void
    {
        CarbonImmutable::setTestNow('2026-10-25 12:37:00 UTC');
        $author = $this->createFullAccount('statshours');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $attributes = [
            'actor_id' => $author->actor->id, 'body' => 'Example', 'status' => 'published',
            'visibility' => 'public', 'published_at' => '2026-10-25 11:30:00',
        ];
        Post::create($attributes);
        Post::create(array_merge($attributes, ['published_at' => '2026-10-25 12:00:00']));
        Post::create(array_merge($attributes, ['published_at' => '2026-10-10 11:59:59']));
        $data = app(StatsDataset::class)->rhythm();
        $this->assertCount(360, $data['rows']);
        $this->assertSame('2026-10-10T12:00:00Z', $data['rows'][0]['at']);
        $this->assertSame('2026-10-25T11:00:00Z', $data['rows'][359]['at']);
        $this->assertSame(1, array_sum(array_column($data['rows'], 'total')));
        foreach ($data['rows'] as $index => $row) {
            if ($index > 0) {
                $this->assertSame(3600, strtotime($row['at']) - strtotime($data['rows'][$index - 1]['at']));
            }
        }
        Post::create($attributes);
        $this->assertSame(2, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
        $this->actingAs($author)->getJson('/stats/ritmo')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_public_aggregates_ignore_discovery_and_indexing_but_exclude_suspended_authors(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsprivacy');
        $author->actor->forceFill(['discoverable' => true, 'indexable' => true])->save();
        foreach (['public', 'unlisted', 'followers', 'direct'] as $visibility) {
            Post::create([
                'actor_id' => $author->actor->id, 'body' => 'Example', 'status' => 'published',
                'visibility' => $visibility, 'published_at' => '2026-10-22 14:00:00',
            ]);
        }
        $this->assertSame(1, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
        $author->actor->forceFill(['indexable' => false])->save();
        $this->assertSame(1, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
        $author->actor->forceFill(['discoverable' => false])->save();
        $this->assertSame(1, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
        $author->actor->forceFill(['remote_suspended' => true])->save();
        $this->assertSame(0, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
    }

    public function test_sqlite_application_wall_clock_is_converted_to_utc_buckets(): void
    {
        config(['app.timezone' => 'Europe/Helsinki']);
        CarbonImmutable::setTestNow('2026-10-22 15:37:00 UTC');
        $author = $this->createFullAccount('statstimezone');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        Post::create([
            'actor_id' => $author->actor->id, 'body' => 'Example', 'status' => 'published',
            'visibility' => 'public', 'published_at' => '2026-10-22 17:30:00',
        ]);
        $data = app(StatsDataset::class)->rhythm();
        $this->assertSame('2026-10-22T14:00:00Z', $data['rows'][359]['at']);
        $this->assertSame(1, $data['rows'][359]['total']);
        $this->assertSame(1, array_sum(array_column($data['rows'], 'total')));
    }

    public function test_languages_combine_posts_and_events_preserve_variants_and_exclude_missing_values(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statslanguages');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['IT', 'it-IT', null, '', 'und'] as $language) {
            Post::create([
                'actor_id' => $author->actor->id, 'body' => 'Example', 'status' => 'published',
                'visibility' => 'public', 'published_at' => '2026-10-22 14:00:00', 'language' => $language,
            ]);
        }
        Event::create([
            'actor_id' => $author->actor->id, 'uri' => 'https://example.test/events/one',
            'name' => 'Example', 'visibility' => 'public', 'status' => 'scheduled',
            'start_at' => '2026-11-01 15:00:00', 'published_at' => '2026-10-22 14:00:00', 'language' => 'it',
        ]);
        $rows = collect(app(StatsDataset::class)->languages()['rows']);
        $this->assertEqualsCanonicalizing(['it', 'it-it'], $rows->pluck('language')->all());
        $this->assertSame(2, $rows->firstWhere('language', 'it')['count']);
        $this->assertSame(3, $rows->sum('count'));
        $this->assertSame(['language', 'count'], array_keys($rows->first()));
    }

    public function test_blocks_match_the_canonical_uri_host_even_when_the_handle_domain_differs(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $actor = $this->createRemoteActor('statsremote', 'handle.example', [
            'uri' => 'https://blocked.example:8443/users/statsremote', 'discoverable' => false, 'indexable' => false,
        ]);
        DB::table('domain_blocks')->insert(['id' => (string) Str::uuid(), 'domain' => 'blocked.example']);
        Post::create([
            'actor_id' => $actor->id, 'body' => 'Example', 'status' => 'published',
            'visibility' => 'public', 'published_at' => '2026-10-22 14:00:00',
        ]);
        $this->assertSame(0, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
    }

    public function test_private_communities_and_content_warning_policy_apply_to_both_datasets(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        config([
            'openbook.moderation.hide_content_warnings_from_world' => true,
            'openbook.moderation.forced_content_warning_hashtags' => ['hidden'],
        ]);
        $author = $this->createFullAccount('statsmoderation');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $group = $this->createRemoteActor('statsgroup', 'group.example', ['type' => 'group']);
        $community = Community::create([
            'actor_id' => $group->id, 'owner_user_id' => $author->id,
            'slug' => 'statsprivate', 'is_private' => true,
        ]);
        $attributes = [
            'actor_id' => $author->actor->id, 'body' => 'Example', 'status' => 'published',
            'visibility' => 'public', 'published_at' => '2026-10-22 14:00:00', 'language' => 'it',
        ];
        Post::create($attributes);
        Post::create(array_merge($attributes, ['community_id' => $community->id]));
        Post::create(array_merge($attributes, ['content_warning' => 'Sensitive']));
        Post::create(array_merge($attributes, ['sensitive' => true]));
        $tagged = Post::create($attributes);
        $tag = Hashtag::create(['name' => 'hidden']);
        $tagged->hashtags()->attach($tag);
        foreach ([false, true] as $sensitive) {
            Event::create([
                'actor_id' => $author->actor->id, 'uri' => 'https://example.test/events/'.(int) $sensitive,
                'name' => 'Example', 'visibility' => 'public', 'status' => 'scheduled',
                'start_at' => '2026-11-01 15:00:00', 'published_at' => '2026-10-22 14:00:00',
                'language' => 'fi', 'sensitive' => $sensitive,
            ]);
        }
        $this->assertSame(1, array_sum(array_column(app(StatsDataset::class)->rhythm()['rows'], 'total')));
        $rows = collect(app(StatsDataset::class)->languages()['rows']);
        $this->assertSame(1, $rows->where('language', 'it')->sum('count'));
        $this->assertSame(1, $rows->where('language', 'fi')->sum('count'));
    }

    public function test_weekly_counts_deduplicate_authors_across_all_domains_and_origins(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $local = $this->createFullAccount('statsweekly');
        $local->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $remote = $this->createRemoteActor('weekly', 'weekly.example', ['discoverable' => false, 'indexable' => false]);
        foreach ([$local->actor, $remote] as $actor) {
            foreach (['2026-10-12 10:00:00', '2026-10-12 11:00:00', '2026-10-19 10:00:00'] as $publishedAt) {
                Post::create([
                    'actor_id' => $actor->id, 'body' => 'Weekly example', 'status' => 'published',
                    'visibility' => 'public', 'published_at' => $publishedAt,
                ]);
            }
        }
        Post::create([
            'actor_id' => $local->actor->id, 'body' => 'Private', 'status' => 'published',
            'visibility' => 'followers', 'published_at' => '2026-10-12 12:00:00',
        ]);
        $data = app(StatsDataset::class)->weekly();
        $rows = collect($data['rows']);
        $this->assertSame(4, $rows->where('week', '2026-10-12')->sum('count'));
        $this->assertSame(2, $rows->where('week', '2026-10-12')->sum('authors'));
        $this->assertSame(2, $rows->where('week', '2026-10-19')->sum('authors'));
        $this->assertCount(2, $rows);
        $this->assertSame(6, $rows->sum('count'));
        $this->assertSame(['week', 'count', 'authors'], array_keys($rows->first()));
        $this->assertContains('2026-10-05', $data['weeks']);
        $this->assertSame('2026-10-19', end($data['weeks']));
        $this->actingAs($local)->getJson('/stats/settimane')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_domain_counts_include_opt_outs_and_exclude_suspended_accounts_and_blocked_hosts(): void
    {
        $this->createRemoteActor('person', 'counts.example', ['discoverable' => false, 'indexable' => false]);
        $this->createRemoteActor('community', 'counts.example', ['type' => 'group', 'discoverable' => false, 'indexable' => false]);
        $this->createRemoteActor('hidden', 'counts.example', ['discoverable' => false, 'indexable' => false]);
        $this->createRemoteActor('suspended', 'counts.example', ['remote_suspended' => true, 'discoverable' => false, 'indexable' => false]);
        $this->createRemoteActor('blocked', 'blocked.example', ['discoverable' => false, 'indexable' => false]);
        DB::table('domain_blocks')->insert(['id' => (string) Str::uuid(), 'domain' => 'blocked.example', 'created_at' => now(), 'updated_at' => now()]);
        $rows = collect(app(StatsDataset::class)->domains()['rows']);
        $this->assertSame(3, $rows->where('domain', 'counts.example')->sum('count'));
        $this->assertCount(1, $rows->where('domain', 'counts.example'));
        $this->assertSame(['domain', 'local_count', 'count'], array_keys($rows->first()));
        $this->assertSame(0, $rows->where('domain', 'blocked.example')->sum('count'));
    }

    public function test_hashtags_show_only_the_top_ten_counts_of_each_month(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $local = $this->createFullAccount('statstags');
        $local->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $remote = $this->createRemoteActor('tags', 'tags.example', ['discoverable' => false, 'indexable' => false]);
        $tags = collect(['alpha', 'beta', 'gamma', 'delta', 'epsilon', 'zeta', 'eta', 'theta', 'iota', 'kappa', 'lambda'])
            ->mapWithKeys(fn (string $name): array => [$name => Hashtag::create(['name' => $name])]);
        $fixtures = [
            [$local->actor->id, '2026-10-12 10:00:00', ['alpha', 'beta']],
            [$local->actor->id, '2026-10-13 10:00:00', ['alpha']],
            [$local->actor->id, '2026-10-19 10:00:00', $tags->keys()->all()],
            [$remote->id, '2026-10-20 10:00:00', ['alpha', 'beta']],
        ];
        foreach ($fixtures as [$actorId, $publishedAt, $names]) {
            $post = Post::create([
                'actor_id' => $actorId, 'body' => 'Tagged example', 'status' => 'published',
                'visibility' => 'public', 'published_at' => $publishedAt,
            ]);
            $post->hashtags()->attach(array_map(fn (string $name): string => $tags[$name]->id, $names));
            $this->seedMonthlyHashtags($post);
        }
        $private = Post::create([
            'actor_id' => $local->actor->id, 'body' => 'Private tagged example', 'status' => 'published',
            'visibility' => 'followers', 'published_at' => '2026-10-20 11:00:00',
        ]);
        $private->hashtags()->attach($tags['alpha']->id);
        $data = app(StatsDataset::class)->hashtags();
        $this->assertSame(['alpha', 'beta', 'delta', 'epsilon', 'eta', 'gamma', 'iota', 'kappa', 'lambda', 'theta'], array_column($data['rows'], 'name'));
        $months = collect($data['months'])->keyBy('month');
        $this->assertSame(4, $months['2026-10']['counts'][0]);
        $this->assertSame(array_fill(0, 10, null), $months['2026-09']['counts']);
        $this->actingAs($local)->getJson('/stats/hashtag')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_hashtag_history_includes_the_current_month_at_its_exact_utc_start(): void
    {
        CarbonImmutable::setTestNow('2026-11-01 00:00:00 UTC');
        $tag = Hashtag::create(['name' => 'monthboundary']);
        DB::table('stats_hashtag_monthly_buckets')->insert([
            'hashtag_id' => $tag->id, 'month' => '2026-11-01', 'count' => 1,
        ]);
        $data = app(StatsDataset::class)->hashtags();
        $this->assertCount(24, $data['months']);
        $this->assertSame('2024-12', $data['months'][0]['month']);
        $this->assertSame(['month' => '2026-11', 'counts' => [1]], $data['months'][23]);
    }

    public function test_a_short_lived_monthly_topic_is_included_outside_the_overall_top_ten(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsmonthly');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $regular = collect(range(1, 10))->map(fn (int $n) => Hashtag::create(['name' => 'regular'.$n]));
        $occasional = Hashtag::create(['name' => 'occasional']);
        foreach (['2025-01-10', '2025-01-11', '2026-09-10', '2026-09-11'] as $day) {
            $post = Post::create([
                'actor_id' => $author->actor->id, 'body' => 'Regular topics', 'status' => 'published',
                'visibility' => 'public', 'published_at' => $day.' 10:00:00',
            ]);
            $post->hashtags()->attach($regular->pluck('id')->all());
            $this->seedMonthlyHashtags($post);
        }
        foreach (['2025-01-12', '2025-08-10', '2026-08-10'] as $day) {
            $post = Post::create([
                'actor_id' => $author->actor->id, 'body' => 'Occasional topic', 'status' => 'published',
                'visibility' => 'public', 'published_at' => $day.' 10:00:00',
            ]);
            $post->hashtags()->attach($occasional->id);
            $this->seedMonthlyHashtags($post);
        }
        $data = app(StatsDataset::class)->hashtags();
        $this->assertSame('2024-11-01T00:00:00+00:00', $data['period']['from']);
        $this->assertCount(11, $data['rows']);
        $this->assertCount(10, array_filter($data['rows'], fn (array $tag): bool => $tag['legend']));
        $index = array_search('occasional', array_column($data['rows'], 'name'), true);
        $this->assertNotFalse($index);
        $this->assertFalse($data['rows'][$index]['legend']);
        $months = collect($data['months'])->keyBy('month');
        $this->assertNull($months['2025-01']['counts'][$index]);
        $this->assertSame(1, $months['2025-08']['counts'][$index]);
        $this->assertSame(1, $months['2026-08']['counts'][$index]);
        $this->assertCount(24, $data['months']);
        foreach ($data['months'] as $month) {
            $this->assertLessThanOrEqual(10, count(array_filter($month['counts'], fn ($value): bool => $value !== null)));
        }
    }

    public function test_the_stats_page_supplies_the_viewers_preferred_timezone(): void
    {
        $user = $this->createFullAccount('statstimezone');
        $user->settings()->update(['timezone' => 'America/New_York']);
        $this->actingAs($user)->get('/stats')->assertOk()
            ->assertSee('data-timezone="America/New_York"', false);
    }

    public function test_geography_counts_both_kinds_once_and_groups_small_countries(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsgeo');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['fi', 'FI', 'FI', 'FI', 'FI', 'DE', 'DE'] as $country) {
            $post = Post::create(['actor_id' => $author->actor->id, 'body' => 'Place', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-01 12:00:00']);
            DB::table('post_locations')->insert(['post_id' => $post->id, 'name' => 'Example place', 'country_code' => $country]);
        }
        foreach (['FI', 'FI', 'FI', 'FI', 'FI', 'DE', null] as $i => $country) {
            $event = Event::create(['actor_id' => $author->actor->id, 'uri' => 'https://example.test/geo/'.$i, 'name' => 'Place', 'visibility' => 'public', 'status' => 'scheduled', 'published_at' => '2026-10-01 12:00:00', 'start_at' => '2027-01-01 12:00:00']);
            if ($country !== null) {
                DB::table('event_locations')->insert(['event_id' => $event->id, 'country_code' => $country]);
            }
        }
        $private = Post::create(['actor_id' => $author->actor->id, 'body' => 'Private place', 'status' => 'published', 'visibility' => 'followers', 'published_at' => '2026-10-01 12:00:00']);
        DB::table('post_locations')->insert(['post_id' => $private->id, 'name' => 'Private place', 'country_code' => 'FI']);
        $data = app(StatsDataset::class)->geography();
        $this->assertSame(['located' => 13], $data['totals']);
        $rows = collect($data['rows']);
        $this->assertSame(10, $rows->where('country', 'FI')->sum('count'));
        $this->assertSame(3, $rows->where('country', 'OTHER')->sum('count'));
        $this->assertFalse($rows->contains('country', 'DE'));
        $this->actingAs($author)->getJson('/stats/geografia')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_geography_returns_no_counts_for_content_without_locations(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsunlocated');
        Post::create(['actor_id' => $author->actor->id, 'body' => 'No place', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-01 12:00:00']);
        Event::create(['actor_id' => $author->actor->id, 'uri' => 'https://example.test/unlocated', 'name' => 'No place', 'visibility' => 'public', 'status' => 'scheduled', 'published_at' => '2026-10-01 12:00:00', 'start_at' => '2027-01-01 12:00:00']);

        $to = CarbonImmutable::now('UTC')->startOfHour();
        $this->assertEmpty(app(StatsQuery::class)->geography($to->subYearsNoOverflow(2), $to));
        $data = app(StatsDataset::class)->geography();
        $this->assertSame(['located' => 0], $data['totals']);
        $this->assertSame([], $data['rows']);
    }

    public function test_the_event_calendar_uses_start_month_even_for_future_events(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statscalendar');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['scheduled', 'tentative', 'cancelled'] as $status) {
            Event::create(['actor_id' => $author->actor->id, 'uri' => 'https://example.test/calendar/'.$status, 'name' => 'Future event', 'visibility' => 'public', 'status' => $status, 'published_at' => '2026-10-01 12:00:00', 'start_at' => '2027-01-01 12:00:00']);
        }
        $this->assertSame([['month' => '2027-01', 'count' => 2]], app(StatsDataset::class)->eventCalendar()['rows']);
    }

    public function test_community_activity_counts_distinct_public_eligible_communities_per_week(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statscommunities');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['public', 'private', 'hidden'] as $kind) {
            $actor = $this->createRemoteActor('community'.$kind, $kind.'.example', ['type' => 'group', 'discoverable' => false, 'indexable' => false, 'remote_suspended' => $kind === 'hidden']);
            $community = Community::create(['actor_id' => $actor->id, 'owner_user_id' => $author->id, 'slug' => 'stats-'.$kind, 'is_private' => $kind === 'private']);
            foreach (['2026-10-12 12:00:00', '2026-10-13 12:00:00', '2026-10-19 12:00:00'] as $publishedAt) {
                Post::create(['actor_id' => $author->actor->id, 'community_id' => $community->id, 'body' => 'Community example', 'status' => 'published', 'visibility' => 'public', 'published_at' => $publishedAt]);
            }
        }
        $rows = collect(app(StatsDataset::class)->communityActivity()['rows'])->keyBy('week');
        $this->assertSame(['week' => '2026-10-12', 'active' => 1, 'count' => 2], $rows['2026-10-12']);
        $this->assertSame(['week' => '2026-10-19', 'active' => 1, 'count' => 1], $rows['2026-10-19']);
        $this->assertSame(0, $rows['2026-10-05']['active']);
        $this->assertSame(3, $rows->sum('count'));
    }

    public function test_community_activity_includes_remote_group_posts_and_shares_without_duplicates(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsgroups');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        $group = $this->createRemoteActor('publicgroup', 'groups.example', ['type' => 'group', 'discoverable' => false, 'indexable' => false]);
        $hidden = $this->createRemoteActor('hiddengroup', 'groups.example', ['type' => 'group', 'discoverable' => false, 'indexable' => false, 'remote_suspended' => true]);
        $community = Community::create(['actor_id' => $group->id, 'owner_user_id' => $author->id, 'slug' => 'stats-group', 'is_private' => false]);
        $post = Post::create(['actor_id' => $author->actor->id, 'community_id' => $community->id, 'body' => 'Local and shared', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-12 12:00:00']);
        Announce::create(['actor_id' => $group->id, 'post_id' => $post->id, 'is_direct' => true]);
        Post::create(['actor_id' => $group->id, 'body' => 'Group authored', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-13 12:00:00']);
        foreach (['public', 'private', 'quote', 'hidden', 'person'] as $kind) {
            $post = Post::create(['actor_id' => $author->actor->id, 'body' => $kind, 'status' => 'published', 'visibility' => $kind === 'private' ? 'followers' : 'public', 'published_at' => '2026-10-14 12:00:00']);
            Announce::create(['actor_id' => match ($kind) {
                'hidden' => $hidden->id,
                'person' => $author->actor->id,
                default => $group->id,
            }, 'post_id' => $post->id, 'is_direct' => $kind !== 'quote']);
        }

        $rows = collect(app(StatsDataset::class)->communityActivity()['rows'])->keyBy('week');
        $this->assertSame(['week' => '2026-10-12', 'active' => 1, 'count' => 3], $rows['2026-10-12']);
        $this->assertSame(3, $rows->sum('count'));
    }

    public function test_media_counts_files_and_distinct_posts_without_including_private_posts_or_other_mime_types(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statsmedia');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['public', 'followers'] as $visibility) {
            $post = Post::create(['actor_id' => $author->actor->id, 'body' => 'Mixed attachments', 'status' => 'published', 'visibility' => $visibility, 'published_at' => '2026-10-13 12:00:00']);
            foreach (['image/jpeg', 'image/png', 'video/mp4', 'audio/ogg', 'application/pdf'] as $mime) {
                $media = (string) Str::uuid();
                DB::table('media')->insert(['id' => $media, 'actor_id' => $author->actor->id, 'path' => $media, 'mime_type' => $mime, 'byte_size' => 100]);
                DB::table('post_attachments')->insert(['id' => (string) Str::uuid(), 'post_id' => $post->id, 'media_id' => $media]);
            }
        }
        Post::create(['actor_id' => $author->actor->id, 'body' => 'No file https://example.test/video', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-13 12:00:00']);
        $rows = collect(app(StatsDataset::class)->media()['rows'])->keyBy('week');
        $this->assertSame(['week' => '2026-10-12', 'images' => 2, 'videos' => 1, 'image_posts' => 1, 'video_posts' => 1, 'posts' => 1], $rows['2026-10-12']);
        $this->assertSame(2, $rows->sum('images'));
        $this->assertSame(0, $rows['2026-10-05']['posts']);
        $this->actingAs($author)->getJson('/stats/allegati')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_poll_statistics_count_open_and_closed_polls_without_a_post_denominator(): void
    {
        CarbonImmutable::setTestNow('2026-10-22 15:30:00 UTC');
        $author = $this->createFullAccount('statspolls');
        $author->actor->forceFill(['discoverable' => false, 'indexable' => false])->save();
        foreach (['open', 'closed', 'none', 'private'] as $kind) {
            $post = Post::create(['actor_id' => $author->actor->id, 'body' => 'Question', 'status' => 'published', 'visibility' => $kind === 'private' ? 'followers' : 'public', 'published_at' => '2026-10-13 12:00:00']);
            if ($kind !== 'none') {
                DB::table('polls')->insert(['id' => (string) Str::uuid(), 'post_id' => $post->id, 'multiple' => false, 'closed' => $kind === 'closed']);
            }
        }
        Post::create(['actor_id' => $author->actor->id, 'body' => 'No poll', 'status' => 'published', 'visibility' => 'public', 'published_at' => '2026-10-06 12:00:00']);
        $data = app(StatsDataset::class)->polls();
        $this->assertSame('polls', $data['unit']);
        $rows = collect($data['rows'])->keyBy('week');
        $this->assertSame(['week' => '2026-10-12', 'polls' => 2], $rows['2026-10-12']);
        $this->assertSame(['week' => '2026-10-05', 'polls' => 0], $rows['2026-10-05']);
        $this->assertSame(2, $rows->sum('polls'));
        $to = CarbonImmutable::now('UTC')->startOfHour();
        $this->assertSame(1, app(StatsQuery::class)->polls($to->subYearsNoOverflow(2), $to)->count());
        $this->actingAs($author)->getJson('/stats/sondaggi')->assertHeader('Cache-Control', 'no-store, private');
    }

    private function seedMonthlyHashtags(Post $post): void
    {
        foreach ($post->hashtags as $tag) {
            $key = ['hashtag_id' => $tag->id, 'month' => $post->published_at->startOfMonth()->toDateString()];
            DB::table('stats_hashtag_monthly_buckets')->insertOrIgnore($key + ['count' => 0]);
            DB::table('stats_hashtag_monthly_buckets')->where($key)->increment('count');
        }
    }
}
