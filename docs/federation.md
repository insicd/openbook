> [OpenBook](README.md) · [Italiano](federation.it.md)

# Manage federation

**World** shows public remote posts known to this instance. Two healthy
instances can show different results. When investigating missing content,
start with a specific post and its audience.

To compare features with another server, see the [FEP coverage table](standards.md).

## What reaches your instance

Follows, communities, mentions, replies and relays bring in content.
Visiting a profile can retrieve more. Search by full account address or
post URL to check a particular case. Domain blocks still apply.

Edits and deletions can reach copies on different servers at different
times. Threads may be incomplete if a server does not forward a reply or
its origin cannot be verified. Opening a post may retrieve additional replies.

## What other servers can see

| Content | What to expect |
|---|---|
| Posts and comments | Replies include the post author, the person receiving the reply and mentioned people. Counts may differ between servers. |
| Quotes | Mastodon and other FEP-044f servers receive automatic approval for public local posts, including those in public communities. Approval can take several cron cycles. |
| Private messages | Recipient preferences apply. Sharing a link grants no access. Some apps display only the link. |
| Collections | OpenBook instances exchange public post and profile collections. Mastodon may omit profiles without authorization. |
| Communities | Posting depends on membership and the origin server. Local polls cannot be posted to remote communities. |
| Polls and events | The origin server updates vote totals and determines which responses or attendance requests it accepts. |
| Photos | OpenBook imports up to 20 attachments. It keeps the selected reference for remote images. A post may outlive the photo on the original server. |

Quote permission is withdrawn if the post is deleted or loses public
visibility. Previously delivered copies can retain links. OpenBook users
on the web and in apps can also quote unlisted posts outside private communities.

[Guest visibility](administration.md#public-visibility-and-guest-homepage-feed)
controls anonymous browsing. Closing the website to guests leaves federation
active. Use moderation settings to block a domain.

## When to use a relay

A relay can expand content on a small instance. Consider the extra storage
and moderation workload before enabling it.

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

## Reports from other servers

The reports page distinguishes local and federated cases. The sender
may be the forwarding server. Preview access follows normal permissions,
even for staff.

- Receipt does not notify the reported person or trigger sanctions.
- Marking a case reviewed leaves it open. Archive it without action or
  close it after handling the account.
- Check the selection before deleting content. Deleting an event also
  removes its comments and attachments. The reason remains confidential.

OpenBook does not send reports to other servers or synchronize outcomes.
See [report retention](maintenance.md#report-retention).

## Personal blocks

Personal blocks apply locally even if the remote server ignores them.
OpenBook sends `Block` and `Undo` to the remote actor’s personal inbox when
available. It also accepts both activities for local accounts. Check delivery
queues if the other server has not applied a change. A personal block does
not suspend an account or block its entire domain.

## When interactions are delayed

1. Check whether only one domain is affected. Verify audience and blocks.
2. Check HTTPS, server time, queues and the last [cron run](maintenance.md).
3. For an incomplete local copy, refresh the remote post from its menu.
   For broader problems see [troubleshooting](troubleshooting.md).

See the [user guide](usage.md#moving-to-openbook-from-another-server) for
account moves and follow imports.

## Account deletion

Deletion from the website, administration panel or an app ends access and
removes local content immediately. OpenBook queues an ActivityPub `Delete`
for known inboxes of remote followers, followed accounts and private message
contacts. Shared inboxes receive one notice. Blocked domains are skipped.
A server outside this audience may still have copies.

Keep the regular cron running. Its `openbook:deliver` step retries failed
deliveries and removes the encrypted signing key after all deliveries finish
or exhaust their retries. Signing stops after seven days. The next run clears
any remaining key even if a job was lost. Check delivery failures if notices
are missing. Acceptance by an inbox does not confirm removal of copies.
