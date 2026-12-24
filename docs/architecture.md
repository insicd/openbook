> Documentation: [English](README.md) · [Italiano](architecture.it.md)

# Using Openbook

Openbook lets you publish, follow people, hold conversations and participate in
communities and events. Your account can interact with people on the same
instance and with accounts on other compatible Fediverse services.

## Registration and interface language

During registration you can enter uppercase letters in your username:
it is saved in lowercase. You can customize your profile's display name.

The language icon in the top bar opens the available languages:
Italiano, English and Suomi (Finnish). Before login,
Openbook uses your browser's language; an explicit choice is remembered on
the same browser for one year and takes precedence. New accounts inherit
the language used during registration.

After login, your account preference takes precedence. Changing it in the bar
also updates **Settings → Account and privacy → Language**, including for visits from
other devices. Switching language reloads the current page. On mobile,
signed-in users can find the selector in the menu of additional options.

The public **Credits** page (`/crediti`) lists sources and licences for the
components and data used by Openbook. Find it next to the version number
in the footer and in the sidebar.

## Publishing and reading posts

The web editor supports bold, italic, strikethrough and inline code for posts,
comments and replies. Select text or turn a style on before typing. The saved
Markdown includes formatting characters in the length limit. If the editor
cannot reproduce existing Markdown exactly, the original text stays editable
as Markdown.

Choose post visibility at the top right above the text area. Unlisted posts
remain public and can appear in followers’ home feeds, but do not appear
in World. The emoji picker sits beside the formatting controls. You can
add alternative text to each selected file or remove it individually. The lower
toolbar groups attachments, polls and location, followed by title and content
warning. When available, Community appears on the far right. Opening another
panel preserves the values you have already entered.

For each new post submitted through the website, the server records OpenBook
as the application, Web as the platform and the version at submission time.
Video processing and later edits preserve these values. Deleting the post
also removes this information.

The post detail page shows the application name reported by the client and,
when available, the platform to the right of the hashtags above the post actions. If the name is missing,
the label is omitted. The page never displays the application version.

Text supports Markdown, links, hashtags and mentions. You can attach images and
audio; local video uploads are available when enabled by the administrator.
Videos require processing and publish when it finishes. Content warnings let
readers choose when to reveal text and attachments. Click an image to open it
full screen; use arrows to browse and Esc to close.

OpenBook publishes new JPEG, WebP and AVIF attachments for posts, comments
and event covers as WebP at quality 91. With libvips, supported Ultra HDR
JPEGs and HDR AVIFs without alpha produce two full-size files at quality 90.
Web and REST clients receive a 10-bit HDR AVIF. ActivityPub keeps
the Ultra HDR JPEG as the primary file and advertises the AVIF alternative.
Standard JPEG readers display the SDR image. Transparency takes priority
over HDR. PNG stays lossless and GIF files are preserved. For static images
larger than 900 pixels on their longest side, previews use AVIF at quality
80 or WebP at quality 88. If GD cannot encode WebP, it falls back to JPEG
at quality 88 for JPEG inputs and PNG otherwise. GD does not preserve HDR.
Existing images are unchanged.

When a remote post includes FEP-ee3a `exifData`, the info button shows camera and exposure settings for each photo. REST exposes the same optional values in `postAttachments[].mediaExif`. Openbook ignores location, timestamps and serial number tags and does not fetch files to extract metadata.

In **Account and privacy**, you can choose to share camera details for new photos.
This is off by default. It applies to photos you add to new or existing posts.
It does not change previously published photos. For posts queued with a video,
sharing must also be enabled when the post is published.

When enabled, Openbook reads available camera settings before conversion.
A REST client can supply `postAttachments[].mediaExif` in a multipart request.
Each supplied value overrides the corresponding file value. People who can
see the post can read these details, including on compatible servers through
FEP-ee3a. The shared fields exclude GPS, dates, owner and serial number tags.
The preference does not change how files are processed. GIFs and images
stored without a processor may retain their original metadata.

Photo posts in the feed and post detail show one image at a time. Swipe, use the arrows or select a dot to browse. Very tall or wide previews may be cropped. Open the image to see the entire photo at full resolution.
If the image fails to load, you can read its alt text when available and select **Try again**.

Icons below a post let you like, comment and share it. The three-dot menu offers
available content actions, including editing and deleting your own posts.
Shares retain the link to the original and appear in the sharer’s timeline.

In lists, the card header opens the local detail page. The author’s name opens
their profile; a remote post’s date opens the original on its source server.
The Back control on the detail page returns to the previous page when the post
was opened from the same instance.

A small grey route icon at the bottom right indicates the first acquisition
source, when known: community, relay or RSS/Atom feed. Click or tap the icon
to read its description in the same type of information panel used by the
editor’s Markdown hint. Sources are identified by host and path; URL credentials and parameters are omitted. The icon is absent
when no source was recorded and in embedded quoted posts.

## Post collections

Use the bookmark icon below a post to save it in a collection or create one.
Select a checked collection again to remove the post from it. The bookmark
stays highlighted while the post belongs to at least one of your collections.
New collections are private. The **Collections** tab on a profile appears
between Photos and videos and Events. The owner sees all collections; other
visitors see public collections only.

You can also save profiles from the three-dot menu by choosing **Add to a
collection**. Use the same picker to remove them. Profiles appear above the
saved posts, where you can follow them or see an existing or pending follow.

A crossed-out eye marks private collections in the save menu. Collections can
have an optional description of up to 2,000 characters. It appears below the
name in the list and detail and supports Markdown, links, hashtags and mentions.
The owner can edit or clear it from the collection detail.

Open a collection to read its saved posts within the profile page, below
the profile header and tabs. The biography and additional profile fields
are shown only on the Posts tab. The owner can change the collection’s
visibility using the selector at the top right. Changes are saved
automatically. Existing post visibility rules still apply to the owner. Other visitors only see public posts whose authors permit
collection; a missing preference permits collection unless prohibited.
Saving does not copy or republish the post. OpenBook collections are available
on the website.

The **Collections** tab on a remote profile can display public, listed Mastodon
profile collections. OpenBook caches the index and collection details for 24
hours. Opening a collection shows known profiles in the curator's order. Newly
discovered profiles become available as the federation queue resolves them.

## Editing comments

On a comment you published, open the three-dot menu and choose **Edit**, above
**Delete**. Edit the text and save, or choose **Cancel** to return to the comment.
Existing attachments and the reply relationship are preserved. Only the author
can edit a local published comment; this also applies to comments on remote
posts. Edited comments show an edit indicator. Comments on events are unchanged.

## Visibility

Choose visibility before publishing:

| Visibility | Who can read |
| --- | --- |
| Public | Anyone; the post may appear in public lists. |
| Unlisted | Anyone with the link; the post stays out of public lists. |
| Followers only | The author and authorized followers, according to current permissions. |
| Direct | The author and mentioned recipients; use Messages for conversations. |

Private communities apply their own access rules. Sharing a link or quoting
restricted content preserves those rules. A copy already delivered to another
server also depends on that server’s rules and administration.

## Polls

The poll icon opens two initial answer fields. Add options one at a time up to
six, with at most 50 characters per answer. The post text is the question.
Allow one or multiple answers and choose a duration from five minutes to seven
days; the initial duration is one day.

After publication, options, mode, deadline and visibility stay fixed. You can
correct the post text. Duration starts at actual publication, including posts
with a video awaiting processing.

**Vote** confirms a final choice. **Preview results** shows aggregates before
voting; **Back to options** restores selection. After voting, your answer and
“You voted on …”, with date and time, appear beside the participant total.
The poll closes at its deadline. In multiple-choice polls one person can
contribute to several answers: percentages may add up to more than 100%, while
participants are counted once.

The author can open **Answer details** to inspect local and remote voters per
option, with pagination. Other users see aggregates and their own choices.
The information icon beside the actions explains these rules. Polls are not
anonymous to their author. Deleted accounts’ contributions remain in the totals
with their identities detached.

Polls are available in personal posts and local communities, including private
ones. Private conversations, comments, events and publishing to remote
communities are excluded. Closure is scheduled: its date and time stay as
chosen at publication. For polls from other servers, see
[remote polls](federation.md#remote-polls).

## Home, hashtags and search

Home shows your posts, posts from followed accounts and their shares in reverse
chronological order. While a follow request is pending, Home includes that
account’s posts and shares you already have permission to see. Followers-only
posts require an accepted follow request.
Following a hashtag also brings relevant public posts
already known to the instance into Home. Followed hashtags are private account
preferences.

While you follow fewer than 10 people and hashtags combined, a welcome panel
above the posts suggests how to populate your feed. Accepted follows of local
and remote people and followed hashtags count; communities and pending requests
are excluded. The panel disappears at 10 and returns if the total drops below 10.
It appears only at the start of the feed. The actions for exploring communities
and trending topics appear after the staff and before the suggested people;
“Discover more people” follows the suggestions.
The “From the fediverse” list appears only while you follow zero people and
hashtags; after your first follow, the button at the bottom lets you keep exploring.

Search finds known profiles (people, bots, RSS feeds and public communities),
hashtags and visible events. Typing suggestions stay on those profiles and
hashtags. Submitting a keyword also searches the text of public posts already
known to the instance (local and cached remote), plus local comments. Local
people’s public posts still require their indexing consent. To find a remote
account not yet cached, use its full address `user@domain`. Mentions while
writing recognize local and already-known remote accounts: search for a new
remote address first.

Trending shows hashtags recently used in local public or unlisted content.
Home and World require JavaScript to load their feeds. Profiles, communities
and hashtag pages also provide pagination links with JavaScript disabled.

## Publishing applications

Only administrators can access the Applications report. It uses the public
post filters from `StatsQuery` and counts posts with generator metadata by
publication date over the last 7, 30 (default) or 90 days. Group by application,
platform or the full application/platform/version combination. Missing values
remain visible. Version breakdowns stay outside the general stats datasets.

Counts are split by author origin. Remote counts cover only posts known to
this instance. Applications self-report these values and a post count cannot
be used to infer installations.

## Stats

The **Stats** link in the footers opens a page for signed-in users, with no
staff role required. The page shows retained public posts over the
last 360 complete hours (UTC), and languages of retained public posts and
events over the last two years, combined by language. Content without a
declared language is excluded from the language chart and its totals.

The page also shows accounts by instance, combined regardless of type,
weekly post volume and distinct weekly authors over the last two years.
We show the ten leading instances and languages; remaining languages are
grouped under Other.
Volume and active authors each show a single weekly total series, without
instance filters or a local/remote split. Author counts
must not be added across weeks. On MySQL, the shared query favours the existing
index on visibility, status and publication date; SQLite and MariaDB keep
the query without an index hint.

The hashtag chart includes each of the last 24 calendar months’ top 10
(including the partial current month), plus the top 10 over the entire period.
Each month shows at most ten hashtags: outside the top 10 a series has a
gap, keeping its identity and colour when a hashtag returns. The legend contains only the ten most used
over the period: hover or keyboard focus highlights a series; tooltips also
identify hashtags outside the legend. Ranges stay in UTC; generation times
use the visitor’s timezone.

Post timeline charts also show configured retention durations as vertical
lines with a legend for pertinent and non-pertinent posts. Thresholds use
the dataset generation time and are interpolated between buckets, without
changing data or querying the corpus again. These are duration references:
actual pruning uses first import time, while chart axes use publication time.
Disabled or out-of-range thresholds are hidden; equal durations share one line.
The event calendar, historical hashtag chart, non-timeline distributions and delivery buckets do not
show these references.

Geography shows countries associated with content places, combining posts
and events without a selector. It counts only content with a place, without
computing a corpus-wide total or the percentage of geotagged content.
Unspecified countries and small groups
are combined; no coordinates or authors’ locations are shown. The calendar
groups events published over the last two years by starting month, including
future start dates. Communities show how many eligible public communities
published or shared retained posts, including remote Group actors. Weeks refer
to the original post publication date; each community and each post count once
per week, even if multiple communities shared the same post.

Attachments show images and videos in posts: file totals and weekly trends,
with one dataset shared by both charts. A post may have multiple files or
both types; audio, documents and external embeds are excluded. On MySQL,
`JOIN_PREFIX(att)` favours starting from attachments; SQLite and MariaDB keep
the query without optimizer hints. Polls show the
weekly number of open or closed polls in eligible public posts, without
accessing votes or participants. The join includes only posts with a poll;
no corpus-wide denominator is computed. Weeks without polls have value zero.

Provenance counts processed deliveries of public posts, including known posts,
starting with migration `2026_10_22_000000_create_post_delivery_metrics`. This is
neither a unique-post count nor an HTTP request counter: successful Create,
Update and Announce processing counts once per post delivery. Sources distinguish
relays, inbox without an identified relay (labelled “Direct delivery”), fetch/discovery, RSS and unknown.
The direct-delivery label does not imply that the sender is the original author.
Already known RSS entries can contribute on each import.

Only collection metadata, source identities and daily UTC buckets by source are
stored. There is no journal of post URIs/hashes, authors or communities. Later
deletions, blocks and suspensions do not rewrite history. Private posts and
private communities are excluded at counting time; core message acceptance
checks remain unchanged.

Increments run after the outermost post commit, on a dedicated connection and
in a separate transaction. All errors are swallowed without logging, retrying
or failing the import. Post rollback discards the callback. Collection is best
effort: increments may be lost and internal retries may count more than once;
absolute accuracy is not promised.

Collection also includes public-event deliveries from inbox/relays, outboxes,
URL resolution and refresh. Migration
`2026_10_22_000001_unify_content_delivery_metrics` renames the existing post
buckets to `stats_content_delivery_buckets`, preserving counts and collection
start time (`content_delivery`). Posts and events increment the same daily
source bucket, without a content-type dimension. Events contribute from the
activation of event tracking; earlier deliveries are not reconstructed.
DeliveryStats uses the same post-commit isolation for both types. Repeated
Create, Update and Announce count; later cancellation or deletion does not
retract counts. The chart shows one combined total without a selector.
Queries aggregate the shared buckets without reading content, authors or
participants.

Dataset results are cached through the configured Laravel store (database/file
supported, no worker or Redis required). TTLs in `config/stats.php` have a
300-second minimum: rhythm 5 minutes; instance counts, geography and delivery
15 minutes; other datasets one hour. Weekly volume/authors share one result,
as do attachment totals/trends. Keys contain dataset version, metric and a
shared generation rotated only by the admin command, without user IDs. Responses
remain authenticated and HTTP `private, no-store`.

A small grey information button below each chart shows the effective refresh
frequency and a single “Data updated on” date, using cache insertion time in the visitor’s
timezone, on hover, keyboard focus or touch. Cache hits retain these dates.
If the store is unavailable, results are computed directly and no cache
insertion is claimed. Failed queries are never cached. Misses use a bounded
cache lock; old in-flight computations cannot publish into a new generation.
No uncommitted snapshot is cached.

**Admin → Database → Maintenance → Clear statistics cache** rotates only the
Stats namespace. Other application cache entries and collected delivery buckets
are preserved; datasets rebuild on subsequent requests. The POST requires an
administrator and CSRF protection. Results refresh only when their TTL expires
or an administrator explicitly clears the statistics cache. Edits, visibility
changes, suspensions, deletion, domain blocks and settings changes do not
invalidate cached results. Crossing an hour/day boundary does not bypass the
TTL either. Current query filters and UTC windows are evaluated on the next
recalculation; this cache policy does not change the filters themselves.
Refresh configuration and route caches when deploying these changes.

Each chart loads its dataset as you approach it on the page. Failed requests
can be retried independently. Corpus-based statistics
respect visibility and moderation exclusions, including suspended or deleted
accounts and blocked domains. All aggregate statistics include accounts with
`discoverable=false` and `indexable=false`.
Except for historical hashtag counters, they describe retained content, not the entire Fediverse: deletion and
retention can change the series, and zero does not prove that nothing was
published historically.

### Historical hashtag counters

The hashtag chart combines public posts and events and is an exception to
corpus-based statistics: daily counters
cover 30 days and monthly counters 24 months. They survive local cleanup and
are corrected only inside the shortest enabled retention window. Counts are
approximate, use publication dates in UTC and reflect eligibility when recorded,
without general retroactive moderation recalculation. The tag detail page uses
the daily counters in a compact Chart.js trend within its header, without a data table.
Trending reuses these daily buckets in seven-day SVG tickers, with one query
for up to 100 tags and stable follow-button columns.
See [configuration](configuration.md#persistent-hashtag-history) for automatic
migration population, optional reset and Database-page cleanup.

## Profile and settings

On profile and community pages, click or tap the avatar to enlarge it in the
same viewer used for post images. You can also open it with the keyboard and
close it with Escape. Initial-letter placeholders do not open the viewer.

Open **Settings** from the user menu or **Edit profile** on your profile. You
can update your name, biography, avatar, cover and up to eight fields shared
between Links and Additional information. Images are previewed before saving.
Profile changes are communicated to remote followers.

Preferences let you choose interface language, time zone and initial visibility
for new posts. With **Protected account**, you approve follow requests. You can choose
whether to appear in suggestions and whether to allow indexing of your public
posts. Opting out of suggestions keeps your profile reachable by its exact
address.

In **Settings → Account and privacy → Time zone**, **Automatic — from your device** follows
your browser's time zone, including when travelling or changing devices. Choose
a specific time zone to always use it; you can return to Automatic at any time.
New and upgraded accounts start in Automatic. Interface language is independent
of your chosen time zone.

Messages, poll deadlines and profile dates follow your time zone. Guests also
see times in their browser's time zone. Detection needs no geolocation permission;
in Automatic mode, without JavaScript, cookies or a valid detected zone,
Openbook uses the instance time zone. Changing your time zone does not change
deadlines or publication instants.

## Notifications and messages

The bell opens recent notifications; the Notifications page contains the full
list. Badges update while the tab is visible. Push notifications are available
when enabled and permitted in the browser.

**Messages** contains private conversations. Text messages update a single
notification per conversation. Each recognised share gets its own notification,
even when it includes text or someone shares the same item again.
The notification opens the conversation.

The chat marks notifications as read through the latest incoming message
shown in the visible tab. Later notifications stay unread. Sending or fetching
messages and reading general notifications leave the read position unchanged.
Threads use local arrival order and display the original publication date.

During upgrade, read positions pointing to an outgoing message move to the
last available incoming message before it, or reset to null if there is none.
Valid positions and those whose message was physically removed remain unchanged.

A message can reference one post, profile, event or hashtag. Threads and
previews check access for the current viewer. A shared hashtag is stored
separately from tags used for indexing posts. Opening it does not follow
the tag, and the message stays private.

## World, communities and events

**World** shows public remote content already known to the instance. **Discover**
suggests remote accounts to follow. These pages depend on content received or
fetched by the instance and do not represent a complete Fediverse directory.

**Communities** separates your memberships, local communities and remote ones.
**Events** shows upcoming and past appointments and lets authenticated users
create them. For memberships, bells, participation and interaction with other
servers, see the [federation guide](federation.md).

## Running an instance

Administrators manage settings, accounts, moderation, blocked domains, queues
and maintenance from the administration panel. Moderators can use functions
assigned to their role; staff roles grant no access to another author’s
individual poll answers. **This instance → Public visibility** controls anonymous
web browsing and the optional guest homepage feed (off by default). The feed
shows only the posts allowed by the selected visibility mode; see the
[configuration guide](administration.md#public-visibility-and-guest-homepage-feed).

For installation and updates, follow the [installation guide](install.md).
For cron, maintenance, retention and videos, see
[configuration](configuration.md); for current limits, see the
[roadmap](roadmap.md).
