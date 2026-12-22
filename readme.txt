=== WP Event List ===
Contributors: md99999
Tags: sign-up, volunteer, events, angel tree, potluck
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.10.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Event sign-up lists, like an Angel Tree or a covered dish supper. List what each campaign needs; visitors reserve what they will bring.

== Description ==

WP Event List lets a church, school or club post what an event needs and lets people sign up to bring it. The list counts down as items are reserved, until everything is accounted for.

* **Campaigns.** Each campaign is the event itself, such as "Angel Tree" or "Covered Dish Supper". It has a name, a date and time, and a place. It can also have a description, a brochure image, an "Event Details" link to a page or PDF, and times when sign-ups open and close. Several campaigns can run at once.
* **Items.** Add what is needed and how many, from 1 to 1,000,000, with an optional thumbnail image. Drag them into order, or use the up and down buttons.
* **Run it again.** Duplicate a campaign for next year: the items come along with nothing reserved, ready for a new date.
* **Archive and delete.** Archive finished campaigns to tidy the list; Administrators can then delete them permanently, with their reservations, after downloading a CSV copy.
* **Event summary.** With several campaigns running, the Event List page lists them first, each with a thumbnail, date, place, how much is still needed and a View items button. With just one, its items show straight away.
* **Campaign owners.** Each campaign belongs to whoever created it; Administrators and Editors can reassign it. An optional setting restricts Authors, Contributors and Event List Managers to their own campaigns, for when different groups run different events.
* **Public list.** Each campaign's list is a numbered table showing #, Item, Description, Image and Qty left. It never shows who signed up. Each item has a Reserve button, which becomes a disabled "All Reserved" once the item is taken.
* **Sign up to Attend.** Optional per campaign: people say they are coming and how many, without bringing anything. A campaign can be attend-only. A printable check-in sheet has an Attended box for each person.
* **Simple sign-up.** People reserve with their name, email and phone and tick a consent box. They then see a confirmation code. Logging in is optional, and you choose in Settings whether to require it.
* **Clear messages.** The list shows when sign-ups open and when they have closed. It shows "All items have been accounted for at this time" for a fully reserved campaign, and "There are no active events at this time" when nothing is listed.
* **Event List page.** The page is created for you on activation. Settings shows it, and every campaign's shortcode.
* **Reservations report.** Filter the reservations, cancel one to make its quantity available again, and export to CSV.
* **Duplicate sign-ups blocked.** One sign-up to attend per person per event, and one per person per item, enforced on the server.
* **Roles.** Administrators, Editors, Authors and Contributors can maintain the lists. Only Administrators and Event List Managers can see the reports with names, emails and phone numbers. The plugin's own **Event List Manager** role can do the same but cannot post or edit anything else on the website: no Posts, Pages, Media or Comments, not even drafts. Optionally, Authors, Contributors and Event List Managers see only their own campaigns. Only administrators can change Settings.
* **Privacy.** WordPress personal-data export and erase both work. Every consent box adds "I have read and agreed to the privacy policy.", linked to your Privacy Policy page. Keep a privacy and cookie policy that says event registrations may ask for name, email and phone for the purposes of the event.

= Security =

The plugin was written with the OWASP Top 10 in mind:

* Quantities must be strict whole numbers; anything else is refused, not coerced.
* Reservations use atomic database updates, so two people can never take the last item.
* SQL queries are prepared.
* Every change needs a nonce and a capability check.
* All output is escaped.
* Public fields have hard length limits.
* Image and Event Details URLs must be https and strictly validated.
* CSV exports are protected against formula injection.
* Bots are slowed by a honeypot, a minimum fill time and a rate limit.

An Installation health check in Settings looks for common deployment mistakes.

= Disclaimer =

You install and run this plugin at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise arising from its use. It is provided as is, without warranty, under the GPL. Test on a staging site first and keep backups.

= Reporting security issues =

Please report security problems privately. Email sysop@maddogproductions.online, or use "Report a vulnerability" on the GitHub repository's Security tab. Do not post them publicly.

== Installation ==

1. Go to Plugins > Add New > Upload Plugin, choose wp-event-list-1.2.1.zip, and press Install Now. The plugin folder must be named exactly `wp-event-list`.
2. Activate WP Event List. This creates an "Event List" page.
3. Open Event List > Settings. Read the disclaimer, check Installation health, and choose your options.
4. Open Event List > Campaigns & Items and press Add Campaign. Enter the date, time and place, save, then add the items.
5. Add the Event List page to your site menu.

Don't install GitHub's "Download ZIP" or a git clone directly; use the release zip.

== Frequently Asked Questions ==

= How do I show just one campaign? =

Put `[event_list campaign="ID"]` on any page or post. The ID and a ready-made shortcode for each campaign are shown on the Campaigns & Items screen and in Settings.

= Do people need an account to sign up? =

No. Name and contact details are enough. To require login, tick "Require login" in Settings.

= Can I use reCAPTCHA? =

Yes. The form already has its own bot checks. A CAPTCHA plugin can also hook in with the `wpel_reserve_form_fields` action and the `wpel_reserve_verify` filter (`wpel_attend_form_fields` and `wpel_attend_verify` for Sign up to Attend); README.md has an example. We recommend it, but installing a reCAPTCHA plugin without connecting it does not protect these forms.

= What happens when a campaign is fully reserved? =

It stays on the list with "All items have been accounted for at this time" until its sign-ups close. If no close time is set, it stays until the event's date and time. After that it leaves the list.

= Does deleting the plugin delete my data? =

Only if you turned on "Delete data on uninstall" in Settings. That requires a warning tick and typing DELETE. The Event List page itself is never deleted.

== Changelog ==

= 1.10.0 =
* New: sort the Attendees Report by name. Click the Name heading for A to Z, again for Z to A; click Signed up at for newest first, still the default. Filters keep the order, and the CSV download matches the screen.

= 1.9.0 =
* New: when the same visitor (same login, or same internet connection) signs up again for the same event or item with a different email and phone, the sign-up still goes through but a "possible repeat sign-up" entry is added to the event log for your staff to check. No IP address or personal details are stored.

= 1.8.1 =
* Fix: signing up a second person while logged in to WordPress (for example an administrator testing the form, or a parent signing up family members) was refused with "already signed up", even with a new name, email and phone. Email address and phone number now decide who is the same person; the logged-in account no longer does.

= 1.8.0 =
* Security: a specially crafted visitor name could place a formula in the CSV exports. Fixed; please update before opening an export in a spreadsheet.
* The event log now records every change and which fields changed, plus refused and failed attempts, upgrades, permission changes and privacy exports. It never holds visitors' names, emails, phones or IP addresses.
* Deleting a campaign or item can no longer collide with a sign-up at the same moment.
* Privacy erase also removes the link to the person's WordPress account.
* Every restricted function, screen and form handler now checks permissions itself.
* Settings recommends two-factor login for Administrators and Event List Managers, and a reCAPTCHA plugin on the public forms.

= 1.7.0 =
* Installation health now warns when development files (the GitHub Actions workflows in .github, Composer, PHPCS, tests) are in the plugin folder, and its web check tells you if any of them can be downloaded from your site.
* Tested with WordPress 7.2.
* Every change is now checked automatically: tests on PHP 7.4 to 8.3, the WordPress security coding rules and the official Plugin Check.

= 1.6.0 =
* Blocks duplicate sign-ups: one Sign up to Attend per person per event and one reservation per person per item, matched on email, phone or account. A repeat changes nothing and the visitor is told they are already signed up.
* Public pages never show names, emails or phone numbers: the list shows each item and the quantity left, and confirmations no longer repeat the name.
* Reports (names, emails, phones) are now for Administrators and Event List Managers only.
* The Submit button is disabled after the first click.

= 1.5.1 =
* Stronger bot checks on the Sign Up and Sign up to Attend forms: the form time stamp is now signed with HMAC-SHA256 using your site's nonce salt, and a form is accepted from 3 seconds to 1 hour after it was shown. Bot refusals show one generic message and are logged.

= 1.5.0 =
* New Event List Manager role: manage campaigns, items and reports, with no access to Posts, Pages, Media or Comments (not even drafts). Managers land on Event List after logging in.

= 1.4.2 =
* New Event List > User Guide page shows the user guide inside WordPress, with a User Guide button on the Settings screen.

= 1.4.1 =
* New USER.md: a plain-language user guide for organisers and staff, from first setup to check-in and clean-up.

= 1.4.0 =
* The items view drops the Sign up to Attend button when there are items to sign up for; attending is the tickbox on the item form, with a small link for people only attending.
* Number of people attending is always shown on the item form, as a drop-down up to the campaign's limit (10 by default).

= 1.3.2 =
* The item button on the public list now reads "Sign Up" instead of "Reserve".
* "I'm also attending this event" on the item sign-up form, with number of people; item and attendance are saved together.
* Edit item opens the page at the item form instead of the top.

= 1.3.1 =
* "Browse Media Library" buttons next to the campaign image, Event Details and item image fields.

= 1.3.0 =
* Sign up to Attend: an optional per-campaign button for people to say they are coming and how many; attend-only campaigns.
* Attendees Report with total headcount, cancel and CSV.
* Printable check-in sheet with an Attended box; both CSVs end with a blank Attended column.
* Consent boxes add "I have read and agreed to the privacy policy.", linked to the site's policy page.

= 1.2.1 =
* The Event List page uses the theme's full-width / no-sidebar layout when it has one; choose another in Settings.

= 1.2.0 =
* Duplicate a campaign with its items and counts reset.
* Archive, restore, and (Administrators) permanently delete campaigns with their reservations.
* Drag-and-drop item order, with up and down buttons.
* Maximum per reservation now defaults to 1 for new installs and new campaigns; saved values are kept.

= 1.1.1 =
* Fix: sign-ups can no longer be set to close after the event, or to open at or after it.

= 1.1.0 =
* Event summary page with a View items button per campaign; a single campaign opens directly.
* Campaign owners, and an optional setting to restrict Authors and Contributors to their own campaigns, enforced on every read, change and export.

= 1.0.0 =
* First release. See CHANGELOG.md for details.

== Upgrade Notice ==

= 1.10.0 =
Adds sorting by name to the Attendees Report. No database or permission changes.

= 1.9.0 =
Flags possible repeat sign-ups from the same visitor in the event log. Nothing is blocked. No database or permission changes.

= 1.8.1 =
Fixes "already signed up" being shown to logged-in users who sign up a second person with new details. No database or permission changes.

= 1.8.0 =
Security update: fixes a formula injection in the CSV exports. No database or permission changes.

= 1.7.0 =
Adds a health check for development files left in the plugin folder. Tested with WordPress 7.2. No database or permission changes.

= 1.6.0 =
Blocks duplicate sign-ups and keeps names off public pages. Editors, Authors and Contributors lose access to the reports (names, emails, phones) on update; grant wpel_reports back with a role editor if needed. Database version 6, no table changes.

= 1.5.1 =
Hardens the public forms' bot checks. A form left open since before the update, or for more than an hour, needs to be filled in again. No database changes.

= 1.5.0 =
Adds the Event List Manager role for list organisers who must not post or edit site content. Database version 5; the role is created on update.

= 1.4.2 =
Adds a User Guide page to the Event List menu. No database changes.

= 1.4.1 =
Adds a user guide (USER.md). No code or database changes.

= 1.4.0 =
Attending is signed up for on the item form; the items view no longer shows a separate Sign up to Attend button.

= 1.3.2 =
The public item button is relabelled "Sign Up", and people bringing an item can sign up to attend on the same form.

= 1.3.1 =
Pick images and PDFs from the Media Library instead of pasting their addresses.

= 1.3.0 =
Adds Sign up to Attend, an Attendees Report and a printable check-in sheet. Adds a database table; back up first.

= 1.2.1 =
Full-width Event List page where the theme supports it.

= 1.2.0 =
Adds duplicate, archive, permanent delete and drag-and-drop item order.

= 1.1.1 =
Stops sign-up times being set after the event date and time.

= 1.1.0 =
Adds an event summary page and optional per-owner campaign access. Existing campaigns belong to their creator.

= 1.0.0 =
First release.
