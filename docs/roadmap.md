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

## Ideas for later

- [ ] **Privacy (DSGVO):** connect the plugin to WordPress's tools for exporting
      and deleting a person's data, and delete registrations automatically some
      time after the concert. The concert itself stays in the list of past
      concerts. *To decide: the period; 3 months is the suggestion.*
- [ ] **Date range for visitors:** let visitors filter the concert list. So far
      only the shortcode's `from` and `to` options can do this.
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
