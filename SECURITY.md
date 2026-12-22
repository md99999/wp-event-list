# Security Policy

## Supported versions

| Version | Security fixes |
| --- | :-: |
| 1.8.x (latest release) | ✓ |
| 1.7.x and older | ✗ (please update) |
| Anything older, or an unreleased branch | ✗ |

Only the latest release receives security fixes. Please update before reporting, in case the problem is already fixed.

## Reporting a vulnerability

Please report security problems **privately**. Do not open a public GitHub issue, pull request or discussion. Use either of these:

- **GitHub private reporting**: on the repository page, open **Security > Report a vulnerability**. Only the maintainer can see the report. (If you don't see the button, use email.)
- **Email**: **sysop@maddogproductions.online**

Please do not post the details anywhere public until a fixed version has been released, so that sites running the plugin are not exposed in the meantime.

### What to include

- what the problem is, and what an attacker could do with it
- the steps to reproduce it, ideally with the exact request, form or shortcode page involved
- the plugin version (shown on the Plugins screen and in *Event List > Settings > Installation health*)
- WordPress and PHP versions, the web server and anything unusual about the site
- whether the attacker needs to be logged in, and with which role
- any proof of concept, patch or suggested fix you have

Please do not include real names, email addresses or phone numbers from a live site in a report.

### What to expect

This is a volunteer project maintained by one person, so please be patient. The aim is to:

1. acknowledge your report within a week;
2. agree with you on how serious it is;
3. release a fixed version, and publish a GitHub security advisory once sites have had a chance to update;
4. credit you in the changelog and advisory, if you would like that.

No bug bounty is offered.

### Scope

In scope: the code in this repository, as installed from a release zip.

Out of scope: problems that need an administrator account (administrators can already run any code on a WordPress site), problems in WordPress itself, PHP, the web server or other plugins, missing security headers that the plugin does not control, denial of service by flooding, and reports from automated scanners without a working proof of concept.

## Security measures in the plugin

This list says what to check. It is not a claim that the code is flawless. Details are in the *Security* section of [README.md](README.md#security).

- **Quantities**: the reserve quantity must be 1 to 7 ASCII digits. Negatives, signs, decimals, exponents, hex, trailing text, arrays, non-ASCII digits and overflow-sized values are refused, never coerced. The allowed range is 1 to the smallest of 1,000,000, the maximum per reservation, and what is still needed.
- **Sign up to Attend**: the number of people is parsed like a reserve quantity and bounded by the campaign's limit (at most 1,000). The form has its own campaign-bound nonce, honeypot, a time stamp bound to the campaign and the form kind, a CAPTCHA filter and rate limit, and is written by one `INSERT ... SELECT` that re-checks the campaign's status, switch, window and limit in the same statement.
- **Check-in sheet and attendee report**: `wpel_reports`, ownership rules, strict ids; the printed sheet carries no email addresses.
- **Personal data** (1.6.0): `wpel_reports` (names, emails, phones) is held only by Administrators and Event List Managers; the 1.6.0 upgrade removes it once from Editor, Author and Contributor. Public pages print no name, email or phone of anyone, the visitor's own included: the list shows items and quantities left, and confirmation pages show item, quantity and code only. A report that any public page or a role without `wpel_reports` can read another person's details is in scope.
- **Duplicate sign-ups** (1.6.0): one active attendance per person per campaign and one active reservation per person per item, matched on normalised email, phone or account (name optional, off by default to avoid an attendance oracle). Enforced server-side in one transaction that locks the campaign row (`SELECT ... FOR UPDATE`) before the check and the insert, so concurrent or replayed submissions cannot create a second row or take stock twice. The refusal message names no matched field, attempts count towards the rate limit, and the audit entry holds ids only. Disabling Submit after one click is a convenience, not the control.
- **Race conditions**: reserving is one conditional, atomic `UPDATE` inside a transaction with the reservation insert, on InnoDB. Cancelling and lowering the quantity needed are conditional as well.
- **Sign-up window**: the open and close times are checked in PHP and again inside the atomic `UPDATE`, so a form loaded earlier cannot be submitted before sign-ups open or after they close.
- **SQL injection**: every query is prepared, and table names come from a fixed whitelist.
- **XSS**: all output is escaped. Public fields containing `<` or `>` are refused. Admin notices are never reflected from the URL.
- **Input limits**: public fields have hard length limits (name 100, email 100, phone 30) and over-long input is refused rather than cut. Malformed UTF-8 and control characters are refused. Admin text is sanitised and capped.
- **URLs**: image and Event Details links must be https, carry no credentials, quotes, brackets, backslashes or control characters, and are refused if WordPress's URL cleaning would change them. Links open with `rel="noopener noreferrer"`. The server never fetches them.
- **Dates**: they must match the date picker format exactly, impossible dates are refused, and sign-ups must open before they close and before the event, and close no later than the event.
- **CSRF and access control**: every state-changing request needs a nonce bound to its action and record, plus a capability check. Admin views are included from a fixed list, so no request value reaches a file path.
  - Authorization is a WordPress capability check in the code that handles the request (`WPEL_Admin::dispatch()`), never the fact that a screen hides a button. Nonces are treated as CSRF protection only: a valid nonce from a user without the capability is refused with 403.
  - The data layer checks the capability again (`WPEL_Access::check()`) for every campaign and item write, every cancel, and every read of names, emails and phones (reports and CSV export), so a caller that forgets the dispatcher's check still cannot change data or read personal details.
  - Since 1.8 every restricted function, handler and screen file makes its own check, including settings, the event log, health checks, the campaign list and the privacy tools. What has no plugin capability to check is protected in other ways:
    - *Public forms*: nonce, *Require login* (checked again where the sign-up is saved), honeypot, signed time stamp, rate limit and strict validation. The confirmation page needs a random 32-character token and its rows hold no personal data.
    - *Activation and upgrades*: WordPress checks who may activate; upgrades run with no user (WP-CLI, or the first request after an update). They take no input and only make fixed changes, once.
    - *Uninstall*: the destructive functions do nothing unless WordPress defined `WP_UNINSTALL_PLUGIN`, which it does only after its own `delete_plugins` check.
  - The plugin registers no AJAX, no `admin_post_nopriv_`, no REST and no XML-RPC endpoint. The public forms (reserve and Sign up to Attend) are open to visitors by design, or to logged-in users with *Require login*; they never perform an admin action.
  - `tools/tests/permissions-test.php` covers each of these for every admin action and screen, and fails if an action is added without a reviewed capability.
- **Event List Manager role** (1.5): least privilege for list organisers. It holds only `read`, `wpel_manage` and `wpel_reports`, with no core content capability (`edit_posts`, `upload_files` and so on), so it cannot create, edit or upload any site content, including drafts. It does not hold `manage_options` or `wpel_manage_all`. The role is created once and never re-granted over an administrator's later changes; uninstall removes it and moves its users to Subscriber. The login redirect to *Event List* applies only to the default Dashboard destination and uses a URL built by `admin_url()`, never one taken from the request. A report that this role can reach any core content screen or action is in scope.
- **Campaign ownership** (optional setting): Authors, Contributors and Event List Managers limited to their own campaigns are checked in the data layer on every admin read, save, delete, cancel, report and CSV export. Another owner's campaign reads as missing, whatever id is posted. Only `wpel_manage_all` holders (Administrators and Editors) can change an owner, and only to a user who holds `wpel_manage`. A report that one owner can reach another owner's data is in scope.
- **Archive, delete, duplicate and reorder**: each needs POST, a nonce bound to the action and campaign, the capability and (with *own campaigns only*) ownership. Permanent delete is for Administrators only, needs an archived campaign, a tick and the typed word `DELETE`, and runs in one transaction. A reorder must list exactly that campaign's items once each, or nothing changes.
- **Public campaign links**: `?wpel_campaign=` must be digits naming a listed campaign, is never echoed, and anything else gets a friendly message.
- **Personal data**: the confirmation page is reached by a random one-time token, and no personal data is put in a URL. Form pages send `no-cache` and `Referrer-Policy: no-referrer`. The audit log stores no IP addresses. WordPress privacy export and erase are supported.
- **CSV export** (reservations and attendees): it requires POST, a nonce and the `wpel_reports` capability, and cells are neutralised against spreadsheet formula injection. Rows are written as standard CSV with no backslash escape, so no value can close its own cell. The export is logged before the first byte is sent.
- **Event log** (1.8): every change to data or settings, sign-up, cancellation, export, upgrade and permission change is logged, with the changed fields; so are refused (`access_denied`, `bot_blocked`, `duplicate_blocked`, `rate_limited`, `captcha_refused`) and failed (`save_failed`) attempts, capped per person per hour. Transactional changes and their entries are saved together. The log is append only: no code edits or deletes an entry. It holds no visitor names, emails, phones, IP addresses or database error text. Opening a report on screen is not logged; exporting it is.
- **Least writes** (1.8): each action writes only the tables it needs. `tools/tests/audit-test.php` lists them, compares every table before and after each action, and fails if any function starts writing another table.
- **Bots**: both public forms (Sign Up and Sign up to Attend) have a honeypot, a signed render time stamp, and a per-visitor hourly rate limit keyed by a hash of the IP address or user. There are hooks for a CAPTCHA plugin.
  - The honeypot is a text field moved off-screen with CSS (not `type="hidden"`, which bots skip), with `tabindex="-1"`, `autocomplete="off"` and `aria-hidden="true"` on its wrapper so keyboard users, screen readers and autofill leave it alone. It must be present and empty.
  - The time stamp is `<unix time>.<HMAC-SHA256>`, keyed with `wp_salt( 'nonce' )` (the site's `NONCE_KEY` and `NONCE_SALT`), full 256-bit length, and compared with `hash_equals`. The signed data names the form kind and the record id, so a stamp cannot be moved between forms or records. It is accepted from 3 seconds to 1 hour after the form was shown. The exact format is enforced before any hashing; with no secret key available, no stamp verifies (fail closed).
  - Whichever check fails, the visitor sees one generic message and nothing is stored. A `bot_blocked` audit entry records the form kind, record id and which check failed, never the submitted values or IP address, capped at 10 entries per visitor per hour so a flood cannot fill the log.
  - The nonce is checked first, and the bot checks run before any field is validated, so a bot learns nothing from field errors.
- **Direct access**: every PHP file exits unless WordPress loaded it. Every folder has an `index.php` and deny rules in `.htaccess`. README.md gives the equivalent rules for nginx.
- **Installation health check**: it warns about a branch-named folder, a second copy, a `.git` folder, development files (`.github` workflows, Composer, PHPCS, `tools/`, `vendor/`), unexpected files and files served directly. Its web check requests only fixed, non-PHP paths on the site itself and reports a development file as served only when the answer holds that file's real content.
- **File uploads**: the plugin has no upload handler of its own. Image and Event Details fields are filled from the WordPress Media Library (`wp.media`, offered only to users with `upload_files`) or typed as an https address, so WordPress core enforces allowed file types, size limits, non-executable storage and permissions. `structure-test.php` fails if upload code, a file field or an upload-rule filter is added.
- **Uninstall**: data is deleted only after a warning tick and the typed word `DELETE`, checked on the server.

## If you deploy from a git clone or a GitHub "Download ZIP"

Install a release zip instead, or build one as README.md describes. A clone carries `.git` and development files into your web root, and a "Download ZIP" folder is named after the branch, so a later proper install becomes a second copy. The *Installation health* check warns about both.
