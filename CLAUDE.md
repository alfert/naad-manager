# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project state

NAAD Manager is a WordPress plugin for concert/venue management for a small amateur band. **The plugin is at the start of implementation**: it has planning docs, agent configs, local dev tooling, the database tables (`src/Schema.php`), and the queue logic (`src/RegistrationService.php`). Visitor pages (`src/PublicPages.php`) and emails (`src/EmailNotifier.php`) work. Admin screens for concerts, registrations, visitor emails and venues are in `src/Admin/`. When starting implementation, follow the resolved architecture below rather than re-deciding it.

Open topics are in `docs/roadmap.md`; the theme change is planned in `docs/theming.md`. When a roadmap topic is done, remove it there and document the result in `docs/architecture.md`.

## Documentation

Documentation is part of every change, not a later step. Update it together with the code:

- `docs/anleitung.md`: user guide for the band, in German with "Du" and without technical terms. Update it when screens, button names, shortcodes, emails or rules that users notice change.
- The Help tab on the concerts screen (`ConcertsScreen::add_help()`): update it when shortcodes change.
- `docs/architecture.md`: design decisions and rules. `docs/roadmap.md`: open topics. `README.md`: setup and commands for developers.

## Commands

- `npm start` / `npm stop`: dev site on http://localhost:8888 plus Mailpit (caught mail) on http://localhost:8025.
- `npm run test:start`, then `npm test`: PHPUnit in a separate WordPress environment (port 8889, own database). Filter with `npm test -- -- --filter SmokeTest`.
- GitHub Actions runs the same tests on pushes to `main` and on pull requests (`.github/workflows/tests.yml`).
- `npm run wp -- <args>`: WP-CLI on the dev site. `npm run composer -- <args>`: Composer in the test environment.
- `npm run setup`: after the first `npm start`, sets the dev site to German with Blocksy, Elementor and MailPoet (`dev/setup.sh`). Safe to repeat.
- `npm run i18n`: updates the translation files after changing texts. Fill in empty `msgstr` entries in `languages/naad-manager-de_DE.po` and run it again; a test fails if any are missing.
- `npm run seed`: demo venues, concerts and registrations for the dev site (`dev/seed.php`); refuses if data exists. `npm run seed -- reset` deletes all plugin data first.
- `dev/` is for local development only and must not ship with the plugin.

## Functional spec (from README.md)

- *Venues* have a name, address, and capacity.
- A *concert* is an event at a venue with a name and date, optionally open for visitor self-registration.
- Visitors register with name, email, and a number of seats. Registration checks venue capacity.
- Overbooked registrations go into a FIFO **overflow list**; canceling a registration promotes from the queue head as far as seats allow.
- Admin UI does CRUD on venues/concerts, a public concerts list (with date range), and public registration/cancellation forms.
- Notifications: email visitors via `wp_mail()` (MailPoet can deliver these through its own site setting); visitors without email (social-media contacts) are managed via the admin UI, and status changes for them notify the NAAD admin instead.
- Admin can email all registered visitors of a concert.

## Architecture (resolved — see docs/architecture.md)

- **Storage**: custom `$wpdb` tables (not custom post types) — needed for FIFO queue ordering, capacity checks, and concurrency-safe updates. Three tables, prefix `{$wpdb->prefix}naad_`, InnoDB: `naad_venues`, `naad_concerts`, `naad_registrations` (see architecture.md for exact columns).
- **Confirmed vs. overflow** status is stored and decided by the queue mechanics below; queue order is a monotonic per-concert `queue_pos`.
- **FIFO queue mechanics** — the one non-trivial algorithm in this plugin:
  - Capacity check + promotion must be one atomic transaction that first locks the concert's row in `naad_concerts` with `SELECT ... FOR UPDATE` (not its registrations: a new concert has none to lock). Read all state after taking the lock; send notifications only after commit. See "Locking" in architecture.md.
  - Register: reject requests for more seats than the venue's total capacity (they would block the queue forever). Otherwise `confirmed` only if nobody is in overflow and the seats fit under capacity, else → `overflow`. Newcomers never overtake the queue.
  - Cancel any registration (confirmed or overflow), then promote overflow head(s) in `queue_pos` order that fully fit into the free capacity. **Strict FIFO, head blocks**: if the head doesn't fit, stop — do not skip ahead to a smaller registration behind it. Freed seats may sit empty until a big-enough gap opens.
  - Capacity changes (venue edited, concert moved): promote if there is more room; if there is less, keep confirmed registrations and warn the admin. See "Capacity changes" in architecture.md.
  - Fire notifications on every promotion.
  - All of this lives in `RegistrationService`; never change registrations or existing concerts elsewhere (only `GuestList` sets its own `guest_list_token`). After saving a venue's capacity, call `venue_capacity_changed()`.
- **Cancellation link**: personal `cancel_token` per registration; opening the link must not cancel, only a POST with a nonce does.
- **Notifications** go through a notifier interface implemented with `wp_mail()`, never called directly from business logic, so they are unit-testable with a mock. No direct MailPoet dependency, and never add concert visitors to a MailPoet list.
- **Public pages** are shortcodes, independent of theme and page builder (the site uses Elementor). Theming is a separate activity, see docs/theming.md.
- **Languages**: English source strings, German (`de_DE`, informal "Du") translation shipped in `languages/`. Emails always use the site language.
- **Testing**: PHPUnit + the WordPress test harness, with integration tests against a WP test DB proving queue/capacity behavior under cancellation and re-registration.

## WordPress conventions to follow

- Every DB query goes through `$wpdb->prepare()`. No string interpolation into SQL, ever.
- Every admin/state-changing action checks a capability (`current_user_can`) **and** verifies a nonce (`wp_verify_nonce` / `check_admin_referer`).
- Sanitize on input (`sanitize_text_field`, `sanitize_email`, `absint`, ...), escape on output (`esc_html`, `esc_attr`, `esc_url`).
- All user-facing strings are translatable under a single text domain: `naad-manager`.
- Prefix everything — functions, hooks, options, table names (`naad_`) — and prefer a namespaced class-per-concern structure over global functions.
- Schema changes go through `dbDelta` in a versioned activation routine; store and check a schema-version option so upgrades are handled.

## Agentic development setup

This project is built agentically with Claude Code (originally with opencode; those configs are retired — see `docs/agentic-dev.md` for the port notes). The rules above (WordPress conventions, architecture, working discipline) apply to all work in this repo — there is no separate "build agent" file, since Claude Code has no primary-agent concept to encode them in.

- **Reviewer subagent** (`.claude/agents/reviewer.md`): read-only security/correctness pass after changes to registration, the overflow queue, admin actions, or the email blast. Checks for SQL injection, XSS, CSRF, capability bypass, unescaped/unsanitized input, and the FIFO/atomicity rules above. Reports findings (BLOCKER/MAJOR/MINOR); does not fix them itself. Invoke it via the Agent tool after touching those areas.
- `.claude/settings.json` denies `git commit`/`git push`/`rm -rf` via Bash. Deliberately **no** separate planner/tester/docs agents — ceremony avoided at this scale; the real specialization axis is WordPress domain knowledge, not workflow roles.
- Klaus reviews all agent work and handles every commit/PR himself — do not commit, push, or open PRs unless explicitly asked to in the moment.
