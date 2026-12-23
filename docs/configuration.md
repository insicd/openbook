> Documentation: [English](README.md) · [Italiano](README.it.md)

## Administration panel

The sidebar groups instance functions, technical tools and relays, separated
by subtle dividers. Screens share the Database page’s tab style.

| Page | Sections |
| --- | --- |
| This instance | General; Registration and policies; Content; Public visibility |
| Images | Enable libvips and configure its path |
| Video | Enablement, FFmpeg/ffprobe tools and video limits |
| Moderation | Content; Blocked domains |
| Queues and processes | Pending; Failed; Federation inbox |
| Reports | Open; Reviewed; Dismissed; Actioned; All |

Each form saves only its own settings. The Content tab of This instance covers
post, comment and attachment limits and the trending window; Registration and
policies covers registration availability, rules and privacy. Icons and the
background remain under General, while custom CSS stays under Appearance.
The legacy `/admin/domini` address redirects to the Blocked domains tab.

Settings and domain management remain administrator-only. Moderators retain
their existing user and report management permissions. Report tabs preserve
filtering and pagination; queue tabs keep counters visible and return to Failed
after Retry or Delete.

## Object storage — media and images

**Admin → Object storage** (`/admin/object-storage`) configures an S3-compatible
destination for new media: image, audio and prepared video attachments with
their thumbnails/posters, person and community avatars/covers, favicons, PWA
icons and the instance background. Existing files stay in their current
location; enabling storage does not transfer the archive.

### Configuration and verification

Choose Cloudflare R2, Amazon S3, DigitalOcean Spaces, OVHcloud Object Storage S3
or Other S3-compatible storage, then supply bucket and credentials. R2 needs
the Account ID; AWS and Spaces need the region; OVHcloud and Other need the
region and HTTPS endpoint supplied by the service. Other supports path-style
addressing. Presets simplify configuration and must be checked with your bucket.

Save before using **Verify connection**: it writes a small temporary object,
reads and compares its contents, then deletes it. If cleanup fails, inspect
`openbook-connection-test/` in the bucket. The check uses saved configuration,
has a 15-second timeout per operation and does not check the public URL.

Parameters use separate `system_settings` entries; only the secret access key
is encrypted with `APP_KEY`. Leaving the password empty preserves the saved
secret. No AWS environment variables are needed; changes work with config
cache. Preserve database backups and `APP_KEY` together. The bundled adapter
requires PHP `simplexml` even when object storage is disabled.

### New uploads and delivery

**Enable for new uploads** selects the bucket for new files. Turning it off
sends new uploads to the local disk; objects already recorded on S3 keep using
the bucket. Preserve configuration and credentials while objects remain there.
If an S3 write fails, the upload reports an error without falling back to the
local disk.

**Serve directly from object storage** selects delivery for S3 objects,
including existing ones. Supply the public base URL of the bucket/CDN,
including any bucket path required by the provider. Browsers, REST and
ActivityPub use that URL directly, without transferring bytes through the
instance. Do not use the authenticated API endpoint as the public URL.

Configure public access with the provider: OpenBook does not change bucket
policies or set object ACLs. Turning direct delivery off does not revoke
previously distributed URLs, public access or cached copies. The setting does
not change local file URLs.

With direct delivery disabled, OpenBook reads from the bucket and streams
attachments through `/media-files/...` and other assets through `/asset-files/...`.
The bucket may remain private. Asset URLs change when images are replaced;
manifests and ActivityPub documents use current URLs. External federated images
remain external.

Proxied audio/video support `HEAD` and a single byte range (`Range`) for player
seeking without first downloading the entire file. Multiple or malformed
ranges are ignored; unsatisfiable ranges return 416. When `If-Range` is present
without a matching validator, the full file is returned. Missing objects return
404; S3 access/configuration failures return 503 without provider details.

### Processing and file management

Images are validated and processed locally, preserving metadata removal,
resizing and thumbnails from existing flows. Videos use local preparation and
staging, with the normal ffmpeg/ffprobe tools, feature enablement and limits.
Prepared files are transferred using streams, without a permanent `public`
copy for objects recorded on the bucket. S3 operations have a 300-second timeout.

Failed saves preserve previous assets and attempt to remove partial new uploads.
Replacements and deletions follow the individual file's recorded disk; old
assets are deleted after new references are successfully saved. Cleanup errors
are logged without credentials or SDK messages and may require manual cleanup.
Existing soft-delete media retention semantics do not change.

After a failed publication, staged originals remain available for retry and
temporary derivatives are removed. Staging remains local: an unpublished job
still depends on the server disk. The video process reloads its S3 connection
for every publication; changing settings does not require restarting it. After
a code update, restart an already running video process once to load the new version.

### Upgrading and operational limits

Run migrations (`php artisan migrate`) and regenerate caches through the normal
deployment procedure, including routes. Migrations update file references
without moving or deleting files. Recognizable legacy local community URLs
become public-disk references; external URLs or URLs from another instance
remain usable as historical references.

Only one S3 destination is configured. Before changing provider, bucket or
endpoint, transfer objects externally while preserving their keys and verify
the new destination. OpenBook does not manage historical buckets.

**Known gap:** there is no local archive transfer command, resolution of old
`/storage/...` URLs to relocated objects, or complete recovery procedure tested
with an empty public disk. These activities are not currently planned for
implementation. Preserve existing local files: copying them to the bucket
does not update references or previously distributed URLs. Object storage alone
is not a complete instance backup; the database, `APP_KEY` and independent
bucket protection remain necessary.

## Configuration

All Openbook-specific settings are centralized in
`config/openbook.php` and configurable via environment variables (see
`.env.example` for the full list with comments). The main ones:

| Variable | Description |
|---|---|
| `OPENBOOK_OAUTH_TOKEN_DURATION` | Lifetime in days for newly issued OAuth access and refresh tokens. Positive integer; omitted, empty or invalid values use 365 days. Existing tokens keep their expiry. Run `php artisan config:cache` after changing it.  For the experimental REST/OAuth support, including production; see the [API guide](api/README.md). |
| `OPENBOOK_DOMAIN` | Public domain of the instance, used in `user@domain` addresses. Must match the host of `APP_URL`. If you change domain, update both and then run `php artisan openbook:repair-federation-urls` (otherwise Lemmy rejects Follows when id and inbox are on different hosts). The command also updates the technical `/relay` Actor while keeping its dedicated paths; use `--dry-run` to review changes first. |
| `OPENBOOK_INSTALLED` | Set automatically by the installer; do not change by hand. |
| `OPENBOOK_WEB_CRON_ENABLED` / `OPENBOOK_WEB_CRON_TOKEN` | Enable running periodic jobs via HTTP request, for hosts without a real cron. |
| `OPENBOOK_REGISTRATION_OPEN` / `OPENBOOK_REGISTRATION_REQUIRES_APPROVAL` | Control whether registrations are open. |
| `OPENBOOK_MEDIA_MAX_SIZE_KB` / `OPENBOOK_MEDIA_MAX_ATTACHMENTS` | Maximum file size (KB) and local attachment count per post or comment (default 10). The admin panel can override these settings. Remote imports have a separate limit of 20 attachments. |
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

### Image processing

GD is the default. In **Admin → Images**, you can enable libvips for post
and comment attachments and event covers. Install `vips` and `vipsheader`
on the video worker as well for mixed posts. Enter `vips` if available on
PHP’s PATH or an absolute path such as `/usr/local/bin/vips`. PHP must be
able to start external processes.

Before enabling it, OpenBook checks for libvips 8.19.0 or later, JPEG,
Ultra HDR, PNG, WebP and HEIF codecs and 10-bit AVIF encoding and decoding.
For new supported HDR photos without transparency, allow space for two
full-size files (Ultra HDR JPEG and HDR AVIF) plus a preview when needed.
Disabling libvips leaves previously published files unchanged.
Ultra HDR JPEGs requiring EXIF rotation need temporary space in PHP’s
temporary directory (about 12 bytes per pixel). OpenBook regenerates the
gain map after rotation and removes the temporary file when done.
If only the full-size AVIF encoding fails, Web and REST clients receive
the Ultra HDR JPEG. If the main file or preview conversion fails, OpenBook
logs a warning and retries with GD, which may lose HDR.
If no decoder is available, the upload fails. With libvips disabled and
GD absent, supported uploads are stored without re-encoding, metadata
removal or thumbnails.

### Personal settings

Settings has five tabs: **Profile** for images, biography and public fields;
**Account and privacy** for language, time zone, visibility and follower approval;
**Notifications** for browser push notifications; **Account migration** for arrivals
and departures; **Import and export** for following CSV files.
Each section has its actions below the content card. Saving or correcting a
validation error keeps you in the relevant tab.

### Personal time zones

Users choose their time zone in **Settings → Account and privacy**, or leave Automatic
to follow their device. Updating requires the usual migrations and switches
existing accounts to Automatic. There is no need to change `APP_TIMEZONE` to
enable these choices: stored data, logs and cron keep the instance's reference
time zone. The same zone is used when automatic detection is unavailable.

The administration panel shows times in the operator's personal time zone;
pages with absolute times identify the zone used to help compare them with
server logs.

### Post locations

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

### Public visibility and guest homepage feed

In **This instance → Public visibility**, choose how visitors can browse without
signing in:

- **Everything visible** preserves existing access to local and federated public
  content. An additional option allows browsing tags and trends.
- **Local content only** allows local profiles and communities, with posts and
  events authored locally. Remote posts boosted by local users or published into
  a local community remain hidden, as do embedded remote quotes.
- **Everything closed** requires sign-in for content pages. The instance homepage,
  sign-in, registration when enabled, rules and privacy remain accessible.

Comments follow their parent post or event: a local reply does not make a remote
thread public, while an allowed local thread keeps its remote replies. Existing
content permissions, discovery preferences and indexing consent continue to
apply; these controls never make an already restricted page public. They govern
web browsing, without changing ActivityPub, authenticated REST access or media URLs.

Without saved settings, existing public access and tag browsing are preserved.
The existing **Show the feed on the public homepage** preference is now in this
same tab and remains off by default. When enabled, instance information appears
on the left (with independent scrolling on desktop), and the centre shows public
posts already available on the instance, using infinite scrolling. The selected
visibility mode limits this feed to all available public posts or only locally
authored posts; Everything closed hides it. It is not a complete Fediverse timeline.
On small screens, the information column opens with a right-pointing arrow.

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

### Video worker (only when video support is enabled)

Local video uploads are **disabled by default**. An administrator must enable
them from the instance settings after configuring working `ffmpeg` and
`ffprobe` executables. Instances that keep the feature disabled need neither
tool and continue to accept images and audio as before.

Video transcoding is deliberately excluded from `openbook:cron` and from the
web cron endpoint. The recommended setup is a permanent CLI process:

```bash
php /path/to/openbook/artisan openbook:process-videos
```

The worker polls every five seconds, handles SIGTERM/SIGINT gracefully and
checks FFmpeg/ffprobe before claiming work. `--once` processes at most one
queued post and is useful for diagnostics. Multiple workers can coexist:
each job is assigned exclusively to prevent duplicate publication.

As a simpler, higher-latency alternative, a system cron may run one queued
post per invocation:

```cron
* * * * * php /path/to/openbook/artisan openbook:process-videos --once >/dev/null 2>&1
```

This command is CLI-only and must not be exposed through a web endpoint. Since
each invocation handles at most one post, the permanent worker is preferable
for instances where video uploads may accumulate.

Example systemd `ExecStart`:

```ini
ExecStart=/usr/bin/php /path/to/openbook/artisan openbook:process-videos
Restart=always
RestartSec=5
TimeoutStopSec=960
```

Equivalent Supervisor program command:

```ini
command=/usr/bin/php /path/to/openbook/artisan openbook:process-videos
autostart=true
autorestart=true
stopwaitsecs=960
numprocs=1
```

Use an absolute project path and the same operating-system user that owns the
Openbook storage directories. Increase `numprocs` only when the host has enough
CPU, memory and I/O capacity for concurrent FFmpeg processes.
