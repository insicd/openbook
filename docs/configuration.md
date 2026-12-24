> [OpenBook](README.md) · [Italiano](configuration.it.md)

# Configure the server

Use the [panel](administration.md) for registrations, limits and optional
features. Saved settings override corresponding initial values in `.env`.
Saving from the panel leaves the file unchanged.

For database, mail and server options start with `.env.example`. If using
configuration caching, rebuild it with `php artisan config:cache`. Restart
persistent processes. Recreate services in Docker or apply updated Helm
values. Check the result with a fresh request.

## Key variables

| Variable | Description |
|---|---|
| `OPENBOOK_OAUTH_TOKEN_DURATION` | Lifetime in days for newly issued OAuth access and refresh tokens. Positive integer; omitted, empty or invalid values use 365 days. Existing tokens keep their expiry. Run `php artisan config:cache` after changing it.  For the experimental REST/OAuth support, including production; see the [API guide](api/README.md). |
| `OPENBOOK_DOMAIN` | Public domain of the instance, used in `user@domain` addresses. Must match the host of `APP_URL`. If you change domain, update both and then run `php artisan openbook:repair-federation-urls` (otherwise Lemmy rejects Follows when id and inbox are on different hosts). The command also updates the technical `/relay` Actor while keeping its dedicated paths; use `--dry-run` to review changes first. |
| `OPENBOOK_INSTALLED` | The wizard sets `true`. For manual setups follow the installation guide. |
| `OPENBOOK_WEB_CRON_ENABLED` / `OPENBOOK_WEB_CRON_TOKEN` | Enable running periodic jobs via HTTP request, for hosts without a real cron. |
| `OPENBOOK_REGISTRATION_OPEN` / `OPENBOOK_REGISTRATION_REQUIRES_APPROVAL` | Control whether registrations are open. |
| `OPENBOOK_MEDIA_MAX_SIZE_KB` / `OPENBOOK_MEDIA_MAX_ATTACHMENTS` | Maximum file size (KB) and local attachment count per post or comment (default 4). The admin panel can override these settings. Remote imports have a separate limit of 20 attachments. |
| `OPENBOOK_POST_MAX_LENGTH` | Maximum length (characters) of a post's text. |
| `OPENBOOK_COMMENT_MAX_DEPTH` | Comment nesting levels treated as "normal" in configuration (the actual structure has no hard limit, see [Known limitations](roadmap.md#known-limitations)). |
| `OPENBOOK_EVENT_DEFAULT_DURATION_HOURS` | Visual duration assumed when a remote event has no `endTime` (default 12 hours; stored and federated dates are not changed). |
| `OPENBOOK_EVENT_CACHE_TTL_HOURS` | Minimum interval between opportunistic refreshes of the same remote event from its origin (default 4 hours). |
| `OPENBOOK_SEARCH_MIN_LENGTH` / `OPENBOOK_SEARCH_PER_SECTION` | Minimum query length and maximum results per section on the Search page, including known local and remote people. |
| `DB_PERSISTENT` | If `true`, reuse PDO MySQL/MariaDB connections across requests. Recommended on hosting with a limit on new connections per second (e.g. Hostinger: error `2002 Operation not permitted`). |
| `OPENBOOK_FEED_PER_PAGE` | Number of posts per page in the personal feed, the local feed, and profile/hashtag pages. |
| `OPENBOOK_PUBLICATION_QUEUE_RETENTION_DAYS` | Days to retain completed or failed video publication jobs before database rows and any residual private staging files are removed. |
| `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` | Calendar months to retain local and federated reports after actual closure: default 12, minimum 1. Open, only examined or undated cases are preserved. |
| `OPENBOOK_ACTOR_KEY_BITS` | Length (bits) of the RSA keys generated for new ActivityPub Actors (recommended minimum: 2048). |
| `OPENBOOK_SIGNATURE_MAX_SKEW` | Maximum skew (seconds) tolerated between the `Date` header of an incoming signed request and the local clock, before rejecting it. |
| `OPENBOOK_FETCH_MAX_REDIRECTS` / `OPENBOOK_FETCH_TIMEOUT` / `OPENBOOK_FETCH_CONNECT_TIMEOUT` / `OPENBOOK_FETCH_MAX_BYTES` | Limits applied by the SSRF-protected HTTP client used to fetch remote Actors and resources. |
| `OPENBOOK_FETCH_ALLOW_INSECURE` | Allows outgoing requests over plain HTTP (local development only; production always requires HTTPS). |
| `OPENBOOK_ACTOR_CACHE_TTL_HOURS` | How many hours an already-resolved remote Actor is considered "fresh" before being fetched again. |
| `OPENBOOK_INBOX_MAX_BODY_BYTES` / `OPENBOOK_INBOX_MAX_JSON_DEPTH` | Size and JSON depth limits applied to incoming activities, even before cryptographic verification. |
| `OPENBOOK_DELIVERY_MAX_ATTEMPTS` | Maximum number of attempts to deliver a single outgoing activity before it ends up in `failed_jobs`. Backoff intervals between attempts (1, 5, 15, 60, 360, 1440 minutes) are fixed. |

## Personal time zones

The panel shows times in the zone selected in **Account and privacy**.
Check the instance zone (`APP_TIMEZONE`) when comparing them with logs and
cron. A personal time zone does not require a change to the server.

## Post locations

Post locations are an optional feature and use a local
[GeoNames](https://www.geonames.org/) catalog. The location controls remain
hidden until an administrator successfully imports the catalog; all other
Openbook features continue to work normally. After installing or updating
Openbook, download the default `cities500` dataset with:

```bash
php artisan openbook:update-cities
```

The default download also imports the official country and first-level
administrative-area dictionaries used for readable labels. Importing the ZIP
requires the PHP `zip` extension. For offline installations, pass an already
downloaded GeoNames ZIP or extracted TSV instead:

```bash
php artisan openbook:update-cities /path/to/cities500.zip
php artisan openbook:update-cities /path/to/cities500.txt
```

The file mode performs no network requests. If `admin1CodesASCII.txt` and
`countryInfo.txt` are in the same directory, they are used to complete labels.
Without an imported catalog, Openbook continues to work but local users cannot
select a post location.

Location is always added explicitly. Browser coordinates requested by the
“Current location” button are used transiently to find the nearest catalog
city and are never stored, logged, displayed, or federated. Only the selected
GeoNames city and its city-centre coordinates are saved and published.
Geographical data is provided by GeoNames under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

## Cron and periodic tasks

Configure `openbook:cron` every minute to process pending work and run periodic
maintenance. The command coordinates these tasks:

- `openbook:process-inbox` — processes the `inbox` queue;
- `openbook:process-polls` — records scheduled poll closures and queues pending
  publication/results in resumable batches;
- `openbook:deliver` — processes the `delivery` queue;
- `openbook:deliver-push` — delivers pending Web Push notifications;
- `openbook:confirm-outgoing-follows` — confirms remote Follows still pending
  if we already appear in the target's `followers` collection (missing Accept);
- `openbook:fetch-feeds` — imports RSS/Atom feeds;
- `openbook:auto-announce` — performs configured automatic shares;
- `openbook:purge-database` — cleans expired operational rows and closed reports past their retention once every 24 hours;
- `openbook:database-sanity --scheduled` — reconciles orphans once every 24
  hours, deferred to the next invocation when operational Maintenance runs.

Each invocation processes pending work and finishes on its own. For these
tasks, configure the periodic cron; no permanent worker is needed.

After delivering a federated follow, the confirmation job checks the remote
`followers` collection at increasing intervals. Waiting for remote confirmation
is a normal outcome of the check. Once the job reaches its attempt limit, the
follow remains pending until an `Accept` or a later confirmation by cron.

**With access to a real system cron:**

```cron
* * * * * php /percorso/openbook/artisan openbook:cron >/dev/null 2>&1
```

**On hosting without a real cron or CLI access**, the installer generates a
secret token and enables an equivalent HTTP endpoint, to be called with any
"external cron" service (e.g. cron-job.org) pointed at regular intervals:

```
GET https://your-domain.example.org/cron/run?token=YOUR_TOKEN
```

The endpoint requires the correct token and rejects requests that are too close
together (`OPENBOOK_WEB_CRON_MIN_INTERVAL`,
default 55 seconds, 429 response), returning 404 if the feature is disabled or
403 if the token is missing or wrong.

### Report retention

Ordinary `openbook:purge-database` maintenance, already called by
`openbook:cron`, deletes local and federated cases in dismissed or actioned
status with a closure date older than 12 calendar months. Configure the period
with `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` (minimum 1; 0 does not disable cleanup).
Creation and examination dates are not used: open, only examined and legacy
cases without `closed_at` are preserved. Reopening clears the closure date;
a subsequent closure starts a new period.

In **Admin → Database → Maintenance**, **Closed reports** shows the count and
applied period. Command-line and manual cleanup use the same selection.
Case references are removed; the federated technical receipt remains with only
the activity ID digest and a null case reference. It contains no motivation,
targets or sender identity and prevents the same activity from recreating a
case after expiry. Cleanup does not remove reported subjects, users or audit
entries, or send federated messages. Ordinary inbox cleanup stays independent
and does not delete cases or receipts.

### Remote post retention

Retention keeps remote posts for a configurable period. Open
**Administration → Database → Retention** and set the days for the two categories:

- **Relevant:** can appear in at least one local user's Home or have comments
  from local actors.
- **Non-relevant:** meet neither criterion; a typical example is a post that
  only appears in World.

Periods start at first import into Openbook. New comments or interactions do
not restart the clock. Both categories are initially **disabled (0)** and can
be enabled independently. When both are active, relevant posts must be kept
at least as long as non-relevant posts.

**Expiry permanently deletes the remote post and all its comments, including
local comments, together with associated reports.** Local posts and their
comments, direct conversations, and remote posts quoted by local content are
excluded. This cleanup does not remove media or files. Other instances receive
no deletion requests.

**Save retention periods** only saves settings. **Preview** uses saved periods
and shows up to 10 posts per category, with links opening in a new tab. An empty
list is expected when the category is disabled or no posts are old enough.
Posts already marked as deleted may still need cleanup even if their page
can no longer be viewed.

Cleanup runs from the terminal or a dedicated cron; **it is not included in
the ordinary cron**, including when that cron is triggered through the web.
To preview a sample of posts before deleting them:

```bash
php artisan openbook:prune-remote-posts --dry-run
```

To run cleanup with the ordinary parameters:

```bash
php artisan openbook:prune-remote-posts
```

The command processes batches until no candidates remain or approximately
30 minutes have elapsed. The current batch finishes even if it exceeds the
limit. Run the command again to continue; the summary counts deleted posts
per category, without adding comments. Deletion is permanent: keep a backup
if you need to recover local contributions from removed threads.

Optional parameters let you adjust cleanup:

| Parameter | Default | Meaning |
| --- | --- | --- |
| `--batch-size` | 100 | Posts per category in each batch, not the total run limit. |
| `--max-time` | 1800 | Available seconds, checked between batches. |
| `--sample` | 10 | Links shown per category in dry-run; 0 hides them. |

Dry-run counts refer to one batch per category, **not the total** posts awaiting
deletion. Links use `APP_URL`: open them while signed in to view content your
account can access. If a deleted post is imported again, it receives a new
import date and a new local link.

For daily cleanup, add a dedicated cron at a quiet time, adjusting the PHP
and installation paths:

```cron
0 3 * * * cd /path/to/openbook && /usr/bin/php artisan openbook:prune-remote-posts >> storage/logs/remote-post-retention.log 2>&1
```

The **Administration → Database** header shows the estimated size of the whole
database, including data and indexes. **Maintenance** contains operational-table
statistics and cleanup; **Database sanity** handles references left after a
deletion, as described below.

### Instance statistics and cache

The **Stats** page opens from the footer and only requires a signed-in account.
Its thirteen charts describe this instance’s data. No additional cron,
permanent worker, Redis, CDN or asset build is required.

Results are shared across users through the Laravel store selected by
`CACHE_STORE`; `database` and `file` are supported. `array` and `null` do not
provide a persistent shared cache. Configure TTLs in seconds in
`config/stats.php`; the effective minimum is 300 seconds:

| Chart | Aggregation | Default TTL |
| --- | --- | ---: |
| Fifteen days, hour by hour | Hourly, last 15 days | 5 minutes |
| The languages that meet here | By language, last 2 years | 1 hour |
| A world of instances | Accounts by domain, current snapshot | 15 minutes |
| Two years of publishing | Weekly | 1 hour |
| How many voices each week | Distinct authors per week | 1 hour |
| What people talk about | Monthly top 10 hashtags, last 24 months | 1 hour |
| Where stories come from | By country, last 2 years | 15 minutes |
| The events calendar | Event start month | 1 hour |
| Places for conversation | Active communities per week | 1 hour |
| Stories take shape | Image/video totals over the last 2 years | 1 hour |
| Images and videos, week by week | Weekly | 1 hour |
| An invitation to answer | Weekly poll count | 1 hour |
| How content arrives | Weekly by source, from daily buckets | 15 minutes |

Volume/authors share `weekly`; attachment totals/trends share `media`. TTLs are
not bucket sizes. The grey information button below each chart shows refresh
frequency and one **Data updated on…** date in the visitor’s timezone. Periods
remain in UTC.

In **Administration → Database → Maintenance**, **Clear statistics cache** is
restricted to administrators. It invalidates all Stats datasets while preserving
other cache entries and delivery tables. Charts recalculate on subsequent
requests; the command does not run all queries at once. Invalidation is logical:
old entries are not reused and follow the store’s ordinary storage management.

**No automatic invalidation:** edits, deletion, visibility, suspension, domain
blocks and settings changes do not shorten the TTL. Use the button for an
immediate refresh. Current filters apply on recalculation, so retention,
deletion and moderation may change counts for past periods as well. Except for
historical hashtag counters, these charts describe currently retained eligible
content, not immutable history.
Private content, suspended/deleted accounts and blocked domains remain excluded;
`discoverable` and `indexable` are not statistics filters. Global settings that
hide content warnings or sensitive hashtags from World also apply to the queries.

**Delivery statistics have different semantics:** they count processed deliveries
of public posts and events, including repeats and known objects, in the same
`stats_content_delivery_buckets` rows by UTC day/source. No content hashes or
author/content-type dimensions are stored. Increments run after commit on a
separate connection and transaction; errors are silently ignored without failing
the import. Later deletion, domain blocks, relay removal or cancellation do not
rewrite these counters. “Direct delivery” means inbox without a recognized
configured relay, not necessarily a delivery from the original author.

Statistical sources are independent of relay configuration. Deleting a row
from `stats_delivery_sources` cascades to all its buckets; removing a relay
deletes neither its statistical source nor its history. New deliveries may
recreate a deleted source. Cached datasets refresh when their TTL expires or
through **Clear cache**.

There is no historical delivery backfill: collection starts when the feature
is activated; events contribute from activation of their tracking. The chart
shows at most two years. Older buckets are not automatically pruned; include
buckets, sources and collection metadata in ordinary backups. **Clear cache**
does not reset collected history.

Deploy using the [ordinary update procedure](install.md): apply pending
migrations, including `2026_10_22_000000_create_post_delivery_metrics`,
`2026_10_22_000001_unify_content_delivery_metrics` and
`2026_11_03_000001_constrain_delivery_bucket_sources`, then rebuild configuration,
route and view caches if used. The second migration preserves any counters
already collected by the first. The source constraint migration first removes
daily buckets without a source, preserves all valid counters and adds the
cascading foreign key. Rollback removes the constraint and its index without
reconstructing deleted orphan buckets. After changing TTLs, rebuild
configuration cache and clear Stats cache to apply them immediately. JSON
responses remain authenticated and `private, no-store`; if cache storage is unavailable, the
page attempts a direct read without claiming cache insertion.

### Persistent hashtag history

The hashtag header shows a compact Chart.js trend for the last 30 UTC days,
without axes, tooltips or a data table. It is hidden if JavaScript is unavailable. Stats reads monthly
counters for the last 24 calendar months, keeping its monthly top-ten ranking.
These approximate historical counters survive local post cleanup.

Counts apply to eligible public posts and events at recording/correction time.
The original publication date determines the day/month, not the event start
date. Scheduled, tentative and postponed events contribute; cancellation and
deletion remove their mutable contribution. Repeated receipt adds nothing. Corrections stop at the shortest enabled
remote-post retention period; zero disables a retention category. If both are
disabled, corrections remain possible throughout the retained 24 months.
Changing retention may reopen old periods and alter approximate counts. There
are no per-content receipts or permanent consolidation threshold. Moderation
changes do not trigger a general historical recount.

Migration `2026_11_08_000000_create_hashtag_statistic_buckets` creates **and seeds**
the daily/monthly counters from the public posts and events still present. This historical
step may take minutes on a large instance. Use the maintenance/deployment window
and pause ingestion, publication and cron while it runs. Already pruned content
cannot be recovered. Completed months are recorded so interrupted population
can resume without adding the same month twice.

For an explicit full rebuild, pause the same processes and run:

```sh
php artisan down
php artisan openbook:backfill-hashtag-stats --reset
php artisan up
```

**Reset discards collected history**, including counts of content no longer in
the database. It rebuilds only from retained posts and events using the current policy.
If interrupted, rerun without `--reset` to resume; `--month=YYYY-MM` initializes
one unfinished month. Do not run a recount concurrently with content writes.
The command requires maintenance mode; remember to restore cron/ingestion.

**Administration → Database → Maintenance** lists both tables with row counts,
estimated size and expired rows. Its single-table/global cleanup and the
existing database-cleanup cron remove only days older than the 30-day window
and months older than the 24-month window. Cleanup runs in bounded batches;
large backlogs may need another pass. It never clears current history. There
is no daily-to-monthly consolidation and no additional worker is required.

Writes happen after the content commit on a separate transaction/connection.
Both applicable bucket updates commit together. Statistical failures are
ignored; no content operation is retried or rolled back because of counters.
Chart reads no longer join posts/events to hashtag associations. Include both bucket tables
and collection metadata in database backups. Rolling back this migration drops
the new counters; a subsequent migration can only rebuild retained content.

Trending also shows a seven-day SVG ticker per hashtag, using one bucket query
for all displayed tags. Tickers share the detail chart colors, subtle fill and
endpoint, work without JavaScript and keep fixed columns when following or
unfollowing tags. The ranking still counts public and unlisted posts/events;
tickers show approximate public-content history. Today is partial in UTC.

For an instance already running the post-only buckets, deploy this code and
run the full `openbook:backfill-hashtag-stats --reset` procedure above to include
retained events. An ordinary resume skips already initialized months. Pause
cron/ingestion as described; no remote staging operation is performed automatically.

### Database sanity

Database sanity removes **orphaned likes, mentions and notifications**: references
to content or other objects no longer present in the database. It preserves
references to objects still present, even if marked as deleted, and does not
remove content, audit logs, media or files. It also removes push notifications
linked to deleted notifications and updates notification counts. It works
even with both retention categories disabled.

The ordinary cron, from either the terminal or the web, runs it automatically
**at most once every 24 hours**, with 100-row batches and 5 seconds available
between batches. When Maintenance runs in the same invocation, sanity is deferred
to the next cron invocation. A partial run leaves remaining work for the next
day; you can complete it immediately from the panel or terminal. No additional
cron is required.

Open **Administration → Database → Database sanity** to view the preview.
The table shows up to 100 orphans per table and object type: these are
**samples, not global totals**. **Refresh preview** reloads the numbers without
changing data. Unsupported types are listed separately and preserved; their
numbers are totals per type instead.

After confirmation, **Clean up orphans** runs cleanup immediately. The panel
uses 100-row batches and a 5-second limit checked between batches; the current
batch finishes. On return, it shows refreshed samples and rows deleted during
that invocation. Partial cleanup can be repeated. The action is recorded in
the audit log.

From the terminal, preview or run cleanup:

```bash
php artisan openbook:database-sanity --dry-run
php artisan openbook:database-sanity
```

The command uses **100 rows per batch and table/type** and a limit of
**1800 seconds (30 minutes)**, checked between batches. The preview shows
one batch per table/type; cleanup continues until exhausted or the time limit
is reached and reports rows actually deleted. To adjust the parameters:

```bash
php artisan openbook:database-sanity --batch-size=500 --max-time=300
```

The panel and dedicated command can be used at any time, independently of the
automatic schedule. When sanity cleanup is already running, a second invocation
is skipped. On failure, previously completed batches remain applied; run cleanup
again to continue. `--max-time` limits cleanup, not reading the preview or the
unsupported-type report.

The `--scheduled` option, used by the ordinary cron, applies the daily interval.
Manual runs without this option do not shift the automatic run; dry-run changes
neither data nor the schedule. If you prefer a full cleanup at a specific time,
you may add a dedicated cron, or run the command immediately after retention
in the same script:

```cron
30 3 * * * cd /path/to/openbook && /usr/bin/php artisan openbook:database-sanity >> storage/logs/database-sanity.log 2>&1
```
