> [OpenBook](README.md) · [Italiano](maintenance.it.md)

# Maintain the instance

[Cron](#cron-and-periodic-tasks) · [Remote posts](#remote-post-retention) · [Statistics](#instance-statistics-and-cache) · [Activity recovery](#recovering-ignored-activities-after-an-update)

## Cron and periodic tasks

Schedule **one cron per minute**. Docker and Kubernetes already provide it.
It processes federated messages and deliveries, polls, push notifications,
follow requests, feeds, automatic sharing and routine cleanup. Allow for
the next cycle. Check the queue panel for a decreasing backlog and failures.

For system cron use the site account and the correct PHP path. Test the
command in a terminal first.

```cron
* * * * * cd /path/to/openbook && /usr/bin/php artisan openbook:cron
```

Without CLI access set `OPENBOOK_WEB_CRON_ENABLED=true` and schedule an HTTPS
request to `/cron/run?token=TOKEN` every minute. The wizard token takes
precedence over `OPENBOOK_WEB_CRON_TOKEN`. Protect the URL even in logs.
404 means disabled, 403 means missing or incorrect token and 429 means
requests are closer than `OPENBOOK_WEB_CRON_MIN_INTERVAL` (default 55 seconds).

Configure [video](media.md#video) and [remote post cleanup](#remote-post-retention)
separately if needed.

## Report retention

Check expiring closed reports in **Database → Maintenance**. Routine cleanup
deletes archived or actioned cases 12 months after closure. Set
`OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` to adjust this (minimum 1 even
when set to 0). Open, reviewed-only or undated cases remain. Reopening and
closing resets the period.

## Remote post retention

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

## Database sanity

After a [backup](backup.md), preview samples in **Database → Database sanity**.
Cleanup removes likes, mentions and notifications pointing to missing items,
including related push notifications. Media files remain. Cron runs this at
most once per day. Preview without changes using
`php artisan openbook:database-sanity --dry-run`. After checking, clean up
from the panel or run `php artisan openbook:database-sanity`.

## Instance statistics and cache

If figures appear stale, check the chart refresh interval. Under **Database →
Maintenance**, clear the statistics cache to force recalculation on the
next visit, including after moderation. History remains intact. Use
`CACHE_STORE=database` or `file` for shared caching. Durations in
`config/stats.php` have a minimum of 300 seconds.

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

## Persistent hashtag history

Maintenance keeps 30 days of daily data and 24 months of monthly data.
History may include deleted content.

**A full rebuild permanently loses counts for removed content.** Use it
only to rebuild history from retained posts and events. Back up first,
pause cron, ingestion and publishing. Run `php artisan down` followed by
`php artisan openbook:backfill-hashtag-stats --reset`. Resume without
`--reset` if interrupted. When complete run `php artisan up` and resume
the paused processes.

## Recovering ignored activities after an update

When a version adds support for previously ignored content, an administrator
can reprocess retained activities:

```bash
php artisan openbook:reprocess-inbox
```

The command queues `ignored` and `pending` entries, excluding `processed` and
`failed` entries. With a database queue, then run
`php artisan openbook:process-inbox`; with `QUEUE_CONNECTION=sync`, processing
happens immediately. This command changes the queue and has no preview: use it
for manual recovery. It can queue jobs already present; previously processed
entries are recognized and skipped.
