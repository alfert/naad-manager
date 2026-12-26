# Agentic Development

Notes on developing NAAD Manager with Claude Code as the harness. Draft, to be
detailed later.

Previously built with opencode; the opencode agent configs (now retired) lived
in `.opencode/agent/`. Ported to Claude Code, the WordPress and correctness
rules that were the primary agent's system prompt moved into the top-level
`CLAUDE.md` (there is no "primary agent" concept in Claude Code — those rules
now apply to all work in this repo, not just a specific agent).

## Guiding principle

Small, well-scoped plugin. Do not over-engineer the agent harness. YAGNI applies
to the agents too. The real specialization axis is WordPress domain knowledge,
not workflow roles.

## Agents

- WordPress conventions, correctness rules (FIFO queue, notifier interface),
  and working discipline (no commit/push) -> `CLAUDE.md` at the repo root.
  Applies to all work in this repo, not a separate agent.
- [x] `reviewer` (read-only security/correctness pass) ->
  `.claude/agents/reviewer.md`. Targets WP failure modes: SQL injection, XSS,
  CSRF, capability bypass. Focus on registration form, overflow queue, email
  blast. Read-only: no `Edit`/`Write` in its `tools:` list.
- [x] `Explore` (built-in) - keep for codebase navigation.

Git-command restrictions (`git commit`/`git push` denied for agent-run Bash)
are enforced in `.claude/settings.json` rather than per-agent, since Claude
Code's agent frontmatter has no `permission:` block.

Deliberately NOT adding: separate tester / planner / docs agents. Ceremony at
this scale.

## Parts that need care (target agent prompts here)

- Overflow FIFO queue: real data model + transactional logic. Race conditions
  on concurrent registration/cancellation. Only non-trivial algorithm in spec.
- Notifications: sent with `wp_mail()` behind an interface so they are
  testable/mockable. No direct MailPoet dependency.
- Two visitor types (email vs social-media): branching notification logic.

Architecture (data model, queue mechanics, storage) lives in
[architecture.md](architecture.md).

## Agentic scope

Code generation, human drives git. Agents write/edit code and run tests; Klaus
reviews and handles all commits/PRs.
