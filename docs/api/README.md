# Experimental REST API

> [Italiano](README.it.md) · [OpenAPI JSON](openapi.json) · [Client integration](clients.md)

The REST API serves independent OpenBook applications, including native
clients, specialized frontends and third-party integrations. Administrative
operations are available in the web interface.

**Support is experimental in coverage and contract, and is available in
production too.** REST/OAuth and connected accesses do not depend on APP_ENV.
A completed installation, OAuth migrations and secure instance configuration
remain required. Signing keys are initialized automatically. This is neither a
Mastodon API nor an ActivityPub representation. Deployment preparation is described below.

## Supported operations

Entities cover Instance, Me, Person, PersonReference, Follow, Hashtag, Notification, Conversation, Message, Share, Post, Comment and Collection.
NewPost and PatchPost define post inputs; PatchFollowRequest accepts incoming
requests. Media and Location are already embedded in Post, without standalone
upload or management endpoints.

| Entity | Endpoint | Purpose |
| --- | --- | --- |
| Instance | `GET /rest/v1/instance` | Get instance metadata |
| Search | `GET /rest/v1/search` | Search supported entities |
| Hashtag | `GET /rest/v1/hashtags/{tag}` | Get a known hashtag |
| Hashtag | `GET /rest/v1/me/hashtags` | List your followed hashtags |
| Hashtag | `GET /rest/v1/hashtags/trending` | List trending hashtags |
| Hashtag | `GET /rest/v1/hashtags/{tag}/posts` | List posts associated with a hashtag |
| Follow | `GET /rest/v1/hashtags/{tag}/follow` | Get your hashtag follow state |
| Follow | `PUT /rest/v1/hashtags/{tag}/follow` | Follow a hashtag |
| Follow | `DELETE /rest/v1/hashtags/{tag}/follow` | Unfollow a hashtag |
| Me | `GET /rest/v1/me` | Get the authenticated user |
| Me | `GET /rest/v1/me/posts` | List posts published by the authenticated user |
| Conversation | `GET /rest/v1/me/conversations` | List your private conversations |
| Conversation | `GET /rest/v1/conversations/{conversationId}` | Get participants, latest message and your read position |
| Conversation | `PATCH /rest/v1/conversations/{conversationId}` | Confirm how far you have read |
| Message | `POST /rest/v1/persons/{personId}/messages` | Start or continue a private conversation |
| Message | `GET /rest/v1/conversations/{conversationId}/messages` | Read conversation history |
| Message | `POST /rest/v1/conversations/{conversationId}/messages` | Send a message in an existing conversation |
| Person | `GET /rest/v1/persons/{personId}` | Get a person |
| Person | `GET /rest/v1/persons/{personId}/followers` | List a person's followers |
| Person | `GET /rest/v1/persons/{personId}/following` | List a person's following |
| Person | `GET /rest/v1/persons/{personId}/posts` | List a person's posts and announces |
| Collection | `GET /rest/v1/persons/{personId}/collections` | List a profile's visible collections |
| Collection | `GET /rest/v1/me/collections` | List my collections and check item membership |
| Collection | `GET /rest/v1/collections/{collectionId}`, `GET …/posts`, `GET …/persons` | Read a collection and its contents |
| Collection | `POST /rest/v1/collections`, `PATCH /rest/v1/collections/{collectionId}` | Create a collection or change its description and visibility |
| Collection | `PUT` / `DELETE …/posts/{postId}` and `…/persons/{personId}` | Add or remove an item |
| Follow | `GET /rest/v1/me/follow-requests` | List incoming pending follow requests |
| Follow | `PATCH /rest/v1/me/follow-requests/{personId}` | Accept an incoming pending follow request |
| Follow | `DELETE /rest/v1/me/follow-requests/{personId}` | Reject an incoming pending follow request |
| Follow | `GET /rest/v1/persons/{personId}/follow` | Get your follow state towards a person |
| Follow | `PUT /rest/v1/persons/{personId}/follow` | Follow a person or request approval |
| Follow | `DELETE /rest/v1/persons/{personId}/follow` | Stop following a person or withdraw a pending request |
| Post | `GET /rest/v1/posts` | List posts |
| Post | `POST /rest/v1/posts` | Create a text or media post |
| PostPublication | `GET /rest/v1/postPublication/{postPublicationId}` | Monitor an owned deferred publication |
| PostPublication | `DELETE /rest/v1/postPublication/{postPublicationId}` | Cancel an owned pending or failed publication |
| Post | `GET /rest/v1/posts/{postId}` | Get a post |
| Post | `PATCH /rest/v1/posts/{postId}` | Edit a simple post |
| Post | `DELETE /rest/v1/posts/{postId}` | Delete an owned local post |
| Post | `PUT /rest/v1/posts/{postId}/announce` | Announce a post |
| Post | `DELETE /rest/v1/posts/{postId}/announce` | Remove a post announce |
| Post | `PUT /rest/v1/posts/{postId}/like` | Like a post |
| Post | `DELETE /rest/v1/posts/{postId}/like` | Remove a like |

Every REST call requires OAuth Bearer credentials, an active user and actor,
and scope `api`. Website cookies alone do not authorize even public-content
requests. Admin/moderator roles grant no additional REST privileges.

## Representations and content

- Direct objects or arrays, without a `data` wrapper. OpenAPI defines fields,
  required and nullable independently, and examples. Optional is distinct from null.
- Property names and case-sensitive enum values use lowerCamelCase; OAuth
  protocol names retain their standard wire format.
- Person types are `person`, `application`, `feed` and `group`, with the same
  representation for available local/remote identities. A group Person is the
  community identity, not the future Community resource. PersonReference is
  the compact ID, username, domain, name and optional avatar representation.
- `myPerson` is the complete authenticated Person. `/me/posts` selects ownership;
  `/persons/{personId}/posts` also includes announces.
- `personSummary` and `postContent` use the text available in OpenBook without new
  HTML rendering: Markdown or plain text depending on the source. The original
  remote document is not promised. Clients handle rendering and sanitization.
  `personFields` are label/value pairs; values need not be URLs.
- Instance exposes name, domain, canonical URL, description, an optional icon
  and effective upload limits, without statistics. An unconfigured description
  is an empty string.
- Federated data reflects this instance's knowledge. Remote lists and histories
  may be partial rather than complete global inventories.

## Response language

Send `Accept-Language: fi-FI, en;q=0.8` to prefer Finnish, then English.
OpenBook supports English (`en`), Finnish (`fi`) and Italian (`it`). Regional
tags use the base language. With no supported preference, OpenBook uses the
account language, then the instance default. A weight of zero excludes that
language when another language is available.

Successful REST responses include `Content-Language`. This applies to
server-generated text such as notification messages, automatic content warnings
and deleted account labels. User content, API identifiers and account settings
remain unchanged.
Cache responses separately by authorization and language preference.

## Upload limits

GET /instance includes `instanceUploadLimits` with all sizes in bytes:

```json
{
  "maxAttachmentsPerPost": 4,
  "maxAttachmentBytes": 8388608,
  "maxVideoAttachmentBytes": null,
  "maxRequestBytes": 67108864
}
```

Count and per-file limits take the smaller instance and serving runtime limit;
images/audio and video may have different caps. Video is null when disabled.
A zero count means attachments cannot be uploaded; disabled HTTP uploads also
produce zero per-file limits. `maxRequestBytes` is the separate cap for the whole
multipart body, including all files, JSON and framing; null means no finite
runtime request-size limit. Do not fill that cap with file bytes alone. A web
server or proxy can impose a lower limit that this endpoint cannot report.
The ETag changes when the exposed limits change. These are deployment limits,
not remaining account quota or a guarantee that a particular upload will succeed.

## Reading and pagination

| Collection | Boundary and size | Order |
| --- | --- | --- |
| Followers, following and incoming requests | `after` = last personId; `limit` defaults to 20, maximum 100 | `sort=personId`; `direction=asc` default, or `desc` |
| `/me/hashtags` | `after` = last hashtagName, `limit` 20/100 | `sort=hashtagName`, `direction=asc` |
| `/me/posts`, `/posts?engine=world`, and `/hashtags/{tag}/posts` | `after` = last postId; `limit` 20/100 | `sort=postPublishedAt`; `direction=desc` |
| `/posts?engine=timeline` | `after` + `afterAt`; `limit` 20/100 | `sort=postTimelineAt`; `direction=desc` |
| `/persons/{personId}/posts` | `after` + `afterAt`; configured website page size; `limit` is not accepted | `sort=postTimelineAt`; `direction=desc` |

Follow the standard `Link: <URL>; rel="next"` header when present. No server-side
cursor state is stored. These lists do not support `cursor` or `page`.
For timeline/profile lists, `afterAt` is the returned ISO postTimelineAt; the
link supplies both parameters even if the reference post is later removed.
Group profile order uses publication time. World, `/me/posts`, and hashtag
post lists require the reference to remain available in the collection.
Otherwise `422` means restart from the first page. Pagination is not an
immutable snapshot.

A `Hashtag` has a canonical `hashtagName` and your `followStatus` (`none` or
`accepted`). Detail returns 404 for an unknown or invalid name. The list at
`/me/hashtags` includes followed tags without posts. Follow the next Link.
Restart from the first page on 422 if the anchor is no longer followed.

`/hashtags/trending` returns the website’s top 100 tags as a single array,
ordered by descending `hashtagUsageCount`, then name. Only this list includes
the count. It covers public and unlisted posts and events known to the instance
over the configured period (seven days by default), with the website’s moderation
settings. Use `/hashtags/%23trending` for the detail of the literal tag #trending.

Use the canonical lowercase name without `#` in hashtag paths, for example
`/rest/v1/hashtags/photography/posts`. This returns a `Post` array with the
visible published posts already known to the instance for that tag. A known
tag with no visible posts returns `[]`. Invalid or unknown tags return `404`.

World is the default engine and follows the website's World selection; timeline
follows the personal home feed. Optional `postAnnounce` is the context selected
by the feed, not an arbitrary announce. Details, World and /me/posts do not
invent it. `postMyInteractions.postDirectAnnounced` is the viewer's manual
announce state; `postAnnounced` also includes implicit quote shares.
`postMyInteractions.postBookmarked` is true when the authenticated user has
saved the post in at least one of their collections.

Person detail refreshes remote metadata/counts using existing cache policy;
the person's post collection imports content when its TTL expires. Post detail
uses the website's remote refresh behavior. Remote failures retain cached data
when still accessible. Authorization is checked again after refresh. Person
lists and incoming requests do not fetch remote documents.

## Collections

The owner sees their public and private collections. Other users see public
collections, including available remote collections. A collection's post list
respects the original post's visibility and the author's collection settings.
The separate profile list uses `PersonReference` with `followStatus`.

To fill a save menu, call `GET /rest/v1/me/collections?postId=…` or use
`personId` when saving a profile. Each of your collections has a
`collectionContainsItem` flag for the selected item. Follow the `Link` header
for the next page. Collection lists accept `limit` (default 20, maximum 100)
and `after`, the ID of the last returned entry. Omit `after` on the first
request. If the reference entry is unavailable in the list, the response is `422`.

`POST /rest/v1/collections` accepts an optional `postId` or `personId` to save
the first item together with the new collection. The resulting `201` includes
the collection and its `Location`. Item `PUT` and `DELETE` requests set or
clear membership in the specified collection and return `204`.

## Notifications

`GET /rest/v1/me/notifications` returns the authenticated account’s
notifications from newest to oldest. Use `limit` (20 by default, up to 100)
and follow the `Link` header, which supplies the `after` anchor for the next
page. An unavailable anchor returns `422`.

Each entry includes its type, date, read state and plain-text message. The
actor and destination are included when available.
`GET /rest/v1/me/notifications/unread-count` returns `notificationUnreadCount`
for the badge. Both GETs support `If-None-Match` and leave read state unchanged.

Send `{"notificationRead": true}` with `PATCH /rest/v1/me/notifications` to
mark all notifications as read, or append `/{notificationId}` to mark just one.
A successful request returns `204`. Notification read state is separate from
conversation read state.

### Private messages and shares

**Breaking change.** For `directMessage` and `contentShared`, read
`notificationTarget.conversationId` and `notificationTarget.messageId`
instead of `notificationTarget.postId`. The destination is omitted if
the conversation or message is unavailable.

Text messages update one notification per conversation. Each recognised
share produces a separate `contentShared` notification, even with text.
`notificationActor` identifies the sender. To open the shared item directly,
use `notificationShare` when present.

| `shareType` | Field | Destination |
| --- | --- | --- |
| `post` | `postId` | `GET /rest/v1/posts/{postId}` |
| `person` | `personId` | `GET /rest/v1/persons/{personId}` |
| `event` | `eventId` | Event details are unavailable in REST v1 |
| `hashtag` | `hashtagName` | `GET /rest/v1/hashtags/{tag}` |

If access changes, the server can omit `notificationShare` while keeping the
conversation destination. Discard any previously cached reference. Clients
that show only shares should mark individual notifications as read.

## Sending private messages

Use `POST /rest/v1/persons/{personId}/messages` for first contact or to
reuse the same individual conversation. Use the returned `messageConversationId`
with `POST /rest/v1/conversations/{conversationId}/messages` to reply.
Both accept the same `NewMessage` JSON body. For example, to share a tag
without additional text, send the following object.

```json
{
  "messageShare": {
    "shareType": "hashtag",
    "hashtagName": "photography"
  }
}
```

Supply `messageContent` (plain text, up to 5,000 characters), one
`messageShare` in the same format as `notificationShare`, or both. Omit
unused fields. A hashtag must already exist locally. An invalid share
rejects the whole message with `422`, even when text is present.

A verified email and permission to message the recipient are required
(`403`). A missing or unrelated conversation returns `404`. The server
determines the recipient from the path. A `201` response contains the
saved `Message`. Remote delivery may still be pending. Sending leaves
the read position unchanged. Retrying can create a second message.

## Conversation list

`GET /rest/v1/me/conversations` lists your chats from the first message
onwards, ordered by latest arrival and then `conversationId`, both descending.
Each item has the same fields as the detail response. If all messages have
been deleted, `conversationLastMessage` may be null. The GET supports
`If-None-Match` and leaves read states unchanged.

Pages contain up to 20 conversations by default (`limit` from 1 to 100).
Follow the `rel="next"` link with the last ID as `after`. An ID outside the
list returns `422`. New arrivals can move a chat to the top. Merge entries
by `conversationId` when refreshing the list.

## Message history

`GET /rest/v1/conversations/{conversationId}/messages` returns the latest
20 messages by default (`limit` from 1 to 100). Each page is sorted by
`messageReceivedAt` and then `messageId`, oldest first, including late
federated arrivals. Use `before` with the first ID for older messages or
`after` with the last ID for new arrivals. Both exclude the reference message.
Follow the `rel="next"` link to continue in the same direction, towards
older messages when starting without a cursor.

This GET supports `If-None-Match` and leaves message and notification read
states unchanged. Unknown conversations and non-participants receive `404`.
Supplying both cursors or an unavailable message ID in this chat returns `422`.

## Conversation details and read position

Use the conversation ID from a message or notification with
`GET /rest/v1/conversations/{conversationId}`. This private, conditional
GET leaves messages and notifications unread. It returns both participants,
your own read position, `conversationUnread`, `conversationCanSend` and the
latest available message, which may be yours. The last message is null
in an empty conversation.

Check `personStatus` on each participant. A `deleted` participant keeps
their `personId` and a fallback `personName`. Username and domain are empty
strings and the avatar is omitted. Show a localized “Deleted user” label
without a handle or profile link. The conversation remains readable even
when empty and `conversationCanSend` is false. Use this flag for sending
permissions regardless of whether a participant is `active` or `inactive`.

After displaying an incoming message, send its ID to
`PATCH /rest/v1/conversations/{conversationId}`.

```json
{
  "conversationLastReadMessageId": "01900000-0000-7000-8000-000000000006"
}
```

The PATCH returns `200 Conversation` with the effective read position.
Repeated or older confirmations cannot move it backwards. Only notifications
through that message are marked as read. Order follows local arrival time
and then message ID. An outgoing, deleted or unrelated message returns
`422`. Both endpoints return `404` for unknown conversations and non-participants.

## Search

`GET /rest/v1/search?q=alex` returns one array per entity type searched.
The optional `type` parameter restricts the search to one entity type.
By default the response contains both `profiles` and `hashtags`. Each section
is an empty array when there are no matches. The limit applies per section.

- `type=profile` returns only `profiles` as `PersonReference` entries. Search
  known people, applications, feeds and groups by name, username or handle.
- `type=hashtag` returns only `hashtags` as `Hashtag` entries. For example,
  `/rest/v1/search?q=%23photo&type=hashtag` finds names containing photo.
  An exact match comes first, then the remaining names in alphabetical order.

The query is required. The instance sets the minimum query length and result
limit. The defaults are two characters and ten results. This operation returns
a single set of results and supports private ETag revalidation.

## Writes and relationships

POST /posts accepts NewPost with required `postContent` and `postVisibility`.

To quote a post, set `postQuotedPostId` to the original's `postId` on this
instance, even for a remote author. JSON and multipart requests both accept it.
Only public and unlisted posts outside private communities can be quoted.
Invalid IDs, restricted posts and unavailable originals return 422, even
for the original author. Responses omit `postQuotedPost` if the original
becomes restricted or unavailable.
It contains one level of detail. Use its `postId` to fetch any further quote.

Send `application/json` for posts without attachments. `postAttachments` is ignored
in JSON requests.
Send `multipart/form-data` for attachments: the `post` part contains the NewPost
JSON with `Content-Type: application/json` and no filename; named binary parts
contain the referenced files. Physical part order does not matter.

For example, the JSON part may contain:

```json
{
  "postContent": "A walk by the lake.",
  "postVisibility": "public",
  "postAttachments": [
    {"filePart": "attachment1", "mediaAltText": "The lake surrounded by mountains."}
  ]
}
```

Send the image in a file part named `attachment1`. Each attachment references one
distinct file in the same request; missing or repeated references are rejected.
Unreferenced files and extra form fields are ignored. Part names start with an
ASCII letter and contain only ASCII letters or digits, up to 64 characters; `post` is reserved. Array order determines display
order. Images, audio and enabled video use the same structure and the instance's
existing type, size and count limits. `mediaAltText` is optional and nullable,
with a maximum of 1,000 characters; an empty string means no description.
`postAttachments` is multipart-only and optional. Empty `postContent` is accepted
only with at least one valid attachment in multipart; whitespace-only text is
rejected. The instance's text limit applies to both transports.

To identify the publishing application, optionally include `postGenerator` in
the JSON body or in the multipart `post` part. A client can omit it entirely.
This fragment shows all three optional fields.

```json
{
  "postGenerator": {
    "name": "ImagoBook",
    "platform": "iOS",
    "version": "0.1.0"
  }
}
```

Both JSON and multipart requests trim surrounding whitespace before validation.
The limits are 64 characters for `name` and 32 each for `platform` and
`version`. Null and blank fields are ignored. This information is self-reported.
Edits preserve the original values. REST responses include only available
`name` and `platform` fields and omit the object if both are absent. The
version is write-only in REST and may be shared through ActivityPub.

Optionally include `postAttributes.postLocation` in either transport with both
`locationLatitude` and `locationLongitude` as JSON numbers, in the ranges [-90, 90]
and [-180, 180]. For example:

```json
{
  "postContent": "A walk in Helsinki.",
  "postVisibility": "public",
  "postAttributes": {
    "postLocation": {"locationLatitude": 60.1708, "locationLongitude": 24.9375}
  }
}
```

The server selects a nearby city and saves its name, region, country and city
coordinates. The submitted GPS point is not stored as the post's location.
Omitting `postAttributes`, or sending it as an empty object, adds no location.
When provided, `postLocation` must contain both coordinates; unknown properties
are ignored and null is not accepted. If no nearby city is available, the post is created
without a location. Invalid coordinate formats or ranges still return 422.
Location is also retained when a video submission is processed before publication.

Creation/editing allow public, unlisted and followers. Unknown properties are
ignored, including nested creation properties. Only documented writable
properties are applied. A nonempty PATCH containing only unknown properties returns
the unchanged post without marking it as edited. Invalid values or nulls in
recognized properties return 422; malformed JSON returns 400 and unsupported
request Content-Type returns 415. An oversized upload may be rejected directly
by the web server, whose error response may not use the API's JSON format.

Creation returns 201 with Post and its Location after local publication.
Submissions containing video return 202 with PostPublication and its monitoring
URL in Location, after saving the complete submission privately. Mixed posts are
published together after processing. Neither code confirms completed remote
delivery; 202 does not yet confirm publication. Repeating POST can duplicate a
submission, including after a lost response.

GET /postPublication/{postPublicationId} returns only `postPublicationId`,
`postPublicationStatus` (`pending`, `processing`, `failed`, `published`) and nullable
`postId`. Poll the Location while pending/processing; when published, read the
result with GET /posts/{postId}. Backend retries may return processing to pending
without another client submission. There is no percentage or completion deadline.
Terminal records remain readable until instance retention cleanup (seven days by
default since their last workflow update); afterwards GET returns 404 without
deleting the published post. A deleted final post is represented by null postId.

DELETE /postPublication/{postPublicationId} cancels pending/failed work and removes
its temporary files, returning 204. Processing returns 409; published, missing or
foreign publications return 404. GET and DELETE are owner-only, require an active
Bearer account with api scope, and do not require verified email. Existing records
remain readable/cancellable when video creation is disabled. Responses use
Cache-Control: no-store. There is no staff override or independent media upload.

PATCH accepts a nonempty PatchPost object with text and visibility optional;
when supplied, text must be nonempty. Editing returns 200 with Post, only for owned,
simple local posts. Attachments, location, polls, communities, quotes and direct
posts remain outside editing and return 409. Omitted title/CW/language are
preserved. DELETE /posts/{postId} removes only owned local posts: 204; already
deleted posts return 404. Admins cannot mutate other users' posts.

| Relationship | PUT | DELETE |
| --- | --- | --- |
| Like | 201 on creation, 204 if already present | 204 even when already absent |
| Manual announce | 201 on activation, 204 if already active | 204 even when already absent on a visible post |
| Follow | 201 with Follow on creation, 200 with Follow if existing | 204 even when absent for an available Person or a valid hashtag |

These operations require no body. Follow contains only `followStatus`:
none, pending or accepted. GET returns 200 even for none. For profiles, the direction is
authenticated user → Person in the path. Rejection/withdrawal returns to none.
Open local identities and feeds are accepted immediately; protected locals and
remote non-feed identities may stay pending until acceptance. PUT may retry
pending remote delivery without duplicating the relation. Self-follow and
inactive targets refused by the operation return 422.

Hashtag follows are local and immediate. Only `none` and `accepted` are possible.
For a valid unknown name, GET returns 200 with `none` and DELETE returns 204.
Neither creates the hashtag. PUT creates it if needed and returns `accepted`,
with a Location header on creation of the follow. Invalid names return 404.

New announces require public/unlisted posts outside private communities.
Visible but non-announceable content returns 403. An existing announce can be
removed after visibility is lost; once removed, further DELETE requests for an
invisible post return 404. Deleted posts and private messages are always excluded.
Removing a manual announce preserves published quotes and implicit shares.
Suspended remote identities refuse new follows/likes/announces with 403, but
removal remains possible while the identity/resource is available. Community
groups retain membership permissions; owners cannot leave their community.

### Incoming requests

GET /me/follow-requests returns PersonReference objects for pending requesters
to the authenticated account, excluding other accounts' and community requests.
PATCH requires `{"followStatus":"accepted"}` as PatchFollowRequest and returns
204. DELETE rejects and returns 204. Missing, handled, withdrawn, foreign or
unavailable requests return 404. DELETE does not remove an accepted follower.
Pending requests remain manageable if the receiving profile has since become
open; pending state determines collection membership.

## Authentication and connected accesses

OAuth 2 Authorization Code with PKCE S256, single scope `api` and consent
through the existing website login. This is not OpenID Connect: no ID token,
userinfo, password grant, sharing account credentials with clients or polling.
Protocol endpoints are at the root, outside /rest/v1:

- `GET /.well-known/oauth-authorization-server`: OAuth metadata.
- `POST /oauth/register`: RFC 7591 public registration without a client secret.
- `GET/POST/DELETE /oauth/authorize`: start, consent/denial with session and CSRF.
- `POST /oauth/token`: code exchange and refresh-token renewal.

Register once per instance and retain client_id; registrations are not
deduplicated by name. Registration is distinct from a user access. Supported
callbacks are HTTPS, HTTP loopback for tests/native apps, or reverse-domain
private schemes; no fragments or credentials in the URI. Redirects must match
registration. Token requests use form-urlencoded with standard grant_type,
client_id, code, redirect_uri and code_verifier names. Client libraries handle
PKCE and state: see [integration](clients.md).

Access tokens are JWTs with server-side validation and revocation. Both access
and refresh tokens default to 365 days. `OPENBOOK_OAUTH_TOKEN_DURATION` controls
new lifetimes in days, without changing already issued tokens. Refresh does
not require login again. Account availability is checked during authorization,
issuance, refresh and REST calls.

Settings → Connected apps lists individual accesses and closes them with their
refresh tokens. Other accesses and the website session remain open. Tokens
are never displayed. If the client has already rotated an access, the list
reports the change: reload and close the current access. Website logout does
not revoke OAuth tokens. Password/email changes, account deletion, staff and
administration remain in the native interface.

## HTTP, caching and security

Reads use `Cache-Control: private, no-cache`, ETag and `Vary: Authorization, Accept-Language`.
Send If-None-Match for 304 only after authentication and current accessibility
checks. Key client caches by user and URL; invalidate/revalidate affected
entries after writes. Writes and errors use no-store.
Last-Modified/If-Modified-Since are not implemented; use ETag. HTTP status codes
are authoritative. REST errors use Problem Details, with errors for validation;
OAuth retains protocol error format. Missing/invalid credentials return 401;
inactive accounts or insufficient permissions return 403. Operation-specific
404 responses protect unavailable resources.

CORS exposes ETag, Link, Location, Retry-After and WWW-Authenticate to Bearer
clients without website cookies. Per-address minute limits: 60 REST calls,
30 token exchanges and 10 registrations. Federation services and URL protection
remain those of OpenBook; local success does not guarantee remote delivery.
Clients must treat content, names and URLs as untrusted data.

## Deployment preparation

Install Composer dependencies and apply OAuth migrations using
`php artisan migrate --force`. Signing keys are generated automatically on first
OAuth use and stored encrypted in the database with APP_KEY. No manual key
command or persistent OAuth key files are needed. Back up the database together
with APP_KEY and retain both across deployments: changing or losing the key pair
invalidates existing access tokens, and losing APP_KEY prevents decryption.
Unreadable existing keys cause an error rather than being replaced automatically.
For production, use APP_ENV=production, APP_DEBUG=false, an HTTPS APP_URL and
secure session cookies (SESSION_SECURE_COOKIE=true). Refresh configuration and
route caches after deployment: an old route cache may still omit the REST routes.
No new mandatory Redis, permanent worker or external service is introduced.

```sh
php artisan passport:client --public --name="Example application" --redirect_uri="https://client.example/callback" --no-interaction
```

Paw: OAuth 2 / Authorization Code, registered client_id, empty secret,
scope api and PKCE S256. Callback must match registration. A client without
PKCE support cannot complete this flow automatically.

## Planned extensions

Planned extensions include Community and Event resources and search for
additional entities.
Editing post attachments and quotes, polls, messaging and further settings
still need dedicated contracts.

## Email verification

Unverified accounts can authorize applications, obtain and refresh tokens, read
resources, follow people, like and reshare posts. Creating a post requires a
verified email address. Otherwise `POST /rest/v1/posts` returns HTTP 403 with
`application/problem+json` and `code: "emailVerificationRequired"`. After confirming
the email through the website, the same Bearer can create posts without another
authorization. Existing post editing and deletion permissions are unchanged.

## Post comments

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/rest/v1/posts/{postId}/comments` | List published comments and nested replies |
| POST | `/rest/v1/posts/{postId}/comments` | Create a text comment or reply |
| GET | `/rest/v1/posts/{postId}/comments/{commentId}` | Read a comment |
| PATCH | `/rest/v1/posts/{postId}/comments/{commentId}` | Edit your comment text |
| DELETE | `/rest/v1/posts/{postId}/comments/{commentId}` | Delete your comment |

Comment responses include a PersonReference author, root post ID and nullable
parent comment ID, text, publication/edit time, existing Media attachments,
known counters and the authenticated user's like state. Comments inherit the
post audience. The post must be published and visible; private conversations
are excluded. Every comment ID is checked within the post in the path.

NewComment requires only `commentContent`. Optional `commentParentId` selects
a published parent in the same post; omit it or use null for a top-level comment.
Creation requires a verified email and rejects direct posts with 409.
PatchComment accepts only required `commentContent`; existing attachments and
reply relationships are preserved. Text must contain non-whitespace characters
and respect the configured comment length limit. Unsupported properties are
rejected. Uploads and comment likes are not exposed by these operations.

PATCH and DELETE require an owned local published comment, including for admin
accounts. Email verification is not required for editing/deletion. POST returns
201 with Comment and Location, PATCH returns 200 with Comment, DELETE returns
204. Repeated deletion returns 404. Changes generate the normal ActivityPub
Create/Update/Delete; success confirms the local action, not completed delivery.

The list is flat and includes every reply level, using `commentParentId` for
relationships. Deleted comments are omitted while their published replies remain;
a deleted parent ID can therefore remain in a reply. The list defaults to
`sort=commentPublishedAt`, `direction=asc`, `limit=20` (maximum 100). Both asc
and desc order by publication time with commentId as tie-breaker. `after` is
the last commentId; unavailable or foreign anchors return 422. Follow Link next;
page, cursor and afterAt are unsupported. Remote reads use the existing reply
refresh policy, retain available cached data on remote failure, and recheck
visibility before data or 304. Remote discussions may be incomplete. Reads
support private ETag revalidation; writes and errors use no-store.
