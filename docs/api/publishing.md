> [REST API](README.md) · [Italiano](publishing.it.md) · [OpenAPI](openapi.json)

# Posts, attachments and comments

## Publishing capabilities and upload limits

Read these fields from `GET /instance` before preparing attachments.

```json
{
  "instanceCapabilities": {
    "video": false,
    "audio": true,
    "avif": true,
    "hdr": false,
    "geotagging": true,
    "exif": true
  },
  "instanceUploadLimits": {
    "maxAttachmentsPerPost": 4,
    "maxAttachmentBytes": 8388608,
    "maxVideoAttachmentBytes": null,
    "maxRequestBytes": 67108864,
    "maxVideoDurationSeconds": null,
    "acceptedImageMimeTypes": ["image/jpeg", "image/png", "image/webp", "image/gif", "image/avif"],
    "acceptedAudioMimeTypes": ["audio/mpeg", "audio/ogg", "audio/wav", "audio/x-wav", "audio/mp4", "audio/x-m4a", "audio/flac", "audio/webm", "audio/aac"],
    "acceptedVideoMimeTypes": []
  }
}
```

The MIME lists describe accepted input formats. An empty list means the
attachment type is unavailable. When `video` is enabled, also check
`maxVideoDurationSeconds`. File and request sizes are in bytes.

- `avif` means the server accepts AVIF photos. `hdr` means the server can
  preserve HDR for compatible photos such as Ultra HDR JPEG and opaque HDR AVIF.
- `exif` indicates support for `mediaExif`. Sharing technical metadata depends
  on the author's preference in **Account and privacy**.
- `geotagging` means the city catalog is ready. A nearby city may still be
  unavailable for a given location.

Older servers may omit the new fields. Use the limits they provide and let
the server validate file formats.

## Upload limits

The server reports the lower of the configured and runtime limits for file
count and size. Check `maxAttachmentsPerPost` first. Zero disables all file
uploads. When the instance disables video, `video` is false and
`maxVideoAttachmentBytes` is null. When HTTP uploads are disabled, the
per-file limits for enabled formats are zero.

`maxRequestBytes` is the separate cap for the whole
multipart body, including all files, JSON and framing; null means no finite
runtime request-size limit. Do not fill that cap with file bytes alone. A web
server or proxy can impose a lower limit that this endpoint cannot report.
The ETag changes when capabilities or limits change. These are deployment limits,
not remaining account quota or a guarantee that a particular upload will succeed.

## Writes and relationships

POST /posts accepts NewPost with required `postContent` and `postVisibility`.

Set `postCW` to `true` for a warning without a reason. This works in JSON
and in the multipart `post` object. A nonblank `postCWText` (up to 255
characters) also enables the warning. Combining it with `postCW: false`
returns `422`.

On PATCH, omit both fields to keep the current warning. Send
`{"postCWText": null}` to clear only the reason or `{"postCW": false}`
to remove the manual warning and its reason. Blank text counts as `null`.

When `postCW` is true, hide the text and attachments until the reader chooses
to reveal them. If `postCWText` is missing, display a localized label such as
“Sensitive content”. Automatic warnings can still apply after removing a
manual warning.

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
    {"filePart": "attachment1", "mediaAltText": "The lake surrounded by mountains.",
     "mediaExif": {"fNumber": "f/2.8", "iso": "400"}}
  ]
}
```

`mediaExif` is optional per image. When the author enables sharing, each
supplied value overrides the corresponding field read from the photo.
Read available values in `postAttachments[].mediaExif`.
See `NewMediaExif` in OpenAPI for accepted fields.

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

`GET /postPublication/{postPublicationId}` returns `postPublicationId`,
`postPublicationStatus` and `postId`. While the status is `pending` or
`processing`, poll the URL in `Location`. A server retry can change the
status from `processing` back to `pending`. Do not resubmit the post.

If the status is `published` and `postId` is present and non-null, fetch the
post with `GET /posts/{postId}`. Otherwise `postId` is `null`, including when
the post was deleted after publication. Stop polling on `failed`. The service provides no progress percentage or completion deadline. Once the
instance removes completed records (by default seven days after the last
update), the status URL returns `404`. Cleanup preserves the published post.

DELETE /postPublication/{postPublicationId} cancels pending/failed work and removes
its temporary files, returning 204. Processing returns 409; published, missing or
foreign publications return 404. GET and DELETE are owner-only, require an active
Bearer account with api scope, and do not require verified email. Existing records
remain readable/cancellable when video creation is disabled. Responses use
Cache-Control: no-store. There is no staff override or independent media upload.

Use `PATCH /posts/{postId}` with a nonempty `PatchPost` object. You can change
text, visibility or the warning independently. If supplied, text must be nonempty.
A `200` response contains the updated post. You can edit only your own simple
local posts. Direct posts, community posts and posts with attachments, a location,
a poll or a quote return `409`.

`DELETE /posts/{postId}` removes only your own local posts. It returns `204`
or `404` if already deleted. The same restrictions apply to administrators.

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

## Report a post or comment

- `POST /posts/{postId}/reports`
- `POST /posts/{postId}/comments/{commentId}/reports`

Both endpoints send a report to the local moderation team, including for
remote content. The post must be visible to you and outside private conversations.
You can report another person's comment on your own post. Reporting your own
content returns `403`. Inaccessible content and mismatched IDs return `404`.

Send a JSON object with a required `reason` (`spam`, `harassment`, `hate`,
`illegal` or `other`) and optional `details` (up to 1,000 characters).
A successful request returns `204` with no body. Repeating a report keeps
the first submission. Both endpoints share a limit of 10 requests per minute
per account. On `429`, respect `Retry-After`.
