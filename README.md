# WP Event List

A WordPress plugin for event sign-up lists, like an Angel Tree or a covered dish supper. Staff set up each campaign (the event itself: name, date and time, place) and list the items it needs and how many of each; visitors reserve what they will bring with their name and contact details, and the list counts down until everything is accounted for.

**New to the plugin?** The [User Guide](USER.md) explains every screen in plain language for organisers, staff and volunteers. It is also built into WordPress at *Event List > User Guide*.

## Disclaimer: install and run at your own risk

**You install and run this plugin entirely at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise that results from using it.**

Every effort has been made to write it safely (see *Security* below), but new vulnerabilities are discovered in software of every kind every day, and no website can be guaranteed secure. The plugin is provided as is, without warranty of any kind, under the GNU General Public License v3 or later. Test on a staging site first, keep backups of your database and files, keep WordPress, PHP, your theme and plugins up to date, and serve the site over HTTPS.

The plugin stores the names, email addresses and phone numbers people enter. You are responsible for handling them under the privacy laws that apply to you.

**Found a security problem?** Please report it privately, by email to **sysop@maddogproductions.online** or through GitHub's private *Report a vulnerability* form, not in a public issue. See [SECURITY.md](SECURITY.md).

## Features

- **Campaigns** are the events themselves, such as *Angel Tree* or *Covered Dish Supper*. Each has a name, a date and time, a **place**, a description, an optional https **image** (for example the brochure or flyer, opening full size when clicked), an optional https **Event Details** link to a page or PDF (opens in a new tab), optional **Sign-ups open** and **Sign-ups close** times in the site time zone, an optional *Maximum per reservation*, an Open / Closed status, and its own list of items. Several campaigns can run at once.
- **Sign-up window**: before *Sign-ups open* the campaign is listed with "Sign-ups open <date>" instead of its items, and from *Sign-ups close* (or, when that is blank, from the event date and time) it shows "Sign-ups for this campaign are closed" instead of its items. A fully reserved campaign shows the all-reserved message. A campaign leaves the list once both its event date and time and its sign-ups close time have passed; with nothing listed the page says *"There are no active events at this time."* (editable in Settings). The server refuses a reservation outside the window, both before writing and inside the atomic database update, so a form loaded earlier cannot slip through.
- **Event List page**: activation creates a page titled *Event List* holding `[event_list]`. *Event List > Settings* shows it with View and Edit links, and a button re-creates it if it was deleted. An existing page's content is never changed. **Layout:** if the theme has a full-width or no-sidebar page template, the page uses it (unless you already chose another); *Settings > Page layout* lists the theme's layouts so you can change it. Sidebars belong to the theme: if yours has no such template, look in *Appearance > Customize* for a page layout or sidebar setting, or use your page builder's full-width option.
- **Browse Media Library** (new in 1.3.1): the campaign image, Event Details and item image fields each have a button that opens the WordPress media window and fills in the chosen file's address (images for the image fields; any file, such as a PDF, for Event Details). Shown to users who can upload files (not Contributors by default). The file's address must start with `https://`, so the site needs HTTPS turned on; otherwise the button says so and you can paste an https address instead.
- **Items** have a name, description, optional https thumbnail image URL, quantity needed (1 to 1,000,000) and display order. Reorder them by dragging a row by its handle, or with the up and down buttons, then *Save order* (one request).
- **Duplicate** (new in 1.2): copies a campaign and its items as a new Closed campaign with every reserved count at 0, no reservations and cleared sign-up times, then opens it so you can set the new date.
- **Archive, restore and delete permanently** (new in 1.2): archiving hides a campaign from the public page and moves it to the *Archived* view while keeping its reservations in the report; restoring brings it back as Closed. An Administrator can delete an archived campaign permanently: the screen offers a CSV of its reservations first, then needs a tick and the typed word `DELETE`, and removes the campaign, its items and its reservations in one transaction. Good practice: archive campaigns when they are over, and delete them once you no longer need the sign-up details, so personal data is not kept longer than necessary.
- **Event summary** (shortcode `[event_list]`, new in 1.1): when more than one campaign is active, the page first lists them as cards with a thumbnail (opens full size), name, date and time, place, Event Details link (new tab), how many items are still needed, and a **View items** button. The button opens that campaign's items on the same page (`?wpel_campaign=ID`), with an *All events* link back. With only one active campaign, its items show straight away. An unknown, malformed, closed or finished campaign id gets a friendly *"That event is not available"* message above the summary, never an error.
- **Campaign owners** (new in 1.1): each campaign belongs to the user who created it, shown in an *Owner* column. Administrators and Editors can give it to someone else. With the optional setting *Restrict Authors, Contributors and Event List Managers to their own campaigns* (off by default), they see and change only the campaigns they own, with their items, reservations and CSV export. Useful when different groups run different campaigns.
- **Public list** (a campaign's items): a numbered table, under its date, time, place, description and Event Details link, with **#, Item, Description, Image, Qty left** (only the quantity still needed; never who signed up) and a **Sign Up** button. A fully reserved item shows a disabled **All Reserved** button. When every item of a campaign is reserved, its table is replaced by the all-reserved message (default *"All items have been accounted for at this time. Thank you!"*); when no campaign is listed, the page shows the no-active-events message (default *"There are no active events at this time."*). Both are set in Settings.
- **Sign up to Attend** (new in 1.3): an optional per-campaign setting, off by default, for people to say they are coming without bringing anything. When it is on, the summary card shows a **Sign up to Attend** button under *View items*, and the campaign's items view shows it only when there is no item to sign up for (attend-only, or every item taken); otherwise attending is the *I'm also attending* box on the item form, with a small *Only attending, not bringing anything?* link to this form (1.4.0). The form takes **Number of people** (1 up to the campaign's *Most people per sign-up*, default 10, at most 1,000), **Name**, **Email**, **Phone** and the consent box, and ends with a confirmation code. A visitor can attend, reserve items, or both. A campaign with it on and no items is an **attend-only** event: its card shows only *Sign up to Attend*, never the all-reserved message. Sign-ups follow the campaign's open and close times.
- **Attendees Report and check-in sheet** (new in 1.3): *Event List > Attendees Report* lists sign-ups with the total headcount, filters, cancel and CSV. *Event List > Check-in Sheet* prints one campaign's attendees and item reservers, sorted by name, with phone, number of people or item, code and a blank **Attended** box to tick at the door, plus a few blank rows for walk-ins; the admin menus are left off the printout and no email addresses are shown. Both CSV exports end with a blank **Attended** column for the same purpose.
- **Sign Up form** (an item): the item, a quantity (1 up to what is left, and never more than the maximum per reservation), **Name**, **Email** and **Phone**, a **consent** box and **Submit**. On campaigns with Sign up to Attend turned on it also has an **I'm also attending this event** box and **Number of people attending** (a drop-down up to the campaign's limit, always shown); the item and the attendance are saved together, or neither is, and the confirmation shows both codes. The consent box reads *"I agree to submit this information so the organisers can contact me about this reservation. I have read and agreed to the privacy policy."*, with *privacy policy* linked to the site's Privacy Policy page (*Settings > Privacy*) when one is published. After submitting, a **confirmation** page shows the campaign, item, quantity and a confirmation code.
- **Settings** (*Event List > Settings*, administrators only): require login (Subscriber or higher) to reserve, or not; require email and/or phone; own campaigns only for Authors, Contributors and Event List Managers; the site-wide maximum per reservation (1 to 1,000,000; 1 on a new install); reservations per visitor per hour; the all-reserved and no-active-events messages; delete data on uninstall. Also the Event List page and every campaign's shortcode. Includes the disclaimer, an **Installation health** check and recent activity.
- **Reservations Report**: filter by campaign, status or a search, see totals, **cancel** a reservation (its quantity becomes available again) and **download CSV**.
- **User Guide** (*Event List > User Guide*, new in 1.4.2): the plain-language guide in `USER.md`, shown inside WordPress for everyone who manages campaigns. Rendered by a small Markdown converter that escapes all text first and allows only in-page and https links, then filtered through `wp_kses()`.
- **Privacy tools**: reservations and attendance sign-ups appear in *Tools > Export Personal Data* and *Erase Personal Data* (looked up by email), and a suggested paragraph is added to the privacy policy guide.

## Privacy and cookie policy

Sites that use this plugin should publish a **privacy and cookie policy** and keep it up to date. It should say that **event registrations** (reserving an item or signing up to attend) **may ask for a person's name, email address and phone number, for the purposes of the event**: so the organisers can contact them about it. It should also say who can see those details, how long they are kept, and how someone can ask for a copy or for them to be erased (the plugin supports *Tools > Export / Erase Personal Data*). A privacy and cookie policy on the website helps inform users before they hand over their details.

Set the policy page under *Settings > Privacy*. The plugin adds suggested wording to the policy guide there, and every sign-up form's consent box links to that page (*"I have read and agreed to the privacy policy."*). If no policy page is published, the words appear without a link, so publish one before opening sign-ups. The plugin itself sets no cookies for visitors; WordPress and other plugins may, and the policy should cover them too.

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer (tested on 8.3)
- MySQL 5.7+ / MariaDB 10.3+ with InnoDB (needed for the row locking that stops two people taking the last item)

## Installation

> **Do not install GitHub's "Download ZIP" or a git clone directly.** GitHub names the folder after the branch (`wp-event-list-main`), so a later proper install becomes a *second copy*, and the download carries development files (a clone also carries `.git`) into your web root. Use a release zip, or build one as below.

1. *Plugins > Add New > Upload Plugin*, choose `wp-event-list-<version>.zip`, *Install Now*. (Or unzip it and upload the `wp-event-list` folder to `wp-content/plugins/`. The folder must be named exactly `wp-event-list`.)
2. Activate **WP Event List**.
3. Open **Event List > Settings**. Read the disclaimer, check that *Installation health* says *Nothing to fix*, press **Run web checks** once, and choose your options.
4. **Event List > Campaigns & Items**: *Add Campaign*, fill in its date, time and place, save it, then add its items.
5. Visit the **Event List** page that activation created (link under *Settings > Event List page*) and add it to a menu. To show one campaign elsewhere, put `[event_list campaign="ID"]` on any page or post.

Activation creates these tables (with your site's table prefix, normally `wp_`): `wp_wpel_events` (one row per campaign), `wp_wpel_items`, `wp_wpel_reservations`, `wp_wpel_attendees`, `wp_wpel_audit`. A site that ran the pre-release schema, which had a separate `wp_wpel_campaigns` table, is upgraded automatically: each old event becomes a campaign named "Campaign - Event", keeps its items and reservations, and takes the old campaign's image; then the old table is dropped. All schema SQL is in `includes/class-wpel-db.php`; the plugin ships no `.sql` files.

### Building the install zip

There is no build step; the zip just has to hold one folder named `wp-event-list` without the development files.

```bash
# With git (packs the last commit; .gitattributes leaves out tools/ and dot-files)
git archive --format=zip --prefix=wp-event-list/ -o ../wp-event-list-1.2.1.zip HEAD

# With PHP only (packs the working tree; refuses to build if files and the health-check manifest disagree)
php tools/build-zip.php
```

When you add a file to the plugin, add it to `WPEL_Health::MANIFEST` in `includes/class-wpel-health.php`.

## Shortcode

| Shortcode | Shows |
| --- | --- |
| `[event_list]` | A summary of every campaign with status Open, soonest first, until both its event date and time and its sign-ups close time have passed. **View items** opens one campaign (`?wpel_campaign=ID`). With only one such campaign, its items are shown directly |
| `[event_list campaign="3"]` | Only campaign 3 (`event="3"` also works) |

IDs and ready-made shortcodes are shown on the *Campaigns & Items* screen and in *Settings*. Non-numeric attribute values are ignored.

Pages that show the form or a confirmation send `Cache-Control: no-cache` and `Referrer-Policy: no-referrer`. If you use a page cache, exclude the event list page (or at least URLs with `wpel_item` or `wpel_done`; `wpel_campaign` pages are safe to cache), because the form carries a nonce and a time stamp.

## Roles and permissions

| Role | Maintain campaigns and items (`wpel_manage`) | Reservations and Attendees reports, check-in sheet, cancel, CSV (`wpel_reports`) | Every campaign, change owners (`wpel_manage_all`) | Settings |
| --- | :-: | :-: | :-: | :-: |
| Administrator | ✓ | ✓ | ✓ | ✓ |
| Editor | ✓ | | ✓ | |
| Author | ✓ | | own only, when restricted | |
| Contributor | ✓ | | own only, when restricted | |
| Event List Manager (new in 1.5) | ✓ | ✓ | own only, when restricted | |
| Subscriber | | | | |

The reports hold visitors' names, emails and phone numbers, so since 1.6.0 only Administrators and Event List Managers hold `wpel_reports`. Upgrading from 1.5.x removes it once from Editor, Author and Contributor (option `wpel_caps_v3`); to let another role see the reports again, grant `wpel_reports` with a role editor plugin, and the plugin will not take it away a second time. No public page shows anyone's name, email or phone: the list shows items and quantities left, and the confirmation pages show only the visitor's own item, quantity and confirmation code. Settings need `manage_options`. The defaults are granted once, on first activation (and `wpel_manage_all` for Editors once, on the 1.1 upgrade); change them afterwards with any role editor plugin. Administrators always keep every capability.

**Duplicate sign-ups** (new in 1.6.0, on by default). One person may hold one active Sign up to Attend per campaign and one active reservation per item. The same email address (case, a `+tag` and Gmail dots ignored), or phone number (formatting, country code and extension ignored) counts as the same person, either one alone; the logged-in account does not (1.8.1), so one login can sign up several people; the same name counts only when *Also treat the same name as the same person* is ticked (off by default, because it lets anyone test whether a named person has signed up). Cancelled sign-ups never block. The server enforces this inside one transaction that locks the campaign row before checking and inserting, so a double click, a resent request or two identical submissions at the same moment create one sign-up and take stock once. A refused repeat changes nothing, shows *"Our records show you are already signed up..."* without saying which detail matched, counts towards the per-visitor rate limit and is logged as `duplicate_blocked` with the record id only. On the page, the Submit button is also disabled after the first click.

**Event List Manager role** (new in 1.5). For people who run sign-up lists but must not post or edit anything else on the website. The role (`wpel_list_manager`) holds exactly three capabilities: `read`, `wpel_manage` and `wpel_reports`. It has no `edit_posts`, `edit_pages`, `upload_files`, `moderate_comments` or any other core capability, so Posts, Pages, Media and Comments are not in its menu and cannot be reached by URL, not even to write a draft (unlike Contributor, which can still create and edit its own draft posts). Users with it see the Dashboard, their Profile and the Event List screens except Settings; after logging in they go straight to *Event List*. They cannot use *Browse Media Library* and paste https addresses instead. Give the role under *Users > Add New User* or a user's profile. Turn on *Own campaigns only* in Settings if each manager should see only their own lists.

The role is created once, on activation or on the 1.5 upgrade. If you delete it or change its capabilities with a role editor, the plugin does not put it back. Uninstalling the plugin removes the role and moves its users to Subscriber, so no account is left without a role.

**Own campaigns only.** Each campaign has an owner: whoever created it, or whoever an Administrator or Editor picks. With *Restrict Authors, Contributors and Event List Managers to their own campaigns* on in Settings, a user without `wpel_manage_all` gets only their own campaigns in the list, the campaign and item screens, the report's rows and campaign filter, and the CSV. The rule is enforced in the data layer on every read for those screens and every save, delete, cancel and export, so changing an id in a form or URL does not get around it: another owner's campaign reads as missing. Authors, Contributors and Event List Managers cannot change an owner; an `owner_id` they post is ignored, and a new campaign is always theirs. Changing an owner and turning the setting on or off are written to the audit log. Campaigns created before 1.1 belong to their creator.

## Bot protection and CAPTCHA

The reserve form has its own lightweight checks, so it works with or without a CAPTCHA:

- a hidden **honeypot** field that people never see and bots fill in;
- a **signed time stamp**: a submission less than 3 seconds after the form was shown, or more than 1 hour later, or with an edited stamp, is refused. The stamp is signed with HMAC-SHA256 keyed by `wp_salt( 'nonce' )` (your `NONCE_KEY` and `NONCE_SALT`) and checked with `hash_equals`;
- whichever check trips, the visitor sees the same generic message, and a `bot_blocked` entry naming the check (never the submitted values or IP address) goes in the audit log, at most 10 per visitor per hour;
- a **rate limit** per visitor per hour (Settings; default 10), counted per logged-in user or per IP address, stored only as a keyed hash;
- the WordPress nonce, bound to the item.

Site-wide reCAPTCHA plugins usually protect only the forms they know (login, comments, contact form plugins), so they will not cover this form automatically. We recommend using one, connected as shown here. Two hooks let one do so:

```php
// Print the widget inside the reserve form, above the consent box.
add_action( 'wpel_reserve_form_fields', function ( $item ) {
	echo '<div class="g-recaptcha" data-sitekey="YOUR-SITE-KEY"></div>';
} );

// Verify it. Return true to allow, or a WP_Error to refuse with that message.
add_filter( 'wpel_reserve_verify', function ( $ok, $item_id ) {
	return my_recaptcha_passed() ? $ok : new WP_Error( 'captcha', __( 'Please complete the CAPTCHA.' ) );
}, 10, 2 );
```

The Sign up to Attend form has the same checks and its own pair of hooks: the `wpel_attend_form_fields` action (receives the campaign) and the `wpel_attend_verify` filter (receives `true` and the campaign id). Connect both forms. `my_recaptcha_passed()` stands for your own function: it must send the submitted token to Google from the server with your secret key, and refuse the sign-up if that request fails. Keep the secret key out of the page and out of the code repository.

## Security

### Reporting a vulnerability

Email **sysop@maddogproductions.online**, or use *Security > Report a vulnerability* on the GitHub repository, privately; do not open a public issue. See [SECURITY.md](SECURITY.md).

### How the plugin is protected

- **Quantity tampering**: the reserve quantity is accepted only as a plain string of 1 to 7 ASCII digits. Negative numbers, `+5`, `-0`, decimals, exponents (`1e3`), hex (`0x1A`), trailing text (`3abc`), appended SQL, arrays (`wpel_qty[]=`), full-width or Arabic-Indic digits, and overflow-sized numbers are **refused, never coerced**. A valid number must be at least 1 and at most the smallest of: 1,000,000, the campaign's or site's maximum per reservation, and what is still needed. The admin quantity and maximum fields follow the same rule (1 to 1,000,000), stored maximums are clamped again when read, and `reserve()` re-checks the bounds itself before writing.
- **Sign up to Attend**: the number of people goes through the same parser as a reserve quantity (1 to 7 ASCII digits, refused not coerced) and must be 1 to the campaign's limit (at most 1,000). The form has its own nonce bound to the campaign, the honeypot, a signed time stamp bound to the campaign *and* to the form kind (an item form's stamp is refused here, and the other way round), the `wpel_attend_verify` CAPTCHA filter, its own rate-limit bucket, and the login setting. The row is written by one `INSERT ... SELECT` that re-checks, in the same statement, that the campaign is open, has Sign up to Attend on, is inside its sign-up window and still allows that many people, so a campaign closed or changed a moment earlier inserts nothing. Unknown, malformed or switched-off campaign ids get a friendly message and no form.
- **Race conditions**: a reservation is one conditional `UPDATE ... SET qty_reserved = qty_reserved + q WHERE ... AND qty_reserved + q <= qty_needed` inside a transaction with the reservation insert. InnoDB runs it atomically, so two people can never take the last item at once, and a failed insert rolls the count back. Cancelling is also transactional and conditional, so a double click returns the quantity once. Lowering an item's quantity needed below what is reserved is refused by a conditional `UPDATE` too. Verified with 40 simultaneous processes against MariaDB: exactly the available amount was reserved.
- **SQL injection**: every query uses `$wpdb->prepare()` or `insert()/update()` with formats; table names come from a fixed whitelist; `LIKE` values go through `esc_like()`.
- **XSS**: everything is escaped at output (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`). Names, emails and phones containing `<` or `>` are refused. Admin notices are stored server-side per user, never reflected from the URL. The confirmation page is reached by a random 32-character token, shows no email or phone, and never puts personal data in a URL.
- **Input length and appending**: each public field has a hard limit (name 100, email 100, phone 30 characters). Over-long input is refused, not silently cut; raw values are size-checked before any regular expression runs; malformed UTF-8 and control characters are refused or removed. Emails must be valid; phones must have 7 to 15 digits with ordinary separators and an optional extension. Admin text is sanitised and capped at its column size.
- **CSRF and access control**: every form carries a nonce bound to its action (and to the record id for edits, deletes and cancels, and to the item for reservations). Admin actions go through one dispatcher that checks POST, the nonce and the capability before any input is read. With *own campaigns only* on, the data layer also checks the campaign's owner on every save, delete, cancel, report and export (see *Roles and permissions*); ids are validated strictly (digits only) before any lookup.
- **Public campaign links**: `?wpel_campaign=` must be 1 to 18 ASCII digits naming a campaign that is currently listed; anything else (text, signs, `3abc`, a closed or finished campaign) shows a friendly message and the summary. The value is never echoed back. Every admin page checks its capability; views are included from a fixed list, so no request value reaches a file path (no path traversal).
- **Image and Event Details URLs**: optional, https only, with a host, no credentials, no spaces, quotes, angle brackets, backslashes, backticks or control characters, at most 2,048 characters, and refused (not repaired) if `esc_url_raw()` would change them, so `javascript:`, `data:`, `http:` and protocol-relative links never get stored. Printed through `esc_url( ..., array( 'https' ) )`; links open in a new tab with `rel="noopener noreferrer"`, and images use `referrerpolicy="no-referrer"`. The server never fetches them.
- **Dates and times**: the event and sign-up times must come exactly as a date picker sends them (`YYYY-MM-DDTHH:MM`); impossible dates such as 30 February, extra text, time zones and line breaks are refused. *Sign-ups open* must be before *Sign-ups close* and before the event; *Sign-ups close* must be at or before the event date and time. Times are compared in the site time zone (`current_time()`).
- **Browse Media Library** buttons and scripts load only for `upload_files` users and only for a fixed list of fields; the script fills only https addresses and builds no HTML. The server validates the address exactly as if it had been typed.
- **Check-in sheet** needs `wpel_reports`, follows *own campaigns only*, takes a strictly validated campaign id (anything else reads as missing), shows active sign-ups only and leaves email addresses off the page.
- **CSV export** (reservations and attendees) is a POST behind a nonce and `wpel_reports`, and neutralises spreadsheet formula injection (a cell starting with `=`, `+`, `-`, `@`, tab or line break, even after spaces, gets a leading `'`) and writes standard CSV, so a value cannot close its own cell.
- **Direct access**: every PHP file exits unless WordPress loaded it, every folder has a `index.php`, PHP folders have a deny-all `.htaccess`, `assets/` serves only CSS and JavaScript, and the top-level `.htaccess` refuses hidden paths and non-asset files on Apache.
- **Installation health check** (*Settings*): folder name, other copies, `.git`, development files (`.github` workflows, Composer, PHPCS, `tools/`, `vendor/`), unexpected files, missing guards, PHP / WordPress / database versions, HTTPS, on-screen PHP errors, tables, InnoDB, schema version; **Run web checks** asks the site whether it serves `README.md`, `.git/HEAD` and any development file that is present (fixed non-PHP paths only).
- **Event log** of every data and settings change (with the changed fields), sign-up, cancellation, export, upgrade and permission change, and of refused or failed attempts. Append only; no visitor names, emails, phones or IP addresses. A failed audit write goes to the PHP error log with the action name only.
- **Uninstall** removes the capabilities. It drops the tables only if *Delete data* was turned on, which needs a warning box and the typed word `DELETE`, checked on the server.

### nginx

nginx ignores `.htaccess`. Add rules like these to your server block:

```nginx
location ~* ^/wp-content/plugins/wp-event-list/(.*/)?\. { deny all; }
location ~* ^/wp-content/plugins/wp-event-list/tools/ { deny all; }
location ~* ^/wp-content/plugins/wp-event-list/vendor/ { deny all; }
location ~* ^/wp-content/plugins/wp-event-list/.*\.(php|md|txt|json|sql|log|lock|zip|xml|dist|yml|yaml)$ { deny all; }
```

## Tests

Plain PHP, no WordPress or database needed. From the plugin folder:

```bash
php tools/tests/qty-test.php        # quantity bounds and tampered quantities
php tools/tests/reserve-test.php    # reserve/cancel end to end, races, tampered submissions, sign-up window
php tools/tests/input-test.php      # names, emails, phones, XSS, lengths, image and Event Details URLs, CSV
php tools/tests/access-test.php     # campaign owners, own-campaigns-only, tampered ids
php tools/tests/lifecycle-test.php  # duplicate, archive, permanent delete, item reordering
php tools/tests/attend-test.php     # Sign up to Attend: switch, party limit, form-kind stamps, race, cancel, owners
php tools/tests/media-test.php      # Browse Media Library buttons: who sees them, fixed fields, escaping, script rules
php tools/tests/pages-test.php      # Event List page layout (full width), tampered template values
php tools/tests/guide-test.php      # User Guide page: Markdown rendering, hostile input, file loading
php tools/tests/bot-test.php        # honeypot and signed time stamp on both public forms, generic error, logging
php tools/tests/role-test.php       # Event List Manager role: exact capabilities, install once, uninstall, login redirect
php tools/tests/duplicates-test.php # duplicate sign-ups, form round trip, failures and retries, limits at the boundaries
php tools/tests/health-test.php     # Installation health: development files found, web probes, verdicts
php tools/tests/permissions-test.php # every admin action: GET, nonce and capability gates; screens; data-layer re-checks; no other endpoints
php tools/tests/audit-test.php      # which tables each action writes, its log entries, failures, CSV; add new actions here
php tools/tests/structure-test.php  # guards, .htaccess, manifest, escaping, SQL, superglobals, no upload handling
```

Each exits with code 0 when every check passes. The quantity tests cover the minimum (0 refused, 1 accepted), the admin maximum (accepted at the limit, refused one above, 1,000,001 refused even if a stored setting says more), more than is left (refused one above, accepted exactly), and negative numbers in the field. The sign-up window tests submit one second before opening and one second after closing (both refused, nothing stored) and at the exact boundaries.

### Automated checks

`.github/workflows/checks.yml` runs on every pull request and every push to `main`. It needs no secrets, gives its token read access only, and pins every action to a full commit SHA.

| Job | What it does |
| --- | --- |
| Tests and syntax | On PHP 7.4, 8.0, 8.1, 8.2 and 8.3: `php -l` on every PHP file, then every `tools/tests/*-test.php`. |
| PHPCS | `composer validate`, `composer audit`, then `vendor/bin/phpcs` with `phpcs.xml.dist`: the WordPress Coding Standards security sniffs (escaping, sanitizing, nonces, prepared SQL, dangerous functions, prefixes) and PHPCompatibility for PHP 7.4+. Warnings fail the job too. |
| Plugin Check | Builds the zip with `tools/build-zip.php`, uploads it as a run artifact, and runs the official [Plugin Check](https://wordpress.org/plugins/plugin-check/) against the unzipped build on the latest WordPress, in strict mode (any warning fails). |

Run PHPCS locally with:

```bash
composer install --no-plugins --no-scripts
vendor/bin/phpcs
```

Plugin Check codes the workflow ignores, each reviewed:

- `hidden_files`: the deny-all `.htaccess` files are deliberate hardening. `structure-test.php` pins exactly which files ship, so no other hidden file can slip in.
- `unexpected_markdown_file`: `USER.md` is read by the *User Guide* admin page.
- `trademarked_term`: "WP" in the plugin name and slug. This only matters for a listing on WordPress.org, and the plugin is not listed there.

Plugin Check also fails the build when `readme.txt` *Tested up to* falls behind the current WordPress release. Raise it after testing on the new release.
- `WordPress.DB.DirectDatabaseQuery.DirectQuery` and `.NoCaching`: the plugin keeps its data in its own tables, and quantities are changed inside transactions, so they must never be read from an object cache.
- `PluginCheck.Security.DirectDB.UnescapedDBParameter`: every hit is a table name from the `WPEL_DB::table()` whitelist (or a column from a fixed list); every value goes through `$wpdb->prepare()`. `structure-test.php` enforces that rule line by line, more strictly than this check.

## Directory layout

```
wp-event-list.php   Plugin bootstrap
uninstall.php       Uninstall cleanup
readme.txt          WordPress plugin-directory readme
CHANGELOG.md        Release history
USER.md             User guide for organisers and staff
includes/           Data, quantity and input rules, reservations, settings, privacy, health check
admin/              Admin controller and screens
public/             Shortcode, reserve form handler and views
assets/             CSS
tools/              Build script and tests (development only; not in release zips)
.github/            Automated checks workflow (not in release zips)
composer.json       PHPCS and WordPress standards for development (not in release zips)
phpcs.xml.dist      PHPCS security ruleset (not in release zips)
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md). `readme.txt` carries the same information in the WordPress plugin-directory format.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
