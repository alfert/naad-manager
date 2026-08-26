# Agentic Development

Notes on developing NAAD Manager with opencode as the harness. Draft, to be
detailed later.

## Guiding principle

Small, well-scoped plugin. Do not over-engineer the agent harness. YAGNI applies
to the agents too. The real specialization axis is WordPress domain knowledge,
not workflow roles.

## Proposed agents (TODO)

- [ ] `wp-plugin-builder` (main build agent, WP-specialized)
  - System prompt encodes WordPress conventions: hooks, capability checks,
    nonce verification, `$wpdb->prepare()`, sanitize/escape discipline, i18n,
    plugin header, settings API.
- [ ] `reviewer` (read-only security/correctness pass)
  - Targets the classic WP failure modes: SQL injection, XSS, CSRF, capability
    bypass. Focus on registration form, overflow queue, admin email blast.
- [x] `explore` (built-in) - keep for codebase navigation.

Deliberately NOT adding: separate tester / planner / docs agents. Ceremony at
this scale.

## Parts that need care (target agent prompts here)

- Overflow FIFO queue: real data model + transactional logic. Race conditions
  on concurrent registration/cancellation. Only non-trivial algorithm in spec.
- MailPoet integration: uncertain external API. Isolate behind an interface so
  it is testable/mockable.
- Two visitor types (email vs social-media): branching notification logic.

## Open architecture questions (resolve first)

- [ ] Testing: PHPUnit + WP test harness? (lean yes to tests, no to a separate
  test agent)
- [ ] Data storage: custom `$wpdb` tables (proper for queue ordering) vs custom
  post types?
- [ ] Scope of "agentic": autonomous git commits/PRs, or code generation with
  human driving?
