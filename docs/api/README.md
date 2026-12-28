# REST API for applications

> [Italiano](README.it.md) · [Operator guides](../README.md)

The contract is experimental and available in production.
For instance setup see [Security](../security.md).

## Getting started

1. [Connect an app](clients.md) with OAuth and PKCE.
2. Read `GET /rest/v1/me` to identify the user and `GET /rest/v1/instance`
   for accepted formats, upload limits, public contacts and links to instance policies.
3. See [OpenAPI](openapi.json) for paths, fields, constraints and response
   codes. Short REST paths in the guides are relative to `/rest/v1`.

`GET /instance` can return a public email address (`instanceContactEmail`),
a contact profile (`instanceContactPerson`), and absolute links to the privacy
policy (`instancePrivacyPolicyUrl`) and rules (`instanceRulesUrl`). Each field
is optional. Show only the actions for which a value is available.

| Task | Guide |
|---|---|
| Browse timelines, find profiles and hashtags, manage collections and follow requests | [Discovery](discovery.md) |
| Create or edit posts, attach files, quote, comment and interact | [Publishing](publishing.md) |
| Report content or block someone | [Reports](publishing.md#report-a-post-or-comment) · [Blocks](discovery.md#personal-blocks) |
| Display notifications, share content and synchronize read state | [Messaging](messages.md) |

Every REST call requires OAuth Bearer credentials, an active user and actor,
and scope `api`. Website cookies alone do not authorize even public-content
requests. Admin/moderator roles grant no additional REST privileges.

## Representations and content

- Direct objects or arrays, without a `data` wrapper. OpenAPI defines fields,
  required and nullable independently, and examples. Optional is distinct from null.
- Property names and case-sensitive enum values use lowerCamelCase; OAuth
  protocol names retain their standard wire format.
- `Person` represents people, applications, feeds and groups. For compact
  references (`PersonReference`) check `personStatus` before offering actions.
- `myPerson` identifies the authenticated user. `/me/posts` returns their
  posts, while `/persons/{personId}/posts` also includes announces.
- `personSummary` and `postContent` use the text available in OpenBook without new
  HTML rendering: Markdown or plain text depending on the source. The original
  remote document is not promised. Clients handle rendering and sanitization.
  `personFields` are label/value pairs; values need not be URLs.
- Instance exposes the name, domain, canonical URL, description, optional icon,
  publishing capabilities and upload limits. `instanceSoftware` identifies the
  server software and `instanceVersion` gives its version without the codename.
  An unset description is an empty string. Statistics are excluded.
- Federated data reflects this instance's knowledge. Remote lists and histories
  may be partial rather than complete global inventories.

## Response language

Send `Accept-Language: fi-FI, en;q=0.8` to prefer Finnish, then English.
OpenBook supports English (`en`), Finnish (`fi`) and Italian (`it`). Regional
tags use the base language. With no supported preference, OpenBook uses the
account language, then the instance default. A weight of zero excludes that
language when another language is available.

Successful REST responses include `Content-Language`. This applies to
server-generated text such as notification messages, automatic content warnings
and deleted account labels. User content, API identifiers and account settings
remain unchanged.
Cache responses separately by authorization and language preference.

## Authentication and connected accesses

OAuth 2 Authorization Code with PKCE S256, single scope `api` and consent
through the existing website login. This is not OpenID Connect: no ID token,
userinfo, password grant, sharing account credentials with clients or polling.
Protocol endpoints are at the root, outside /rest/v1:

- `GET /.well-known/oauth-authorization-server`: OAuth metadata.
- `POST /oauth/register`: RFC 7591 public registration without a client secret.
- `GET/POST/DELETE /oauth/authorize`: start, consent/denial with session and CSRF.
- `POST /oauth/token`: code exchange and refresh-token renewal.

Register once per instance and retain client_id; registrations are not
deduplicated by name. Registration is distinct from a user access. Supported
callbacks are HTTPS, HTTP loopback for tests/native apps, or reverse-domain
private schemes; no fragments or credentials in the URI. Redirects must match
registration. Token requests use form-urlencoded with standard grant_type,
client_id, code, redirect_uri and code_verifier names. Client libraries handle
PKCE and state: see [integration](clients.md).

Access tokens are JWTs with server-side validation and revocation. Both access
and refresh tokens default to 365 days. `OPENBOOK_OAUTH_TOKEN_DURATION` controls
new lifetimes in days, without changing already issued tokens. Refresh does
not require login again. Account availability is checked during authorization,
issuance, refresh and REST calls.

Settings → Connected apps lists individual accesses and closes them with their
refresh tokens. Other accesses and the website session remain open. Tokens
are never displayed. If the client has already rotated an access, the list
reports the change: reload and close the current access. Website logout does
not revoke OAuth tokens. Password/email changes and administration remain on the website.

## Delete your account

The last active administrator must appoint another administrator first.
Explain that deletion is permanent and ask for confirmation without requesting a password.

1. Call `POST /me/delete/code` without a body. The user receives an eight-digit
   code by email. It expires after ten minutes or when the email or password changes.
2. Send `{"confirmationCode":"12345678"}` as JSON to `POST /me/delete`
   with the same Bearer token.
3. On `204`, clear the account’s tokens and data from the device.

OpenBook then notifies remote contacts’ servers, which may retain copies.

## HTTP, caching and security

Reads use `Cache-Control: private, no-cache`, ETag and `Vary: Authorization, Accept-Language`.
Send If-None-Match for 304 only after authentication and current accessibility
checks. Key client caches by user, URL and language; invalidate/revalidate affected
entries after writes. Writes and errors use no-store.
Last-Modified/If-Modified-Since are not implemented; use ETag. HTTP status codes
are authoritative. REST errors use Problem Details, with errors for validation;
OAuth retains protocol error format. Missing/invalid credentials return 401;
inactive accounts or insufficient permissions return 403. Operation-specific
404 responses protect unavailable resources.

CORS exposes ETag, Link, Location, Retry-After and WWW-Authenticate to Bearer
clients without website cookies. Per-address minute limits: 60 REST calls,
30 token exchanges and 10 registrations. Federation services and URL protection
remain those of OpenBook; local success does not guarantee remote delivery.
Clients must treat content, names and URLs as untrusted data.

## Email verification

Unverified accounts can authorize applications, obtain and refresh tokens, read
resources, follow people, like and reshare posts. Creating a post requires a
verified email address. Otherwise `POST /rest/v1/posts` returns HTTP 403 with
`application/problem+json` and `code: "emailVerificationRequired"`. After confirming
the email through the website, the same Bearer can create posts without another
authorization. Existing post editing and deletion permissions are unchanged.
