> [OpenBook](README.md) · [Italiano](usage.it.md)

# Using OpenBook

OpenBook lets you publish, follow people, hold conversations and participate in
communities and events. Your account can interact with people on the same
instance and with accounts on other compatible Fediverse services.

[Write a post](#publishing-and-reading-posts) · [Visibility](#visibility) ·
[Polls](#polls) · [Profile](#profile-and-settings) ·
[Messages](#notifications-and-messages) · [Move account](#moving-from-openbook-to-another-server)

## Registration and interface language

During registration you can enter uppercase letters in your username:
it is saved in lowercase. You can customize your profile's display name.

The language icon in the top bar opens the available languages:
Italiano, English and Suomi (Finnish). Before login,
OpenBook uses your browser's language; an explicit choice is remembered on
the same browser for one year and takes precedence. New accounts inherit
the language used during registration.

After login, your account preference takes precedence. Changing it in the bar
also updates **Settings → Account and privacy → Language**, including for visits from
other devices. Switching language reloads the current page. On mobile,
signed-in users can find the selector in the menu of additional options.

The public **Credits** page (`/crediti`) lists sources and licences for the
components and data used by OpenBook. Find it next to the version number
in the footer and in the sidebar.

## Publishing and reading posts

The web editor supports bold, italic, strikethrough and inline code for posts,
comments and replies. Select text or turn a style on before typing. The saved
Markdown includes formatting characters in the length limit. If the editor
cannot reproduce existing Markdown exactly, the original text stays editable
as Markdown.

In ordinary text, **Enter** and **Shift + Enter** start a new line. Press
**Enter** twice to leave a blank line. Pasted text keeps its line breaks.

Choose post visibility at the top right above the text area. **Everyone (not in World)** posts
remain public and can appear in followers’ home feeds, but do not appear
in World. The emoji picker sits beside the formatting controls. You can
add alternative text to each selected file or remove it individually. The lower
toolbar groups attachments, polls and location, followed by title and content
warning. When available, Community appears on the far right. Opening another
panel preserves the values you have already entered.

Attach images and audio. If video uploads are enabled, the post appears
once processing finishes. A content warning lets readers choose when to
reveal the text and attachments. You can turn the warning on or off when
writing or editing a post. If you leave the reason blank, readers will see
“Sensitive content”.

### Photos and camera details

Swipe or use the arrows to browse photos, including those in quoted posts.
Open a photo to see the entire image and press Esc to close. If an image
is unavailable, read its description when present or select **Try again**.

The information button shows camera details when available. To share
camera and exposure settings on new photos enable the option in **Account
and privacy**. It also covers photos added while editing a post. For posts
with video leave it enabled until publication. Previous photos stay unchanged.

Shared details are visible on other servers too. The panel excludes GPS,
dates, owner and serial numbers. Files published without conversion may
still carry original metadata.

### Open a post

Post details show the publishing app near the hashtags when supplied.
The author’s name opens their profile and a remote post’s date opens the
original. Paste a public or unlisted post URL into search to open it here.
Reply links open the comment in its thread.

## Visibility

Choose visibility before publishing:

| Visibility | Who can read |
| --- | --- |
| Everyone | Anyone; the post may appear in public lists. |
| Everyone (not in World) | Anyone with the link; the post stays out of public lists. |
| Followers only | The author and authorized followers, according to current permissions. |
| Mentioned people only | The author and mentioned recipients; use Messages for conversations. |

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
[remote polls](#remote-polls).

## Remote polls

Polls received from other servers appear in post cards and detail pages. You
can vote while a poll is open and you have the necessary permissions. The choice
is confirmed after local persistence and queuing delivery to the remote author;
the interface preserves your answer and vote date.

Counts and percentages come from the source server. OpenBook highlights your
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

## Editing comments

On a comment you published, open the three-dot menu and choose **Edit**, above
**Delete**. Edit the text and save, or choose **Cancel** to return to the comment.
Existing attachments and the reply relationship are preserved. Only the author
can edit a local published comment; this also applies to comments on remote
posts. Edited comments show an edit indicator. Comments on events are unchanged.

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
hashtags. Submitting a keyword also searches local comments and public posts
already known to the instance. For posts, this includes the content, title,
content warning and attachment alt text. Local people’s public posts still
require their indexing consent. To find a remote
account not yet cached, use its full address `user@domain`. Mentions while
writing recognize local and already-known remote accounts: search for a new
remote address first.

Trending shows hashtags recently used in local public or unlisted content.
Home and World require JavaScript to load their feeds. Without JavaScript,
profiles, communities, events and hashtag pages offer pagination links.
Use the previous and next links in Notifications, **Discover on the fediverse**,
and the lists of followers, followed accounts and community members.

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

## Stats

Sign in and open **Stats** from the footer. The charts cover this instance
and refresh periodically. An edited post may be delivered more than once,
so the source chart may count more deliveries than the number of visible
posts. Today’s figures are partial.

## Profile and settings

On profile and community pages, click or tap the avatar to enlarge it in the
same viewer used for post images. You can also open it with the keyboard and
close it with Escape. Initial-letter placeholders do not open the viewer.

Open **Settings** from the user menu or **Edit profile** on your profile. You
can update your name, biography, avatar, cover and up to eight fields shared
between Links and Additional information. Images are previewed before saving.
Profile changes are communicated to remote followers.

In **Account and privacy**, choose your language, time zone and default
audience for new posts. You can change the audience before publishing each post.

- **Manually approve new followers** lets you decide who can start following you.
- **Show my profile in search results, suggestions and collections** also
  allows automatic approval of requests to include your profile in collections.
  If you turn it off, people can still find your profile by its exact address.
- **Show my public posts in search results** lets others find your public
  posts by searching their text or the alt text of attachments.

In **Settings → Account and privacy → Time zone**, **Automatic — from your device** follows
your browser's time zone, including when travelling or changing devices. Choose
a specific time zone to always use it; you can return to Automatic at any time.
New and upgraded accounts start in Automatic. Interface language is independent
of your chosen time zone.

Messages, poll deadlines and profile dates follow your time zone. Guests also
see times in their browser's time zone. Detection needs no geolocation permission;
in Automatic mode, without JavaScript, cookies or a valid detected zone,
OpenBook uses the instance time zone. Changing your time zone does not change
deadlines or publication instants.

### Delete your account

Go to **Edit profile → Account and privacy → Delete account**, enter your
password and confirm. This permanently deletes your local profile, posts,
comments, sent messages and files and signs out connected apps. Your username
stays reserved. Other people's replies remain in their conversations.
Another active administrator takes over your communities. If you are the
last active administrator, appoint another one first. OpenBook notifies your
remote contacts’ servers. Other servers may retain copies of your content.

## Blocking someone

Open the profile menu and select **Block**. To undo this, choose **Unblock**
on the profile or under **Account and privacy → Blocked accounts**.

Blocking removes follows and pending requests in both directions. On this
instance you will no longer see each other’s posts or notifications.
In discussions, “Hidden comment” replaces the author and text. Replies from
other people stay in place.
Neither account will be suggested to the other.
You can read previous messages but cannot exchange new ones. Unblocking
does not restore follows or remove a block imposed by the other person.

The other person’s server receives the block and may disclose it to them.
Visitors who are signed out can still read public posts.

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

If the other person deleted their account you can still read the
conversation but cannot send new messages.

A message can reference one post, profile, event or hashtag. Threads and
previews check access for the current viewer. A shared hashtag is stored
separately from tags used for indexing posts. Opening it does not follow
the tag, and the message stays private.

## World

**World** shows public remote content already known to the instance. **Discover**
suggests remote accounts to follow. These pages depend on content received or
fetched by the instance and do not represent a complete Fediverse directory.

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

## Moving to OpenBook from another server

In **Settings → Account migration → Moving from another instance**, add your previous
account using its full address (`name@example.org`) or ActivityPub actor URL. OpenBook saves
its canonical actor URL as a public alias. You can manage up to ten
aliases; removing one may prevent a move that has not yet been verified.

Adding an alias only prepares the destination. Start the move from the previous
account on its original server. Followers on compatible servers may then send
normal follow requests to OpenBook. With a protected OpenBook account, these
requests still need your approval. Posts, attachments and private messages are
not imported.

If someone on this OpenBook instance follows your old account, a verified move
towards your new local account notifies them and links to the new profile.
They choose whether to follow it; their old follow stays unchanged. A normal
profile update alone does not send this notification.

## Moving from OpenBook to another server

On your new server, add your old OpenBook account as an alias. Then open
**Settings → Account migration → Move your account** in OpenBook, enter the new account address
and choose **Verify destination**. OpenBook checks the alias on the new profile.
Confirm the destination with your current OpenBook password and the confirmation
checkbox to announce the move.

OpenBook marks your profile with the new address and sends a move notice to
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
