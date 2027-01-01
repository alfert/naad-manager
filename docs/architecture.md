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

Three custom tables, prefix `{$wpdb->prefix}naad_`, InnoDB. Defined in
`src/Schema.php`; the installed version is stored in the option
`naad_db_version` and checked on every request, so plugin updates upgrade the
tables. Increase `Schema::VERSION` with every change to the definitions.

`event_date` is local time in the site's timezone; `created_at` is UTC.

### naad_venues
`id` PK, `name`, `address`, `capacity`, `created_at`.

### naad_concerts
`id` PK, `venue_id` (indexed), `name`, `event_date` (indexed, for date-range
list), `registration_open` (bool), `guest_list_token` (secret for the organizer's
link, unique, NULL when switched off), `created_at`.

### naad_registrations
`id` PK, `concert_id`, `name`, `email` (NULL for social-media
visitors), `contact` (social handle when email is NULL), `seats`, `status`
ENUM('confirmed','overflow','cancelled'), `queue_pos` (monotonic per-concert
seq for FIFO), `cancel_token` (secret for the cancellation link, unique),
`created_at`. Unique key on (`concert_id`, `queue_pos`), index on
(`concert_id`, `status`).

`status` is stored, not recomputed on read. It is decided by the queue mechanics
below, and a confirmed registration stays confirmed until it is cancelled, even
if the capacity later shrinks.

## FIFO queue mechanics

`src/RegistrationService.php` is the only code that changes registrations or a
concert's venue. It throws a `RegistrationException` with a reason that user
interfaces translate into their own message.

- Visitors can register only while registration is open and the concert is not
  over. Admins can also register visitors when it is closed.
- Visitors can book at most 5 seats (`RegistrationService::MAX_SEATS`); admins
  can book more.
- An email address can have only one active registration per concert. A second
  attempt is rejected and the visitor gets their cancellation link by email
  again, at most every 10 minutes. After cancelling, registering again is fine.
- Nobody is promoted in past concerts.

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

- Concert is edited (`update_concert()`): save all fields and promote, in one
  transaction under the concert's lock. This covers a larger venue, and a past
  concert that gets a new date in the future.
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

If the database connection drops during the transaction, the change fails as a
whole. `$wpdb` normally reconnects silently, which would continue without the
lock, so reconnecting is switched off until the transaction has ended.

Moving a concert also takes a shared lock on the target venue, after the
concert's lock. A simultaneous capacity change waits for the move and then
includes the concert.

Different concerts do not block each other. Never lock more than one concert
per transaction, which avoids deadlocks between concerts.

A unique key on (`concert_id`, `queue_pos`) guards against code that bypasses
the lock.

## Notifications

- Send with WordPress's `wp_mail()`, behind a notifier interface so business
  logic can be tested with a mock.
- No direct dependency on MailPoet. Its public PHP API manages subscribers and
  lists but cannot send an email. When its setting to send all of the site's
  emails is on, messages from `wp_mail()` go through its sending method.
- Email visitors get the message themselves; for social-media visitors (no
  email) the NAAD admin is notified instead.
- Registering for a concert never adds a visitor to a MailPoet list. The
  newsletter needs separate consent.

## Cancellation link

- Every registration has a random `cancel_token`. Emails to the visitor contain
  a personal link with it, so knowing someone's email address is not enough to
  cancel for them.
- Opening the link only shows the registration and a button. The cancellation
  itself is a POST request with a nonce, because mail scanners and link previews
  open links automatically.
- The token is a secret: the plugin never logs it or shows it on other pages.
  The web server's access log does contain it, like every address; the plugin
  cannot prevent that. The same applies to the organizer's guest list.

## Guest list for organizers

- `src/GuestList.php`: a read-only page with confirmed visitors and the waiting
  list, opened with a secret link per concert. Names and seats only, no contact
  details, because the organizer is a third party.
- The admin creates, replaces and switches off the link on the registrations
  page. It expires 7 days after the concert (`GuestList::DAYS`).
- Expiry is final: `update_concert()` deletes an expired link, so that a new date
  does not bring it back. A link that still works survives a new date.
- While the link is on, the registration form tells visitors that the organizer
  sees their name and seats.
- The page is complete in itself instead of a shortcode, so that no theme,
  tracking or other plugin's script sees the secret address. It gets the same
  headers against caching, indexing and referrers as cancellation links.

## Public pages

- Concert list, registration form and cancellation form are shortcodes, so they
  work in Elementor (Shortcode widget), in the block editor and in any theme.
- The plugin does not depend on a theme or page builder. Its markup inherits the
  theme's fonts and colours, and its own CSS covers layout only.
- `[naad_concerts]` lists upcoming concerts. Options: `show="past"` or
  `show="all"`, `from="2027-01-01"`, `to="2027-12-31"` (inclusive), `limit="3"`.
- `[naad_registration]` shows the form for the concert chosen in the list, or
  always for one concert with `concert="3"`.
- `[naad_cancellation]` is the page that cancellation links open.
- The admin selects the registration and cancellation pages under *Settings >
  Reading*. Without them, the list has no registration links and emails ask the
  visitor to reply instead of containing a link.
- Forms are handled before output and redirect after success. A hidden field
  catches simple bots. One internet address can attempt 5 registrations in 10
  minutes.
- The visitor's name is sent to an email address that may belong to someone
  else, so it cannot contain a web or email address, and dots are followed by a
  space so that mail programs do not create links.
- Escape visitors' input with `PublicPages::escape()`. Elementor runs shortcodes
  over the finished page a second time, so `[` has to be escaped too.
- Theme and page design are a separate activity, see [theming.md](theming.md).

## Admin screens

- Menu *Concerts* with the submenu *Venues*, in `src/Admin/`. Both need the
  capability `manage_options`, because registrations are personal data.
- Forms post to their own screen. `Screen::handle_request()` checks the
  capability and a nonce for the action and item before any handler runs.
- Opening a page never changes anything. Cancelling and deleting ask first, on a
  page of their own.
- A venue can only be deleted when it has no concerts. Deleting a concert
  deletes its registrations too, without notifying anyone; the page says so.
- Visitors are not told automatically about a changed date or venue. The admin
  sends them an email.
- Deleting a concert is refused if someone has registered since the confirmation
  page was shown.
- Emails to all visitors of a concert go out one by one, so that nobody sees the
  other addresses. Each mailing has an ID and records who has received it, so
  sending again after a failure or a double click reaches only those still
  missing. The admin can send a test to themselves first. Visitors
  without an email address are listed for the admin to contact.
- The registrations of a concert are listed as confirmed, waiting and cancelled,
  with the time of registration. Confirmed visitors are sorted by name, the
  waiting list by queue position. The same page is printed as a list for the
  door: `assets/admin.css` leaves out the menu, forms and cancelled
  registrations, and adds a box to tick.
- Overbooked concerts and blocked waiting lists are shown as warnings on every
  screen until they are resolved.

## Languages

- Source strings are English, text domain `naad-manager`. A German translation
  (`de_DE`, informal "Du") ships in `languages/`.
- Public pages use the site language; admin screens use the language of the
  user's profile.
- Emails always use the site language, whoever triggers them (wrap building the
  message in `switch_to_locale()` / `restore_previous_locale()`).
- Dates are formatted with `wp_date()` and the site's date settings.
- Venue and concert names are shown as entered. Switching languages on the
  public site is out of scope.
