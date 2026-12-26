> [OpenBook](README.md) · [Italiano](standards.it.md)

# Which Fediverse proposals does OpenBook support?

[Fediverse Enhancement Proposals](https://fep.swf.pub/) (FEPs) describe
how different applications can exchange information. Some are still drafts.
Coverage describes what to expect from OpenBook without certifying compliance
with every requirement.

**Two-way** means OpenBook sends and receives the data described.
**Receive** and **publish** indicate one direction only. **Partial**
highlights an important difference between directions or a restriction in scope.

## Proposals used as references

| Proposal | Topic | Coverage | What to expect |
|---|---|---|---|
| [FEP-044f](https://fep.swf.pub/fep/044f/fep-044f.html) | Quote consent | Partial | OpenBook automatically approves valid requests to quote public local posts. When a local user quotes a remote post, OpenBook sends a reference without requesting authorization from the original server. |
| [FEP-e232](https://fep.swf.pub/fep/e232/fep-e232.html) | Object links | Receive | Private messages recognize structured links in `tag`. Outgoing messages use `attachment` and a readable link. Sharing preserves the original access restrictions. |
| [FEP-1b12](https://fep.swf.pub/fep/1b12/fep-1b12.html) | Groups | Two-way | Users can follow remote groups and submit posts. Local groups distribute accepted contributions to their followers. |
| [FEP-7aa9](https://fep.swf.pub/fep/7aa9/fep-7aa9.html) | Public collections | Two-way | Exchanges collections and handles inclusion requests and revocations. For profiles without `canFeature`, OpenBook allows public references that Mastodon may omit. |
| [FEP-5feb](https://fep.swf.pub/fep/5feb/fep-5feb.html) | Search indexing consent | Partial | Publishes and reads the `indexable` preference. Keyword search applies it to public local posts. Known public remote posts can appear even with `indexable: false`. |
| [FEP-ee3a](https://fep.swf.pub/fep/ee3a/fep-ee3a.html) | Photo metadata | Two-way | Displays technical details received with photos. When the author opts in, OpenBook publishes available details for new photos, excluding GPS data, dates and serial numbers. |
| [FEP-1311](https://fep.swf.pub/fep/1311/fep-1311.html) | Multiple media versions | Receive | Selects the highest declared resolution among compatible links, preferring AVIF on ties. Outgoing attachments use a primary URL and advertise an optional HDR AVIF variant through `schema:encoding`. |
| [FEP-8a8e](https://fep.swf.pub/fep/8a8e/fep-8a8e.html) | Events | Partial | Exchanges event titles, times, locations and status. Attendance options can vary across platforms. |
| [FEP-ae0c](https://fep.swf.pub/fep/ae0c/fep-ae0c.html) | Relays | Two-way | As a Mastodon and LitePub relay client, OpenBook can receive content and share public local posts. Administrators control the two directions separately. |

## Other compatible features

For these proposals the table lists only the shared behavior verified in OpenBook.

| Proposal | Topic | Coverage | What to expect |
|---|---|---|---|
| [FEP-7628](https://fep.swf.pub/fep/7628/fep-7628.html) | Account migration | Partial | Sends and receives `Move` from the old account. Checks that the new profile lists the old one as an alias and notifies local followers, who decide whether to follow the new account. |
| [FEP-a974](https://fep.swf.pub/fep/a974/fep-a974.html) | Following different actor types | Partial | Users can also follow remote groups, organizations, bots and services. OpenBook treats organizations as people and services as applications. |
| [FEP-b2b8](https://fep.swf.pub/fep/b2b8/fep-b2b8.html) | Long-form articles | Receive | Imports `Article` objects as posts with their title, text, links and supported attachments. Local posts with a title still use `Note`. |
| [FEP-7458](https://fep.swf.pub/fep/7458/fep-7458.html) | Reply collections | Partial | Publishes and reads the `replies` collection to retrieve comments. It does not synchronize individual changes through `Add` and `Remove` as proposed. |
| [FEP-fe34](https://fep.swf.pub/fep/fe34/fep-fe34.html) | Origin checks | Partial | When verifying a forwarded activity by fetching it from the source, OpenBook checks that the activity and author URLs share the same scheme, host and port. |
| [FEP-9967](https://fep.swf.pub/fep/9967/fep-9967.html) | Polls | Two-way | Publishes and receives single-choice and multiple-choice polls, votes and updated results. |
| [FEP-9098](https://fep.swf.pub/fep/9098/fep-9098.html) | Custom emoji | Receive | Displays custom emoji declared by the remote server in profiles and content. |
| [FEP-eb48](https://fep.swf.pub/fep/eb48/fep-eb48.html) | Hashtags | Partial | Recognizes hashtags and publishes them as links. Also accepts Unicode letters and digits. |
| [FEP-0caa](https://fep.swf.pub/fep/0caa/fep-0caa.html) | Places | Two-way | Reads and publishes a post’s location as a `Place` with a name and coordinates when available. |
| [FEP-f1d5](https://fep.swf.pub/fep/f1d5/fep-f1d5.html) / [FEP-0151](https://fep.swf.pub/fep/0151/fep-0151.html) | Instance information | Publish | Publishes NodeInfo 2.1 with software details, protocols, registration status and usage statistics. |

OpenBook also uses the [FEP-888d](https://fep.swf.pub/fep/888d/fep-888d.html) naming convention for quote and
collection terms in ActivityPub documents.

For relay configuration and help with missing content, see the [federation guide](federation.md).
