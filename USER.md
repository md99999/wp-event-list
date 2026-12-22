# WP Event List: User Guide

This guide is for the people who run events with WP Event List: organisers, office staff and volunteers who set up campaigns, watch the sign-ups come in and check people in on the day. It explains each screen in plain language. It does not need any technical knowledge.

You can read this guide inside WordPress at any time: go to **Event List > User Guide** in the dashboard, or press **User Guide** at the top of **Event List > Settings**.

Site administrators who install, secure or update the plugin should also read [README.md](README.md) in the plugin folder (installation, security, roles in detail, nginx rules) and [SECURITY.md](SECURITY.md).

> **Disclaimer.** You install and run this plugin entirely at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise that results from using it. It is provided as is, without warranty of any kind, under the GNU General Public License v3 or later. See *README.md* for the full disclaimer.

## Contents

1. [What the plugin does](#1-what-the-plugin-does)
2. [Words used in this guide](#2-words-used-in-this-guide)
3. [Before you start (administrators)](#3-before-you-start-administrators)
4. [Quick start: your first event in ten minutes](#4-quick-start-your-first-event-in-ten-minutes)
5. [The Event List menu](#5-the-event-list-menu)
6. [Campaigns](#6-campaigns)
7. [Items](#7-items)
8. [Sign up to Attend](#8-sign-up-to-attend)
9. [Showing the list on your website](#9-showing-the-list-on-your-website)
10. [What visitors see and do](#10-what-visitors-see-and-do)
11. [Reservations Report](#11-reservations-report)
12. [Attendees Report](#12-attendees-report)
13. [Check-in Sheet](#13-check-in-sheet)
14. [After the event: duplicate, archive, delete](#14-after-the-event-duplicate-archive-delete)
15. [Settings (administrators)](#15-settings-administrators)
16. [Who can do what](#16-who-can-do-what)
17. [Privacy and personal data](#17-privacy-and-personal-data)
18. [Good security habits](#18-good-security-habits)
19. [Troubleshooting and common questions](#19-troubleshooting-and-common-questions)
20. [Reporting a problem](#20-reporting-a-problem)

---

## 1. What the plugin does

WP Event List puts a sign-up list for an event on your website, like an Angel Tree, a covered dish supper, a food drive or a school bake sale.

- You create a **campaign** for the event and list the **items** it needs, with how many of each.
- Visitors open the list, press **Sign Up** next to something they can bring, and enter their name and contact details.
- The list counts down as people sign up. When an item is fully taken it shows **All Reserved**; when every item is taken, the campaign says *"All items have been accounted for at this time. Thank you!"*
- Optionally, people can also say they are **coming** to the event, and how many are in their party, with or without bringing anything.
- You see everything in the **Reservations Report** and **Attendees Report**, download it as a spreadsheet (CSV), and print a **Check-in Sheet** for the door.

## 2. Words used in this guide

| Word | Meaning |
| --- | --- |
| **Campaign** | One event, such as *Angel Tree 2026*. It has a name, date and time, place, its own list of items and its own sign-up times. Several campaigns can run at once. |
| **Item** | Something the campaign needs, such as *Paper plates (packs of 50)*, with a quantity needed. |
| **Reservation** | One person's sign-up to bring some quantity of one item. |
| **Attendance sign-up** | One person saying they are coming to the event, with the number of people in their party. |
| **Confirmation code** | A short code shown to the visitor after signing up. It identifies their sign-up in the reports and on the check-in sheet. |
| **Event List page** | The page on your website that shows the campaigns. The plugin creates it for you. |
| **Shortcode** | A short tag in square brackets, such as `[event_list]`, that you paste into a page to show the list there. |
| **Owner** | The staff member a campaign belongs to (normally whoever created it). |

## 3. Before you start (administrators)

These steps are done once, by a site administrator, after the plugin is installed and activated.

1. Go to **Event List > Settings**.
2. Read the **Disclaimer** at the top.
3. Look at **Installation health**. It should say *Nothing to fix*. Press **Run web checks** once. If anything shows a warning, follow the advice next to it or pass it to whoever looks after the website.
4. Check that the time zone under **WordPress Settings > General** is your local time zone. Every event and sign-up time in the plugin uses it.
5. Publish a **privacy policy** page and choose it under **WordPress Settings > Privacy** (see [section 17](#17-privacy-and-personal-data)). Every sign-up form links to it.
6. Choose your options in **Settings** (login, required details, limits, messages). Each is explained in [section 15](#15-settings-administrators).
7. Add the **Event List** page to your site menu under **Appearance > Menus** (or your theme's menu editor).

## 4. Quick start: your first event in ten minutes

1. Go to **Event List > Campaigns & Items** and press **Add Campaign**.
2. Enter the **Campaign name** (for example *Covered Dish Supper*), the **date and time**, and the **Place** (for example *Fellowship Hall*). Add a short **Description** if you like.
3. Leave **Status** on **Open** if you want it to appear straight away, or **Closed** while you are still preparing it.
4. Press **Create Campaign**.
5. The page now shows **Items needed** and an **Add an item** form below it. For each item, enter the **Item** name, an optional description, the **Quantity needed**, and press **Add Item**. The form clears, ready for the next one.
6. Press **View the Event List page** at the top of the screen to see it as visitors will. Try signing up for an item yourself, then look for your sign-up under **Event List > Reservations Report** and cancel it there.

That is all you need for a simple event. The rest of this guide covers the extras.

## 5. The Event List menu

The plugin adds an **Event List** menu to the left-hand side of the WordPress dashboard.

| Screen | What it is for | Who sees it |
| --- | --- | --- |
| **Campaigns & Items** | Create and edit campaigns and their items; duplicate, archive and delete them. | Everyone who manages events |
| **Reservations Report** | See, search, cancel and export item sign-ups. | Everyone who manages events (by default) |
| **Attendees Report** | See, search, cancel and export attendance sign-ups. | Same as above |
| **Check-in Sheet** | Print a list of everyone expected at one event. | Same as above |
| **Settings** | Site-wide options, the Event List page, health check and recent activity. | Administrators only |
| **User Guide** | This guide. | Everyone who manages events |

[Section 16](#16-who-can-do-what) explains which WordPress roles can use each screen.

## 6. Campaigns

### The campaigns list

**Event List > Campaigns & Items** opens on a table of your campaigns, with two views at the top: **Current** and **Archived**.

| Column | Shows |
| --- | --- |
| **Campaign** | The name. Click it to open and edit the campaign. |
| **Date and time** | When the event happens. |
| **Place** | Where it happens. |
| **Sign-ups** | *Open*, *Open until (date)*, *Opens (date)* or *Closed*. |
| **Items** | How many different items it lists. |
| **Reserved / needed** | Total quantity signed up for, out of the total needed. |
| **Attending** | Number of people signed up to attend (when Sign up to Attend is on). |
| **Owner** | The staff member the campaign belongs to. |
| **Shortcode** | The shortcode to show just this campaign on another page. |

### Creating or editing a campaign

Press **Add Campaign**, or click a campaign's name to edit it. The fields are:

| Field | What to enter |
| --- | --- |
| **Campaign name** | Required. For example *Angel Tree*. |
| **Date and time** | Required. When the event takes place, in your site's time zone (shown on the screen). |
| **Place** | Where it happens, for example *Fellowship Hall*. |
| **Description** | A few lines shown under the name on the public list. |
| **Image URL (optional)** | A picture, for example of the brochure or flyer. Shown above the campaign name; visitors can click it to see it full size. Press **Browse Media Library** to pick an image already uploaded to your site, or paste an address. It must start with `https://`. |
| **Event Details URL (optional)** | A page or PDF with more information. Visitors see an **Event Details** link that opens in a new tab. Press **Browse Media Library** to pick an uploaded file such as a PDF, or paste an address starting with `https://`. |
| **Sign-ups open** | Optional. When people may start signing up. Before this time the list says *"Sign-ups open (date)"* instead of showing the items. Leave blank to open straight away. Must be before *Sign-ups close* and before the event. |
| **Sign-ups close** | Optional. When sign-ups stop. From this time the list says sign-ups are closed. Leave blank to close at the event's date and time. Must be at or before the event. |
| **Maximum per reservation** | The most one person may take of a single item in one go (1 to 1,000,000). Leave blank to use the site default from Settings. New campaigns start at 1. |
| **Status** | **Open**: shown on the site and taking sign-ups between the times above. **Closed**: hidden from the site. **Archived**: hidden and moved to the Archived view. |
| **Owner** | Who runs this campaign. Only Administrators and Editors can change it. |
| **Enable Sign up to Attend** / **Most people per sign-up** | See [section 8](#8-sign-up-to-attend). |

Press **Create Campaign** (new) or **Save Campaign** (existing). If something is not right, for example a sign-up time after the event, the screen explains what to fix and keeps everything you typed.

> **Tip.** The **Browse Media Library** buttons appear only for users allowed to upload files (Administrators, Editors and Authors by default). Contributors can still paste an address.

### When does a campaign appear on the website?

A campaign shows on the Event List page when **all** of these are true:

- its **Status** is **Open**, and
- its event date and time, or its *Sign-ups close* time, has not yet passed.

Once both the event time and the close time have passed, the campaign drops off the list by itself. You do not need to remember to close it. With no campaign listed, the page says *"There are no active events at this time."*

## 7. Items

Items are added and edited on the campaign's own screen, under **Items needed**.

### Adding and editing items

| Field | What to enter |
| --- | --- |
| **Item** | Required. What is needed, for example *Dessert (serves 8)*. |
| **Description** | Optional extra detail, for example *Please label anything containing nuts.* |
| **Image URL** | Optional thumbnail shown next to the item. Press **Browse Media Library**, or paste an `https://` address of an image you have permission to use. |
| **Quantity needed** | 1 to 1,000,000. It can never be set lower than what people have already signed up for. |
| **Sort order** | Lower numbers show first (0 to 9,999). Usually easier to use the drag handles instead. |

Press **Add Item** for a new item, or **Edit** on a row and then **Save Item**. **Cancel** leaves an edit without saving.

The items table shows **Needed**, **Reserved** and **Remaining** for each item.

### Changing the order

Drag a row by its handle, or use the up and down buttons, and then press **Save order**. A note reminds you if you have moved rows but not saved yet.

### Deleting an item

Press **Delete** on its row. An item that people have already signed up for cannot be deleted: cancel those sign-ups in the Reservations Report first, or close the campaign instead.

## 8. Sign up to Attend

Sign up to Attend lets people tell you they are coming, and how many are in their party, whether or not they are bringing anything. It is **off** for each campaign until you turn it on.

To turn it on, open the campaign and, under **Sign up to Attend**:

- tick **Enable Sign up to Attend**, and
- set **Most people per sign-up**, the largest party one person may sign up (blank uses 10).

Then press **Save Campaign**.

**How visitors use it:**

- On the **item Sign Up form**, there is a tickbox *"I'm also attending this event"* with a **Number of people attending** drop-down. Someone bringing an item can say they are coming at the same time, typing their details only once. They get one confirmation code for the item and one for the attendance.
- People who are **only attending** can use the **Sign up to Attend** button on the event's summary card, or the small *"Only attending, not bringing anything?"* link under the event details.
- A campaign with Sign up to Attend on and **no items** is an **attend-only** event, useful for a dinner, a talk or a service where you just need a headcount. It shows only the **Sign up to Attend** button.

Attendance sign-ups follow the same **Sign-ups open** and **Sign-ups close** times as items. The campaign screen's **Attendance and check-in** section shows the running total, with links to the **Attendees report** and the **Printable check-in sheet**.

## 9. Showing the list on your website

### The Event List page

When the plugin was activated it created a page called **Event List**. It shows every Open campaign automatically. **Event List > Settings > Event List page** shows its status with **View** and **Edit** links.

- If the page was deleted, press **Create the Event List page** in Settings to make a new one.
- **Page layout**: if your theme has a full-width or no-sidebar layout, the page uses it, marked *(full width, recommended)*. You can choose another layout there and press **Save layout and check / repair the Event List page**. If your theme has no such layout, look in **Appearance > Customize** for page layout or sidebar settings, or use your page builder's full-width option.
- Remember to add the page to your menu (**Appearance > Menus**).

### Shortcodes

You can also show the list on any other page or post by pasting a shortcode into it:

| Shortcode | Shows |
| --- | --- |
| `[event_list]` | Every Open campaign, soonest first. |
| `[event_list campaign="3"]` | Only campaign number 3. |

Each campaign's ready-made shortcode is shown in the **Shortcode** column of the campaigns list, on the campaign's screen, and in **Settings**. Copy it from there rather than typing the number yourself.

> **If your site uses a caching plugin**, ask whoever looks after the website to exclude the Event List page from the page cache (see *README.md*). Otherwise visitors may see an out-of-date list or a form that will not submit.

## 10. What visitors see and do

### With more than one event running

The Event List page first shows a **card** for each campaign: its picture, name, date and time, place, **Event Details** link, how many items are still needed, and a **View items** button (plus **Sign up to Attend** when it is on). **View items** opens that campaign's list on the same page, with an **All events** link to go back. With only one campaign running, its list shows straight away.

### A campaign's list

Under the event's details is a numbered table with **Item**, **Description**, **Image**, **Qty left** (how many are still needed, for example *3*; nobody's name is ever shown) and a **Sign Up** button. A fully taken item shows a greyed-out **All Reserved** button.

The list may show a message instead of the items:

| Message | Why |
| --- | --- |
| *Sign-ups open (date)* | The *Sign-ups open* time has not arrived yet. |
| *Sign-ups for this campaign are closed* | The *Sign-ups close* time (or the event time) has passed. |
| *All items have been accounted for at this time. Thank you!* | Every item is taken. (You can change this wording in Settings.) |
| *There are no active events at this time.* | No campaign is listed. (You can change this wording in Settings.) |
| *Please log in to reserve items.* | Settings require a login to sign up. |

### Signing up for an item

After pressing **Sign Up**, the visitor sees **Sign up to bring an item** with:

- **Quantity** (from 1 up to whatever is still needed, and no more than the maximum per reservation),
- **Name**, **Email address** and **Phone number** (email and phone can be optional; see Settings),
- *I'm also attending this event* and **Number of people attending**, when Sign up to Attend is on,
- a **consent** box, which they must tick, linking to your privacy policy,
- **Submit**.

They then see *"Thank you! Your reservation is confirmed."* with the campaign, item, quantity and a **confirmation code**. The page asks them to keep the code and quote it to the organisers if their plans change. The plugin does not send emails, so encourage people to write the code down or take a screenshot.

### If two people want the last one

The plugin handles this safely. If two people press Submit for the last item at the same moment, only one gets it; the other is told *"Sorry, someone has just reserved the last of this item."* A list can never be over-booked.

### Changing or cancelling

Visitors cannot change or cancel a sign-up themselves. They contact you, quote their confirmation code, and you cancel it in the report (see below). They can then sign up again for something else if they wish.

## 11. Reservations Report

**Event List > Reservations Report** lists every item sign-up, newest first.

- **Filter** by **Campaign**, by **Status** (*Active* or *Cancelled*), or **Search** for a name, email, phone, item or confirmation code, then press **Filter**.
- The line above the table shows how many reservations match and how many items are actively reserved.
- **Cancel** a reservation when someone drops out. Its quantity goes back on the list straight away for someone else. A cancelled reservation stays in the report, marked cancelled, for your records.
- **Download CSV** saves the rows currently shown as a spreadsheet file that opens in Excel, Google Sheets or Numbers. It ends with a blank **Attended** column you can tick on the day.

The report shows up to the newest 5,000 rows at once; use the filters to narrow it if you have more.

> **The CSV file contains people's names, emails and phone numbers.** Store it somewhere private, share it only with people who need it, and delete it when the event is over.

## 12. Attendees Report

**Event List > Attendees Report** works just like the Reservations Report, for attendance sign-ups. It shows the **People** in each party and, above the table, the number of sign-ups and the total number of people attending. You can filter, search, **Cancel** a sign-up and **Download CSV** (with a blank **Attended** column). There is also a link to the **Printable check-in sheet**.

The newest sign-ups come first. Click the **Name** heading to sort by name from A to Z, and click it again for Z to A. Click **Signed up at** to go back to newest first. The order stays when you filter, and **Download CSV** uses it too. Names sort as people typed them, so "Pat Doe" is under P.

## 13. Check-in Sheet

**Event List > Check-in Sheet** prints a list for the door on the day.

1. Choose the campaign and press **Show sheet** (or use the **Printable check-in sheet** link on the campaign screen or Attendees Report).
2. The sheet lists, sorted by name:
   - **Signed up to attend**: name, phone, number of people, confirmation code and an **Attended** box;
   - **Bringing items**: name, phone, item, quantity, code and an **Attended** box;
   - blank rows at the end for walk-ins.
3. Press **Print**. Only the sheet prints, without the WordPress menus.

Cancelled sign-ups are left out. The sheet shows no email addresses, but it does show names and phone numbers, so **shred or securely dispose of it after the event**.

## 14. After the event: duplicate, archive, delete

These actions are at the bottom of each campaign's screen.

### Duplicate (run it again next year)

**Duplicate Campaign** makes a copy of the campaign and all its items, with nothing reserved, no sign-ups, sign-up times cleared and status **Closed**. It opens the copy straight away so you can set the new date. Check the details, then set the status to **Open** when you are ready.

### Archive (tidy up)

**Archive Campaign** hides a finished campaign from the website and moves it to the **Archived** view. Its items and sign-ups are kept and still appear in the reports. To bring it back, open it from the Archived view and press **Restore Campaign**; it returns as **Closed**.

### Delete

- A campaign that nobody has signed up for can be deleted straight away with **Delete Campaign**.
- Once anyone has signed up, it must be **archived** first. An **Administrator** can then open it from the Archived view and use **Delete permanently**:
  1. **Step 1 (recommended):** press **Download CSV** (and **Download attendees CSV**) to keep a copy of the sign-ups.
  2. **Step 2:** tick the box confirming you understand, type the word `DELETE`, and press **Delete Permanently**.

Permanent delete removes the campaign, its items, its reservations and its attendance sign-ups, including everyone's names, emails and phone numbers. **It cannot be undone.**

> **Good practice:** archive campaigns when they are over, and delete them permanently once you no longer need the sign-up details. Keeping personal data only as long as you need it is good privacy practice and, in many places, the law.

## 15. Settings (administrators)

**Event List > Settings** is for Administrators only. Press **Save Settings** after any change.

| Section | Setting | What it does |
| --- | --- | --- |
| **Event List page** | Page, layout, shortcodes | Shows the public page, its layout and every campaign's shortcode. See [section 9](#9-showing-the-list-on-your-website). |
| **Who can reserve** | **Require login** | When ticked, only logged-in users (Subscriber or higher) can sign up. Off by default: visitors only enter their name and contact details. Everyone can still see the list. |
| **Required details** | **Require an email address** / **Require a phone number** | Name is always required. Fields that are not required are still shown, as optional. |
| **Duplicate sign-ups** | **Block duplicate sign-ups** | On by default. Each person can sign up to attend an event once, and sign up for each item once (different items are fine). The same email address or the same phone number counts as the same person (either one is enough). Being logged in does not matter, so one person can sign up family members from their own login as long as each has their own email and phone. A repeat is refused with *"Our records show you are already signed up..."* and changes nothing. If someone's plans change, cancel their sign-up in the report and they can sign up again. If the same computer or login signs up again with a different email and phone, the sign-up is allowed (families share connections) and a **possible repeat sign-up** entry appears in the event log so you can check it. |
| **Duplicate sign-ups** | **Also treat the same name as the same person** | Off by default. Catches people who change their email or phone to sign up again, but blocks two different people with the same name. Requiring an email or phone is usually the better choice. |
| **Who manages which campaign** | **Own campaigns only** | When ticked, Authors, Contributors and Event List Managers see and change only the campaigns they own, with their sign-ups, reports and CSV exports. Administrators and Editors always see everything. Useful when different groups run different events. |
| **Quantities and limits** | **Maximum per reservation** | The site default for how much of one item a person can take in one go (1 to 1,000,000). Each campaign can set its own. |
| | **Reservations per visitor per hour** | Slows down misuse and bots. Default 10; 0 turns it off. Visitors sharing one connection, such as church or school Wi-Fi, share the limit, so raise it for a sign-up evening where many people use the same Wi-Fi. |
| **Messages** | **When everything is reserved** / **When there are no active events** | The wording visitors see in those situations. Plain text only. |
| **Uninstall** | **Delete data** | Off by default. When on, deleting the plugin from the Plugins screen permanently erases every campaign, item, reservation and the audit log. Turning it on needs a warning tick and typing `DELETE`. Leave it off unless you are sure. |

The bottom of the page also shows:

- **Installation health**: checks for common setup problems. Press **Run web checks** after any change to the server or hosting.
- **Who can do what**: a summary of the roles (see the next section).
- **Recommended: two-factor login**: a reminder to turn on two-factor login for every Administrator and Event List Manager account. It is advice only; the plugin does not check or change it.
- **Recommended: reCAPTCHA on the public forms**: a reminder to use a reCAPTCHA plugin on the Sign Up and Sign up to Attend forms. The plugin must also be connected to these forms by a developer; installing it is not enough. It is advice only.
- **Recent activity**: the latest 50 entries of the event log: changes (and which fields changed), sign-ups, cancellations, exports, and refused or failed attempts, with who did them and when. Visitors are shown as *visitor*. No IP addresses are stored.

## 16. Who can do what

| Role | Manage campaigns and items | Reports, cancel, CSV, check-in sheet | See every campaign, change owners | Settings |
| --- | :-: | :-: | :-: | :-: |
| Administrator | ✓ | ✓ | ✓ | ✓ |
| Editor | ✓ | | ✓ | |
| Author | ✓ | | own only, when *Own campaigns only* is on | |
| Contributor | ✓ | | own only, when *Own campaigns only* is on | |
| Event List Manager | ✓ | ✓ | own only, when *Own campaigns only* is on | |
| Subscriber | | | | |

Subscribers and visitors can only sign up on the website. Only Administrators can permanently delete a campaign.

**Event List Manager** is the plugin's own role, for people who run sign-up lists but should not post or change anything else on the website. They can manage campaigns and items and open the reports, and nothing more: they cannot write posts or pages (not even drafts), upload to the Media Library or moderate comments. After logging in they land on **Event List**. To give someone the role, an Administrator opens **Users**, edits the person (or adds a new user) and picks **Event List Manager** under *Role*. If each manager should see only their own lists, tick **Own campaigns only** in Settings. Managers cannot use **Browse Media Library**, so they paste an image's `https://` address instead.

The reports show people's names, emails and phone numbers, so only Administrators and Event List Managers can open them. Nothing on the public website shows who signed up. Give WordPress accounts only to people who need them, and give each person the lowest role that lets them do their job. An administrator can let another role see the reports with a role editor plugin (details in *README.md*).

## 17. Privacy and personal data

The plugin stores the **name, email address and phone number** people enter when they sign up. You are responsible for handling them under the privacy laws that apply to you.

- **Publish a privacy and cookie policy** and choose it under **WordPress Settings > Privacy**. It should say that event registrations may ask for a name, email and phone number for the purposes of the event, who can see them, how long they are kept, and how someone can ask for a copy or for them to be erased. The plugin adds suggested wording to the policy guide on that screen.
- Every sign-up form has a **consent** box linking to that policy. If no policy page is published, the words appear without a link, so publish one before opening sign-ups.
- **Requests from the public**: if someone asks for a copy of their data, or for it to be erased, use **Tools > Export Personal Data** or **Tools > Erase Personal Data** and enter their email address. Their reservations and attendance sign-ups are included.
- Keep data only as long as you need it: archive, then permanently delete, old campaigns (see [section 14](#14-after-the-event-duplicate-archive-delete)), and delete downloaded CSV files and printed sheets when the event is over.
- The plugin itself sets no cookies for visitors and never puts anyone's email or phone number in a web address.

## 18. Good security habits

The plugin was written with security in mind, but the people using it matter just as much.

- **Use a strong, unique password** for your WordPress account, and turn on two-factor sign-in if your site offers it.
- **Never share a login.** Ask an administrator to give each helper their own account with the lowest role they need.
- **Treat CSV files and printed sheets as confidential.** Do not email them around, leave them on shared computers, or upload them to public folders.
- **Only use images and links you trust.** Image and Event Details addresses must start with `https://`; the plugin refuses anything else. Use pictures you have permission to use, ideally from your own Media Library.
- **Watch for odd sign-ups**, such as many sign-ups from one name in a short time, or names that look like web addresses or code. Cancel them in the report and tell your administrator.
- **Administrators:** keep WordPress, PHP, your theme and all plugins up to date, keep backups, serve the site over HTTPS, test changes on a staging site first, and look at **Installation health** after every update.

## 19. Troubleshooting and common questions

### My campaign does not appear on the website.
Check that its **Status** is **Open** and that its date and time (or *Sign-ups close*) has not passed. Also check you are looking at the right page: the Event List page, or a page with the right shortcode.

### The list says "Sign-ups open..." but I want them open now.
Clear the **Sign-ups open** field on the campaign and save.

### The list says sign-ups are closed, but the event has not happened yet.
The **Sign-ups close** time has passed. Move it later (at or before the event time) or clear it, and save.

### The times are an hour (or more) out.
Check the time zone under **WordPress Settings > General**. All plugin times use it.

### I cannot save a campaign: it complains about the times.
*Sign-ups open* must be before *Sign-ups close* and before the event; *Sign-ups close* must be at or before the event. Adjust them and save again; what you typed is kept.

### I cannot lower an item's quantity.
It can never go below what people have already signed up for. Cancel reservations in the report first if you need to.

### I cannot delete an item or a campaign.
Something has been signed up for. Cancel the item's reservations first, or archive the campaign; an Administrator can then delete it permanently from the Archived view.

### Someone wants to change their sign-up.
Find it in the report (search for their name or confirmation code), press **Cancel**, and ask them to sign up again.

### A visitor says the form keeps refusing them.
Ask them to reload the page and try again, not too quickly (the form refuses submissions sent within a few seconds of opening, which is a bot check) and not after leaving the page open for more than an hour. These bot checks show the same message whichever one tripped, so the message alone will not say which; administrators can see a *bot_blocked* entry naming the check in the *Recent activity* list on *Event List > Settings*. If many people on the same Wi-Fi are signing up, the **Reservations per visitor per hour** limit may have been reached; an administrator can raise it in Settings.

### There is no Browse Media Library button.
Your role cannot upload files. Paste the image's `https://` address instead, or ask an Editor or Administrator.

### The Event List page has a sidebar and the table is cramped.
Choose a full-width layout under **Settings > Event List page > Page layout**, or look in **Appearance > Customize** for your theme's page layout settings.

### I deleted the Event List page by mistake.
Press **Create the Event List page** in Settings. Your campaigns and sign-ups are not affected; they are stored separately.

### Will deactivating or updating the plugin lose my data?
No. Data is only deleted if an administrator turned on **Delete data** in Settings *and* then deletes the plugin. Always keep a backup before updating.

### Does the plugin email people?
No. Visitors see their confirmation code on screen. You can contact them using the details in the report or the CSV.

## 20. Reporting a problem

- **A security problem** (something that could expose personal data or let someone change things they should not): report it **privately** by email to **sysop@maddogproductions.online**, or through *Report a vulnerability* on the GitHub repository's Security tab. Please do not post it publicly. See [SECURITY.md](SECURITY.md).
- **Anything else**: tell your site administrator, with the page you were on, what you did, what you expected and what happened instead. A screenshot helps, but cover up any names, emails or phone numbers first.

---

*WP Event List 1.4.2. Licensed under the GNU General Public License v3 or later. See [LICENSE](LICENSE).*
