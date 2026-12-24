> [Development](README.md) · [Italiano](activitypub.it.md)

# ActivityPub interoperability

## Federated hashtags

Openbook sends hashtags as links in the content and as structured `tag`
entries. The JSON-LD context of posts, polls and events declares the
`Hashtag` type when present. This lets Mastodon associate posts with its
hashtag timelines after processing a signed activity.

## Federated report migrations and rollback

Run `php artisan migrate` before using the feature. The four migrations
`2026_10_23_000000`–`000003` extend case data and motivation, add references and
receipts, and index listing and retention queries. No permanent workers or new
services are needed. Rolling back the first migration deletes federated cases
and receipts, because the previous schema requires a local reporter; reverting
motivation from LONGTEXT to TEXT requires texts to fit TEXT capacity, otherwise
MySQL/MariaDB strict mode rejects it. Rolling back only the retention index does
not delete cases or receipts.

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
cron cycles. Each [FEP-044f](https://fep.swf.pub/fep/044f/fep-044f.html)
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
of links described by [draft FEP-1311](https://fep.swf.pub/fep/1311/fep-1311.html#multiple-media-versions),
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
`attachment` or [FEP-e232](https://fep.swf.pub/fep/e232/fep-e232.html) in `tag`.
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

For Openbook accounts, **Show my profile in search results, suggestions and collections** also
controls automatic approval of collection requests. The account receives a
notification in either case. Turning off the setting revokes existing grants.
