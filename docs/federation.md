> Documentation: [English](README.md) · [Italiano](federation.it.md)

# Federation

Federation lets an Openbook account follow and interact with accounts on other
ActivityPub-compatible servers. Each server has its own rules, processing times
and available features.

## Open a remote post from its URL

Paste a remote post URL into Openbook's search field and submit it to open the
post on your instance. Openbook retrieves the author and post when they are not
yet known. Public and unlisted posts are supported. This does not follow the
author automatically or import their entire timeline.

Links to copies on other servers are verified against the original post.
Replies in public or unlisted threads open as comments, retrieving a limited
chain of parents when needed. Restricted content is not imported through search. Missing or
blocked content produces a search error. Known content keeps its existing
identity and reading permissions. Searching does not restore deleted content
or send mention notifications and federation activities. The usual post view
can retrieve available replies and counters.

## Federated hashtags

Openbook sends hashtags as links in the content and as structured `tag`
entries. The JSON-LD context of posts, polls and events declares the
`Hashtag` type when present. This lets Mastodon associate posts with its
hashtag timelines after processing a signed activity.

## Incoming federated reports (#119)

Openbook receives `Flag` reports through its ordinary ActivityPub inboxes,
with the same authenticity checks as other activities. Reports may concern
local people and their posts, comments, events and event comments.
The recorded sender is the remote server's authenticated Actor, which does
not necessarily identify the person who originally submitted the report.

A Flag creates a case restricted to moderation; redelivery does not duplicate
it. Unavailable local content is recorded as already handled positively.
Reception neither notifies the reported person nor applies sanctions or changes
content visibility. Sending reports to other servers and synchronising outcomes
are excluded.

In **Admin → Reports**, local and federated cases have distinct labels.
The detail shows the sending Actor and instance, motivation and each reference,
identifying unavailable or access-restricted content. Previews follow ordinary
reading permissions even for staff; a report does not grant access to private
conversations. Administrators and moderators can review and dismiss the case,
including after marking it as reviewed.

From the detail, **User management** opens the existing user tools with their
ordinary permissions. Alternatively, select individual local content items to
delete before pressing **Delete selected and close**. No checkbox is selected by default.
The command closes the case even without selections, for example after taking
action on a user. Deleting an event also removes its comments and attachments,
as in the ordinary flow. Deletions produce normal federated Delete activities,
without the report's motivation or provenance.

The detail separates the report reason and subjects from **Case management**.
**Mark as examined** records examination and leaves the case open;
**Close without action** archives it without applying measures. The final
command shows **Close as handled** without selections or **Delete selected
and close** with selections, including the number of items to remove.
Explanations remain visible on devices without hover. Original addresses and
sender information can be expanded. Forms and selections also work without
JavaScript, with explicit fallback wording for the operations.

Closed cases are retained for **12 months after closure**, configurable;
open or only examined cases are preserved. Existing maintenance performs cleanup
and retains a minimal receipt to prevent duplicates even after case removal.
See [Report retention](configuration.md#report-retention).

### Upgrade and rollback (#119)

Run `php artisan migrate` before using the feature. The four migrations
`2026_10_23_000000`–`000003` extend case data and motivation, add references and
receipts, and index listing and retention queries. No permanent workers or new
services are needed. Rolling back the first migration deletes federated cases
and receipts, because the previous schema requires a local reporter; reverting
motivation from LONGTEXT to TEXT requires texts to fit TEXT capacity, otherwise
MySQL/MariaDB strict mode rejects it. Rolling back only the retention index does
not delete cases or receipts.

## Finding and following a remote account

Search for the full address, such as `name@domain.example`. From the remote
profile you can follow the account and read available content. A protected
account may require follow approval; the request stays pending until answered.

Openbook fetches remote profiles and some content when needed and keeps a local
copy. Fetching may take time or fail when the source server is temporarily
unreachable. Cron handles pending updates and delivery attempts.

A confirmation in the interface means the action has been recorded locally
and federation work queued. Receipt by the other server may happen later.
Following, liking, commenting, sharing and voting follow this behavior.

## Content and updates

The instance receives relevant content: followed accounts, replies to known
content, local mentions and community activities. Visiting a profile or post
may fetch more content. **World** shows public remote posts already known to
the instance, not every post in the Fediverse.

Edits and deletions are communicated between servers. Update timing depends on
cron and the availability of participating instances. Remote servers may apply
different rules for keeping copies. Content warnings and reading permissions
also apply to imported posts.

When an edit arrives through another server, OpenBook can retrieve the newer
version of an already known public or unlisted post from the original server.

OpenBook forwards a public or unlisted reply to the remote followers of the
local author of the original post, including nested replies. Followers of
the immediate parent's author are included when that author is also local.
Forwarding requires that the original activity carries a
verifiable Linked Data Signature. The original author and audience are
preserved. Signed edits and deletions of forwarded replies follow the same
path. Private threads and communities are excluded.

Replies address the original post's author, the immediate parent's author,
and explicitly mentioned people. These recipients appear in the ActivityPub
audience and receive deliveries. An edit also reaches mentions removed from
the previous version. The web reply form suggests the parent's author and
mentions, and lets the writer edit that text. Private communities use the
group audience and the immediate reply recipient.

The ActivityPub permalink of a local public or unlisted post includes the
instance's current totals for likes (`likes.totalItems`), comments
(`replies.totalItems`) and shares (`shares.totalItems`). The share total
includes quotes, just as on the web page. The `replies` collection links to
pages of published comment URLs, including nested replies, newest first.
Receiving servers can fetch the comments from their original servers and use
`inReplyTo` to rebuild the thread when replies did not arrive through their inbox.
The comment total includes nested replies. Updating an
instance recalculates the stored totals for existing posts.

Imported PeerTube videos can show a cover and a Play control. Playback uses the
original server. When that server disables embedding, the cover links to the
original video page.

Alongside ordinary posts, compatible articles, images, videos, polls and events
are recognized. Remote text is displayed safely, preserving supported links
and attachments. The author-declared language appears beside the date when
available; Openbook does not infer language by analyzing the text.

Remote images load from the source server. If the file is removed or the source
blocks access, the image may become unavailable. Content from some services
depends on their federation behavior: for example, Threads makes posts received
after following available when the account has enabled Fediverse sharing.

## Quoting an OpenBook post from another platform

OpenBook advertises automatic quote approval through `interactionPolicy.canQuote`
for public local posts, including posts in public communities. Unlisted posts,
followers-only posts, direct messages and posts in private communities are excluded.

When Mastodon sends a `QuoteRequest`, OpenBook validates the request and
replies through the regular federation queues. Confirmation may take several
cron cycles. Each [FEP-044f](https://fediverse.codeberg.page/fep/fep/044f/)
authorization covers one quote and can be verified at
`GET /quote-authorizations/{id}`. If the original post is deleted or made
non-public, OpenBook withdraws the authorization and sends a `Delete` to
the requesting server.

Posts cached on other servers may require a refresh.

When importing a quote, OpenBook displays the local or remote original once
and removes the matching standalone `RE:` link from the text. If the original
is unavailable or restricted, the link stays in the text. Use **Fetch updates**
on the remote post to reprocess a previously imported quote.

## Quoting from OpenBook

Web and REST users can quote public and unlisted posts outside private
communities. If the original becomes restricted or unavailable, OpenBook
hides the embedded post and omits its generated link and `quoteUrl` when
serializing the quote again. Previously delivered copies may still contain
the link. Private message shares keep their own access checks.

## Attachment formats

OpenBook imports up to 20 supported attachments per remote post, comment,
event or event comment. The local upload limit in the admin panel only
applies to local publishing. Other servers can impose their own limits.

For a local HDR photo, OpenBook sends a single attachment with a string
`url` and `mediaType` set to `image/jpeg`. When the full-size HDR AVIF is
available, OpenBook advertises it through [schema:encoding](https://schema.org/encoding)
with the `schema` prefix defined on the attachment. The thumbnail stays local.
A receiving server may select the Ultra HDR JPEG and lose HDR if it re-encodes it.

On receipt, OpenBook prefers a valid AVIF encoding of the JPEG. For arrays
of links described by [draft FEP-1311](https://fediverse.codeberg.page/fep/fep/1311/#multiple-media-versions),
OpenBook selects the highest resolution and prefers AVIF for equally sized
photos, including when all dimensions are missing. The format alone does
not guarantee HDR. OpenBook stores only the chosen URL and MIME type without
downloading the file. Web and REST clients use it for both preview and detail.
If the chosen URL stops working, OpenBook has no second copy to serve.

## Publishing application

When available, OpenBook includes the publishing application in the
ActivityStreams `generator` of a post (`Note` or `Question`). The embedded
`Application` can include `name`, `operatingSystem` and `softwareVersion`.
OpenBook maps the latter two fields to [operatingSystem](https://schema.org/operatingSystem)
and [softwareVersion](https://schema.org/softwareVersion) in the JSON-LD context.

The application is self-reported. **The version can be read on public posts
via ActivityPub**, even though REST responses omit it. Followers-only posts
keep their audience. Comments and private messages omit the generator.

OpenBook reads the embedded application when first importing a post.
It ignores invalid fields and does not fetch application links. Edits
preserve the original metadata. Other servers may ignore these fields.

## Sharing in private messages

OpenBook checks the local recipient’s preferences before storing a private
message or edit and before fetching shared content. The followers-only
setting requires an accepted follow. Ignored messages generate no notifications.

If an edit replaces the shared post with a `quoteUrl` that cannot be
resolved, the old preview disappears and the link in the text remains readable.

A private reply addressed to a different person goes to the conversation
with that recipient. An explicit recipient takes precedence over mentions
in the text and the parent message. An update cannot move an existing
message to another conversation or make it public.

When you share a post, profile, event or hashtag in a chat, Openbook sends
one reference in `attachment` alongside any media. The message includes
a readable link even when you add no text. Remote profile links point to
the original server. Profiles can include remote bots, groups and feeds.
Sharing a profile does not add it to the conversation. A feed link can
show a profile card on a receiving instance that already knows the feed.
For hashtags, the link points to the tag page on the sending server.

On receipt, Openbook recognises posts, profiles and events shared through
`attachment` or [FEP-e232](https://fediverse.codeberg.page/fep/fep/e232/) in `tag`.
An explicit `Hashtag` attachment opens
the local tag page. Openbook uses the name without fetching the remote
link or following the tag. A hashtag in the text or in `tag` alone does
not create a card. If the local database matches a different spelling
such as `#café` for `#cafe`, Openbook keeps the original text and link
without attaching the other hashtag.

Openbook shows at most one card per message. Matching references produce
one card. Conflicting references leave the original text and links intact.
For an unknown post, profile or event, Openbook tries to fetch it from its
origin. Sharing does not change read permissions. Other software may show
only the link.

## Remote profiles

Profile fields, biography and images are updated from information published by
the source. Links and text remain subject to Openbook’s display protections.
Custom emoji declared by the source appear in the display name, biography,
and both labels and values of additional profile fields. Unknown emoji codes
remain visible as text.
The **Pinned posts** tab appears when visible pinned content exists; pins stay
separate from the ordinary timeline. Fetch errors preserve the last valid list.

An account suspended by its own server retains imported content, while new
interactions are stopped. A later reactivation can restore them after the
profile is updated. Local moderation stays separate from source-server decisions.

When a remote account announces a verifiable move, Openbook notifies local
followers. The notification opens the destination, where each user can choose
Follow; existing follows stay unchanged. The old profile points to the
destination; previous content stays associated with its original author.
Profiles marked as memorial accounts by the source are identified as such.
Local management of memorial profiles and pinned posts remains outside the
current feature set.

## Public collections

An Openbook actor advertises its public collections through
`featuredCollections`. A collection link serves the Web page in a browser
and an ActivityPub `FeaturedCollection` when requested as ActivityPub.
Collections can link to profiles and to public posts that the original
author allows the curator to collect. When you open a remote
collection that needs refreshing, Openbook fetches any unknown profiles and
posts during the request. If the fetch takes longer, the page shows the
available entries and a later visit can complete the collection. Changing a
collection to private closes its ActivityPub endpoint.

Peers discover collections by reading the index on the actor. When a remote
profile declares `canFeature`, Openbook sends a `FeatureRequest` and includes
the profile after approval, together with its authorization. `Add` and
`Remove` notify followers and the affected profile as those entries change.
If the fetched profile declares no `canFeature` policy, Openbook can include
it as a public reference. This is an Openbook extension to FEP-7aa9.
Other Openbook instances can display that reference.
Mastodon requires an authorization to display the profile. A rejection or
revocation takes precedence over this fallback for the same collection.
Changes to public references, the saved post list or description can send an
`Update`. Incoming collection changes invalidate the cached copy, so opening
the collection fetches it again immediately. Periodic refresh after the cache
expires also recovers changes missed during delivery.

For Openbook accounts, **Include my account in suggestions and searches** also
controls automatic approval of collection requests. The account receives a
notification in either case. Turning off the setting revokes existing grants.

## Moving to Openbook from another server

In **Settings → Account migration → Moving from another instance**, add your previous
account using its full address (`name@example.org`) or ActivityPub actor URL. Openbook saves
its canonical actor URL as a public `alsoKnownAs` alias. You can manage up to ten
aliases; removing one may prevent a move that has not yet been verified.

Adding an alias only prepares the destination. Start the move from the previous
account on its original server. Followers on compatible servers may then send
normal follow requests to Openbook. With a protected Openbook account, these
requests still need your approval. Posts, attachments and private messages are
not imported.

If someone on this Openbook instance follows your old account, a verified Move
towards your new local account notifies them and links to the new profile.
They choose whether to follow it; their old follow stays unchanged. A normal
profile update alone does not send this notification.

## Moving from Openbook to another server

On your new server, add your old Openbook account as an alias. Then open
**Settings → Account migration → Move your account** in Openbook, enter the new account address
and choose **Verify destination**. Openbook checks the alias on the new profile.
Confirm the destination with your current Openbook password and the confirmation
checkbox to announce the move.

Openbook marks your profile with the new address and sends a signed Move to
your remote followers using the ordinary delivery queue. Local followers receive
a notification and choose whether to follow the new account. Your old account
remains usable: you can publish, interact and receive new followers. Posts,
attachments and messages stay associated with the old account.

**Remove the move indication** in settings removes the notice and sends a
profile update. Followers already transferred stay where they are. You can
then announce another move using the same verification and confirmation steps.

## Importing and exporting follows

In **Settings → Import and export**, download a Mastodon-compatible CSV of your
accepted follows, including federated communities. Pending requests and RSS
feeds are not included. On the new account, upload that CSV and choose
**Import following**. This adds normal follow requests while preserving existing
follows and requests; protected accounts still require approval.

The import reads the `Account address` column of Mastodon CSV files and also
accepts older files with one address per line. Extra columns are ignored.
The result reports new follows, pending requests, existing relationships,
duplicates and addresses that could not be imported. The upload is processed
immediately; outgoing Follow activities use the normal delivery queue. Unknown
accounts must first be resolved on their remote server.

Files must use UTF-8 and contain at most 1 MiB and 10,000 rows. Uploaded CSV files
are not retained. Only the authenticated owner can export their follows or
import new ones. This feature is also available independently of account moves.

## Communities

Local communities are available in **Communities**. You can create, join and
publish to them according to assigned permissions. Private communities require
approval and restrict access to authorized members. Management can be shared
with community moderators.

To find a remote community, search `name@domain`, join and open its profile.
The composer is available to members according to remote-server support.
The bell lets you receive in-app notifications for posts relayed by the
community. Notifications in another service’s client also depend on its own
preferences.

The list separates **Your communities**, **Local communities** and **Remote
communities**. You can cancel a membership request while it is pending.
Local polls are supported in local communities; publishing them to remote
communities is intentionally excluded.

## Local polls

For creation and voting, follow the [poll guide](architecture.md#polls).
The federated format follows ActivityPub polls as used by Mastodon; actual
support on other platforms may vary.

Openbook calculates results for its own polls. Single-choice answers are final;
a remote client can submit multiple-choice options separately. Each participant/
option pair counts once and a person counts as one participant even when they
select several answers.

Embedded remote votes received before the deadline can be processed later.
For answers provided only by a remote address, fetching must also happen before
the deadline. Closed results can therefore still change when the inbox is
processed. Current permissions and blocks continue to apply.

Cron publishes polls and distributes edits, results and closure to authorized
recipients. Remote voters can receive updates even without following the author.
Restricted polls stay within their audience; relays receive only eligible
public content. Vote Notes do not appear as comments or messages.

Individual identities per option are visible only to the author. Shared results
contain aggregates only. Deleted accounts’ contributions stay in the totals
with identities detached.

## Remote polls

Polls received from other servers appear in post cards and detail pages. You
can vote while a poll is open and you have the necessary permissions. The choice
is confirmed after local persistence and queuing delivery to the remote author;
the interface preserves your answer and vote date.

Counts and percentages come from the source server. Openbook highlights your
choice without adding it independently to remote results. Updates may arrive
later. Opening the post detail can fetch current state; results are not
continuously polled.

A known deadline appears beside **Poll**. **Poll open** indicates an unknown
deadline; **Poll closed** indicates closure. Missing counts appear as
**Results updating**. Inconsistent data remains visible with percentages omitted.
If the source changes or removes a selected option, your original answer stays
available.

Quoted polls are read-only. Content warnings, post permissions and
administrator-applied blocks still apply.

## Events

Primary times use the event's own time zone. When your local time differs, a
smaller note shows “… in your time zone”, including the date where needed.
New events default to your personal time zone; change it if the event takes
place elsewhere. Editing an existing event keeps its assigned time zone.

**Events** contains upcoming and past appointments. Authenticated users can
create public or unlisted events with description, cover, time zone,
physical/online/hybrid location and open, moderated or external participation.
Organizers can edit, cancel or delete their events and manage moderated
participation requests.

Remote events offer interest, comments and participation when supported by the
source. Counts and updates depend on the organizing server. Sharing an event in
a private conversation preserves the recipient’s existing access permissions.
Content warnings also protect event descriptions and media.

## Relays and administration

Use **Administration → Relays** to manage reception and publication through
Mastodon, ActivityPub or LitePub-compatible relays. The panel shows subscription
state, including waiting for a reciprocal follow. Enable the directions needed
for the protocol and instance policy.

Each relay also shows the recorded content received today and over the last
seven calendar days, including today. These totals use UTC days, like the
statistics page, and show zero when no deliveries are recorded in the period.
They measure recorded deliveries, not necessarily distinct content.

Disabling publication or removing a relay also stops pending deliveries to it.
Restricted, unlisted, remote and private-community content is excluded from
public relay publication. Domain blocks still apply.

Federation uses signed requests and checks on contacted addresses. The instance
must be reachable over HTTPS and have a correct clock. Check queue state, errors
and blocked domains in the administration panel when an interaction stays
pending. For network settings, cron and maintenance, see
[configuration](configuration.md).

After updating, follow the [update procedure](install.md#updating-an-existing-instance).
General cron already includes polls and events: these features need no extra
cron entries or permanent workers. To prepare polls manually:

```bash
php artisan openbook:process-polls --max-time=5
php artisan openbook:deliver --max-time=5
```

The first command records closures and prepares deliveries; the second attempts
sending. Instances using a separate queue backend must also consume the internal
`local_delivery` queue, or use `openbook:deliver`.

### Recovering ignored activities after an update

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

### Comment edits

Editing a local comment on a post emits an ActivityPub Update with the same Note
URI, author, original publication time and inReplyTo. The new text and updated
time are included; attachments remain unchanged. Delivery uses the post audience
and the author of the replied-to post or comment, including private-community
restrictions. Updates may arrive later depending on cron and remote availability.
