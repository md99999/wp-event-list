# Changelog

All notable changes to WP Event List are recorded here. The project uses [semantic versioning](https://semver.org/).

## [Unreleased]

## [1.10.0] - 2026-12-22

### Added

- **Attendees Report: sort by name.** The *Name* heading sorts A to Z, then Z to A; *Signed up at* goes back to newest first, which stays the default. Filtering, cancelling a sign-up and *Download CSV* all keep the chosen order, so the file matches the screen.
- The order is picked from a fixed list (`WPEL_Attendees::SORTS`); anything else in the URL or the form falls back to newest first, and no request text reaches the SQL.
- With more than 5,000 matching sign-ups, a name order shows the first 5,000 in that order, and the note above the table says so.

## [1.9.0] - 2026-12-22

### Added

- **Possible repeat sign-ups are flagged, never blocked.** When the same visitor (the same login, or the same connection when not logged in) signs up again for the same event, or the same item, within 24 hours with an email and phone not already on file, the sign-up goes through and a `possible_repeat` entry is written to the event log naming the new and the earlier record ids. Families, offices and phone carriers often share one IP address, so blocking would turn real people away; staff decide instead.
- No IP address or personal detail is stored: the visitor is recognised by a 24-hour transient whose name is a keyed hash (`wp_hash`) of the visitor and the event or item, holding only the earlier record id. Entries are capped at 10 per visitor per hour. Off when *Block duplicate sign-ups* is off. A blocked duplicate is not flagged as well.
- `WPEL_Util::visitor_id()`: the per-visitor key the rate limit already used, now shared.
- `same-person-test.php` gains scenario 3 (20 checks): same connection or login with new details is allowed and flagged against the earlier sign-up; a third is flagged against the second; different visitors, a different event, different items and blocked duplicates are not flagged; nothing personal in the log or the stored keys; the cap; off with blocking off.

## [1.8.1] - 2026-12-22

### Fixed

- **"Already signed up" with new details while logged in.** The duplicate check treated the logged-in WordPress account as the person, so anyone signed in (an administrator testing the form, an organiser or a parent signing up several people from one login) was refused after their first sign-up, whatever name, email and phone they typed. The account is no longer a match: the **email address or phone number** decides who is the same person, as before for visitors (either one alone is enough; blanks never match; name only with the optional setting). The row still records which account submitted it.
- Given up: one login can now sign up several people as long as each has their own email and phone, so the account no longer stops someone who also changes both details. Visitors who are not logged in could always do that; requiring an email and a phone (both on by default) and the per-visitor rate limit still apply.
- The duplicate scan no longer reads the `user_id` column at all.

### Added

- New `tools/tests/same-person-test.php` (65 checks), the two scenarios side by side through the real Sign up to Attend form: **two different people** (both confirmed, each row holds only their own details and code, headcount adds up; also same name with different contacts, blank optional email or phone on both, two accounts, one login signing up two people, the same person at two different events) and **the same person again** (identical details, new party size, same email with a different phone, same phone with a different email, email case and `+tag`, phone written another way, a different name, refused with "already signed up", no row added or changed, headcount unchanged, message names no detail; allowed again after a cancellation; items: once per item, different items fine). It ends with the rule as a table: email same or phone same means the same person.
- The form helpers shared by the form tests moved to `tools/tests/form-helpers.php`.

## [1.8.0] - 2026-12-22

### Security

- **CSV exports: a visitor's name could break out of its cell.** PHP's CSV writer treats a backslash as an escape by default, so a name such as `Pat \",=1+1` closed its cell early in a spreadsheet and put a formula in the next one, past the existing formula protection. Both exports now write standard CSV (`WPEL_Util::csv_row()`). Anyone who can use the public form could submit such a name; sites that open the exports in a spreadsheet should update.
- **Exports are logged before the file is sent.** The entry was written last, so a download dropped part way could leave with names and emails and no log entry.
- **Deleting a campaign or item cannot race a sign-up.** The check that nobody has signed up and the delete now run in one transaction with the campaign row locked, the same lock every sign-up takes. Before, a sign-up landing between the two could be left without its campaign or item.
- **Privacy erase also removes the link to the person's WordPress account** (`user_id`), and reports a database error instead of saying everything was erased.
- **Every restricted function checks the capability itself**, reads as well as writes, so none relies on its caller:
  - All 16 admin handlers are private and start with their own check, and every admin screen file checks before it prints anything.
  - Saving settings, reading the event log, the health and web checks and choosing the page layout need `manage_options`; the campaign list and opening a campaign need `wpel_manage` or `wpel_reports`; the owner list needs `wpel_manage_all`; the User Guide needs `wpel_manage`.
  - The privacy export and erase tools check WordPress's own `export_others_personal_data` and `erase_others_personal_data` again, and return an error rather than an empty result.
  - *Require login* is checked again where a sign-up is saved.
  - The functions that drop tables, capabilities and the role do nothing outside a WordPress uninstall.
  - The rows read for the public confirmation page no longer include the name, email, phone or account.
- Settings recommends two-factor login for Administrators and Event List Managers (advice only; nothing is checked or changed).
- Settings also recommends a reCAPTCHA plugin on the two public forms, and says that it must be connected to them (advice only).

- **Permission audit.** Every restricted action was checked for a WordPress capability check in the code that handles the request. The admin-post dispatcher already checked method, nonce and capability for all 16 actions, and the screens already checked each page's capability; no action was found protected only by a hidden button or only by a nonce. Hardening from the audit:
  - **Defence in depth in the data layer.** Campaign and item writes (save, delete, archive, restore, duplicate, reorder) now also need `wpel_manage`, reservation and attendee cancels need `wpel_reports`, the reports return nothing without `wpel_reports`, and both CSV exports stop with 403 without it. Previously only permanent delete re-checked here.
  - The action table names its capabilities through `WPEL_DB::CAP` and `WPEL_DB::CAP_REPORTS` instead of repeated strings, so they cannot drift apart.
  - Deleting an item from another owner's campaign (with *Own campaigns only* on) no longer redirects to that campaign's id; it returns to the list.
  - The *Delete permanently* panel shows its CSV download buttons only to users with `wpel_reports`, the capability the export checks.

### Event log

- **Every change is logged, with what changed.** Campaign, item and settings updates name the changed fields with old and new values (long text is named, not copied).
- New entries: plugin activated, deactivated and uninstalled; database upgrades; capabilities granted or revoked; Event List Manager role created; Event List page linked or checked; health check run; privacy exports.
- Refused and failed attempts: `access_denied` (an admin action without the capability, or another owner's campaign), `rate_limited`, `captcha_refused` and `save_failed` (a database error). At most 10 of each kind per person per hour, so they cannot flood the log.
- Sign-ups, cancellations, deletes, duplicates and reorders write their entry inside the same transaction as the change: both are saved or neither is.
- Entries are written only after a save succeeds. Before, an owner change and some settings were logged first, an item delete was logged even if the database refused it, and an update of an item someone else had just deleted was reported as saved.
- Uninstalling with *Delete data* on removes the log too, so one line (user id only) goes to the PHP error log.

### Added

- New `tools/tests/audit-test.php` (859 checks): runs every admin action, public form and privacy tool and compares every table before and after, so each one is confirmed to write only the tables listed for it and to log what it did; refused and failed attempts change nothing; no personal data reaches the log; both CSV exports are read back as a spreadsheet would; and a scan of the source lists every database write by function and table. A new action, or a write to another table, fails until it is reviewed there.
- The other tests now use the real event log class instead of a stand-in.
- New `tools/tests/permissions-test.php` (382 checks): for every admin action, GET, missing, wrong, array and other-record nonces are refused, and a valid nonce without the capability is refused for a user holding every other capability, a Subscriber and a visitor; every screen refuses a user without its capability; the data layer refuses each write and personal-data read without its capability and changes nothing; no AJAX, nopriv, REST or XML-RPC endpoint exists. Every function that touches the database, options, users or the network must check a capability itself or be listed with the reason it is open. The test fails if an action is added without a reviewed capability.

### Fixed

- The health check said "four" plugin tables (there are five), and README's table list left out `wp_wpel_attendees`.

## [1.7.0] - 2026-12-17

### Security

- **Installation health: development files.** A new row warns when the repository's development files are in the plugin folder: `.github/` (the GitHub Actions workflows), `composer.json`, `composer.lock`, `phpcs.xml(.dist)`, `vendor/`, `node_modules/`, `tools/`, `.gitignore`, `.gitattributes`. *Run web checks* then requests each one that exists, from fixed non-PHP paths only (never `tools/` or anything under `vendor/` that runs), and reports a **Problem** when the site serves the file's real content, a warning when it is refused, and a note when it cannot tell. Links are reported and never requested. These entries are no longer listed a second time under *Files that are not part of this version*.
- nginx rules in README now also deny `vendor/` and `.xml`, `.dist`, `.yml` and `.yaml` files.
- **File uploads audited.** The plugin has no upload handler: image and Event Details fields use the WordPress Media Library picker (only for users with `upload_files`) or a typed https address, so WordPress core's file type, size, storage and permission rules apply. `structure-test.php` now fails on any upload function, file field, `multipart/form-data` form or filter that loosens upload rules, and checks the picker's capability gate.

### Changed

- `readme.txt` *Tested up to: 7.2* (tested by the site owner), and Plugin Check enforces it again.

### Added

- New `tools/tests/health-test.php` (100 checks) for the development-files rows.
- **Automated checks** (`.github/workflows/checks.yml`) on every pull request and push to `main`: syntax and the full test suite on PHP 7.4 to 8.3, PHPCS with the WordPress security sniffs and PHP 7.4 compatibility (`composer.json`, `phpcs.xml.dist`), and the official Plugin Check on the built zip in strict mode. Read-only token, no secrets, actions pinned to commit SHAs. See README *Automated checks*.

### Fixed

- `reserve-test.php` crashed on PHP 7.4 and 8.0 (it read a private property by reflection, which needs PHP 8.1). It now uses `WP_Error::get_error_codes()`, added to the test stub as in WordPress core. No plugin code changed.
- The build script and `structure-test.php` now also leave out `composer.json`, `composer.lock`, `phpcs.xml.dist` and `vendor/`, so development tooling never ends up in a release zip.

## [1.6.0] - 2026-12-17

### Security

- **Duplicate sign-ups blocked on the server.** One person may hold one active *Sign up to Attend* per campaign and one active reservation per item (different items are still fine). The same email address (case, a `+tag` and Gmail dots ignored), phone number (formatting, country code and extension ignored) or logged-in account counts as the same person. Cancelled sign-ups never block.
- The check and the insert run in one transaction that first locks the campaign row (`SELECT ... FOR UPDATE`, always before the item row), so a double click, a replayed request or two identical submissions at the same moment create one sign-up and reduce the quantity left once.
- A refused repeat changes no row. The visitor is told they are already signed up, without saying which detail matched or echoing any value. Each attempt counts towards the per-visitor rate limit and writes a `duplicate_blocked` audit entry with the record id only (capped per visitor per hour with the bot log).
- *I'm also attending* on a second item is refused when the person already attends, with a message to untick it.
- **No personal data on public pages.** The confirmation pages no longer show the name (only campaign, when, item, quantity and confirmation code), so a shared or overheard confirmation link discloses nobody. The list never showed names; it now shows only each item and the quantity left.
- **Reports for Administrators and Event List Managers only.** `wpel_reports` (Reservations and Attendees reports, check-in sheet, cancel, CSV) is no longer granted to Editor, Author or Contributor on new installs, and is removed from them once on upgrade (`wpel_caps_v3`). They keep `wpel_manage`. An administrator can grant it back with a role editor; it is not removed again.

### Added

- Settings > *Duplicate sign-ups*: **Block duplicate sign-ups** (on by default) and **Also treat the same name as the same person** (off by default: matching on name alone blocks namesakes and would let anyone test whether a named person signed up). Changes are written to the audit log.
- `assets/public.js`: disables the Submit button after the first click on both public forms (re-enabled when the page is restored with the Back button). Convenience only; the server enforces the rule.
- New `tools/tests/duplicates-test.php` (391 checks). **Round trip:** each form is submitted (slashed as WordPress sends it) and the stored row is read back and compared field by field with the expected cleaned value (trimmed, email lower-cased, control characters removed, apostrophes and accents kept), with no truncation at the longest allowed values, no extra columns, the right item, campaign, quantity, party size, account and times, blank optional fields stored blank, and the confirmation page reading back the same row; the schema's column sizes are checked against the form limits. **Failures and retries:** the database dropping while taking the lock, the reservation or attendance row failing to save (stock given back, both halves of *I'm also attending* rolled back together), and a CAPTCHA service that is down or broken all show a clear *could not be saved / try again* message, never a confirmation, and leave no row behind; the retry then saves exactly once, and a retry after a save whose reply was lost (timeout) is told *already signed up* instead of creating a second row. **Limits at the boundaries** (just below, at and just above): name 99/100/101 characters, email 99/100/101, phone 6/7/8 and 14/15/16 digits and extension length, quantity 0/1/4/5/6 and against the quantity left, party 0/1/3/4/5, entries per visitor per hour, empty or missing selections (no quantity, no party, *I'm also attending* ticked with no number, no or bad item/campaign id), one place left, no places left, closed campaigns. **Duplicates:** a new person signs up; repeats by identical details, changed case, `+tag`, reformatted phone, other name or other quantity are refused with the right message; no row is added or changed and the quantity left and headcount stay the same; unrelated people, other campaigns and other items are untouched; cancelled rows do not block; logged-in accounts; name matching on and off; blocking off; statement order (transaction, lock, check, stock); log content; rate limit; public views hold no names, emails or phones. `role-test.php` gains 11 checks for the capability change.

### Changed

- Public list column *Qty needed* ("3 of 10") is now *Qty left* ("3"); the item form says *Quantity left: 3*.
- Database version 6 (no table changes), so the capability change runs on update without re-activating.

## [1.5.1] - 2026-12-07

### Security

- **Signed form time stamp hardened** on both public forms (Sign Up and Sign up to Attend). The stamp is now `hash_hmac( 'sha256', ..., wp_salt( 'nonce' ) )` at full length (was `wp_hash`, an HMAC-MD5 with the auth salt, cut to 80 bits), still compared with `hash_equals`. The signed data names a version, the form kind, the time and the record id. The exact format (`<9-11 digits>.<64 lowercase hex>`) is enforced before hashing, and with no secret key no stamp verifies.
- **Shorter window**: a form is accepted from 3 seconds to **1 hour** after it was shown (was up to a day).
- **One generic message**: a tripped honeypot and a failed time check now show the same message, so a bot cannot tell which check it hit. Bot checks run before field validation, so a bot never sees field errors.
- **Logged**: each refusal writes a `bot_blocked` entry to the audit log (*Recent activity* in Settings) with the form kind, record id and the check name only; no submitted value or IP address. At most 10 entries per visitor per hour, in a bucket separate from the reservation rate limit.
- Unchanged: the per-form nonce, the per-visitor rate limit and the CAPTCHA hooks.

### Changed

- Forms rendered before the update carry the old stamp format and are refused once with the generic message; the visitor fills the form in again.

### Added

- New `tools/tests/bot-test.php` (169 checks): HMAC key and algorithm, the 3 s and 1 h boundaries, tampering, malformed and old-format stamps, fail-closed without a key, generic message for every trip on both forms, log content and cap, and the honeypot markup.

## [1.5.0] - 2026-12-07

### Added

- **Event List Manager role** for people who run sign-up lists but must not post or edit anything else on the website. It holds only `read`, `wpel_manage` and `wpel_reports`: managers can maintain campaigns and items and open the Reservations and Attendees reports and the check-in sheet, and see their Profile. They have no Posts, Pages, Media or Comments, not even drafts (unlike Contributor, which can still write and edit its own draft posts). Give it under *Users*.
- After logging in, users who can manage lists but cannot write posts go straight to *Event List* instead of an empty Dashboard. An explicit destination (for example a link to their profile) is kept.
- New `tools/tests/role-test.php` (39 checks).

### Changed

- *Own campaigns only* now names Event List Managers alongside Authors and Contributors; it applies to them the same way (they do not hold `wpel_manage_all`).
- Database version 5, so existing sites create the role on update without re-activating.

### Security

- Least privilege: the role has no core content capability (`edit_posts`, `edit_pages`, `upload_files`, `moderate_comments`, `unfiltered_html` and so on), no `manage_options` and no `wpel_manage_all`.
- The role is created once (`wpel_role_v1`). An existing role with the same slug is never overwritten, and an administrator's later changes, including deleting the role, are not undone.
- Uninstall removes the role. Users who had only that role become Subscribers, so no account is left without a role; users with another role just lose this one.
- The login redirect replaces only the default Dashboard destination, with a URL built by `admin_url()`; it never builds a URL from the request.

## [1.4.2] - 2026-12-05

### Added

- **User Guide page** (*Event List > User Guide*): shows `USER.md` inside WordPress, styled like the rest of the admin, with a working table of contents. Available to everyone who manages campaigns (`wpel_manage`), so organisers who cannot open Settings can still read it. *Event List > Settings* has a **User Guide** button next to its title.
- The troubleshooting questions in `USER.md` are now headings, so each one can be linked to.

### Security

- The guide is read from a fixed path only (`USER.md` in the plugin folder); no request value reaches it. Symlinks, files over 256 KB, over-long lines and invalid UTF-8 are refused, and control characters are removed.
- The new `WPEL_Guide` Markdown renderer escapes every piece of text **before** adding its own tags, so raw HTML in the file is shown as text, never run. Links are kept only for in-page `#anchors` and strict `https://` URLs (new tab, `rel="noopener noreferrer"`); `javascript:`, `data:`, `http:`, protocol-relative, credential-bearing and relative file links are shown as plain text. Heading ids are ASCII slugs only.
- The view then filters the output again through `wp_kses()` with a short tag allow-list and `https` as the only protocol. The page checks `wpel_manage` through the existing view whitelist; it reads only and has no form.
- New `tools/tests/guide-test.php` (155 checks): the real guide's structure and table of contents, 26 hostile inputs (script tags, event handlers, `javascript:`/`data:`/encoded links, attribute and anchor breakouts, look-alike characters), and file-loading refusals.

## [1.4.1] - 2026-12-05

### Added

- **User guide** (`USER.md`): a plain-language guide for organisers, staff and volunteers. It covers first setup, a ten-minute quick start, campaigns, items, Sign up to Attend, showing the list on the site, what visitors see, the Reservations and Attendees reports, the check-in sheet, duplicating, archiving and deleting, every setting, roles, privacy duties, good security habits for staff, and troubleshooting.

### Changed

- `USER.md` is listed in the installation health check's file manifest, so it ships in release zips without being reported as unexpected. Like the other `.md` files, the plugin's `.htaccess` (and the nginx rules in README.md) refuse to serve it over the web.

### Security

- No code, database or permission changes. The guide adds staff-facing advice on handling CSV exports and printed check-in sheets, account hygiene and reporting vulnerabilities privately.

## [1.4.0] - 2026-12-05

### Changed

- **Sign up to Attend button removed from a campaign's items view** when there are items to sign up for: attending is now the *I'm also attending this event* box on the item Sign Up form. A short line under the event details says so, with a small *Only attending, not bringing anything?* link that still opens the attend-only form, so people who are not bringing an item can still sign up.
- The button still shows where it is the only way to attend: attend-only campaigns (no items) and campaigns whose items are all taken. The summary cards keep their **Sign up to Attend** button.
- **Number of people attending** on the item form is always visible next to the box (no longer hidden until it is ticked) and is a drop-down from 1 to the campaign's *Most people per sign-up* (10 by default). Campaigns set above 50 keep a number field.

### Security

- No change to the server side: the number of people is still parsed with the hardened quantity parser, read only when the box is ticked, capped at the campaign's limit and re-checked by the conditional insert, whatever the drop-down offered. Output is escaped throughout.

## [1.3.2] - 2026-12-05

### Added

- **"I'm also attending this event"** on the item sign-up form. On campaigns with *Sign up to Attend* turned on, the form has a tickbox and a *Number of people attending* field (1 up to the campaign's *Most people per sign-up*), so someone bringing an item can say they are coming too without filling in a second form. Name, email, phone and consent are typed once. The confirmation page shows the item and the attendance, each with its own confirmation code. The separate **Sign up to Attend** button stays for people who are only attending.

### Changed

- **Edit item** (admin campaign screen) now opens the page at the item form with the *Item* field focused, instead of at the top. The page scrolls there again once it has finished loading, so content that loads late cannot push it back up, and the heading stays clear of the admin toolbar.
- The item button on the public list (and its disabled state when sign-ups are closed) now reads **Sign Up** instead of **Reserve**, and the item form's heading reads *Sign up to bring an item*. *All Reserved* on fully reserved items is unchanged. The form action, URL anchor (`#wpel-reserve`), nonce and server-side checks are the same.

### Security

- The item and the attendance are saved in one database transaction: the attendee row uses the same conditional `INSERT ... SELECT` as Sign up to Attend (campaign open, attending on, party within the limit, inside the sign-up window), and if it inserts nothing, the item reservation is rolled back. Both are saved, or neither.
- Only the exact value `1` ticks the box (arrays and look-alikes are ignored). The number of people is read only when it is ticked, with the same hardened parser as every other quantity, and is re-checked on the write path. A tick forged on a campaign without Sign up to Attend is refused and nothing is saved.
- The attendance id travels only in a server-side transient keyed by the existing random confirmation token, never in the URL, and the confirmation page shows it only when it belongs to the same campaign. Output is escaped throughout.
- New checks in `tools/tests/reserve-test.php` (35 more), including a race where attending is switched off between the checks and the insert.

## [1.3.1] - 2026-12-03

### Added

- **Browse Media Library** buttons next to the campaign *Image URL*, *Event Details URL* and item *Image URL* fields. They open the WordPress media window and fill the field with the chosen file's address: images only for the image fields, any file (such as a PDF) for Event Details. Typing or pasting an address still works.

### Security

- The buttons and the media scripts load only for users with `upload_files` (Administrators, Editors and Authors by default; not Contributors, who can still type an address).
- The button helper prints only for a fixed list of field ids, with every attribute escaped. The script fills only those fields, accepts only https addresses without credentials (a same-site `http://` address is upgraded only when the admin page itself is on https), never builds HTML and writes messages as text.
- The server's https URL validation is unchanged and still checks every address, however it was entered. New `tools/tests/media-test.php` (35 checks).

## [1.3.0] - 2026-12-03

### Added

- **Sign up to Attend.** A per-campaign option, *Enable Sign up to Attend*, off by default, for people to say they are coming without bringing anything. When it is on, the summary card shows a **Sign up to Attend** button under *View items*, and the campaign's items view offers it too. The form takes the number of people (1 up to *Most people per sign-up*, default 10, at most 1,000), name, email, phone and consent, and ends with a confirmation code. A visitor can attend, reserve, or both. Sign-ups are kept in their own table and follow the campaign's open and close times.
- **Attend-only campaigns.** With Sign up to Attend on and no items, a campaign shows only the Sign up to Attend button, never the all-reserved message.
- **Attendees Report** (*Event List > Attendees Report*, `wpel_reports`): filter, total headcount, cancel, CSV. The campaigns list has an *Attending* column, and each campaign screen an *Attendance and check-in* section.
- **Printable check-in sheet** (*Event List > Check-in Sheet*): one campaign's attendees and item reservers sorted by name, with phone, number of people or item, code and a blank **Attended** box, plus blank rows for walk-ins. Prints without the admin menus.
- Both CSV exports end with a blank **Attended** column.
- The consent box on every form adds a second sentence, *"I have read and agreed to the privacy policy."*, linked to the site's Privacy Policy page when one is published.
- README: a *Privacy and cookie policy* section recommending that sites publish one declaring that event registrations may ask for name, email and phone for the purposes of the event.

### Changed

- Duplicate copies the Sign up to Attend settings (never the sign-ups). Deleting a campaign is refused once anyone has signed up to attend; permanent delete removes attendance sign-ups too. Privacy export and erase cover attendance sign-ups. Uninstall with *Delete data* drops the new table.
- Database version 4: new `wpel_attendees` table and `rsvp_enabled`, `rsvp_max` campaign columns, added on upgrade.

### Security

- The number of people is parsed and bounded exactly like a reserve quantity. The attend form has its own nonce bound to the campaign, the honeypot, a signed time stamp bound to the campaign and the form kind (item and attend stamps are not interchangeable; item stamps are unchanged), the new `wpel_attend_verify` filter, its own rate-limit bucket and the login setting. The row is written by one `INSERT ... SELECT` that re-checks status, switch, sign-up window and party limit in the same statement.
- Cancelling a sign-up is conditional (once only), nonce-bound to the sign-up and follows *own campaigns only*; so do the Attendees Report, its CSV and the check-in sheet. The printed sheet shows no email addresses.
- New `tools/tests/attend-test.php` (93 checks).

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

[1.10.0]: https://github.com/md99999/wp-event-list/releases/tag/v1.10.0
[1.9.0]: https://github.com/md99999/wp-event-list/releases/tag/v1.9.0
