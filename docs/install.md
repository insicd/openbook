> Documentation: [English](README.md) · [Italiano](README.it.md)

# Install OpenBook on shared hosting or your own server

To install and operate the prebuilt Docker Hub image, see
[Docker installation](docker.md).

## Requirements

Openbook is designed to run even on ordinary **shared hosting**, without
continuous SSH access, without Docker, and without long-running processes:

- PHP **8.4.1** or later, with extensions: `curl`, `openssl`, `sodium`, `json`, `pdo`,
  `pdo_mysql`, `mbstring`, `fileinfo`, `simplexml`;
- `gd` extension **recommended** for thumbnails and metadata removal from
  supported images. Attachments and event covers can also use
  [optional libvips](configuration.md#image-processing). Without either
  processor, accepted images are stored unchanged.
- Optional PHP `exif` extension for reading camera settings from JPEG uploads.
  PNG, WebP and AVIF also require a configured libvips with `vipsheader`.
  Clients can supply these settings even without the extension.
- MySQL 8 or equivalent MariaDB;
- Composer (only during install/update, not in production);
- Apache with `mod_rewrite`, or Nginx;
- HTTPS (required in production: federation needs secure endpoints);
- the ability to schedule a cron job **or**, alternatively, the token-protected
  web cron endpoint (useful when the host does not allow real cron);
- a writable local filesystem for attachments, cache, and logs.

Routine operation needs only MySQL or MariaDB, cron and local storage.
Docker and S3 storage are optional.

PHP **8.4.1 or later** must be enabled for both the website and CLI/cron
commands. Before updating an existing instance, check the version selected in
the hosting panel and the version reported by `php -v`.

Sodium is required by the OAuth/JWT dependencies. Enable it in both the PHP CLI
used by Composer and the PHP runtime serving the website. Check the CLI with
`php --ri sodium` and `composer check-platform-reqs --lock --no-dev`; if the extension is
missing, install or enable it before running `composer install`. Do not bypass
the requirement with `--ignore-platform-req=ext-sodium`.

## Guided installation (recommended on shared hosting)

The simplest path needs neither Composer nor SSH: it uses the
`setup-openbook.php` bootstrap and the zip releases published on
[about.openb.app](https://about.openb.app).

1. Download [`setup-openbook.php`](https://about.openb.app/dist/setup-openbook.php)
   and upload it (FTP / File Manager) to the folder where you want to install
   Openbook.
2. Open it in the browser (`https://your-domain.example.org/setup-openbook.php`).
3. The wizard checks PHP requirements, downloads the latest official release
   (archive with `vendor/` included, verified via SHA-256), prepares `.env`
   and, if needed, the root `.htaccess` for a flat `public_html` layout.
4. When it finishes you are redirected to `/install` for the database, instance
   name, and administrator account (the existing Laravel installer).
5. Configure cron (see [Cron and periodic tasks](configuration.md#cron-and-periodic-tasks)).
6. Optionally import the GeoNames city catalog to enable post locations (see
   [Post locations](configuration.md#post-locations)). This step requires CLI access and is not
   needed for the rest of Openbook.

## Classic installation (git / Composer)

1. Put the code on the server (upload via SFTP/panel, or `git clone`) and
   install production dependencies:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

2. Copy the sample configuration file:

   ```bash
   cp .env.example .env
   ```

3. Make sure the following directories are writable by the web server user
   (typically `www-data`, or your hosting user):

   ```
   storage/
   storage/framework/{cache,sessions,views}
   storage/logs/
   storage/app/public/
   bootstrap/cache/
   ```

   > New subdirectories created under `storage/app/public/` on the first upload
   > of each type (e.g. `avatars/`, `covers/`, `media/`) are still made
   > explicitly readable/traversable (`chmod` 0755/0644) right after writing,
   > instead of relying on `mkdir()` alone: on some hosts with a restrictive
   > PHP-process `umask` (e.g. `0077`), `mkdir($path, 0755)` can otherwise
   > produce a `0700` directory in practice, unreadable for the user that serves
   > static files when it differs from the one PHP runs as (common with
   > suPHP/LSAPI). If an uploaded image still returns a 403 "Permission denied"
   > in the Apache log, also check the permissions of `storage/app/public/`
   > itself.

4. Open `https://your-domain.example.org/install` in the browser. The guided
   installer performs, in order:

   1. check of the PHP version and required extensions;
   2. check of write permissions on the needed directories;
   3. collection of MySQL/MariaDB connection parameters and a connection test;
   4. running of the database migrations;
   5. generation of the application key (`APP_KEY`), if missing;
   6. configuration of the instance name and domain;
   7. creation of the administrator account (with automatic generation of the
      RSA key pair for its ActivityPub Actor);
   8. generation of a secret token for web cron (optional, shown only once);
   9. writing of the configuration to `.env` and permanent lock of the
      installer (`storage/installed.lock`).

   **The installer never shows passwords or secrets after completion** and,
   once locked, every request to `/install/*` is redirected to the home page.

5. Configure cron (see [Cron and periodic tasks](configuration.md#cron-and-periodic-tasks)).
6. Optionally enable post locations by importing the GeoNames city catalog:

   ```bash
   php artisan openbook:update-cities
   ```

   See [Post locations](configuration.md#post-locations) for offline import and privacy details.

## Command-line installation

For a **new instance only**, prepare the project and generate the key once.

```sh
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Configure the database, domain and mail in `.env`. Keep registration closed
with `OPENBOOK_REGISTRATION_OPEN=false` during setup. Check each step before
continuing. If `public/storage` already exists, check its target before
running `storage:link`.

```sh
php artisan migrate --force
php artisan storage:link
php artisan openbook:make-admin
```

After creating the administrator set `OPENBOOK_INSTALLED=true` in `.env`
to apply settings saved in the panel. Finish installation and
[schedule cron](configuration.md#cron-and-periodic-tasks).

```sh
php artisan tinker --execute='App\Infrastructure\Installation\InstallationLock::lock((string) config("openbook.version"));'
```

## Before opening registration

1. Check that `APP_URL` uses HTTPS and its host matches `OPENBOOK_DOMAIN`.
2. Configure mail in `.env`. With `MAIL_MAILER=log` messages go to the log
   and new users cannot verify their address to publish. Set `MAIL_MAILER=smtp`,
   `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
   `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` as directed by your provider.
   Use `MAIL_SCHEME=smtps` for implicit TLS.
3. If configuration is cached, rebuild it with `php artisan config:cache`.
   Request a password reset for the administrator and check that the link arrives.
4. Check that cron runs, an uploaded image opens and administrative settings
   still take effect after reloading the page.

For existing installations follow the [update guide](updates.md).

## Web server configuration

Openbook is a Laravel application: the web server **document root must point
to the `public/` directory**, never to the project root (which contains
application code and sensitive configuration).

### Apache (with VirtualHost configuration access)

```apache
<VirtualHost *:443>
    ServerName social.example.org
    DocumentRoot /var/www/openbook/public

    <Directory /var/www/openbook/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

The project's `public/.htaccess` file (provided by Laravel) already handles
routing via `mod_rewrite`.

### Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name social.example.org;
    root /var/www/openbook/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

### Hosting with a non-configurable document root (project inside `public_html`)

Many shared-hosting panels (cPanel, Plesk) require the domain to serve
`public_html/` directly, with no way to point at a subdirectory. Recommended
solution:

1. Upload the entire project **outside** `public_html`, for example in
   `~/openbook/` (a folder above the webroot);
2. Copy the **contents** of `~/openbook/public/` into `public_html/`;
3. Edit `public_html/index.php` so that it points at the real project
   directory:

   ```php
   require __DIR__.'/../openbook/vendor/autoload.php';
   $app = require_once __DIR__.'/../openbook/bootstrap/app.php';
   ```

   (adjust the `../openbook/...` paths to match the real location of the
   project relative to `public_html/`).

This avoids publicly exposing `app/`, `config/`, `.env`, and the other
sensitive project directories.

#### If you cannot even leave `public_html` (entire project in a single public folder)

When the hosting panel requires that *the entire project* live inside the
domain's public folder (no folders "above" `public_html/` available), the only
option is an `.htaccess` in the **project root** that routes every request
toward `public/` via `mod_rewrite`, explicitly denying direct access to
everything that must never be reachable:

```apache
RewriteEngine On

RewriteCond %{REQUEST_URI} !^/public/
RewriteCond %{REQUEST_URI} ^/(\.env.*|\.git|composer\.(json|lock)|artisan|app|bootstrap|config|database|resources|routes|tests|vendor)($|/)
RewriteRule ^ - [F,L]

RewriteCond %{REQUEST_URI} !^/public/
RewriteRule ^(.*)$ public/$1 [L]
```

This approach is more fragile than the previous two options (it depends on
`mod_rewrite` and on a path list maintained by hand) and should be used only
when the other two are not viable. If you later add new directories to the
project, remember to add them to this list **without ever including `storage`**.
