# Changelog

All notable changes to LinkHop (hel.ink) are written here in plain language, newest first: what changed, where you
see it, what it means for you, and why. The page https://link.hel.ink/changelog is built from this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.8.0] - 2026-12-29 - Clicks that all count, and clearer API keys

### Added

- **Your links, a link that moderation switched off.** The link page and the edit page now say that a moderator or the safety check switched it off, since when and why, and where to ask for a review. The lists show "Switched off by moderation" next to the link.
- **Folders, tags and notes.** An account can have 200 folders and 500 tags, and a link can have 200 notes. If you already have more, you keep all of them and only cannot add another. On your own server the numbers are LIMIT_USER_FOLDERS, LIMIT_USER_TAGS and LIMIT_LINK_COMMENTS in .env.
- **QR code of a link, logo.** "Change colours" on a link's page has a "Remove the logo" box when the code has a logo. Until now a logo only went away by accident, when you saved the edit form.
- **Your data at the hub.** The LinkHop part of the export now holds everything you set on a link: schedule, click limit, fallback address, routing rules, split test, app links, WhatsApp numbers, social preview, content warning, QR colours and comments, and also your webhooks. Link passwords and webhook secrets stay out.
- **Forms, every language.** The message under a field you still have to fix is now in your language and calls the field what the page calls it, for example "Destination" instead of "target url". This covers links, folders, tags, webhooks, imports and reports. These messages were in English in all nine languages. The page numbers under long lists are translated too.
- **A file that is too large.** An import with a file larger than the server takes now opens a page in your language that says nothing was sent and what to do. Before, it was a bare English error page.

### Changed

- **Limits and bans for IPv6.** Limits and bans now count a whole IPv6 connection (its /64) as one visitor. A connection has so many addresses that a new one per request used to get around both. Bans that are already there hold for the connection they were given to, and lifting one lifts every ban on that connection. IPv4 is as before, and visitor counts do not change.
- **Links that a moderator switched off or marked.** The owner can no longer switch such a link on or choose a weaker content warning. A stronger warning is fine, and a link you switched off yourself stays yours to switch on. The name of such a link does not become free when it is deleted or renamed.
- **Safety check of links.** New and changed links are scanned every hour as before. In the same run, up to 300 older links now have their turn with the outside lists of harmful sites, so an address that turns bad later is found too. The terms and the feature page say it this way. On your own server the numbers are LINK_RESCAN_PER_RUN and LINK_RESCAN_SECONDS in .env.
- **Safety check next to BioHop.** When BioHop is installed next to LinkHop, only BioHop scans the bio pages.
- **Links you make in a day.** The daily allowance counts every link you made that day, also the ones you deleted again. Deleting a link used to give the place back.
- **Links that are switched on.** The limit of 1,000 active links now also holds when you switch links on, from the edit page or for several links at once. The page says how many you can have. Links that are on stay on, also above the limit.
- **API limits.** The limit now belongs to your account and is higher: 60 requests a minute and 600 an hour, of which 30 a minute and 300 an hour may create or delete links. All your tokens share it. Before, each token had 100 requests an hour, and a script found out only when it was refused.
- **API answers.** Every answer to a valid token says how much is left (RateLimit-Limit, RateLimit-Remaining, RateLimit-Reset). A refusal for too many requests says how many seconds to wait. When a field is wrong, the first reason is now also in message, so BioHop and ShareX can show it.
- **API, address without https.** POST /api/shorten accepts example.com/page and adds https:// itself, as the form does. The documentation already said so, but the request was refused.
- **API, title.** POST /api/shorten takes a title and stores it like the link form does. It used to be ignored, so short links made from BioHop had no title.
- **API, error texts.** Error texts stay in English, but some name the field in plain words: "The expiry date has to be in the future." used to say "The expires at field must be a date after now." The keys in the answer (expires_at, target_url and so on) are the same, so read those in your scripts, not the text.
- **ShareX.** The config you download now shows the reason when a link could not be made. Download it again to get this.
- **Deleted and renamed links.** The name of a link you delete or rename is held for you for 90 days. Nobody else can take it, so visitors with the old address are not sent somewhere else, and you can use it again at once. If moderation had switched the link off, the name is closed to you too. The names of a deleted account are held as well, without keeping whose they were.
- **Automatic suspension.** When the abuse scan suspends an account, it now asks HOP ID to do it, so the other HOP apps know and API tokens stop as well. If HOP ID cannot be reached, the account is suspended here first and HOP ID is asked again later. Accounts with a role, such as moderators, are never suspended automatically.
- **Queue health page.** It answers with error 503 when background jobs have stopped, so a monitor can notice. It used to answer 200 either way.
- **Visitor addresses.** LinkHop no longer gives the IP address of your visitors to outside lookup services. The country comes from Cloudflare or from a file on the server, the city and the network from that file. If you run LinkHop yourself you can switch each service on in .env (SEND_VISITOR_IP_TO_…); all of them are off, and the log never holds a full address. The VPN and proxy numbers in Analytics will be lower, because home connections used as a proxy are no longer recognised.
- **Analytics, period.** You can pick 24 hours, 7 or 30 days, or your own dates in the last 30 days. The page also offered 90 days and a year, but the details of a click are deleted after 30 days, so those showed the same clicks under a longer name. Old addresses with 90 days open 30 days. The comparison with the period before appears only when that period is still there.
- **Split test and WhatsApp results.** Both now say that they count the clicks of the last 30 days.
- **QR codes page.** The list of your short links now includes imported links and links made by BioHop. It shows the 60 you changed last; the QR code of any other link is on the link's own page.
- **Settings, activity log.** The text says 90 days, which is how long the log is kept. It said one month.
- **Your own server, PHP.** LinkHop needs PHP 8.3 or newer. The README and the installer said 8.2, but the packages it uses do not install there.
- **Help page.** The steps for guests no longer promise a password or an expiry date. You can set those once you are signed in. They now also say how to keep a guest link: sign in with the same browser and press Claim on the dashboard.
- **Privacy page.** It now lists everything a click records and that the details are deleted after 30 days, how long the activity log, reports and the names of deleted links are kept, and what other services see. It also says that visitor addresses are not sent to outside lookup services, and that the VPN and proxy numbers in Analytics are lower because of it. If the owner of a server switches such a service on, the page names it.
- **Feature page.** It now names what was missing: start date, click limit and fallback address, rules and A/B split, opening an app, WhatsApp numbers, your own preview, the QR maker, CSV import, content warnings, the destination check and webhooks.
- **FAQ.** New answers about the limits of an account, the name of a link you delete, and why Analytics shows fewer VPN and proxy visits.
- **API docs.** The public page and the one in the dashboard now list every field you can send, and how to list, read and delete links. The example answer has the address form that links have today.
- **Indonesian privacy page.** It says "kamu" like the rest of LinkHop.
- **Faster links with rules.** Links with a click limit, routing rules, app links or WhatsApp numbers open about ten times faster. The list of browsers and devices was read again for every visit.
- **Faster statistics.** Analytics and the page of a link go over the clicks about half as often: with 100,000 clicks a week of analytics takes 0.6 instead of 3 seconds.

### Security

- **Click statistics.** A click no longer stores the visitor hash that stayed the same every day, only the one that changes daily. Visits can no longer be tied together from day to day. Older clicks still have it until they are deleted after 30 days.
- **Suspended accounts.** Their short links stop at once. They could keep working for up to five minutes. The same goes for a link that is changed or switched off and was opened with other capital letters.
- **Addresses inside a private network.** When LinkHop reads the title of a page, checks a destination or calls a webhook, it now also refuses shared provider addresses (100.64.0.0/10), ranges for tests and internal use (198.18.0.0/15, 192.0.0.0/24), and IPv6 addresses that carry a private IPv4 one. Webhooks already refused the first kind; the other two did not.
- **PHP packages.** The packages that check e-mail addresses and read HTML pages are updated to versions without the faults reported on 28 December.

### Fixed

- **Settings, email notice.** On a server without email, admins saw a list of messages LinkHop has never sent. The notice now names the one it does send: the email about a destination that stopped answering.
- **Feature page, button.** "Shorten a link" at the end of the page is readable again in the light theme. Its text was dark blue on blue.
- **Imperium, details of a bio page.** Opening them ended in a server error on a server with MariaDB or MySQL. They now load, with the blocks in the order of the page.
- **Imperium, blocking an address.** An end date that is not a date, is over already or lies after 2037 is refused with a message. The first and the last ended in a server error, and a date in the past made a block that did nothing.
- **Start and end dates.** A date after 2037 or before 2000 is refused with a message, in the form, the API and the CSV import. It used to end in a server error.
- **Feature page.** Abuse protection no longer lists proxy and VPN checks. They are a number in your statistics, never blocked anybody and are off unless the server's owner turns them on.
- **Short links without an account.** The limit per connection was asked once in 10 minutes, and on a server that keeps its cache in the database it never counted at all. It now counts every link a guest makes.
- **Title and preview of a page.** LinkHop reads at most the first 512 KB of a page for its title and preview, and an account can ask for 30 a minute.
- **QR code after a rename.** Changing the name of a link left the picture of its old QR code on the server. The old file is now deleted.
- **Safety check, every address of a link.** The check looked at the main destination only. It now covers routing rules, A/B addresses, the fallback, app addresses and the WhatsApp rotator, both when a link is saved and in the scans after that.
- **Safety check, findings an admin dismissed.** A dismissed finding used to keep the link out of every later scan. It now covers only the address and the signs it was about. A hit on the block list is always acted on.
- **Import links, double click.** Pressing "Create the links" twice, or sending the page again after it broke off, could make every link twice. Each row is now made once. The button is off while the import runs, a second try shows how far the first one is, and an import that stopped halfway has a Continue button for the rest.
- **Import links, long files.** A long import stops by itself after about 40 seconds and offers to go on, so the web server no longer cuts it off in the middle.
- **Deleting an account.** All links go, also when there are more than a thousand. Some were left behind without an owner.
- **Export, unique visitors.** The number is now counted per day, like on the page of the link.
- **Scheduled jobs.** After a crash or restart, a job such as the abuse scan or the webhook retries could stay off for a whole day. Now it is back within minutes or hours.
- **Edit link, status.** The status choices are translated, and the reason shows next to them when a link cannot be switched on.
- **API page.** The whole page is in your language now, and the limits on it are the ones the server really uses. It was almost entirely English. The public API page lists the limits too.
- **New link, address without an ending.** An address like "nope" is refused with "This is not a complete web address". It used to become a short link to https://nope, which opens nothing. The rule also covers the API, the CSV import, routing rules, A/B split and the fallback address. Links you already have keep working and can still be edited.
- **Edit link, link statistics and Analytics.** Headings, fields, filters, notes, buttons and messages are in your language. Many were English for everyone. Countries, devices and dates are too.
- **Edit link and groups.** The status of a link has its own word. In Japanese and Chinese it said "service status", the name of the page about LinkHop itself.
- **About.** The line under each HOP app is in your language.
- **Settings, activity.** Entries are shown in your language, also the ones from before this update.
- **Pages a visitor sees.** The page before a redirect, the content warning, "link ended" and the error page are translated in full.
- **Indonesian, German, Chinese and Portuguese texts.** The dashboard and the QR pages now address you in one way: "kamu", "du", "你" and "você". Some texts were formal and others were not, and some Portuguese was European.
- **Sidebar and top bar.** "Library" in Indonesian, and "New folder", "New tag", "New bio" and the menu and theme buttons in every language, are translated.
- **Folders and tags with the same name.** If you still have two from before names had to be different, you can save either one without changing its name. The API and the CSV import now put links in the same one, the oldest.
- **CSV import, default folder.** Links without a folder went to no folder when another folder had the same name as your default one.
- **Create and edit a link.** A refused address or slug says why in your language, also for the fallback address. "This slug is reserved" and the safety messages were in English there.
- **Edit link, old link loops.** A link that points at another short link could no longer be saved unless you changed its destination. Its other fields can be edited again.
- **API, folder.** A folder name over 255 characters is refused with a message. It used to end in a server error.
- **Home page, API example.** The example used a field name the API does not know. It works now when you copy it.
- **Click totals.** The CSV export, the API (GET /api/links/…) and the export through the hub give every click since the link was made. They counted only what was left of the last 30 days, so an older link could show 0 clicks and "Never" as its last click. Totals of links you already have are right again. Unique visitors can only be counted for the last 30 days, and the CSV column now says so.
- **Edit link, QR design.** Saving the edit form keeps the colours and the logo of the QR code. Every save used to set them back to black on white without a logo.
- **Edit link, social image.** An image address of up to 500 characters is saved. One longer than 255 ended in an error page.
- **Clicks with a long referrer.** A visit from a page with a very long address is counted. The database refused it, and the click was lost.
- **Check a link.** The page no longer shows where a link goes, or the note of its maker, when the link has not started, has used up its clicks, has ended, is switched off or needs a password. For an open link it also lists the other addresses that routing rules or a split test can send you to, and checks those as well.
- **Guest links under review.** A guest link that is held because many connections made links to the same address at once stays behind the warning page until an admin has looked at it. The next hourly scan used to let it go.
- **Guest links, adding them to your account.** A report that an admin has closed no longer stops you from adding the link to your account.
- **Imperium, "Scan again".** The button scans the link at once and switches it off when it is harmful. It did nothing before. Imperium also shows how long guest links are kept; those two values were empty.
- **Deleted links.** The stored QR picture goes with the link in every case, also when the clean-up job deletes it or the link gets a new name.
- **Old bio code on your own server.** Only for a server that still has it switched on; bio pages are made in BioHop. Deleting an account or a page no longer removes a picture that another account's page still uses.
- **Signing out.** When you change your password or e-mail address, the window you do it in stays signed in on a server where LinkHop and the hub share a database. A sign-out that reaches LinkHop late no longer ends a sign-in you made after it.
- **Imperium, restoring an account.** Restoring an account that the abuse scan had suspended now works in every HOP app. It only worked in the apps that share a database with the hub. The links of the account open again with it, except the ones that were switched off themselves.
- **Links removed by an admin.** The name of a link that an admin or the abuse scan deletes stays closed for 90 days, like every other name. It was free at once, so somebody else could take it and catch the visitors of the old link.
- **Running it yourself, one database for several apps.** The hub, LinkHop and BioHop took jobs from the same queue, so a click or a message could end up with an app that cannot read it and get lost or arrive minutes late. LinkHop has its own queue now ("linkhop", DB_QUEUE), and takes over what still waits in the old one. If your worker runs with --queue=default, change that to --queue=linkhop.
- **Running install.sh again on your own server.** It keeps the hub, the database, the address, the port, the mail settings and the keys of the LinkHop that is there, unless you give a flag. Before, install.sh --yes installed a second, empty hub and pointed LinkHop at its database, so all links and accounts seemed gone. An option without its value gets a clear message, and so does a new hub with --db mysql, which became SQLite without a word. Database passwords with $, " or \ work now.
- **uninstall.sh --purge.** It no longer says that it deletes the database, which is the hub's and always stayed. It also removes the copies of .env, which hold passwords, and leaves the files of LinkHop itself alone, so update.sh works in the same folder afterwards.
- **Dates in the API and in a CSV file.** A time that names its time zone, like 2027-01-01T00:00+07:00, is now that moment. It was read as UTC, so the link started or stopped hours too late or too early. A time without a zone is UTC, as before; the API page and the import page say so.
- **Click times.** A click gets the time of the visit. When the background worker was behind or had stopped, clicks got the time at which it caught up, so charts, days and visitor counts were off.
- **Click limits and link checks.** A HEAD request, which chat apps and monitors send to look where a link goes, no longer counts as a click, uses up a click limit or takes the turn of a WhatsApp number.
- **Very long addresses under /l/.** A name with more than about 235 letters shows the "Link not found" page. It ended in a server error and an alert to the admin.
- **Analytics: numbers that add up.** For a range of two or three days the chart had one point per hour of the day, so the same hour of another day replaced it and most clicks were missing. Every hour and day has its own point now, also those without clicks.
- **Analytics: browsers and systems.** The lists count every click of the period and add up to the total; what is not in the first ten, or comes from more than 1,000 different browser versions, is in "Other". They were made from the first 1,000 clicks only, without saying so.
- **Analytics: percentages.** A percentage is the share of all clicks in the period. It was the share of the five or ten rows in the list, so a link with a third of the clicks could show 87%. Domains and destinations are counted from all clicks as well.
- **Addresses with letters like ä or 日本.** The home page and the link form take addresses such as https://münchen.de/ä. They refused them as invalid, while the API took them. A blocked domain is now also recognised when it is written with other letters.
- **Abuse reports know their link.** A report is filed under the short link in the address that was reported. The link was missing from many reports, so a guest link with an open report could still be claimed and kept. "Report this link" on the check page fills in the address.
- **Create dialog, opened again.** Opening it right after closing it no longer empties what you just typed.
- **Create dialog and keyboard.** The Create dialog, its option sheets and the dialogs for a new folder or tag take the keyboard when they open, keep Tab inside and give the focus back when they close. The focus stayed on the button behind the dialog and Tab went through the page under it.
- **Keyboard focus.** Buttons, links, tabs and fields show a solid line when they are reached with the keyboard. Before, buttons had a pale glow that was hard to see and many links had only what the browser draws.
- **My links.** Ticked boxes look ticked in the light theme, and empty boxes have an edge you can see.
- **Sideways scrolling.** Long button texts wrap, so the API page, QR codes and the link page fit the screen in every language. The page numbers under a long list wrap too.
- **Phone menu.** While the menu is closed, the Tab key no longer goes through its hidden links. Opening it moves the focus into it.
- **Contrast.** Small grey and green texts on the home page, the information pages, the QR studio and the pages for ended or missing links are darker in the light theme.
- **Screen readers.** The fields of the Create dialog, the campaign tags, routing rules and WhatsApp numbers are read with their names.
- **Date fields.** The calendar button of a date field can be seen in the dark theme.
- **Installer: passwords.** A database or mail password with a backslash, a quote or a dollar sign is saved as you typed it. Before, a backslash could get lost, and LinkHop could not sign in to the database.
- **Installer: PHP extensions.** It checks everything LinkHop needs, gd and zip included, and names the packages to install. Before, Composer could stop half-way on a clean Ubuntu. It also says when the program for the nightly backup (sqlite3 or mysqldump) is missing.
- **Your own server without https.** Pages load their styles and scripts at a plain http:// address, for example on a home network.
- **Your own server: the other apps.** NoteHop, FileHop, PayHop, BioHop and PixelHop show up in the app switcher once they are installed next to LinkHop, and Imperium shows up for admins.
- **Your own server: mail.** Notices about reports, broken links and backups go to you, and visitors see your support address (SUPPORT_EMAIL). Without a setting they used to go to hel.ink.
- **Self-hosting guide.** The README says in all nine languages that the scheduler has to run too, and .env.example lists the settings for limits, safety checks, trusted hosts and mail addresses.
- **Numbers in your language.** Counts are written the way your language writes them, 1.200 in German and 1 200 in French, in lists, charts and the map. One click is "1 click", no longer "1 clicks", and the same goes for countries, visitors and rules.
- **Import.** If the second file you choose cannot be read, the preview of the first one is gone, so you cannot create those links by mistake.
- **API.** A problem with alias is reported under alias in messages. It used to come under slug.
- **Images and health checks.** They no longer set a session cookie, so a cache in between can keep the images, and a health check every minute leaves nothing behind in the database.
- **Your own server: guest links without captcha keys.** The guest form and the abuse report work on a new install without Cloudflare Turnstile keys. .env.example used to hold made-up keys, so Cloudflare refused every guest. The new setting TURNSTILE_ENABLED=false goes without the check and keeps the rate limits; install.sh sets it when you give no keys and removes the made-up ones from older installs.
- **Your own server on plain http.** With APP_ENV=production and an http:// address, links stay on http. They used to point to https, where nothing answered.
- **Installer: comments.** A line such as # KEY=off goes without it above a setting is no longer mistaken for the setting.
- **Footer and language menu.** The small grey letters are darker, and a screen reader hears "Language: EN" on the language button.
- **Phone menu.** The menu no longer covers a page for a moment while it loads.
- **Uninstalling with --purge.** It deletes only what LinkHop made itself. Your own files next to the uploads or backups stay and are listed, a linked folder or a separate disk is left alone, and a database inside storage/ stops it before anything is deleted.
- **Install, update and uninstall scripts.** The commands they print can be copied when the folder has a space in its name, and start.sh says so when an older copy still runs instead of starting a second worker.
- **Cookies and shared caches.** A permanent redirect of a short link could be kept by a cache between the server and the visitor together with the session cookie of the first visitor. Such answers are now private to one browser, and the sitemap and brand images start no session.
- **Counted sentences.** In several languages a sentence could say "1 link" for a number that is not one, and Russian used the wrong ending after 2 and 21. Every language now has the right form for every number.
- **A missing database stops the scripts.** install.sh and update.sh no longer make an empty database when the hub's file is not there, for example because its disk is not connected. They stop before anything changes.
- **After an update.** update.sh says so when the copy that ran before it still answers, because its queue worker has stopped. A port that another user's program holds, such as Docker, now counts as in use.
- **Leaving an app out.** BIOHOP_ENABLED=false in .env, or the same line of another app, keeps that app out of the menu, also when the hub lists it. Older installers wrote that line for BioHop and PixelHop by themselves; update.sh and install.sh take it out once.
- **SQLite with several programs at once.** A click could be lost with "database is locked", and on a slow disk the server could hang for many seconds. The database now lets readers and one writer work side by side, and a program that wants to write waits for its turn.

## [2.7.0] - 2026-12-27 - Tidy many links at once, and a shorter edit page

You can now change several links in one step, pick the period you want in Analytics, and edit a link in tabs.

### Added

- **Links list, several links at once.** Select links and move them to a folder, add a tag, or turn them on or off in one step. A link the safety check switched off stays off. Before, tidying many links meant opening each one.
- **Analytics, period.** Pick 24 hours, 7 days, 30 days, 90 days or your own dates, up to one year. Longer periods are counted per day. Click details are kept for 30 days, so a longer period shows no more than that. The page used to show only fixed hours.
- **Old link loops.** A link that points at another short link now shows "Points to a short link". New loops were already refused; for the old ones, the command php artisan links:find-loops lists them, and with --deactivate it turns them off.
- **Admin on a member's link.** The link page and its edit page say "This link belongs to …", and when an admin changes or deletes the link, the owner's activity log records it. An admin could change someone's link before without either side seeing it.

### Changed

- **Edit link, tabs.** The edit page is split into five tabs inside the card: Basics, Protection and schedule, Routing, Social preview and Note. It is still one form with one Save, so switching tabs keeps what you typed. A dot marks tabs with unsaved changes. If a save is refused, the tab with the problem opens and the page says how many fields need a look. The open tab is kept in the address (#tab-routing). Without JavaScript the sections stack as before. The page used to be about two and a half screens long. The create dialog already showed these parts as separate sheets, so it is unchanged.
- **One create form.** "New link" always opens the same panel on the links list, and the old separate page sends you there. The folder picker has a "No folder" choice.
- **Open destination.** "Visit" is now called "Open destination (not counted)". It is greyed out, with the reason next to it, when visitors would not reach the page: the link is off, scheduled, ended or has reached its limit.
- **Phones.** Each row of the links list keeps the date and Copy, and the other actions are in a ⋯ menu. Filters apply as soon as you change them.
- **Plainer words.** A pasted short link says "This is already a short link. Paste the final page address instead." The redirect types read "Normal (recommended)" and "Permanent (search engines remember it)", and the guest warning and several labels were rewritten, in all nine languages.
- **Settings, activity log.** The log shows 25 entries a page with Back and Next, and a type filter (Created, Updated, Deleted) next to the dates. The filters stay on when you change page. It used to show 50 entries in one long column.
- **Family row.** The sidebar and the footer say "Part of HEL.ink" and lead to this install's own hub (hel.ink on the public family). The HOP ID mark next to it now comes from a copy inside LinkHop, so it no longer shows as a broken picture when hel.ink cannot be reached. The row used the old name, always linked to hel.ink, and had an empty mark on self-hosted installs.
- **Installing.** install.sh asks whether to join an existing HOP hub or to install the HOP hub together with LinkHop. Installing LinkHop on its own is no longer offered, and a clear message explains why. LinkHop adds itself to the hub (php artisan hop:app-add) and to family.list. When the hub runs on the same computer, LinkHop takes the hub's database settings, and if the database is not the hub's, the installer stops with a clear message instead of reporting success. uninstall.sh takes LinkHop off the hub.

### Fixed

- **Bio editor, picture blocks.** A picture you upload as a new block no longer shows its file name (like IMG_2041.jpg) under it on your bio page.
- **Folders and tags, names.** A second folder or tag with a name you already use is refused with a clear message, when you create it and when you rename one. A refused rename now shows the reason on the page; before, it opened the "Create new folder" dialog with the rejected name inside. The messages after creating or renaming a folder or tag appear in your language. Reason: two folders with the same name could not be told apart in the lists and filters.
- **Folders and tags pages, language.** The Folders and Tags pages, each folder's and tag's own page and the cookie notice now appear in your language. Before, they stayed in English whatever language you picked.
- **Messages in your language.** "Incorrect password" on a protected short link, the slug errors, the notes after you create, save or delete a link or add a comment, the daily limit message and the errors on the report form now follow your language. The slug errors used to be in Indonesian for everyone.
- **Anything after a short link.** An address such as /l/abc/more now answers "Link not found" with a 404, like an unknown link. A trailing slash still opens the link.
- **"No access" page.** A page you are not allowed to open shows a real LinkHop page with a way back instead of the bare "403 | FORBIDDEN" screen.
- **Bio editor, rounded picture.** Choosing the rounded shape for the profile picture no longer makes every later save fail, and the public page shows it with rounded corners instead of a circle. Pages that already use it keep working, and the database does not change.
- **Imperium.** The LinkHop admin pages in Imperium load again on a hub that has its own APP_KEY. Every admin request used to fail with "500 The MAC is invalid". LinkHop now reads the app secrets in the shared database with the hub's key (HOP_HUB_APP_KEY, which install.sh and update.sh copy from the hub's .env). When the key is missing, the signed request is refused instead of ending in a server error.
- **Adding LinkHop next to BioHop.** Adding LinkHop to a hub that already runs BioHop no longer stops with "table bio_pages already exists". The old bio module is off for new installs (BIO_ENABLED=false), and its migrations, like the moderation tables the hub now creates too, skip whatever is already there.

## [2.6.0] - 2026-11-16 - A Feedback link in the sidebar and the footer

You can now tell us about a problem or an idea from inside LinkHop, without sending an email.

### Added

- **Dashboard, sidebar footer.** A new "Feedback" link sits right under "Help" and opens the HOP ID feedback form in a new tab, so what you were doing here stays open. Reason: you can reach us from any dashboard screen in one click.
- **Public pages, footer.** The footer of the home page, Help, FAQ, Contact, About, Features, API, Status, Terms, Privacy, Changelog, the QR page and the link checker has the same "Feedback" link next to "Help". Reason: visitors who are not signed in can reach the form too. The pages that belong to a short link (the link that has ended, the link that was not found) do not get it, because they are the link owner's pages, not ours.
- **Help and Contact pages.** One "Send feedback" link on each page opens the same form. Reason: these are the places where people look for a way to reach us.
- **Privacy page.** One sentence says that the Feedback link opens a form on the HOP ID site, that LinkHop itself receives nothing from it, and points to the HOP ID privacy policy for what the form keeps and for how long. Reason: the form belongs to HOP ID, not to LinkHop, so its rules are written there.
- **All nine languages.** The new words are translated into every language LinkHop offers. Reason: the link should read naturally for everyone.

### Changed

- **Short link names.** "feedback" can no longer be chosen as the name of a new short link. Reason: that word is the address of the feedback form, and a short link with the same name would be confused with it. Links that already exist are not touched.

## [2.5.2] - 2026-11-16 - Reports about bio pages stay out of the link list

A report that a visitor sends about a bio page is no longer listed as if it were about a short link.

### Fixed

- **Report list in the HOP control center.** Visitors report a bio page with the report form on the bio site, and that report is saved in the same place as reports about short links. Until now it showed up in LinkHop's report list and was labelled as a short link, so the people handling reports saw the wrong kind of item. Every report now remembers which app it is about, and LinkHop's list, its count of open reports and the check that stops a reported guest link from being claimed only use reports about short links. Older reports whose address points to a bio page are sorted the same way once, as a best guess. Nothing is deleted. Bio pages get their own report list, with a button to switch the page off, in a later BioHop update.

## [2.5.1] - 2026-11-16 - Public pages in your language

Every public page now speaks the language you picked, and each one has a proper short summary in search results.

### Fixed

- **Pages in your language.** The About, FAQ, API, Features, Help, Contact, Terms and Privacy pages, and the link checker, now show their title, short summary and headings in the language you picked, in all nine languages. Before, some of them stayed in English even with the German or Indonesian address, and the link checker was English only. Fixed so that search engines and visitors get the language the address promises.
- **Page summaries.** The short text that search results show under each LinkHop page is now written for every page, 70 to 155 characters long, in all nine languages. The FAQ and Changelog summaries were too short to be useful, and the Status page shared its summary with the home page.

## [2.5.0] - 2026-11-14 - Announcements, Library and a lighter Analytics

News from the HOP team now reaches you on the dashboard, the sidebar is tidier, and Analytics opens quickly even with thousands of links.

### Added

- **Dashboard announcement.** When the HOP team posts an announcement for LinkHop or for all of HOP, one card with its title and a short text shows on your dashboard, and the title opens the full message. Hide it and it stays away for a week; an urgent one cannot be hidden. If the announcement service cannot be reached, the dashboard simply shows no card and opens as fast as before. Asked for so that one message written once reaches every HOP app.

- **Colour sets.** At the bottom of the dashboard sidebar you can now choose Classic, Mist or Sand. Mist and Sand change the accent colour and the soft background and card colours, in light and dark, and your choice is remembered in this browser and shared with the other HOP apps that offer it. Classic looks exactly as before, and public pages stay Classic. Asked for so that the whole HOP family can share one look.

### Changed

- **Sidebar menu.** The group that held My links, QR codes, Import CSV, Folders and Tags is now called Library, in all nine languages, because it holds more than links. The word Links is unchanged where it means links, such as the Analytics tab.
- **Sidebar footer.** The small links at the bottom of the sidebar are now one list, a line each: Help, Terms, Privacy, Changelog, GitHub and Announcement, with "Part of Hop Easy Link" below. On a phone the list scrolls together with the menu. Asked for so that every HOP dashboard has the same footer.
- **Analytics link list.** The list of links above the charts now loads the newest few and finds the rest as you type, instead of sending every link you own along with the page. With 5,000 links the page is about 85% smaller and opens faster; choosing a link works as before.

### Fixed

- **Analytics map.** Leaving the Analytics page while the world map was still loading no longer counts as a map error; a map that truly fails to load still says so. This was causing a false alarm in the nightly automatic checks.

### Removed

- **Short links notice on the dashboard.** The fixed card about short links moving to the new address is gone from the dashboard; the same message can be posted as a HOP announcement, and the explanation page stays available.

## [2.4.0] - 2026-11-14 - QR codes page and calmer analytics

A new QR codes page inside the dashboard, and a tidier create dialog, analytics page and sidebar.

### Added

- **QR codes page.** The "QR codes" entry in the dashboard menu now opens a page inside the dashboard instead of the public tool. It lists the QR codes of your short links and the codes you keep yourself (Wi-Fi, contact card, link or text). Create QR makes a new one, Save keeps it, and each saved code can be viewed, downloaded as PNG or SVG, renamed or deleted. What a saved code carries, such as a Wi-Fi password, is stored encrypted and shown only to you, up to 50 codes per account. Asked for because the menu used to leave the dashboard and a made code could not be kept.

### Changed

- **Create dialog.** The Folder picker is now on the left, next to Tags, and the right side shows only the link preview, also for the QR and Deep link entries of the Create menu. Reported by a user: the folder belongs with the other fields you fill in.
- **Analytics.** The list of links is as wide as its button instead of stretching across the page. On wide screens (1280 px and up) the chart sits beside the four key numbers and is taller. The smaller tabs under a tab (Countries, Domains, Devices, Links) now look smaller and sit right under their tab, and the main tabs wrap onto a second line on a phone instead of scrolling sideways. Reported by a user: the page looked stretched and the two rows of tabs looked alike.
- **Sidebar.** "Part of Hop Easy Link" is now at the bottom of the sidebar on every dashboard page, no longer under the page content, where its place changed with the length of the page.
- **Public pages when signed in.** On information pages, the changelog, the public QR tool and the link checker, the logo and the back link now take a signed-in person to the dashboard and say so; visitors still go to the front page.
- **Public top bar on a phone.** The Sign up (or Dashboard) button now lives in the menu on small screens. In German and Russian the bar was wider than the screen and pushed the menu button out of sight.

### Fixed

- **QR sheet in the create dialog.** Reset now only restores the colours and logo; it used to switch the QR code off as well. After the sheet closes, the keyboard focus returns to a control you can see.
- **Confirm questions.** Questions such as "Delete this QR code?" did nothing when the family's own dialogs could not load and the browser's plain question was used instead; the action now goes ahead after you confirm.

### Security

- **Framework update.** The web framework LinkHop runs on is updated to a version that closes a security advisory published on 2026-11-13, together with a few small packages it relies on. Nothing changes in how the site looks or works.

### Removed

- **Control center settings.** Eight site and search settings that never changed any page are no longer offered to the control center; an older control center that still sends them gets no error and nothing is stored.

## [2.3.3] - 2026-11-14 - API rules and cookies

### Fixed

- **API alias rule.** A new link made through the token API takes an alias of 3 to 48 letters, numbers and hyphens, the same as the link form. Older links with an underscore stay readable and can still be deleted through the API.
- **API link password.** A link password set through the token API must be at least six characters, the same as the link form (it used to accept four). The API page now states both rules.
- **Language cookie and caches.** Pages now tell shared caches that they depend on the visitor's cookies, so a cache never keeps one visitor's language for another. Public images and files keep their own caching.
- **First visit.** A visit without a language cookie no longer receives the one-time clean-up cookies; the clean-up runs on the first visit that carries a language cookie. A plain page is now free of preference cookies, like the bio pages.

## [2.3.2] - 2026-11-13 - A calmer create dialog and analytics

### Changed

- **Create dialog.** A short core (destination, short link, tags) with the preview beside it, and every other option group in its own small sheet that opens from a button: campaign tags, QR code, social preview, schedule and limits, protection, open in the app, routing and split, WhatsApp rotator. A button that was filled in shows a short summary.
- **Create button.** The top bar action is now "Create". The main button opens the dialog as before, and the arrow beside it offers Link, QR code and Deep link. On pages without the dialog these entries open the links page with the matching sheet.
- **Analytics.** More compact, especially on a phone: one toolbar row (link picker, time range, and Location and Device together in one Filter menu), one card with the four key numbers, the chart, and one card with tabs for every breakdown.
- **Languages.** About 150 texts of the create dialog and analytics that were English in every language are now translated in all nine languages.

### Fixed

- **Analytics chart and map.** The chart, the map and the country focus work again on the reworked page; a script error stopped the whole block from loading. Pages are now checked for this automatically.
- **QR chip.** Opening the QR sheet no longer switches the QR on; a switch inside the sheet (or the Create menu entry) does, and it switches off again for the next link. The dialog and its sheets are solid surfaces instead of half see-through.
- **Create dialog address.** The link that opens the dialog is read once, so the dialog no longer reopens after the page reloads for a new link. The campaign tag sheet no longer carries over the previous link's fields, the QR sheet keeps its buttons in view on a short window, and the WhatsApp rotator and app store sheets say why they are paused.
- **Analytics texts.** The page has a hidden main heading again for screen readers, and "24h", "via proxy/VPN" and the empty list texts follow the reader's language.

## [2.3.1] - 2026-11-12 - Analytics list, slugs and search engines

### Fixed

- **Analytics link list.** The open list of links was painted under the number cards; it now sits above them with a solid background, and Escape closes it and returns to its button.
- **Create dialog.** On wide screens the preview column stays in view while the options scroll.
- **Slug fields.** All forms now accept exactly what the server accepts: letters, digits and hyphens, 3 to 48. The dialog used to allow underscores and any length, so such links came back with an error.
- **API deleting links.** A hub token with the "edit and delete short links" permission can delete a link through the API, and the docs page says so in nine languages.

### Changed

- **Search engines.** Every public page names its canonical address, its language versions and a picture for sharing, the same way the hub does, and the home page and QR page describe what they do in their titles.
- **Theme and language.** The chosen theme and language are shared with the other HOP apps through cookies, so a choice made in one app holds in the others.

## [2.3.0] - 2026-11-12 - WhatsApp rotator, claiming guest links and app store links

### Added

- **WhatsApp rotator.** A link can hold up to 10 WhatsApp numbers, each with a weight and an optional prefilled message; every visit goes to one of them, in turn or by weight, so a team can share incoming chats. Accounts only.
- **Claiming guest links.** After signing in, the browser that made guest links sees "You made N links before signing in" with a Claim button on the dashboard and My links. Claiming respects your active-link limit and says how many are left.
- **App store link.** One short link that sends each system to its own app store: Google Play, the App Store, the Mac App Store or the Microsoft Store; everyone else goes to the destination.

### Changed

- **Open in the app.** The list of known apps now comes from the shared safety package and is stricter: only secure (https) destinations are opened in an app, and the address must match the app's own name exactly. Everything else is a normal redirect, never an error.
- **WhatsApp rotator counts.** Each number counts only the clicks from the time it was added.

## [2.2.0] - 2026-11-11 - QR page, PayHop and a family look

### Added

- **QR page.** A public page that makes QR codes in your browser: Wi-Fi, contact card, and link or text, with colours, shapes, a centre logo, scan advice, PNG and SVG download and a printable table card in nine languages. Nothing you type is sent to a server.
- **QR codes link.** A "QR codes" link in the top bar and account menu, and a note on the link page: the code holds the short address, so a new destination keeps the printed code working.
- **PayHop.** PayHop joins the family and is named on the FAQ, features and home pages in nine languages.
- **Account check.** Switching accounts at the hub no longer leaves the old account here: pages that show the account confirm it with the hub every few minutes.
- **Changelog page.** The changelog page can be rebuilt on each update.

### Changed

- **Family assets.** The family's shared pictures and 3D marks are updated, so the home page shows the new marks.
- **Sitemap.** The sitemap lists only pages of the address that serves it.
- **Error pages.** The public error pages use the family look in light and dark, and their texts were already in nine languages.
- **Short link notice.** The page about the move to /l/ is now translated in nine languages.
- **Reserved words.** Words used by other HOP apps, such as qr, wifi, pay and send, can no longer become a new short link; existing links keep working.
- **Family row.** Every app shows "Part of Hop Easy Link" with the HOP ID mark at the start of its footer, the footer no longer has a language row, and signing out brings you back to this app.

### Removed

- **Unused pictures.** Screenshots and image files that nothing used.

### Fixed

- **Guest form.** The form on the home page has a tidier layout; the human check opens only when asked and no longer overlaps the rows below.
- **Changelog page.** The page lists every release again.

## [2.1.0] - 2026-11-10 - FileHop and guest link limits

### Added

- **FileHop.** FileHop joins the family and is named wherever LinkHop lists its sibling apps, in nine languages.
- **Link picker for other apps.** Other HOP apps can list your links for you to pick from, with a token that allows reading links.
- **Guest link limits.** Guest links are limited per hour and per rolling 24 hours, and many different visitors sending the same destination in a short time are held behind the warning page. Why: to stop abuse without bothering normal visitors.

### Changed

- **Controls.** Inputs, selects, buttons and search follow the family's control standard: one shape and height, comfortable touch targets on phones, and no motion for people who ask for less.

### Fixed

- **Phishing kit.** Links of a known account-takeover kit are now recognised and held for review, also on ordinary domains.

## [2.0.0] - 2025-12-12 - Link in Bio

### Added

- **Link in Bio.** Bio pages at hel.ink/b/username with themes, animations, fonts, social icons, many block types, password protection, QR codes and analytics.
- **Brand icons.** More than 150 brand icons for bio pages.
- **Admin bio view.** Admins can monitor and manage all bio pages.

### Changed

- **Name.** The service is now called HEL.ink, and marketing pages and the footer were updated.

### Fixed

- **Pages.** Broken brand icons, a link to a missing page and inconsistent branding on error pages.

### Security

- **Protection.** Content security headers, stricter rate limits on the API and a better abuse reporting system.

## [1.0.0] - 2025-11-18 - First release

### Added

- **Short links.** Custom slugs, password protection, expiry dates, folders and tags.
- **QR codes and analytics.** QR codes as PNG or SVG, click analytics with country, device, browser and referrer.
- **Accounts.** Sign-in with Google, two-factor authentication, email verification and an API with tokens.
- **Admin and safety.** Admin dashboard, user management, IP bans, a domain blacklist, abuse reports and a human check on forms.
