# Theming

Open topics for the plugin itself are in [roadmap.md](roadmap.md).

Plan for renewing the look of <https://naadproject.de>. This starts after the
plugin is ready. The plugin does not depend on it: it works with the current
theme as well (see "Public pages" in [architecture.md](architecture.md)).

## Decision

- Replace the theme Musicsong with **Blocksy** (free version).
- Keep **Elementor** (free version) for designing pages.
- Keep **MailPoet** for the newsletter.

Blocksy provides the frame: header, menu, footer, colours and fonts. Elementor
provides the content of the pages. Despite its name, Blocksy is not a "block
theme".

### Why

Musicsong's front page is a fixed stack of seven section types (slider, about,
services, latest release, call to action, testimonial, blog) in an order set in
the theme's code. With Blocksy, the front page is an ordinary page whose content
and order we choose.

### Alternatives considered

- **Hello Elementor**: very minimal, but Elementor's own header and footer
  builder needs the paid Pro version.
- **A block theme such as Ollie**: the whole site can be edited without
  Elementor, but we would learn a new editor and move all Elementor pages.
- **Small music themes (Rhythmic, Euphony Blocks)**: only a few hundred
  installs, so the risk of being stuck again is high.
- **Keeping Musicsong with its sections switched off**: the page content below
  the sections is already editable in Elementor. Possible as a stopgap.

## What changes

| What | What happens |
|---|---|
| Pages built in Elementor | Layout and content stay; check widths, colours and fonts |
| Normal pages and posts | Text and images stay and take on Blocksy's look |
| Header, menu, footer, social links | Set up once in Blocksy; assign the menu again if needed |
| Front page | Rebuild in Elementor |
| Images, audio files | Stay in the media library |

The front page is the main work: its slider and the Mantras block belong to
Musicsong and disappear with it.

## New front page

Proposed order, to be refined:

1. Large band photo with a short intro
2. Next concerts, filled in by the plugin, with a link to register
3. Mantras to listen to
4. The band
5. Newsletter sign-up (MailPoet)
6. Contact and social links

## Steps

### 1. Try it locally

- [ ] Start the local site: `npm start`, then `npm run setup` once
- [ ] Set up header, menu, footer, colours and fonts in Blocksy
- [ ] Build a draft of the front page in Elementor
- [ ] Check the plugin's pages on desktop and phone

### 2. Prepare the live site

- [ ] Check the PHP version of the host (at least 7.4)
- [ ] Make a full backup of files and database, and know how to restore it
- [ ] Update WordPress, Elementor and MailPoet
- [ ] Install NAAD Manager
- [ ] Check that the host passes on visitors' real internet addresses
      (`REMOTE_ADDR`). If all visitors share one, the limit of 5 registrations in
      10 minutes applies to everyone together.
- [ ] Turn on MailPoet's setting to send all of the site's emails and send a test
- [ ] Install Blocksy without activating it
- [ ] Build the new front page as a draft

### 3. Switch

- [ ] Choose a quiet time, not shortly before a concert
- [ ] Activate Blocksy; set up header, menu and footer
- [ ] Select the new front page under *Settings > Reading*
- [ ] Check every page in the menu on desktop and phone
- [ ] Test registration, cancellation, the contact form and the newsletter form

If something is badly wrong, activate Musicsong again and select the old front
page. Musicsong's settings stay stored. Remove it only when the new site has
proven itself.

### 4. Clean up

Seen on the live site on 2026-12-26:

- [ ] `/anmeldung/` shows the raw text `[fluentform id="3"]` instead of a form.
      Replace it with the plugin's registration form.
- [ ] `/konzertabmeldung/` shows the raw text `[mailpoet_page]` when opened
      directly. Replace it with the plugin's cancellation form.
- [ ] Remove plugins that are no longer needed.
