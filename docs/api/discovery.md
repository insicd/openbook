> [REST API](README.md) · [Italiano](discovery.it.md) · [OpenAPI](openapi.json)

# Timelines, search and collections

## Reading and pagination

| Collection | Boundary and size | Order |
| --- | --- | --- |
| Followers, following and incoming requests | `after` = last personId; `limit` defaults to 20, maximum 100 | `sort=personId`; `direction=asc` default, or `desc` |
| `/search` with `type` | `after` = last personId, hashtagName or postId, `limit` 20/100 | Newest posts first, profiles by relevance, hashtags as described below |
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

## Search

`GET /rest/v1/search?q=alex` returns one array per entity type searched.
The optional `type` parameter restricts the search to one entity type.
By default the response contains `profiles`, `hashtags` and `posts`. Each section
is an empty array when there are no matches. The server selects up to
20 matches per category. Section sizes may vary. Each returned array has a
corresponding flag in `hasMore`. For example, `hasMore.profiles: true` means
more profiles match. Start a new search with `type=profile` to browse them
from the first page.

- `type=profile` returns only `profiles` as `PersonReference` entries. Search
  known people, applications, feeds and groups by name, username or handle.
- `type=hashtag` returns only `hashtags` as `Hashtag` entries. For example,
  `/rest/v1/search?q=%23photo&type=hashtag` finds names containing photo.
  An exact match comes first, then the remaining names in alphabetical order.
- `type=post` returns only `posts` as `Post` entries, newest first.
  Search matches the content, title, content warning or attachment alt text
  of posts known to the instance. Multiple matching attachments return a
  single post. The same visibility, blocking and indexing rules as on the
  website apply. Private conversation messages are excluded.

For autocomplete, leave `resolve` off. When a user submits a full address,
use `GET /rest/v1/search?q=%40alex%40social.example&resolve=true`, optionally
with `type=profile`. The server first checks known profiles, including unlisted
accounts and RSS or Atom feeds. It contacts the remote instance for unknown
remote addresses. The profiles array contains at most
one exact match. Do not send `after` for this lookup. Keywords, URLs, hashtags
and posts still use local search.

Only typed searches accept `limit` (1 to 100, default 20) and `after`.
When the category flag is true, follow the `Link` header with `rel="next"`.
The cursor is the last result’s `personId`, canonical `hashtagName` or `postId`.
If the reference is unavailable for that search, the server returns 422.
Restart from the first page.

The query is required. The instance sets the minimum query length.
Search supports private ETag revalidation.

## Personal blocks

When `commentHidden` is true, display the localized placeholder without
actions or profile links. Keep the comment and its replies in the thread.

Use `GET /persons/{personId}/block` to read `blocking` and `blockedBy`.
`PUT` and `DELETE` set and clear only your own block and return both flags.
Either flag prevents new interactions. Refresh feeds, notifications and
conversation permissions after changes. `GET /me/blocks` lists only your
outgoing blocks as paginated `PersonReference` entries.

## Incoming requests

GET /me/follow-requests returns PersonReference objects for pending requesters
to the authenticated account, excluding other accounts' and community requests.
PATCH requires `{"followStatus":"accepted"}` as PatchFollowRequest and returns
204. DELETE rejects and returns 204. Missing, handled, withdrawn, foreign or
unavailable requests return 404. DELETE does not remove an accepted follower.
Pending requests remain manageable if the receiving profile has since become
open; pending state determines collection membership.
