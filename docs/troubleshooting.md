> [OpenBook](README.md) · [Italiano](troubleshooting.it.md)

# Troubleshoot an instance

Record the time, time zone, version and last change. Determine whether one
account, one remote domain or the entire instance is affected. Check whether
an operation already succeeded before retrying it.

## Where to look

- The queue panel shows pending, failed and incoming work. Read the failure
  before deciding whether to retry.
- With `LOG_CHANNEL=stack` and `LOG_STACK=single` check `storage/logs/laravel.log`.
  If a request never reaches OpenBook check the web server logs.
- In Docker use `docker compose logs --tail=100 web cron inbox delivery`.
  In Kubernetes check Pod events and logs for `prepare` and `web`.
  A response from `/up` alone does not confirm queue processing.

## Symptoms and first checks

| Symptom | What to check |
|---|---|
| Incoming posts missing | Look for inbox activity, then domain blocks, [cron](maintenance.md) and pending work. |
| Posts missing on other servers | Verify visibility and recipients, then failed deliveries and the affected domain. Check HTTPS and server time. |
| Pending follow | Approval may be manual. Check delivery and allow periodic checks to run before repeating the request. |
| Web cron error | Check [enablement, token and interval](maintenance.md#cron-and-periodic-tasks). |
| Missing mail | For `MAIL_MAILER=log` configure [SMTP](install.md#before-opening-registration). Check sender, port, credentials and spam. |
| Local photo fails | Try a small file. Check proxy and PHP limits, space and permissions. For S3 test connectivity and the public URL separately. |
| Missing remote photo | Retry and check whether the original server still serves the file. |
| Video stays queued | Ordinary cron skips video. Check the [video process](media.md#video), FFmpeg and ffprobe as the service user. |
| Changes to `.env` have no effect | Check [panel overrides and caches](configuration.md). Confirm processes have reloaded values. |
| Setup appears after an update | Stop and check [volume, configuration and installation lock](backup.md). |

After correcting the issue run one test and check the result. When requesting
help include the version, installation method and error with personal data,
credentials, cookies, tokens and private links removed.
