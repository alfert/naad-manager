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

This plugin is built agentically with opencode. See
[docs/agentic-dev.md](docs/agentic-dev.md) for the agentic approach and
[docs/architecture.md](docs/architecture.md) for the plugin architecture.
