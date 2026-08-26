# Agentic Development

Notes on developing NAAD Manager with opencode as the harness. Draft, to be
detailed later.

## Guiding principle

Small, well-scoped plugin. Do not over-engineer the agent harness. YAGNI applies
to the agents too. The real specialization axis is WordPress domain knowledge,
not workflow roles.

## Proposed agents (TODO)

- [x] `wp-plugin-builder` (primary build agent, WP-specialized) ->
  `.opencode/agent/wp-plugin-builder.md`. System prompt encodes WordPress
  conventions: hooks, capability checks, nonce verification, `$wpdb->prepare()`,
  sanitize/escape discipline, i18n, `dbDelta` schema. Cannot commit/push.
- [x] `reviewer` (read-only security/correctness pass) ->
  `.opencode/agent/reviewer.md`. Targets WP failure modes: SQL injection, XSS,
  CSRF, capability bypass. Focus on registration form, overflow queue, email
  blast. `edit: deny`.
- [x] `explore` (built-in) - keep for codebase navigation.

Deliberately NOT adding: separate tester / planner / docs agents. Ceremony at
this scale.

## Parts that need care (target agent prompts here)

- Overflow FIFO queue: real data model + transactional logic. Race conditions
  on concurrent registration/cancellation. Only non-trivial algorithm in spec.
- MailPoet integration: uncertain external API. Isolate behind an interface so
  it is testable/mockable.
- Two visitor types (email vs social-media): branching notification logic.

Architecture (data model, queue mechanics, storage) lives in
[architecture.md](architecture.md).

## Agentic scope

Code generation, human drives git. Agents write/edit code and run tests; Klaus
reviews and handles all commits/PRs.
