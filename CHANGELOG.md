# Changelog

All notable changes to WP Event List are recorded here. The project uses [semantic versioning](https://semver.org/).

## [1.2.1] - 2026-12-03

### Changed

- **Full-width Event List page.** When the theme offers a full-width or no-sidebar page layout (for example Colibri's "Full Width Page"), the Event List page uses it: on creation, and on *Check / repair* while the page still has the theme's default layout. A layout an administrator chose is never replaced. *Settings > Event List page* has a new **Page layout** list showing the theme's layouts, with the full-width one marked "recommended", and says so when the theme has none. Blank-canvas layouts (no header or menu) are never picked automatically.
- The list takes the full width of the content area; the plugin's CSS sets no maximum width.

### Security

- Only a layout the active theme offers (or the theme default) is accepted; any other value, such as a path, is refused. Changing it needs `manage_options` and the page-setup nonce, and is audited. New `tools/tests/pages-test.php` (20 checks).

## [1.2.0] - 2026-12-03

### Added

- **Duplicate a campaign** to run it again: the copy gets the same details and items, every reserved count at 0, no reservations, cleared sign-up times and status Closed, and opens straight away so you can set the new date.
- **Archive and restore.** Archiving hides a campaign from the Event List page and moves it to a new *Archived* view, keeping its items and reservations in the report. Restoring brings it back as Closed. Follows the *own campaigns only* setting.
- **Permanent delete** (Administrators only) for an archived campaign: offers a CSV download of its reservations first, then needs a tick and the typed word `DELETE`, and removes the campaign, its items and its reservations (and so the personal data) in one transaction. The audit log keeps only the title and counts.
- **Easier item order:** drag rows by their handle, or use the up and down buttons (keyboard and screen-reader friendly), then press *Save order* once.
- **Maximum per reservation defaults to 1**: on new installs (site setting) and on new campaigns, where the field starts at 1. Admins can change it (1 to 1,000,000). Values already saved are kept; an existing campaign left blank still uses the site setting.
- A good-practice note on the campaigns screen: archive finished campaigns, and delete them once their sign-up details are no longer needed.

### Security

- Every new action needs POST, a nonce bound to the action and campaign, the capability (`wpel_manage`, or `manage_options` for permanent delete) and, with *own campaigns only* on, ownership of the campaign; this is enforced in the data layer.
- The item order must list exactly that campaign's items, once each, as strict ids. A missing, extra, repeated, foreign, malformed or nested id refuses the whole request, and each update is also bound to the campaign id.
- `assets/` now serves `.js` as well as `.css` (`admin.js`, which builds no HTML from data).
- New tests: `tools/tests/lifecycle-test.php` (53 checks), plus live and browser checks.

## [1.1.1] - 2026-12-03

### Fixed

- **Sign-ups close could be set after the event.** Saving a campaign now refuses a *Sign-ups close* later than the event date and time, and a *Sign-ups open* at or after it (as well as open at or after close, as before). The check runs on the server, the admin sees a clear message, and what was typed stays in the form. Closing exactly at the event time, or leaving it blank, is still fine. Campaigns saved earlier with a later close time keep working; the rule applies the next time they are saved.

## [1.1.0] - 2026-12-03

### Added

- **Event summary.** With more than one active campaign, `[event_list]` now lists them first: a thumbnail (opens full size), the name, date and time, place, the Event Details link, how many items are still needed, and a **View items** button. The button opens that campaign's items on the same page (`?wpel_campaign=ID`) with an *All events* link back. With only one active campaign, its items show straight away. `[event_list campaign="ID"]` is unchanged.
- **Campaign owners.** Each campaign belongs to the user who created it (existing campaigns: their creator), shown in a new *Owner* column. Administrators and Editors can reassign it from the campaign screen.
- **Own campaigns only** setting, off by default: *Restrict Authors and Contributors to their own campaigns*. When on, they see and change only the campaigns they own, with their items, reservations and CSV export. Administrators and Editors always see everything (new capability `wpel_manage_all`).

### Security

- Ownership is enforced in the data layer on every admin read, save, delete, cancel, report and CSV export, not only in the menus. Another owner's campaign reads as missing. Tampered ids (`2abc`, `-2`, `2.0`, arrays, ids of someone else's campaign, an item save naming another campaign) are refused. New unit tests (`tools/tests/access-test.php`) and live tests cover these.
- Owners can be set only by `wpel_manage_all` holders, and only to a user who holds `wpel_manage`; anything else is refused. An `owner_id` posted by an Author or Contributor is ignored. Owner changes and the setting's on/off are audited.
- `?wpel_campaign=` is validated strictly (digits only, must be a listed campaign) and never echoed; anything else gets a friendly message.

### Changed

- Database schema version 3 adds `owner_id` (indexed) to the campaigns table.

## [1.0.0] - 2026-12-03

First release.

### Added

- **Campaigns**, each one being the event itself: name, date and time, place, description, an optional https image (such as a brochure), shown as a thumbnail that opens full size in a new tab, an optional https **Event Details** link (a page or PDF, opening in a new tab), optional **sign-ups open** and **sign-ups close** times in the site time zone, an optional maximum per reservation, and an Open/Closed status.
- **Items** for each campaign: name, description, an optional https thumbnail, quantity needed (1 to 1,000,000) and display order. After an item is saved, the page returns to a blank **Add an item** form with the cursor in the Item field.
- **Public list** through `[event_list]` or `[event_list campaign="ID"]`. It is a numbered table (#, Item, Description, Image, Qty needed) with a **Reserve** button, or a disabled **All Reserved** button once an item is taken.
  - Before sign-ups open, the campaign says when they will.
  - After sign-ups close, or at the event time if no close time is set, it says they are closed.
  - A fully reserved campaign says "All items have been accounted for at this time."
  - With nothing listed, the page says "There are no active events at this time."
- **Reserve form**: quantity, name, email, phone, a consent checkbox, and a confirmation page with a code.
- **Event List page**, created on activation. Settings shows it with View and Edit links, a create/repair button, and each campaign's shortcode.
- **Settings**:
  - require login to reserve
  - require email and/or phone
  - site-wide maximum per reservation (up to 1,000,000)
  - hourly rate limit
  - both messages
  - delete-data-on-uninstall, guarded by a warning tick and the typed word `DELETE`
  - the disclaimer, an installation health check, and recent activity
- **Reservations Report**: filters, totals, cancel (the quantity becomes available again), and CSV export.
- **Roles**: Administrators, Editors, Authors and Contributors can maintain campaigns and items and see the report. Settings are for administrators only.
- **Privacy**: WordPress personal-data export and erase cover reservations. A suggested privacy-policy paragraph is included.
- **Bot checks**: a honeypot, a signed minimum fill time, a per-visitor rate limit, and hooks for a CAPTCHA plugin.

### Security

- Strict whole-number quantities, refused rather than coerced.
- Atomic, conditional database updates, so two people can never take the last item at once.
- The sign-up window is enforced inside that same update.
- Prepared SQL, nonces plus capability checks on every change, and escaping on all output.
- Hard length limits on public fields.
- Https-only, strictly validated URLs.
- CSV formula neutralising.
- Direct-access guards and `.htaccess` deny rules.
- See [SECURITY.md](SECURITY.md).

[1.2.1]: https://github.com/md99999/wp-event-list/releases/tag/v1.2.1
[1.2.0]: https://github.com/md99999/wp-event-list/releases/tag/v1.2.0
[1.1.1]: https://github.com/md99999/wp-event-list/releases/tag/v1.1.1
[1.1.0]: https://github.com/md99999/wp-event-list/releases/tag/v1.1.0
[1.0.0]: https://github.com/md99999/wp-event-list/releases/tag/v1.0.0
