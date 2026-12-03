# Security Policy

## Reporting a vulnerability

Please report security problems **privately, by email**, rather than opening a public GitHub issue or pull request:

**sysop@maddogproductions.online**

Please do not post the details anywhere public until a fixed version has been released, so that sites running the plugin are not exposed in the meantime.

### What to include

- what the problem is, and what an attacker could do with it
- the steps to reproduce it, ideally with the exact request, form or shortcode page involved
- the plugin version (shown on the Plugins screen and in *Event List > Settings > Installation health*)
- WordPress and PHP versions, the web server and anything unusual about the site
- whether the attacker needs to be logged in, and with which role
- any proof-of-concept, patch or suggested fix you have

Please do not include real names, email addresses or phone numbers from a live site in a report.

### What to expect

This is a volunteer project maintained by one person, so please be patient. The aim is to acknowledge a report within a week, agree on how serious it is, release a fixed version, and credit you in the changelog if you would like that. No bounty is offered.

## Supported versions

Only the latest release receives security fixes.

## How the plugin handles input

See the *Security* section of [README.md](README.md#security): strict whole-number quantities with atomic, conditional database updates; prepared SQL with whitelisted table names; nonces plus capability checks on every state-changing request; length-limited, validated input that is refused rather than truncated on the public form; escaping on all output; https-only image URLs; CSV formula neutralising; and bot checks (honeypot, signed time stamp, rate limit). That list is what to check, not a claim that the code is flawless.

## If you deploy from a git clone or a GitHub "Download ZIP"

Install a release zip, or build one as README.md describes. The plugin's *Installation health* check warns about a branch-named folder, a second copy, a `.git` folder and unexpected files, and the bundled `.htaccess` files block direct requests on Apache. On nginx, add the rules from README.md.
