> [OpenBook](README.md) · [Italiano](configuration.it.md)

# Configure the server

Use the [panel](administration.md) for registrations, limits and optional
features. Saved settings override corresponding initial values in `.env`.
Saving from the panel leaves the file unchanged.

For database, mail and server options start with `.env.example`. If using
configuration caching, rebuild it with `php artisan config:cache`. Restart
persistent processes. Recreate services in Docker or apply updated Helm
values. Check the result with a fresh request.

## Key variables

| Variable | Description |
|---|---|
| `OPENBOOK_OAUTH_TOKEN_DURATION` | Lifetime in days for newly issued OAuth access and refresh tokens. Positive integer; omitted, empty or invalid values use 365 days. Existing tokens keep their expiry. Run `php artisan config:cache` after changing it.  For the experimental REST/OAuth support, including production; see the [API guide](api/README.md). |
| `OPENBOOK_DOMAIN` | Public domain of the instance, used in `user@domain` addresses. Must match the host of `APP_URL`. If you change domain, update both and then run `php artisan openbook:repair-federation-urls` (otherwise Lemmy rejects Follows when id and inbox are on different hosts). The command also updates the technical `/relay` Actor while keeping its dedicated paths; use `--dry-run` to review changes first. |
| `OPENBOOK_INSTALLED` | The wizard sets `true`. For manual setups follow the installation guide. |
| `OPENBOOK_WEB_CRON_ENABLED` / `OPENBOOK_WEB_CRON_TOKEN` | Enable running periodic jobs via HTTP request, for hosts without a real cron. |
| `OPENBOOK_REGISTRATION_OPEN` / `OPENBOOK_REGISTRATION_REQUIRES_APPROVAL` | Control whether registrations are open. |
| `OPENBOOK_MEDIA_MAX_SIZE_KB` / `OPENBOOK_MEDIA_MAX_ATTACHMENTS` | Maximum file size (KB) and local attachment count per post or comment (default 4). The admin panel can override these settings. Remote imports have a separate limit of 20 attachments. |
| `OPENBOOK_POST_MAX_LENGTH` | Maximum length (characters) of a post's text. |
| `OPENBOOK_COMMENT_MAX_DEPTH` | Comment nesting levels treated as "normal" in configuration (the actual structure has no hard limit, see [Known limitations](roadmap.md#known-limitations)). |
| `OPENBOOK_EVENT_DEFAULT_DURATION_HOURS` | Visual duration assumed when a remote event has no `endTime` (default 12 hours; stored and federated dates are not changed). |
| `OPENBOOK_EVENT_CACHE_TTL_HOURS` | Minimum interval between opportunistic refreshes of the same remote event from its origin (default 4 hours). |
| `OPENBOOK_SEARCH_MIN_LENGTH` / `OPENBOOK_SEARCH_PER_SECTION` | Minimum query length and maximum results per section on the Search page, including known local and remote people. |
| `DB_PERSISTENT` | If `true`, reuse PDO MySQL/MariaDB connections across requests. Recommended on hosting with a limit on new connections per second (e.g. Hostinger: error `2002 Operation not permitted`). |
| `OPENBOOK_FEED_PER_PAGE` | Number of posts per page in the personal feed, the local feed, and profile/hashtag pages. |
| `OPENBOOK_PUBLICATION_QUEUE_RETENTION_DAYS` | Days to retain completed or failed video publication jobs before database rows and any residual private staging files are removed. |
| `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` | Calendar months to retain local and federated reports after actual closure: default 12, minimum 1. Open, only examined or undated cases are preserved. |
| `OPENBOOK_ACTOR_KEY_BITS` | Length (bits) of the RSA keys generated for new ActivityPub Actors (recommended minimum: 2048). |
| `OPENBOOK_SIGNATURE_MAX_SKEW` | Maximum skew (seconds) tolerated between the `Date` header of an incoming signed request and the local clock, before rejecting it. |
| `OPENBOOK_FETCH_MAX_REDIRECTS` / `OPENBOOK_FETCH_TIMEOUT` / `OPENBOOK_FETCH_CONNECT_TIMEOUT` / `OPENBOOK_FETCH_MAX_BYTES` | Limits applied by the SSRF-protected HTTP client used to fetch remote Actors and resources. |
| `OPENBOOK_FETCH_ALLOW_INSECURE` | Allows outgoing requests over plain HTTP (local development only; production always requires HTTPS). |
| `OPENBOOK_ACTOR_CACHE_TTL_HOURS` | How many hours an already-resolved remote Actor is considered "fresh" before being fetched again. |
| `OPENBOOK_INBOX_MAX_BODY_BYTES` / `OPENBOOK_INBOX_MAX_JSON_DEPTH` | Size and JSON depth limits applied to incoming activities, even before cryptographic verification. |
| `OPENBOOK_DELIVERY_MAX_ATTEMPTS` | Maximum number of attempts to deliver a single outgoing activity before it ends up in `failed_jobs`. Backoff intervals between attempts (1, 5, 15, 60, 360, 1440 minutes) are fixed. |

## Personal time zones

The panel shows times in the zone selected in **Account and privacy**.
Check the instance zone (`APP_TIMEZONE`) when comparing them with logs and
cron. A personal time zone does not require a change to the server.

## Post locations

Post locations are an optional feature and use a local
[GeoNames](https://www.geonames.org/) catalog. The location controls remain
hidden until an administrator successfully imports the catalog; all other
Openbook features continue to work normally. After installing or updating
Openbook, download the default `cities500` dataset with:

```bash
php artisan openbook:update-cities
```

The default download also imports the official country and first-level
administrative-area dictionaries used for readable labels. Importing the ZIP
requires the PHP `zip` extension. For offline installations, pass an already
downloaded GeoNames ZIP or extracted TSV instead:

```bash
php artisan openbook:update-cities /path/to/cities500.zip
php artisan openbook:update-cities /path/to/cities500.txt
```

The file mode performs no network requests. If `admin1CodesASCII.txt` and
`countryInfo.txt` are in the same directory, they are used to complete labels.
Without an imported catalog, Openbook continues to work but local users cannot
select a post location.

Location is always added explicitly. Browser coordinates requested by the
“Current location” button are used transiently to find the nearest catalog
city and are never stored, logged, displayed, or federated. Only the selected
GeoNames city and its city-centre coordinates are saved and published.
Geographical data is provided by GeoNames under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

See [Maintenance](maintenance.md) to schedule background work.
