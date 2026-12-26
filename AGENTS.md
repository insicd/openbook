# Working on Openbook

Follow the existing project conventions in `CONTRIBUTING.md` and the relevant
architecture and development guides in `docs/`. Keep changes focused and avoid
unrelated refactors.

## Development

- Openbook is a PHP 8.4.1+ / Laravel application with ActivityPub federation.
  Preserve its ability to run on ordinary shared hosting: do not introduce a
  mandatory long-running worker, Redis, or external service for a core feature.
- Keep controllers thin. Put domain and federation behavior in the appropriate
  existing services, and reuse established flows before adding parallel ones.
- Check authorization, visibility, and federation boundaries when changing
  posts, actors, events, inbox processing, or delivery. Do not expose private
  content through a new route, query, or ActivityPub representation.
- Always place new columns next to the fields they logically belong with.
  Keep audit timestamps such as `created_at`, `updated_at` and `deleted_at`
  together at the end of the table. When adding columns to existing tables,
  use Laravel's `->after(...)` or `->first()` to set their position on MySQL/MariaDB.
- When changing migrations or nontrivial queries, account for both MySQL/MariaDB
  and the SQLite test suite. For MySQL queries that scan, filter, join, sort,
  or paginate nontrivial data sets, verify the indexes used by the actual query
  plan (for example with `EXPLAIN`), including each branch of a `UNION ALL`.
  Add or adjust indexes when justified by the access pattern; do not assume
  that an index merely existing means MySQL uses it. Passing SQLite tests does
  not prove a MySQL migration or query is sound.
- Add or update focused PHPUnit tests for behavior changes. Run the relevant
  tests during development and the full suite before proposing a pull request;
  report any tests that could not be run or that fail for unrelated reasons.

## Analysis and documentation

- Write the main guides in `docs/` for instance administrators. Organize them
  around decisions, operational steps, consequences and checks. Keep end-user
  instructions in `docs/usage*.md`, external client contracts in `docs/api/`,
  implementation and testing in `development/`, and planning in `analysis/`.
  Link to a procedure instead of repeating it. Check relative links and anchors
  in both languages when moving sections.
- OpenAPI specifications in `docs/api/` are public documentation for external
  API consumers. Describe only the public contract: resources, fields, types,
  constraints, behavior and examples. Never include database tables or columns,
  internal models, implementation details, design discussions, unresolved
  internal reasoning or references to internal analysis. Keep that material in
  `analysis/`. Use synthetic examples without credentials or private data.
- For client-created REST resources, define a separate `New<Entity>` schema
  (for example `NewPost`) containing only accepted creation inputs. Preserve
  the response entity's field names and grouping where applicable, but define
  required and nullable independently; do not inherit response requirements.
  `NewPost` requires only `postContent` and `postVisibility`; future creation
  fields added to this schema must be optional.
- Write all OpenAPI property and schema names, endpoint paths, operation names,
  parameters, enum values, summaries, descriptions, tags and other authored
  documentation in English. Use English for explanatory example content too;
  this does not restrict the language of actual user-generated API data.
- REST API enum values use case-sensitive `lowerCamelCase` consistently in
  specifications, examples and implementation. This rule applies to enum
  values, not to property names or schema names. Protocol-defined OAuth names
  and values retain their standard wire format (for example grant_type and
  authorization_code); never rename protocol fields to match REST entity casing.
- For a major feature or architectural change, use `analysis/` to record the
  problem, constraints, decisions, open questions, and implementation stages
  before substantial coding. Keep the relevant analysis current as decisions
  change; small, targeted fixes do not need a new analysis document.
- Before changing `CHANGELOG.md`, read and follow
  `.cursor/rules/changelog.mdc`. Update the changelog in the same work session
  for noteworthy user- or operator-facing changes, following that rule's scope
  and version conventions. Do not add release notes for purely internal work.
- Update the relevant pages in `docs/` when behavior, configuration, deployment,
  or federation expectations change. Keep English and Italian counterparts in
  sync where both exist; update the README when its high-level or installation
  guidance changes, without duplicating release details there.

## Before committing

- Review the complete diff with fresh eyes, not only the lines just edited.
  Look for correctness, regressions, security and privacy issues, unnecessary
  complexity, duplicated logic, and accidental unrelated changes. Fix findings
  before committing, or clearly report unresolved risks.
- Confirm the appropriate tests and checks have run, the changelog is current
  where required, and affected `docs/` pages are updated where necessary.
- Stage only files belonging to the task. Use a descriptive commit message that
  explains the change; include an issue reference when the work addresses one.
