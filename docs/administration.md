> [OpenBook](README.md) · [Italiano](administration.it.md)

# Administer the instance

Open the panel with an administrator account. For routine moderation use
the moderator role to delegate user and report management without granting
control of instance settings.

## Before inviting users

1. Check the site name and branding in general instance settings. Use
   appearance settings to customize the style.
2. Publish rules and privacy information in registration settings.
   [Test email delivery](install.md#before-opening-registration) before
   accepting sign-ups.
3. Set text and attachment limits and the trends period in content settings.
   [Server limits](media.md) may be lower.
4. Save each form separately. Open a private window to check which pages
   visitors can access without signing in.

## Public visibility and guest homepage feed

In **This instance → Public visibility**, choose how visitors can browse without
signing in:

- **Everything visible** preserves existing access to local and federated public
  content. An additional option allows browsing tags and trends.
- **Local content only** allows local profiles and communities, with posts and
  events authored locally. Remote posts boosted by local users or published into
  a local community remain hidden, as do embedded remote quotes.
- **Everything closed** requires sign-in for content pages. The instance homepage,
  sign-in, registration when enabled, rules and privacy remain accessible.

Comments follow their parent post or event: a local reply does not make a remote
thread public, while an allowed local thread keeps its remote replies. Existing
content permissions, discovery preferences and indexing consent continue to
apply; these controls never make an already restricted page public. They govern
web browsing, without changing ActivityPub, authenticated REST access or media URLs.

Without saved settings, existing public access and tag browsing are preserved.
The existing **Show the feed on the public homepage** preference is now in this
same tab and remains off by default. When enabled, instance information appears
on the left (with independent scrolling on desktop), and the centre shows public
posts already available on the instance, using infinite scrolling. The selected
visibility mode limits this feed to all available public posts or only locally
authored posts; Everything closed hides it. It is not a complete Fediverse timeline.
On small screens, the information column opens with a right-pointing arrow.

## Routine tasks

| Task | Where to start |
|---|---|
| Review a report or take action on an account | Reports and Users |
| Block a domain across the instance | Moderation → Blocked domains |
| Investigate delayed posts | Queues → Pending, Failed and federation inbox |
| Review recent administrative actions | Audit log |
| Choose image settings, video support or storage | [Images, video and object storage](media.md) |
| Free space and check retention | [Database](maintenance.md) |
| Manage delivery between servers | [Federation and relays](federation.md) |
| Deploy a new release | [Updates](updates.md) |

In Applications compare public posts over 7, 30 or 90 days by app, platform
or version. Apps supply the values. Counts cover known posts by local and
remote authors separately. They do not measure installations.

## Delete a local account

Only administrators can delete a local account. First, check
[which data will be removed](usage.md#delete-your-account). If the user is an
administrator, remove that role first. Their communities will pass to the
remaining active administrator with the oldest account.

In **Users**, choose **Delete account**, check the username and confirm with
your own password. The action is permanent and logged.

After confirmation, check [delivery to other servers](federation.md#account-deletion)
and review the logs for file removal errors. Backups and logs follow their
own retention policies.

## Assign a role from the command line

Choose one command according to the permissions the local account needs.

```sh
php artisan openbook:make-moderator --promote=username
php artisan openbook:make-admin --promote=username
```
