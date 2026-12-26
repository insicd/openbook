> [OpenBook](README.md) · [Italiano](backup.it.md)

# Backup and recovery

## Keep these together

| Component | Purpose |
|---|---|
| Full database | Accounts, content, panel settings, encrypted keys and file references |
| Configuration and secrets including the original `APP_KEY` | Access to encrypted federation keys, OAuth keys and credentials |
| Entire `storage/` directory or persistent volume | Local public and private files, staged video work and `installed.lock` |
| S3 objects if used | Older attachments may still depend on the bucket |
| Deployment version and configuration | Start with matching software before upgrading |

## Create a consistent copy

1. Choose a frequency based on how much data you can afford to lose. Take
   an extra copy before upgrades or data removal.
2. Pause writes, including cron and separate processes. Wait for active
   work to finish. On shared hosting use the provider’s database export
   and file manager, including hidden files such as `.env`.
3. For Docker include Compose, `docker/openbook.env`, secrets and the
   `openbook-storage` volume. For Helm include values, Secrets and volume
   contents. Preserve the keys of external objects when copying them.
4. Record date, version and domain. Keep encrypted copies off the server
   and outside the public directory. Resume service and check queues.

## Restore and verify

1. Prepare the same version with background work paused. For drills isolate
   the environment from outbound traffic, mail and production buckets.
2. Restore settings, the original key, database and files before starting
   services. Do not run setup or regenerate `APP_KEY`. If the installer
   appears, check the mounted volume and `storage/installed.lock`.
3. Check storage ownership, permissions, the `public/storage` link and
   object access. Verify login, settings and both old and recent attachments.
4. When returning to production keep the original domain and ensure the old
   instance is stopped. Check pending jobs before resuming delivery.
   Verify email delivery and queue progress.

Repeat the drill periodically on an isolated copy. Replacing the Docker
image alone cannot restore data and settings.
