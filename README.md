<p align="center">🌐 <b>English</b> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="LinkHop: short links, QR codes and click analytics" width="100%"></picture></p>

<p align="center">
  <b>Shorten links, count every click, and analyze your audience.<br>Free, open source, and yours to host.</b>
</p>

<p align="center">
  <a href="https://link.hel.ink"><b>🔗 Try LinkHop</b></a> ·
  <a href="https://navi-crwn.github.io/LinkHop/">Website</a> ·
  <a href="https://bio.hel.ink">BioHop</a> ·
  <a href="#install">Install</a> ·
  <a href="#api">API</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="CHANGELOG.md">Changelog</a> ·
  <a href="CREDITS.md">Credits</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12"/>
  <img src="https://img.shields.io/badge/PHP-8.3+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.3+"/>
  <img src="https://img.shields.io/badge/Tailwind-4.x-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" alt="Tailwind CSS"/>
  <img src="https://img.shields.io/badge/License-MIT-green?style=flat-square" alt="MIT License"/>
  <img src="https://img.shields.io/github/stars/navi-crwn/LinkHop?style=flat-square&color=yellow" alt="Stars"/>
</p>

---

Install in one command (it checks your computer first, asks a few questions, and can set up the HOP ID hub for you):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

From a clone: `./install.sh` · update: `./update.sh` · remove: `./uninstall.sh`. Add `--yes` to take every default; `--help` lists the options.

> [!NOTE]
> LinkHop keeps its accounts in a HOP ID hub ([HEL.ink](https://github.com/navi-crwn/HEL.ink)); there is no hub-free mode. The installer sets up a hub next to LinkHop for you (the default, about a minute), or connects to one you already run. To get the hub and several apps in one go, use `install-family.sh` from the HEL.ink repository.

## What is LinkHop?

**LinkHop** is the link shortener of the HOP family. The family shares one account, **HOP ID**, kept by the [hub](https://github.com/navi-crwn/HEL.ink) at `hel.ink` / `hub.hel.ink`; LinkHop's dashboard lives at `link.hel.ink`, short links stay at `hel.ink/l/slug`, and the hub's app switcher takes you to [BioHop](https://github.com/navi-crwn/BioHop) (link in bio), [PixelHop](https://github.com/navi-crwn/PixelHop) (image hosting), [NoteHop](https://github.com/navi-crwn/NoteHop) (encrypted notes), [FileHop](https://github.com/navi-crwn/FileHop) (file conversion in the browser) and [PayHop](https://github.com/navi-crwn/PayHop) (payment QR codes and bill splitting). LinkHop has no sign-in, sign-up or profile pages of its own: the hub signs you in with a short-lived SSO ticket, and the apps share one database.

Long links are hard to share and you never know who clicks them. LinkHop makes them **short** (with your own slug if you like), **counts every click** by country, device and referrer, and protects visitors with automated URL threat detection. Personal landing pages are now powered by [BioHop](https://github.com/navi-crwn/BioHop) at `hel.ink/b/you`.

### Explore before you sign up

The homepage has an interactive 3D island-and-rabbit scene. Move your pointer or touch the islands, play sharing and password scenarios, or pause the motion. A scroll-led tour also works with navigation buttons: try a custom slug, unlock a sample protected link, and switch sample analytics ranges. These demos stay in your browser; the real guest shortener remains at the top. Mobile and reduced-motion visitors can use the same controls.

### HOP Family Ecosystem

<!-- hop-family:start -->
<!-- Generated from HEL.ink resources/hop-assets/apps.source.json; edit there, then run scripts/hop_assets.py build. -->
| App | Address | Repository | What it does |
| --- | --- | --- | --- |
| **HOP ID** | [hel.ink](https://hel.ink) · accounts at `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | One account for every HOP app. |
| **LinkHop** | [link.hel.ink](https://link.hel.ink) · `hel.ink/l/…` | [navi-crwn/LinkHop](https://github.com/navi-crwn/LinkHop) | Short links, QR codes and click analytics. |
| **BioHop** | [bio.hel.ink](https://bio.hel.ink) · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | One link-in-bio page for everything you do. |
| **PixelHop** | [pixel.hel.ink](https://pixel.hel.ink) · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Image hosting with albums and direct links. |
| **NoteHop** | [note.hel.ink](https://note.hel.ink) · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Encrypted notes you share with a link. |
| **FileHop** | [file.hel.ink](https://file.hel.ink) | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Convert files in your browser; nothing is uploaded. |
| **PayHop** | [pay.hel.ink](https://pay.hel.ink) | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Make a payment QR and split a bill; nothing leaves your browser. |
| **Imperium** | not public-facing: optional, for admins | [navi-crwn/Imperium](https://github.com/navi-crwn/Imperium) | The HOP control panel. |
<!-- hop-family:end -->

Everything is included for every account. No premium tier, no locked features. And because it's open source, you can also run the whole thing on your own server and your own domain.

**Good for you if you:**
- share links on social media and want to see what works,
- want a link shortener you control, on your own server.

Looking for one page for all your links? That is [BioHop](https://github.com/navi-crwn/BioHop), LinkHop's sister app at [bio.hel.ink](https://bio.hel.ink), on the same HOP ID.

📖 **The full tour, the self-host guide and the FAQ:** [navi-crwn.github.io/LinkHop](https://navi-crwn.github.io/LinkHop/)

## Example

<img src="docs/readme/example-bio.webp" alt="The example bio page at hel.ink/b/hel" width="280" align="right">

**Bio page:** [hel.ink/b/hel](https://hel.ink/b/hel), made with [BioHop](https://bio.hel.ink): the Galaxy theme, link buttons with brand icons, a text block, an FAQ and a contact card.

**Project resources:**

| Resource | Direct link |
| --- | --- |
| Source code | [GitHub repository](https://github.com/navi-crwn/LinkHop) |
| Website | [LinkHop website](https://navi-crwn.github.io/LinkHop/) |
| Self-host guide | [Installation guide](#install) |
| API reference | [REST API documentation](#api) |
| Release history | [Changelog](CHANGELOG.md) |

On your own development install, `php artisan db:seed --class=ExampleBioSeeder` creates example short links with the slugs `github`, `website`, `selfhost`, `documentation` and `changelog`. These are seeded examples, not built-in routes or guaranteed public links. Publishing this README does not create them on a running server.

<br clear="right">

## Features

- **🔗 Short links.** Random or custom slugs, and a QR code (PNG, SVG or JPG) for every link. With an account a link can also have a password, a start and expiry date, a click limit, a fallback address, and its own title, description and picture for previews. An account can make 200 links a day and have 1,000 switched on.
- **🙋 No account needed.** Anyone can shorten a link. Guest links are deleted after 14 days without a click, and after 30 days at most. To keep them, sign in with the same browser and press **Claim** on the dashboard.
- **🔲 QR maker.** `/qr` makes codes for a link, Wi-Fi, a contact card or text, with your colours and logo. An account keeps up to 50 of them.
- **💬 WhatsApp numbers.** One link for up to 10 numbers, in turn or by weight.
- **📊 Analytics.** Clicks, unique visitors, countries and cities, devices, browsers and referrers, in real time, with CSV export. The details of a click are kept for 30 days, the total for as long as the link. Visits through a VPN or proxy are recognised by the name of their network; no visitor address goes to an outside lookup service unless you switch one on, so these numbers are lower than with such a service.
- **🧭 Routing & A/B split.** Up to 20 rules that send visitors elsewhere by country, language, device, operating system or browser, an A/B split of 2 to 5 addresses with weights, and a campaign tags (UTM) builder.
- **📲 Open in the app.** On iOS and Android a link can try the installed app first (deep links), with the App Store, Google Play or the destination as the fallback. An app store link sends each system to its own store.
- **⚠️ Content warning.** A link can be marked sensitive or adult; visitors see a notice before they continue.
- **🩺 Destination monitor & link check.** Once a day LinkHop checks that each live destination still answers and emails the owner after repeated failures (it can be switched off in Settings). `/check` shows where a short link leads without opening it.
- **🗂️ Folders & tags.** Sort, tag and search your links, change many at once, write notes on a link, and import up to 500 links from a CSV file. The name of a link you delete or rename is held for you for 90 days, so nobody else can take it over.
- **🔌 API, webhooks & ShareX.** A REST API with Bearer tokens and idempotency keys (safe to retry), signed webhooks for link events (`link.created`, `link.updated`, `link.deleted`, `link.limit_reached`, `link.expired`), plus a ready-made ShareX config on the API docs page of the dashboard.
- **🔐 Safe sign-in.** Email and password or Google login, two-factor codes (TOTP) and a login history.
- **🛡️ Abuse protection.** Rate limits and quotas, a domain blacklist, a report form, and repeated scans of new and older links for phishing, scams and other harmful pages, with a Spamhaus lookup and, with your own keys, Google Safe Browsing and URLhaus.
- **🏛️ HOP control center.** Moderation and settings (users, links, abuse reports, IP bans, the domain blacklist, the job queue) live in Imperium, the HOP control center, through the signed admin API (`/api/hop/*`); `/admin` sends admins there (`HOP_CONTROL_URL`). Self-hosters without it can call the API directly or use the artisan commands (`abuse:scan`, `hop:bootstrap`, `queue:health`, …).
- **🏠 Self-hostable.** Laravel 12 on your own server with MySQL, MariaDB or SQLite.

## Install

**You need:** PHP 8.3+ with the `intl` extension (and `gd` or `imagick` for PNG QR codes), Composer, Node.js 20.19+, a database (MySQL 8.0+, MariaDB or SQLite) and the [hub](https://github.com/navi-crwn/HEL.ink) running against the same database: the hub owns the accounts (`users`, `api_tokens`, …) and signs people in here. Redis is optional, for caching.

```bash
# 1. Get the code (the shared packages hop/auth, hop/ui and hop/safety come from GitHub through Composer)
git clone https://github.com/navi-crwn/LinkHop.git
cd LinkHop
composer install && npm install

# 2. Set it up: the same DB_* and HOP_SSO_SECRET as the hub's .env, HOP_HUB_URL pointing at the hub
cp .env.example .env
php artisan key:generate
php artisan migrate          # only this app's tables; the hub has already made the account tables
php artisan storage:link

# 3. Build and run
npm run build
php artisan serve --port=8001
```

Then open `http://localhost:8001`: a guest is sent to the hub's sign-in and comes back signed in. For local work set `APP_URL=http://localhost:8001`, `PUBLIC_URL=http://localhost:8001` and `HOP_HUB_URL=http://localhost:8000` (the hub on `php artisan serve`), and at the hub `LINKHOP_URL=http://localhost:8001`.

**Database ownership.** Every HOP app runs only its own migrations against the shared database. LinkHop's are in `database/migrations` (links, clicks, folders, tags, comments, abuse, IP bans, the domain blacklist, the app registry); the account tables' history is kept in `database/migrations-archive` and is not run any more (the tests build the schema from it). Do not point `migrate:fresh` at a database the hub uses.

<details>
<summary><b>Settings in <code>.env</code></b></summary>

**Database**
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=helink
DB_USERNAME=your_user
DB_PASSWORD=your_pass
```

**Email**
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your@email.com
MAIL_PASSWORD=your-app-password
```

**HOP ID (the hub)**
```env
HOP_APP=linkhop
HOP_HUB_URL=https://hub.hel.ink
HOP_SSO_SECRET=the-same-32-plus-character-secret-as-the-hub
```
Google sign-in, two-factor and password reset are the hub's; there is nothing to configure for them here.

**Your own domains:** `APP_URL` is the dashboard and the API (`link.hel.ink`); `PUBLIC_URL` is where short links, QR codes and the sitemap are reached (`hel.ink`). On a single-host install set both to the same value.

**Behind Cloudflare:** LinkHop sends an enforced Content Security Policy (not report-only). Scripts must carry the page's per-request nonce (`'strict-dynamic'`), and violations are reported to `/csp-report` and logged to `storage/logs/csp-*.log`. Cloudflare's **Email Address Obfuscation** (Scrape Shield) and **Rocket Loader** (Speed → Optimization) inject their own scripts from `/cdn-cgi/scripts/.../cloudflare-static/` without that nonce, so the browser blocks them and they fill the log. Turn them off in the Cloudflare dashboard; LinkHop doesn't need them. Allowing them in the policy doesn't work with a nonce policy (`'strict-dynamic'` ignores host and `'self'` allowlists); it would mean dropping the nonce, which weakens the policy for everything else. The policy still allows `'unsafe-eval'` (Alpine.js), so it controls where scripts come from, not what an injected script may run.

**Visitor addresses:** where a visitor comes from is worked out on your own server: the country from Cloudflare's `CF-IPCountry` header when it is in front, the city and the network from a file that `php artisan geolite:update` downloads every week. Outside services are asked only when you switch each one on with its `SEND_VISITOR_IP_TO_…=true` line in `.env.example`; all are off, and a key alone switches nothing on. With them off, a visit counts as VPN or proxy only by the name of its network or when Cloudflare marks it as Tor, so the VPN and proxy numbers in Analytics drop. Nothing is blocked on that number.

**Production:** keep two commands running, for example as systemd services. The worker counts clicks and sends mail. The scheduler deletes click details after 30 days, removes old guest links, repeats the safety checks and makes the nightly backup.
```bash
php artisan queue:work
php artisan schedule:work
```
Instead of `schedule:work` a cron line does the same: `* * * * * cd /path/to/LinkHop && php artisan schedule:run >> /dev/null 2>&1`. The backup needs the program `sqlite3` with SQLite, or `mysqldump` with MySQL and MariaDB.

LinkHop's jobs are in the queue `linkhop` (`DB_QUEUE`), because the hub, LinkHop and BioHop use the same `jobs` table. Before they had a queue each, one app's worker could take another's jobs. If your service runs the worker with `--queue=default`, change that to `--queue=linkhop`. Jobs that still wait in the old queue are taken over by themselves (`php artisan queue:claim`, every ten minutes).

</details>

<details>
<summary><b>Cutover: moving this app from hel.ink to link.hel.ink</b></summary>

hel.ink made this move on 28 October 2026, for every HOP app at once (the plan: `docs/planning/PLAN-pemisahan-aplikasi.md` in the hub repo). The steps for this app, in order:

1. The hub is live at `hub.hel.ink` with the same database and `HOP_SSO_SECRET`, and lists this app (`LINKHOP_URL=https://link.hel.ink`).
2. In this app's `.env`: `APP_URL=https://link.hel.ink`, `PUBLIC_URL=https://hel.ink`, `HOP_APP=linkhop`, `HOP_HUB_URL=https://hub.hel.ink`, `HOP_SSO_SECRET=…`, `BIOHOP_URL`, `PIXELHOP_URL`. Remove `GOOGLE_*`; Turnstile keys may stay (abuse report form). `BIO_ENABLED=false` once BioHop serves `/b/*`.
3. Code and dependencies: `git pull`, then `/usr/bin/php8.3 /usr/local/bin/composer install --no-dev -o` (the server's default `php` is 8.5 and lacks `zip`), `npm ci && npm run build`.
4. `php artisan migrate --force` (only LinkHop tables; the `apps` migration is a no-op where the table exists).
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`, then `systemctl restart queue-worker` so the worker picks up the new code and `.env`.
6. nginx: `link.hel.ink` → this app; on `hel.ink` only `/l/*`, `/{slug}` (301 to `/l/`, promised until 27 November 2026), `/b/*` (BioHop) and `/api/*` (308 to `link.hel.ink/api`) reach the apps, everything else is the hub (the hub repo has the full config in `deploy/nginx/`).
7. Check: `https://link.hel.ink/up`, `https://link.hel.ink/` sends a guest to the hub and back signed in, `https://hel.ink/l/<slug>` redirects, `curl -H "Authorization: Bearer …" https://link.hel.ink/api/links/<slug>` answers, the sidebar's app switcher opens BioHop and PixelHop.
8. Rollback: the previous release with `APP_URL=https://hel.ink` and the old nginx config; the database needs nothing (the hub's migrations only added tables and columns).

</details>

## Self-hosting

<!-- self-hosting:start -->
Everything LinkHop needs is in public repositories: no private repository, no token and no hel.ink account. The family guide has the details: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md).

| Piece | For LinkHop | What it does |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | **Required**: the accounts live there, in the same database | Accounts and sign-in for every app |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Installed by `composer install` from public GitHub | Shared PHP code: sign-in, interface, link safety |
| [Imperium](https://github.com/navi-crwn/Imperium) | Optional, but the admin pages of LinkHop live there | Admin panel for the whole family; needs the hub |
| Family fonts and tiles | Nothing to install: loaded from `hel.ink/hop-assets` | Without hel.ink: system fonts, no floating tiles |

- **Install order**: the [hub](https://github.com/navi-crwn/HEL.ink) first, then LinkHop. `./install.sh --hub new` installs both.
- **Minimum settings**: `APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (the hub's), `DB_*` (the hub's database), `HOP_TRUSTED_HOSTS` (your host names); with Imperium: `HOP_CONTROL_URL`.
- **Alone or in the family**: LinkHop does not run without a hub. In the family it shares the hub's database and `HOP_SSO_SECRET`.
- **Without Imperium**: `/admin` shows a notice. Manage accounts in the hub's own admin pages, and use the signed `/api/hop/*` API and the artisan commands.
<!-- self-hosting:end -->

## How to use it

**Shorten a link**
1. Paste your long URL.
2. Optional: pick a custom slug. Signed in, you can also add a password, dates and a click limit.
3. Press **Shorten** and copy your link.

**Where your links live (URLs)**

| What | URL |
| --- | --- |
| Short link | `hel.ink/l/slug` |
| Bio page (BioHop) | `hel.ink/b/name` |
| Old short link form | `hel.ink/slug`: promised until **27 November 2026** only. Use `hel.ink/l/slug` |
| Dashboard and API | `link.hel.ink` (sign in through the hub, `hub.hel.ink`) |
| Your account | `hub.hel.ink`: profile, password, two-factor, API tokens, data download, deleting the account |

hel.ink is becoming the home of several HOP apps, so short links got their own path on 28 October 2026. Nothing was deleted; the dashboard, QR codes, the API and the account export show the new form. On your own install the public host is `PUBLIC_URL` (default `APP_URL`), the date is `LEGACY_SLUG_UNTIL`, and `php artisan links:announce-migration` mails every link owner their links in the new form (`--reminder` for the second mail).

**Make a bio page**
Bio pages are made in BioHop: sign in at [bio.hel.ink](https://bio.hel.ink) with the same HOP ID, pick a name and share `hel.ink/b/yourname`.

## API

API tokens are made at the hub (**HOP ID → Settings → API**) and work in every HOP app; this app reads them from the shared `api_tokens` table through `hop/auth`. A token carries **scopes**: `link:create`, `link:read`, `link:write` (edit and delete; `link:delete` is accepted for delete too) or `link:*` for all of them (a token made before scopes existed has none and may do everything). The API answers at `link.hel.ink/api` (`hel.ink/api` was promised as a forward until 27 November 2026 only, so use the new address). The limits belong to the account, so all its tokens share them: 60 requests a minute and 600 an hour, of which 30 a minute and 300 an hour may create or delete (`HOP_API_*` in `.env.example`), and 200 new links a day. Every answer to a valid token carries `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset` (seconds), and the same as `X-RateLimit-*` with a Unix time.

**Create a short link** (`link:create`). This is the call BioHop makes when a bio block wants a short link.

```bash
curl -X POST https://link.hel.ink/api/shorten \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"url": "https://example.com", "alias": "my-link"}'
```

| Field | | |
| --- | --- | --- |
| `url` | required | The destination, with a full host name such as `example.com` (`https://` is added when the scheme is missing). Refused when the safety check flags it. |
| `alias` | optional | The slug, 3–48 characters of `A-Z a-z 0-9 -` (the rule of the link form); reserved words and taken slugs are refused. Random when omitted. Links made before this rule may hold `_` and keep working. |
| `title` | optional | Up to 255 characters, as on the link form. Shown in the preview when the link is shared; `search` finds the link by it. |
| `folder` | optional | Folder name on the account; created when it does not exist. |
| `expires_at` | optional | ISO date-time in the future. |
| `password` | optional | 6–50 characters, as on the link form; visitors must type it. |
| `starts_at`, `max_clicks`, `fallback_url` | optional | When the link starts, after how many clicks it stops, and where visitors go after that. |
| `redirect_type` | optional | `301`, `302` (default), `307` or `308`. |
| `routing_rules`, `ab_variants`, `app_links` | optional | Rules, an A/B split and opening the app. The API docs page of the dashboard has examples. |
| `content_warning`, `warning_reason` | optional | `none` (default), `sensitive` or `adult`, and up to 255 characters shown with the warning. |

```json
HTTP 201
{"success": true, "message": "Link created successfully",
 "data": {"url": "https://hel.ink/l/my-link", "slug": "my-link", "target_url": "https://example.com",
          "title": null, "status": "active", "created_at": "2026-10-28T10:00:00+00:00", "expires_at": null}}
```

`data` also has the other fields of the table, except the password and the folder.

Errors keep one shape, `{"success": false, "error": "…", "message": "…"}`: `401` unknown or expired token, `403` missing scope, suspended or unverified account, `422` validation (`messages` lists the fields), `429` daily quota or rate limit (a rate limit also sends `Retry-After` and `retry_after`, in seconds).

**List your links** (`link:read`): `GET /api/me/links?search=&limit=&cursor=` → `{data: [{id, slug, title, url, short_url, created_at}], next}`, only links that still resolve, newest first, up to 50 a page. **Read a link** (`link:read`): `GET /api/links/{slug}` → the same `data` plus `clicks`, the total since the link was made. **Delete a link** (`link:write`): `DELETE /api/links/{slug}` → `{"success": true}`. Both answer `404` for a slug that is not on the token's account.

A ShareX config is ready to download on the **API docs** page of the dashboard.

## FAQ

**Is it really free?**
Yes. There's no paid plan and no locked feature, and the code is MIT licensed, so you can run, change and share it.

**Do I need an account?**
No. Anyone can shorten a link without an account; guest links are deleted after 14 days without a click, and after 30 days at most. A free HOP ID (made at the hub) also signs you in to the other HOP apps.

**Where is my bio page?**
In BioHop, at `hel.ink/b/` followed by the name you pick, for example [hel.ink/b/hel](https://hel.ink/b/hel). Edit it at [bio.hel.ink](https://bio.hel.ink).

**Can I use my own domain?**
Yes, by hosting your own copy next to the hub: `APP_URL` is the dashboard's host, `PUBLIC_URL` the public one for short links, and `HOP_HUB_URL` the hub.

**Does LinkHop still include bio pages?**
No. Bio pages are made in [BioHop](https://github.com/navi-crwn/BioHop). The older code is still in this repository (`packages/bio`) but switched off: with `BIO_ENABLED=false`, the default, it registers no routes and needs no tables.

**What does a click record?**
The time, country, region and city, network provider, device and browser (the user agent), referrer, whether it was a QR scan, and whether the visit looks like a VPN or proxy. Unique visitors are counted with a keyed hash of the IP address that changes every day; the address itself is not stored with the click. These details are deleted after 30 days, the total stays.

**Does LinkHop send visitor addresses to other services?**
Not by default. The lookup services in `.env.example` are off until you switch each one on, and the privacy page then names them. With them off, fewer visits are recognised as VPN or proxy in Analytics.

**What happens to the name of a deleted link?**
It is held for its owner for 90 days (`RETIRED_SLUG_DAYS`), also after a rename: nobody else can take it, and the owner can use it again at once. The name of a link that moderation switched off is closed to everybody, its owner too.

**How do I report a bad link?**
Use the report form (`/report-abuse`). Reports land in the HOP control center's abuse queue, next to the findings of the automatic scan. The report table is shared with BioHop: each report has a `source` column (`linkhop` or `biohop`), and LinkHop's queue lists only the reports about short links.

**Can I shorten the link of an encrypted NoteHop note?**
No. The key of an encrypted note is the part of its link after the `#`, and a short link would store it on the server, so LinkHop refuses these links: share the NoteHop link as it is (its share button already gives a short address).

## Under the hood

| Layer | Technologies |
|---|---|
| **Backend** | Laravel 12, PHP 8.3+, MySQL / MariaDB / SQLite |
| **Frontend** | Tailwind CSS 4, Alpine.js 3, Vite 7 |
| **Charts & maps** | Chart.js 4, Leaflet 1.9 |
| **Icons** | Heroicons |
| **Accounts** | HOP ID at the hub; `hop/auth` (SSO client, `hop.auth` and `hop.token` middleware) |
| **Shared packages** | `hop/auth`, `hop/ui` (app switcher), `hop/safety` (URL and content safety) |
| **Services** | Cloudflare Turnstile (guest form and abuse report), OpenStreetMap tiles (analytics map), a local location file for the city and network of a visit. IP lookup providers (IP-API and others) are all off by default. No CDN: the libraries are bundled or live in `public/vendor`. |

| Folder | What's in it |
|---|---|
| `app/`, `routes/`, `resources/` | The Laravel app: controllers, models, Blade views. |
| `packages/bio/` | Older bio page code, switched off. Bio pages are BioHop's. |
| `config/hop.php`, `config/limits.php` | The HOP family (same `apps` list as the hub) and link quotas. Safety patterns and thresholds come from `hop/safety` (`config('safety')`). |
| `database/migrations-archive/` | The account tables' history (now the hub's); not run. |
| `tests/` | PHPUnit tests (`php artisan test`) and the Playwright synthetic users in `tests/e2e/`. |
| `docs/` | The website (GitHub Pages). `docs/readme/` holds the README images, drawn from the website with `node scripts/readme-images.mjs`. |

Full dependency list: [CREDITS.md](CREDITS.md).

## Contributing

1. Fork the repo.
2. Create a branch (`git checkout -b feature/cool-thing`).
3. Commit your changes and run `php artisan test`.
4. Push and open a pull request.

Please follow PSR-12 and add tests for new features.

---

<p align="center">MIT License · Made by <a href="https://github.com/navi-crwn">Ivan Novskies (@navi-crwn)</a> · <a href="https://link.hel.ink">LinkHop</a> · <a href="https://navi-crwn.github.io/LinkHop/">Website</a></p>
