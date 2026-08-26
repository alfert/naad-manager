# Architecture

Architecture of the NAAD Manager WordPress plugin. Draft, to be detailed later.

## Decisions (resolved)

- Data storage: **custom `$wpdb` tables**. Correct for FIFO queue ordering,
  capacity checks, and concurrency-safe updates.
- Testing: **PHPUnit + WP test harness**. Integration tests against a WP test
  DB, to prove the queue and capacity logic under cancellation/re-registration.
- Overflow policy: **strict FIFO, head blocks**. If a cancellation frees fewer
  seats than the overflow head needs, the head stays and no one behind it is
  promoted. Freed seats may sit empty until a big-enough gap opens.

## Data model

Three custom tables, prefix `{$wpdb->prefix}naad_`, InnoDB.

### naad_venues
`id` PK, `name`, `address`, `capacity`, `created_at`.

### naad_concerts
`id` PK, `venue_id` (indexed), `name`, `event_date` (indexed, for date-range
list), `registration_open` (bool), `created_at`.

### naad_registrations
`id` PK, `concert_id` (indexed), `name`, `email` (NULL for social-media
visitors), `contact` (social handle when email is NULL), `seats`, `status`
ENUM('confirmed','overflow','cancelled') (indexed), `queue_pos` (monotonic
per-concert seq for FIFO), `created_at`.

Confirmed vs overflow is derived from running-sum-of-seats vs venue capacity.

## FIFO queue mechanics

- Capacity check + promotion are atomic: transaction with `SELECT ... FOR
  UPDATE` on the concert's registrations (InnoDB).
- Register: sum confirmed seats; if new seats fit under capacity ->
  `confirmed`, else `overflow`. Assign next `queue_pos`.
- Cancel confirmed: free seats, then promote overflow head(s) by lowest
  `queue_pos` that fully fit into freed capacity. Strict FIFO: if head does not
  fit, stop. Fire notifications on each promotion.

## Notifications

- Email visitors via MailPoet; social-media visitors (no email) -> notify NAAD
  admin. Isolate MailPoet behind an interface so it is testable/mockable.
- MailPoet API specifics deferred until implementation.
