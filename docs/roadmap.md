# Roadmap

Open topics for the plugin. The order within a section is a suggestion, not a
commitment. Remove entries when they are done; the details belong in
[architecture.md](architecture.md).

The new theme and front page are planned separately in [theming.md](theming.md),
including the steps on the live site.

## Before going live

- [ ] **Installable ZIP:** a command that builds a file to upload in WordPress,
      without tests and development files.
- [ ] **Elementor:** try all three shortcodes on a real Elementor page.
- [ ] **Host:** check the PHP version (at least 7.4) and whether visitors' real
      internet addresses are passed on. Otherwise all visitors share the limit of
      5 registrations in 10 minutes.

## Planned features

In the suggested order: the guest list introduces the secret link per concert
that checking tickets also needs.

### 1. Guest list for event organizers

A read-only page with confirmed visitors and the waiting list, opened with a
secret link, without a WordPress account.

- One random link per concert. The admin can create, replace and switch it off.
  It stops working some time after the concert.
- Same protection as cancellation links: not cached, not indexed, never logged.
- Shows names and numbers of seats only, no contact details (decided), because the
  organizer is a third party.
  The registration form has to tell visitors that the organizer sees them.
- Can be printed like the admin's list.

### 2. Email design per concert

- HTML emails with one fixed layout that works in common mail programs, plus a
  plain text version.
- The same for all concerts, set once: the logo and a few links, such as social
  media.
- Individual per concert: an image from the media library. Without one, the email
  simply has no image.
- Adjustable texts with placeholders for name, concert and seats: a possible
  later addition, not part of the first version.
- Concert details and the cancellation link are always included and cannot be
  removed by accident.
- Preview and test email before use.

### 3. Tickets with QR code (optional per concert)

Free tickets that make checking at the door easier.

- Switched on per concert. Only confirmed visitors get a ticket; those on the
  waiting list get it when they move up. Cancelling makes it invalid.
- One ticket per registration, valid for all its seats. The door records how
  many people have arrived, so that groups can come separately and a copied
  ticket is noticed.
- The QR code contains a secret of its own, not the one for cancelling.
- The email links to a ticket page with the QR code. This also works for
  visitors without email, who get the link from the admin.
- Both the band and the organizer check tickets. They use the same secret link for
  the door, so the organizer needs no WordPress account. It is separate from the
  guest list's link, because it can change data.
- Checking needs no app from an app store: a web page on the phone, opened with
  that link. First version: the phone's own camera opens the
  address in the QR code. Later, if that is too slow: a page that scans
  continuously with the camera.
- Several phones can check at the same time, so arrivals are counted under a lock.
- The venues have reliable internet, so checking works online only. The printed
  list remains the fallback.
- The door can also find people by name, for those without a ticket at hand.

## Ideas for later

- [ ] **Privacy (DSGVO):** connect the plugin to WordPress's tools for exporting
      and deleting a person's data, and delete registrations automatically some
      time after the concert. The concert itself stays in the list of past
      concerts. *To decide: the period; 3 months is the suggestion.*
- [ ] **Date range for visitors:** let visitors filter the concert list. So far
      only the shortcode's `from` and `to` options can do this.
- [ ] **Change the seats of a registration:** in the admin screens, without the
      visitor losing their place. Today they have to cancel and register again.
- [ ] **Cancel a whole concert:** one step that tells everyone and closes the
      registration. Today the admin emails the visitors and then deletes the
      concert.
- [ ] **Changed date or venue:** offer to email the visitors right after saving.
- [ ] **Access for band members:** a separate permission, so that they do not
      have to be WordPress administrators.
- [ ] **"Fully booked" message:** say something more accurate when a few seats
      are free but people are already waiting.

## Decided against for now

- **Confirming the email address** before seats count: an extra step for
  everyone, and whoever misses the email has no seat. Reconsider if people block
  seats with invented addresses.
- **Switching languages on the public site:** needs a multilingual plugin and
  translated pages. Visitors see the site's language.
