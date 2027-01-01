# NAAD Manager

NAAD Manager is a concert and venue manager for Wordpress. It is a tailored version
of an event manager for a small amateur band. Main functional features are

* *venues* have a name, address and a capacity
* a *concert* is an event at a venue with a name and certain date
* a concert can be open for self-registration of visitors.
* visitors register for a concert with their name, email address and a number of seats reserved.
* The registration checks the capacity. If overbooked, the registration is
  stored in a "overflow list" if FIFO order. If a registration is canceled, the head of the queue is registered again.
* the admin interface allows for CRUD operations of venues and concerts
* we have concerts page to see planned and old concerts with a data range
  for creating a nice list of theses events
* we have registration form for visitors per concert and a cancellation form.
* Visitors are informed about reservations and cancelings via email, most likely
  MailPoet is used for sending emails.
* Some visitors do not have an email but social media contacts, they are registered and canceled via the admin interface.
* If social media visitors change their queing status, the email is sent to admin
  of the NAAD manager,
* The admin can sent an email to all registered visitors of a concert.

## Development

This plugin is built agentically with Claude Code. See
[docs/agentic-dev.md](docs/agentic-dev.md) for the agentic approach and
[docs/architecture.md](docs/architecture.md) for the plugin architecture.
The planned theme change for the website is described in
[docs/theming.md](docs/theming.md).

How to use the plugin in WordPress is explained in German in
[docs/anleitung.md](docs/anleitung.md).

Open topics are collected in [docs/roadmap.md](docs/roadmap.md).

### Local environment

Requires Docker and Node 22.13 or newer. PHP and Composer run inside the containers.

The tests also run on GitHub for every push to `main` and every pull request.

First-time setup:

```sh
npm install
npm start
npm run setup
npm run seed
npm run test:start
npm run composer -- install
```

| Command | Purpose |
|---|---|
| `npm start` / `npm stop` | Start or stop the site and the Mailpit mail catcher |
| `npm run setup` | Set the site to German with Blocksy, Elementor and MailPoet; safe to repeat |
| `npm run seed` | Add demo venues, concerts and registrations; `npm run seed -- reset` deletes all existing ones first |
| `npm run i18n` | Update the translation files after changing texts |
| `npm run wp -- plugin list` | Run any WP-CLI command on the site |
| `npm run test:start` / `npm run test:stop` | Start or stop the separate test environment |
| `npm test` | Run PHPUnit in the test environment |

- Site: <http://localhost:8888>, admin at `/wp-admin` (user `admin`, password `password`)
- Concert administration: *Konzerte* in the admin menu
- Concert list: <http://localhost:8888/konzerte/>
- Caught emails: <http://localhost:8025>
