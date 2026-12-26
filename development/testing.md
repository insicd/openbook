> Documentation: [English](README.md) · [Italiano](README.it.md)

## Tests

### Local query profiler

`composer install` includes Laravel Debugbar as a development dependency.
With `APP_ENV=local` and `APP_DEBUG=true`, HTML pages show a toolbar with SQL
queries, timings, memory usage and framework details. Set `DEBUGBAR_ENABLED=false`
to disable it locally. It stays disabled in other environments, even with debug
enabled, and is omitted by `composer install --no-dev`. After changing flags,
clear cached configuration with `php artisan config:clear`.

Profiler data in `storage/debugbar` is excluded from Git. Profiling adds overhead,
so use query counts to identify duplicates and measure final performance with
the profiler disabled.

### Experimental REST and OAuth

REST tests cover visibility, ownership, relationships and requests, caching,
OAuth/PKCE and availability across environments. Connected accesses have separate
isolation and revocation tests. Use a dedicated test configuration-cache path to avoid
loading the local MySQL configuration:

```sh
APP_CONFIG_CACHE=/tmp/openbook-rest-tests-config.php php vendor/bin/phpunit tests/Feature/Rest tests/Feature/ConnectedApplicationsTest.php tests/Feature/FollowListTest.php
APP_CONFIG_CACHE=/tmp/openbook-rest-tests-config.php php vendor/bin/phpunit
```

The real-SDK check with isolated SQLite and a loopback server is described in
the [SDK check](#reproducible-sdk-check). It can also boot with APP_ENV=production.
Run it separately from installer tests that remove the installed marker. MySQL query-plan checks are recorded in
the [REST analysis](../analysis/REST_SERVICE.md); SQLite does not replace EXPLAIN
on real plans. iOS/Android devices and interoperability with actual external
apps remain subsequent validation work.


Retention and the complete lifecycle (#119, sprint 5):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Moderation/ReportRetentionTest.php tests/Feature/Federation/FlagInboxTest.php tests/Feature/Admin/AdminDatabaseMaintenanceTest.php tests/Feature/Console/PurgeDatabaseCommandTest.php
OPENBOOK_TEST_REPORTS_MYSQL=1 APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Moderation/FederatedReportMysqlPersistenceTest.php
```

The retention suite is shared by SQLite and MySQL: local/federated cases,
terminal states, missing dates, exact boundary, months without overflow,
configuration, reopening, automatic closure and minimal receipts after expiry.
The signed HTTP flow traverses staff examination and action, command-line
cleanup and redelivery without recreating a case. Admin permissions, panel
counts, audit and index rollback are verified. The MySQL test checks EXPLAIN
for actual count and DELETE queries. These tests do not establish online
interoperability with another implementation: delivery from a remote test
instance to a reachable Openbook instance remains pending.


Manual actions (#119, sprint 4):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Admin/AdminFederatedReportActionTest.php tests/Feature/Admin/AdminReportModerationTest.php tests/Feature/Admin/AdminCommentReportTest.php tests/Feature/Events
```

Covers all four content types for administrators and moderators, explicit
selection, denied roles, targets from other cases, subjects that became remote,
repeated deletion and removed targets, audit, closure without sanctions, media
cleanup and ordinary Delete activities without report data. The moderation
MySQL test also checks command query plans. Browser checks cover submission
of selected references, dynamic labels and colour, four viewport widths,
Italian profile layout and fallback without JavaScript.

Federated report panel (#119, sprint 3):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Admin/AdminFederatedReportTest.php tests/Feature/Admin/AdminReportModerationTest.php tests/Feature/Admin/AdminCommentReportTest.php tests/Feature/Admin/AdminAccessTest.php tests/Unit/Support/FinnishTranslationsTest.php
node tests/Browser/reports.cjs
```

The suite covers provenance, five types, staff permissions, private previews,
handled and missing cases, escaping, review/dismissal, dashboard and pagination.
The browser fixture uses in-memory SQLite and production Blade/CSS at desktop
and mobile sizes; `OPENBOOK_REPORT_SCREENSHOTS` saves screenshots. Like other
browser checks it requires Playwright; `BROWSER_EXECUTABLE_PATH` selects an
already installed compatible local browser. The report MySQL test also checks
all queue and preview query plans, running ANALYZE only on temporary tables
after bulk loading.

Incoming federated reports (#119, sprint 2):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Federation/FlagInboxTest.php tests/Feature/Moderation/FederatedReportPersistenceTest.php tests/Feature/Federation/InboxSignatureTest.php tests/Feature/Federation/InboxActivityProcessorTest.php tests/Feature/Federation/EventInboxActivityTest.php
```

Tests cover the signed inbox, job and persistence for all five types, including
missing content, privacy, redelivery after cleanup, invalid signatures, blocks
and ordinary forwarding through Linked Data signatures/relays or origin refetch.
The MySQL test below also checks actual resolver query plans, motivations over
64 KiB and rollback of the LONGTEXT extension.

Federated report persistence (#119, sprint 1):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Moderation/FederatedReportPersistenceTest.php tests/Feature/Moderation/ReportPostTest.php tests/Feature/Admin/AdminReportModerationTest.php tests/Feature/Admin/AdminCommentReportTest.php
OPENBOOK_TEST_REPORTS_MYSQL=1 APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Moderation/FederatedReportMysqlPersistenceTest.php
```

The MySQL/MariaDB test uses `OPENBOOK_TEST_MYSQL_*` (including the optional
socket) and creates/drops only random `openbook_reports_test_*` schemas.
When enabled, connection or migration errors fail the test. Coverage includes
the five types, existing local cases, automatic closure, atomic rollback,
redelivery after case deletion, foreign keys, two-process concurrency and
EXPLAIN for receipt and target queries. `Reports/flag.json` is an illustrative
fixture, not captured from a live server.

Sprint 1 prepares persistence; sprint 2 adds the reception described above.
The UI is described in the panel section above. Migration `2026_10_23_000000_extend_reports_for_federation`
preserves local cases; rolling it back deletes federated cases and receipts
before restoring the mandatory local reporter. Maintenance and live
interoperability verification belong to subsequent sprints.

Instance statistics:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/StatsTest.php tests/Feature/StatsCacheTest.php tests/Feature/DeliveryStatsTest.php
```

Tests cover authorization, statistics filters, UTC buckets, monthly top hashtags,
shared cache/expiry, admin reset, no automatic invalidation, reset races,
fallback, uncached errors and repeated post/event deliveries. Delivery tests use
file-backed SQLite for a real second connection; others use in-memory SQLite,
without modifying the instance database. MySQL query/increment checks are
recorded in [ANALYTIC_STATS_EXPLAIN](../analysis/ANALYTIC_STATS_EXPLAIN.md), including
UNION branches, cache miss/hit and four concurrent processes. Local timings are
not guarantees for other installations. Run the full suite before a PR.


Following CSV (#117):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/FollowingCsvTest.php tests/Feature/SettingsTest.php
OPENBOOK_TEST_CSV_MYSQL=1 APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/FollowingCsvMysqlTest.php
```

The SQLite tests cover private exports, direct imports, Mastodon and headerless
CSV formats, invalid files, duplicate and pending follows, protected accounts,
remote resolution and ordinary delivery jobs. The optional MySQL test creates
an isolated schema using the `OPENBOOK_TEST_MYSQL_*` settings below. It checks
EXPLAIN for the first and subsequent export pages and known-account lookup,
and exports more than one page without changing the application database.
The export checks capture the actual three page queries, including the cursor,
require a covering `follows_export_index` without filesort or full table scans,
and verify exact exported accounts and pending-follow exclusion. The index
migration is rolled back and reapplied on both SQLite and MySQL without
changing follow data or the export. Apply `2026_10_24_000000_add_follow_export_index`
when updating an instance.

Account departures (#117):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/AccountMigrationTest.php tests/Feature/AccountAliasesTest.php tests/Feature/Federation/RemoteAccountMoveTest.php
```

The SQLite tests cover verification, confirmation, ordinary delivery, profile
signatures, notification behavior, removal and subsequent moves.

Settings tabs:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/SettingsTest.php tests/Feature/ProfileFieldsTest.php tests/Feature/UserTimezoneTest.php tests/Feature/PushSubscriptionTest.php
```

These tests cover the Profile, Account and privacy, Notifications and Account
migration and Import and export tabs, return destinations after saves and validation failures, and
localized migration examples with the configured instance name.

Federation checks to run on an online instance:

- Move a Mastodon account to Openbook after preparing its alias. Check that
  incoming Follow requests retain the destination account's approval rules.
- Move an Openbook account to Mastodon. Check reception of the signed Move,
  transfer of remote followers, and the #116 notification for local followers.
- Check the old account's profile notice and continued use, then remove the
  notice and check the Actor Update with `movedTo: null`.

These checks are still pending and require an instance reachable by remote
servers. Automated tests cover the local flows and payloads, but do not replace
this interoperability check.

Account arrival and aliases (#117):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/AccountAliasesTest.php tests/Feature/Federation/RemoteAccountMoveTest.php tests/Unit/Infrastructure/Security/LinkedData/LinkedDataSignatureTest.php
```

These cover ownership, canonical public aliases, limits/removal, profile Update
signatures, verified local destinations, unchanged follows and ordinary incoming
follow approval. The #116 remote destination and profile discovery regressions
remain covered. No database migration is added by this stage.

Personal time zones:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test tests/Feature/UserTimezoneTest.php tests/Feature/UserDatePresentationTest.php tests/Unit/Support/UserDateTest.php
node tests/Browser/timezones.cjs
OPENBOOK_TEST_TIMEZONE_MYSQL=1 APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test tests/Feature/UserTimezoneMysqlTest.php
```

The MySQL check uses `OPENBOOK_TEST_MYSQL_HOST`, `PORT`, `SOCKET`, `USERNAME`
and `PASSWORD` (with the same prefix). It creates and drops a random schema,
never migrating the application's database, and verifies rollback, nullability
and defaults. Browser checks use in-memory SQLite and cover detection, device
changes, explicit preferences, guests, events, missing JavaScript/Intl/cookies
and POST responses never being repeated. Verification screenshots are saved
in the system temporary directory.

Language selection and authentication pages (#103):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test tests/Feature/LocalePreferenceTest.php tests/Feature/GuestLocaleTest.php tests/Feature/Auth tests/Feature/SettingsTest.php tests/Feature/HomeGuestFeedTest.php
node tests/Browser/locales.cjs
```

The optional browser check uses the production layout and CSS with in-memory
SQLite. It checks desktop/mobile, keyboard navigation, form submission and
the guest menu without JavaScript. Like the other browser checks it requires
Playwright; `BROWSER_EXECUTABLE_PATH` can point to an installed Chromium.

Finnish translations can also be checked with:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test tests/Unit/Support/FinnishTranslationsTest.php tests/Unit/Support/CompactNumberTest.php tests/Feature/FinnishLocaleTest.php
OPENBOOK_BROWSER_LOCALE=fi node tests/Browser/locales.cjs
```

These checks cover all five files, keys, placeholders and plural ranges,
as well as selection, registration, dates and the decimal separator.

Local poll foundations (#121) can be checked with:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Polls/LocalPollFoundationsTest.php tests/Feature/Posts/PostPublicationStagerTest.php
```

These cases cover persistence, validation, canonical/outbox Questions,
audience, immutability, deletion and expiry after video staging.
`LocalPollMysqlPersistenceTest` reuses the cases in isolated random schemas and
adds migration rollback and EXPLAIN checks. Enable it with
`OPENBOOK_TEST_POLLS_MYSQL` and the `OPENBOOK_TEST_MYSQL_*` variables described
below, selecting the class with `--filter=LocalPollMysqlPersistenceTest`.

Local/federated vote collection (#121, sprint 2):

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Polls/LocalPollVotingTest.php tests/Feature/Federation/LocalPollVoteImportTest.php
```

`LocalPollMysqlVotingTest` repeats domain cases in isolated MySQL schemas and
checks real concurrent submissions and EXPLAIN plans. Enable the same opt-in
variables and select `--filter=LocalPollMysqlVotingTest`. No new migration is
introduced by sprint 2. These checks exercise services and inbox processing directly.

Poll results and scheduled closure (#121, sprint 3):

```bash
php artisan migrate
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Polls/PollResultsTest.php tests/Feature/Console/ProcessPollsCommandTest.php
```

The new migration adds transient `poll_distributions` snapshots. For manual
checks, `php artisan openbook:process-polls --max-time=5` prepares jobs and
`php artisan openbook:deliver --max-time=5` sends them; `openbook:cron` already
includes both. `--limit=1 --batch-size=1` on the poll command lets you inspect
partial progress and resume in a later pass. `PollResultsMysqlTest` adds real
concurrent cron processes and EXPLAIN checks of every recipient UNION branch,
using the same isolated-schema opt-in variables described below.

Poll creation/voting UI (#121, sprint 4):

```bash
php artisan route:clear
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --compact tests/Feature/Polls/LocalPollUiTest.php tests/Feature/Polls/RemotePollUiTest.php
node tests/Browser/polls.cjs
```

The optional browser check renders production Blade partials against in-memory
model fixtures, loads production JS/CSS and checks desktop/mobile fields,
Unicode limits, modal reset/edit isolation, results switching and vote feedback.
It requires Playwright and an installed browser (`BROWSER_EXECUTABLE_PATH` can
select one). Native links are checked with JavaScript disabled; HTTP tests cover
native option controls and submissions. PHPUnit uses an isolated routes cache
path, avoiding stale routes from the developer instance.

For post-detail back navigation, an optional browser check uses the production
JS/CSS with a local HTTP fixture for ordinary form redirects:
`node tests/Browser/post-back.cjs`. It requires Node.js, Playwright and an
installed browser on the development machine; these are not application or
hosting requirements. `BROWSER_TYPE` (default `chromium`) and
`BROWSER_EXECUTABLE_PATH` can select an existing browser. This check complements
PHPUnit and does not replace a test on an actual iOS installed web app.
The post-back browser check waits for `hashchange` state processing rather than
just the URL change, then verifies session/history agreement after back and
forward, refresh, and return to the list.

For the profile editor, `node tests/Browser/profile-fields.cjs` checks the
production Blade partial, JS and CSS with legacy values, add/remove buttons,
the shared eight-field limit and desktop/mobile layouts. It also requires PHP
and uses the same optional browser tooling described above.

The project uses PHPUnit. The suite runs by default on in-memory SQLite (see
`phpunit.xml`), so it does not need a MySQL database to run:

```bash
php artisan test
```

Author-only poll answers (#121, sprint 5) are covered by `PollVotersTest`;
`PollVotersMysqlTest` repeats pagination/deletion cases and checks actual query
plans with 211 target voters and 1,000 voters belonging to another poll. The
browser fixture also checks option links, keyboard navigation and pagination
on desktop/mobile, without accessing the application database.

Remote poll foundations are covered by `RemotePollDocumentTest` and
`RemotePollPersistenceTest`, using anonymized fixtures in
`tests/Fixtures/Federation/Polls`. An optional MySQL/MariaDB check runs the same
persistence, voting and database-queue transaction cases, plus migration rollback,
two-process concurrency and `EXPLAIN` checks:

```bash
OPENBOOK_TEST_POLLS_MYSQL=1 php artisan test --filter=RemotePollMysqlPersistenceTest
```

It uses `OPENBOOK_TEST_MYSQL_HOST`, `OPENBOOK_TEST_MYSQL_PORT`,
`OPENBOOK_TEST_MYSQL_USERNAME` and `OPENBOOK_TEST_MYSQL_PASSWORD`; optionally
`OPENBOOK_TEST_MYSQL_SOCKET` selects a Unix socket. The account must be able to
create and drop schemas named `openbook_polls_test_*`. Each case creates its own
random schema, runs the application migrations and drops that schema afterward.
It never migrates or clears the local application database or the database named
by `OPENBOOK_TEST_MYSQL_DATABASE`. Use a throwaway server. Without the opt-in
flag these tests are skipped; with it, connection or migration errors fail.
Import and the voting service are connected to the web interface.
`RemotePollVotingTest` covers single/multiple choice, idempotency, rollback and
retry; `DeliverPollVotesCommandTest` covers consumption by the existing command.
`RemotePollUiTest` covers feed, detail, HTML/JSON forms, privacy across viewers,
content warnings and previous choice snapshots.
When production configuration is cached, point `APP_CONFIG_CACHE` to a nonexistent
path to preserve the local cache while using the test configuration:

```bash
APP_CONFIG_CACHE=/tmp/openbook-test-config.php php artisan test --filter=Poll
```

### Manual poll verification

After updating this branch on a development instance, refresh stale caches and
apply migrations (the automated tests do not modify the application database):

```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate
```

If the deployment normally caches configuration/routes, regenerate those caches
through its normal deployment procedure after updating.

1. Open an already imported remote post using `polls.post_id`, rather than
   `source_item_id`. Check option text, aggregate counts and closed/open state.
2. Create a public local poll with a five-minute duration. Start with two options,
   add/remove options, and try both single and multiple choice (up to six).
   Include an attachment and a content warning in one example.
3. From a second account, show results, return to choices and vote. Confirm the
   personal answer and final choice; another account must not see that answer.
   As the author, open “Answer details”, switch options and inspect participants.
   The same URL must reject another account, including a moderator/admin.
4. Repeat in a private local community and with followers-only visibility.
   Check that an excluded account cannot open or vote on the post. Edit the
   text: definition and visibility must remain fixed.
5. After five minutes, check closure, then run `php artisan openbook:cron`.
   This processes the inbox, records closures, prepares snapshots and attempts
   ordinary queued delivery. No extra cron entry is required. A preparation-only
   pass is `php artisan openbook:process-polls --max-time=5`.
6. With a second test federation instance, verify publication, incoming single/
   multiple votes and results/closure Updates. These live interoperability
   checks complement the automated HTTP fixtures; they require test accounts.

The suite covers bootstrap/installer/authentication, the local social domain
(posts, media, comments, reactions, follows, feed, notifications), identity and
social federation (`tests/Feature/Federation`,
`tests/Unit/Infrastructure/Security`), communities
(`tests/Feature/Communities`), and interoperability cases (Article/Video/
attachments, Pixelfed Atom fallback, Wafrn blog API, Lemmy Accept, World/
discover, profile photo roll). In particular:

- generation and verification of HTTP Signatures, `SsrfGuard` (rejection of
  private/loopback/reserved IPs, DNS that resolves to non-public addresses,
  resolution failures), WebFinger, NodeInfo, content negotiation on
  profile/post/comment (including visibility rules for anonymous requesters and
  the `Tombstone` representation), outbox/followers/following collections, and
  the full inbox lifecycle at the transport level (correctly signed activity,
  missing signature, tampered body, signing Actor mismatch, unsupported
  content-type, body too large, deduplication, shared inbox);
- `InboxActivityProcessor`: every activity type (`Follow` toward open and
  protected accounts, `Accept`/`Reject` of an outgoing follow, `Undo`,
  `Like`/`Announce` and their `Undo`, `Create` of a relevant post or reply,
  `Delete`, `Update` with a `Note` object and with a `Person`/`Group` object
  including rejection of a document that declares an id different from the
  signing Actor) and the case of an unknown signing Actor;
- `ActivityDelivery` and `DeliverActivityJob`: deduplication of shared inboxes,
  exclusion of local/not-yet-accepted followers, delivery rules for direct
  messages, correct HTTP signature of the outgoing request, permanent failure
  without a private key, retry on a non-2xx response;
- remote suspension (`RemoteSuspensionTest`): origin flags and incoming Updates,
  reactivation without undoing local moderation, preserved cached content,
  read-only UI, rejected direct interaction requests, suspended comments under
  other authors' posts/events, and automatic sharing paused without losing its
  setting;
- `RemoteActorResolver::resolveByUri()`/`resolveByHandle()`: fetch and cache
  with TTL, rejection of a document that declares an id different from the one
  requested, refusal to treat a local URI as remote, WebFinger resolution;
- the full "local action → activity delivered to a remote Actor" cycle
  end-to-end for `Follow`/`Unfollow`, `Like`/`Unlike`, `Announce`/`Unannounce`,
  publishing and deleting posts and comments (including the HTTP controllers);
- remote search (`/cerca`) and the profile page of a cached remote Actor
  (`/attori/{id}`, including the redirect to the canonical profile when the id
  corresponds to a local Actor);
- `RemoteFollowCollectionsFetcher` (`RemoteFollowCollectionsFetcherTest`):
  visiting a remote profile queries the `followers` and `following`
  collections (TTL `OPENBOOK_COLLECTIONS_CACHE_TTL_HOURS`, default 24h) for
  `totalItems` counts and a first-page sample, without writing into the local
  `follows` graph; join date comes from `published` on the Person document;
- `RemoteOutboxFetcher` (`RemoteOutboxFetcherTest`): on the first load of a
  remote Actor's profile page (or after cache expiry) the most recent public
  posts from their real outbox are fetched and shown, excluding replies,
  non-public posts, and any item that declares an author other than the outbox
  owner; if the outbox is a stub (only `totalItems`, typical of Pixelfed) the
  Atom feed is used; no new request before cache expiry; the attempt is still
  recorded when the remote server does not respond, so later loads are not
  slowed down; no mention notification is generated for content retrieved this
  way (it is not a "just happened" event);
- `RemoteRepliesFetcher` (`RemoteRepliesFetcherTest`, `SignedFetchTest`):
  opening a remote post (e.g. from the feed of someone you follow) queries the
  `replies` collection of the original Note (TTL
  `OPENBOOK_REPLIES_CACHE_TTL_HOURS`), also following Mastodon's typical `next`
  pagination (where the first page is often empty); the same Note GET updates
  like/share card counts from `likes`/`shares` `totalItems` (at most one extra
  GET per collection if the total is not inline); GETs are signed
  (authorized fetch) with the visiting user's key or a fallback local Actor;
  public/unlisted comments from third parties are cached without generating
  notifications; replies to already-known comments under the same post are
  nested correctly;
- follower/following lists (`FollowListTest`): public visibility for a local
  profile, exclusion of still-pending requests, correct follow/unfollow button
  state per row, redirect of a remote Actor's list when it actually corresponds
  to a local account, authentication required for a remote Actor's list.
- the Settings page (`SettingsTest`): authentication required, update of
  name/biography/profile fields with synchronization of the name on the federated Actor,
  upload and replacement of the avatar (with removal of the previous file),
  rejection of a non-image file, change of interface language actually applied
  by the middleware, propagation of default visibility to the composer,
  synchronization of "Manually approve new followers" between `user_settings` and the Actor,
  exclusion from suggestions when the account is no longer "discoverable",
  sending of a federated `Update` to remote followers when the public profile,
  the "Manually approve new followers" option, or the `discoverable`/`indexable` flags
  change (and its absence when only purely local preferences change); the
  profile image upload service (`ProfileImageUploaderTest`): separate paths for
  avatar/cover, removal of the previous file, type and size validation,
  resizing of oversized images, permissions of the directory created on first
  upload correct even with a restrictive PHP-process `umask` (also verified for
  post attachments in `MediaUploaderTest`); construction of the avatar/cover
  URL (`Tests\Unit\Domain\Profiles\ProfileTest`), to avoid regressions on the
  choice of the "public" disk instead of the `asset()` helper.
- the "World" section (`WorldTest`): the timeline shows only public remote
  posts already in cache and excludes both local posts and non-public remote
  ones; authentication required; ranking of accounts to discover (priority to
  accepted local followers, then to the most recent activity), exclusion of
  anyone with neither a local follower nor a post in cache, exclusion of anyone
  already followed by the visitor; `/mondo/scopri` page with the full list and
  infinite scroll.
- share visibility (`AnnounceVisibilityTest`): a shared post (local, from
  another local Actor, or remote) appears on the profile and in the personal
  feed of the person who shared it with the "shared this post" label; ordering
  by share time even when the original post is much older; no redundant label
  when sharing your own post; disappearance from the profile after undoing the
  share; no label on the original author's profile.

A small subset of tests (`Tests\Feature\Installer\InstallerMysqlFlowTest`)
specifically checks installer step 2 (connection and migration) against a
**real MySQL/MariaDB server**, because this behavior cannot be exercised
reliably with SQLite. These tests skip themselves (`markTestSkipped`) if they
do not find a reachable server with the credentials given by the environment
variables `OPENBOOK_TEST_MYSQL_HOST`, `OPENBOOK_TEST_MYSQL_PORT`,
`OPENBOOK_TEST_MYSQL_DATABASE`, `OPENBOOK_TEST_MYSQL_USERNAME`,
`OPENBOOK_TEST_MYSQL_PASSWORD` (sample values already present in
`phpunit.xml`). To actually run them, start a throwaway MySQL/MariaDB instance
with those credentials before launching the suite.

### Email verification before content creation

Existing publication tests use `CreatesAccounts::emailVerificationStates` to
exercise verified and unverified authors without duplicating payload matrices.
Auth and OAuth tests verify publishing after confirmation with the same session
or Bearer; creation tests check that rejection leaves content, files, counters
and notifications unchanged. Follow, reaction, boost and settings cases run in
both states. Video staging/finalization and CLI cases cover held publications,
no consumed attempts, other authors progressing and resumption after verification.
Run the Auth, Posts, Comments, Events, Communities, Messaging, Rest, Settings,
SocialGraph, Reactions and Console suites, then the full suite.

## Reproducible SDK check

The repository includes a test with the real oidc-client-ts library, an isolated
SQLite database and a loopback PHP server. Browser login/consent is simulated
through HTTP with a cookie jar and real CSRF checks; the SDK generates PKCE/state,
validates the callback and performs token exchange itself. It then reads `/me`
with the authenticated Person and checks 200/304/401, then closes the access from settings with real CSRF
validation. It checks that the Bearer and refresh token are rejected while the
website session stays open. Signing keys are generated automatically during the
flow; the test verifies encrypted database storage without provisioning key files.
The test deletes temporary data and does not use the local
OpenBook database. It is not a React rendering test or an iOS/Android device test.

```sh
npm install --prefix /tmp/openbook-oauth-sdk oidc-client-ts@^3 --ignore-scripts --no-audit --no-fund
NODE_PATH=/tmp/openbook-oauth-sdk/node_modules node tests/Client/oauth.cjs
```

An installed-instance marker is required, as with the other application
tests. Run this check separately from the installer tests that temporarily remove
that marker. A loopback listening port and Node.js with fetch/Web Crypto are needed.

## Production-environment check

The same check can boot the application in production:

```sh
APP_ENV=production OPENBOOK_OAUTH_TEST_ENV=production NODE_PATH=/tmp/openbook-oauth-sdk/node_modules node tests/Client/oauth.cjs
```

SQLite, keys, sessions and the loopback server remain isolated. The fixture
verifies that production forces HTTPS, then overrides URL generation and Secure
cookies only for its HTTP loopback transport. CSRF, PKCE/state and revocation
are real; this is not a TLS deployment test. Deployments use HTTPS and Secure cookies.
