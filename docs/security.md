> [OpenBook](README.md) · [Italiano](security.it.md)

# Security and privacy

## Before going live

- Use HTTPS with `APP_ENV=production`, `APP_DEBUG=false`, the correct
  `APP_URL` and `SESSION_SECURE_COOKIE=true`. Behind a proxy check that
  sign-in and redirects stay on HTTPS.
- Serve only `public/`. Check that the server denies access to `.env`,
  logs, backups and private files. See [server examples](install.md#web-server-configuration).
- Protect `APP_KEY`. It also protects federated account keys and OAuth keys.
  Recovery requires the [backup](backup.md) with the original key.
  Do not regenerate it during upgrades.
- Limit administrator access. Use moderators for user and report management.
  Review the audit log periodically.
- Treat the [web cron](maintenance.md) URL as a secret. When [serving files
  directly from a bucket](media.md), check provider access even after
  visibility changes.

## App access

Users can revoke linked access in settings. For suspicious access revoke
the authorization and review other linked apps. The lifetime of new tokens
is [configurable](configuration.md). Administrative operations stay on the web.

Follow [SECURITY.md](../SECURITY.md) to report vulnerabilities.

## Email verification and publishing

Until the email address is verified, local accounts can browse, personalize their
profile, follow people, like and reshare existing posts. Creating posts (including
quotes and polls), comments, events, private messages and communities requires
verification. Video publication also waits for verification. This applies to the
website and REST API, including existing unverified accounts.

Open the verification page from the notice to request another email. Confirming
the signed link enables publishing without another login. Existing tokens continue
to work. Editing or deleting existing content keeps its current permissions.
Email verification does not replace visibility, ownership or moderation checks.

## Enable application access

Complete installation and apply [updates](updates.md). OAuth keys are
generated on first use. If unreadable, check that the database and `APP_KEY`
match before proceeding. To register a public client manually use the
command below with the name and URL agreed with the provider. The redirect
must match exactly. Apps using [dynamic registration](api/clients.md)
do not need this step.

```sh
php artisan passport:client --public --name="Example application" --redirect_uri="https://client.example/callback" --no-interaction
```
