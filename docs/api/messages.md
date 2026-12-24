> [REST API](README.md) · [Italiano](messages.it.md) · [OpenAPI](openapi.json)

# Notifications and conversations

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
