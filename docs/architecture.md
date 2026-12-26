# Architecture

Architecture of the NAAD Manager WordPress plugin. Draft, to be detailed later.

## Decisions (resolved)

- Data storage: **custom `$wpdb` tables**. Correct for FIFO queue ordering,
  capacity checks, and concurrency-safe updates.
- Testing: **PHPUnit + WP test harness**. Integration tests against a WP test
  DB, to prove the queue and capacity logic under cancellation/re-registration.
- Overflow policy: **strict FIFO, head blocks**. If a cancellation frees fewer
  seats than the overflow head needs, the head stays and no one behind it is
  promoted. Freed seats may sit empty until a big-enough gap opens. New
  registrations do not overtake either: while anyone is waiting, they join the
  end of the queue.
- Reduced capacity: **confirmed registrations are kept**. The admin gets a
  warning and decides what to do.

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

`status` is stored, not recomputed on read. It is decided by the queue mechanics
below, and a confirmed registration stays confirmed until it is cancelled, even
if the capacity later shrinks.

## FIFO queue mechanics

- Capacity check + promotion are atomic: one InnoDB transaction, serialized per
  concert by a lock on the concert's row (see Locking below).
- Promote (shared step): while the overflow head (lowest `queue_pos`) fully fits
  into capacity minus confirmed seats, set it to `confirmed`. Strict FIFO: if
  the head does not fit, stop.
- Register: reject the request with a clear message if it asks for more seats
  than the venue's total capacity. It could never be confirmed and would block
  the queue forever. Otherwise assign the next `queue_pos`: `confirmed` only if
  nobody is in overflow and the seats fit, else `overflow`.
- Cancel: set to `cancelled`, then promote. This applies to confirmed **and**
  overflow registrations: when a waiting head cancels, those behind it may fit.
- Fire notifications on each promotion.

### Capacity changes

- Concert moves to another venue: update `venue_id` and promote, in one
  transaction under the concert's lock.
- Venue capacity is edited: save and commit the venue first, then promote each
  of its upcoming concerts in a separate transaction. Past concerts are left
  alone, so nobody is notified about an event that is over.
- Less room than confirmed seats: keep all confirmed registrations, promote
  nobody, and show the admin a warning naming each affected upcoming concert
  and how many seats it is over.
- Waiting registration now larger than the whole venue (after an edit or a
  move): it stays in the queue and blocks it. The admin warning names it, and
  the admin resolves it, for example by cancelling it.

### Locking

The lock is the concert's row in `naad_concerts`, not its registrations. That
row always exists. A new concert has no registration rows, so locking those
would not reliably stop two simultaneous first registrations from both passing
the capacity check.

Every operation that changes registrations or a concert's venue (register,
cancel, promote, move) follows the same steps:

1. `START TRANSACTION`.
2. `SELECT ... FROM naad_concerts WHERE id = %d FOR UPDATE`. This must be the
   first query in the transaction, so that later reads see everything committed
   by the previous lock holder. If no row is found, roll back.
3. Read the state needed for the decision: `registration_open`, venue capacity,
   the registration's current status, sum of confirmed seats, highest
   `queue_pos`. Values read before the lock must not be used for decisions.
4. Write the changes, then `COMMIT`. On any database error, `ROLLBACK`.
5. Send notifications only after a successful commit, so that no lock is held
   while mail is sent and nobody is notified of a change that was rolled back.

Cancellation starts from a registration ID: look up its `concert_id` first
(it never changes), then start the transaction and re-read the registration
under the lock. If it is already cancelled, do nothing.

Different concerts do not block each other. Never lock more than one concert
per transaction, which avoids deadlocks between concerts.

A unique key on (`concert_id`, `queue_pos`) guards against code that bypasses
the lock.

## Notifications

- Email visitors via MailPoet; social-media visitors (no email) -> notify NAAD
  admin. Isolate MailPoet behind an interface so it is testable/mockable.
- MailPoet API specifics deferred until implementation.
