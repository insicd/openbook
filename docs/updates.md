> [OpenBook](README.md) · [Italiano](updates.it.md)

# Update an instance

Use the original installation method. For [Docker](docker.md#updates)
and [Kubernetes](kubernetes.md) follow their upgrade instructions.
Do not install an archive from the panel on these deployments.

## Before you start

- Read the [release notes](../CHANGELOG.md) and check the [requirements](install.md#requirements)
  for both the website and cron.
- Save a [consistent copy](backup.md) of the database, `.env` including `APP_KEY`, storage
  and external objects. Record the installed version.
- Schedule downtime. Pause cron and separate workers, let current work finish
  and suspend writes. On large instances the first [hashtag history](maintenance.md#persistent-hashtag-history)
  calculation may take time as it covers up to 24 months.

## From the panel on shared hosting

Open the update page in the admin panel, check the proposed version and
apply the official archive. OpenBook checks integrity, enters maintenance
and updates the database while preserving `.env` and `storage/`.

## From the command line

Deploy the selected version without replacing your configuration.
From the project directory, as the site user, run these steps in order:

```sh
composer install --no-dev --optimize-autoloader
php artisan migrate --force
```

If caching is enabled, rebuild the caches in use with `php artisan config:cache`,
`php artisan route:cache` and `php artisan view:cache`.

## Final checks

Check the footer version, login, images and settings. Resume cron and workers
on the new version and check that queues drain. If a migration fails, keep
writes paused. To roll back, restore matching code, data and configuration.
