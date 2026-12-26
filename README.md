<p align="center">
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.4.1%2B-brightgreen?logo=php&logoColor=white" alt="PHP 8.4.1+"></a>
  <a href="https://www.mysql.com/"><img src="https://img.shields.io/badge/MySQL-passed-brightgreen?logo=mysql&logoColor=white" alt="MySQL"></a>
  <a href="CHANGELOG.md"><img src="https://img.shields.io/badge/Openbook-26.48.rc1-0F766E" alt="Openbook 26.48.rc1"></a>
  <a href="https://www.w3.org/TR/activitypub/"><img src="https://img.shields.io/badge/ActivityPub-federated-5B21B6" alt="ActivityPub"></a>
</p>

<h1 align="center">Openbook</h1>

<p align="center">
  Italiano: <a href="README.it.md">README.it.md</a>
  ·
  <a href="https://about.openb.app">Website</a>
  ·
  <a href="https://openb.app">Instance</a>
  ·
  <a href="docs/README.md">Documentation</a>
  ·
  <a href="CHANGELOG.md">Changelog</a>
</p>

Openbook is a general-purpose **federated** social network, inspired by the
simplicity of Facebook's early years but built natively on **ActivityPub**.
It is not a microblog, not a Mastodon clone, and not a link aggregator: it
is meant for personal, local, association, and topic-based communities.

Current version: **26.48.rc1**. Release notes are in
[`CHANGELOG.md`](CHANGELOG.md). The first stable release was
**26.34 - Lovable Pancake**.

## Install

The guided installation below remains the **recommended option**. It needs
neither Composer nor SSH and uses the `setup-openbook.php` bootstrap and zip
releases on [about.openb.app](https://about.openb.app).

1. Download [`setup-openbook.php`](https://about.openb.app/dist/setup-openbook.php)
   and upload it to the folder where you want to install Openbook.
2. Open it in the browser (`https://your-domain.example.org/setup-openbook.php`).
3. Complete `/install` (database, instance name, administrator).
4. Configure cron as described in [Maintenance](docs/maintenance.md#cron-and-periodic-tasks).
5. [Check mail delivery](docs/install.md#before-opening-registration) before opening registration.

PHP must have the Sodium extension enabled. Full requirements, git/Composer
install and web server layouts:
**[Install guide](docs/install.md)**.

## Deploy with Docker Compose or Kubernetes

The repository also includes deployment definitions that use the prebuilt
[`skeyby/openbook` image](https://hub.docker.com/r/skeyby/openbook). They provide
PHP, Apache, application dependencies and background processes, so these do not
need to be installed manually on the host:

- **Docker Compose**: [`compose.yaml`](compose.yaml), with an
  [installation and update guide](docs/docker.md).
- **Kubernetes Helm**: the chart in [`helm/openbook`](helm/openbook), with a
  [configuration and deployment guide](docs/kubernetes.md).

You still need to configure the external MySQL/MariaDB database, domain and
HTTPS, and create the first administrator using the documented steps. The Helm
chart has passed local linting, rendering and schema checks; it has not yet
been tested on a real Kubernetes cluster.

## Documentation

- [Install](docs/install.md) · [Updates](docs/updates.md)
- [Configuration](docs/configuration.md) · [Maintenance](docs/maintenance.md)
- [Usage, profiles and polls](docs/usage.md)
- [Backup and recovery](docs/backup.md) · [Troubleshooting](docs/troubleshooting.md)
- [Federation](docs/federation.md)
- [Security](docs/security.md)
- [Experimental REST API and OAuth](docs/api/README.md)
- [Limitations](docs/roadmap.md)
- Full index: [`docs/README.md`](docs/README.md)

For code contributions: [developer guides](development/README.md).

## License

Openbook is distributed under the **GNU Affero General Public License v3.0 or
later** (AGPL-3.0-or-later). See [`LICENSE`](LICENSE) for the full text.


