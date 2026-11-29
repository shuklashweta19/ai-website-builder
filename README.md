# AI Builds My Website (`ai-website-builder`)

A facts-first AI website builder built with **Laravel 11**, **MySQL**, **Blade**, **Tailwind CSS**, **Alpine.js**, **Vite**, and the **Google Gemini API**.

**Golden Rule:** Never invent facts. Every business detail, price, phone number, address, and quote is tracked to its source, conflicts are resolved by the owner with deterministic evidence scoring, and every generated or manually edited sentence is verified by a deterministic PHP `FactChecker` (**Trust Receipts**).

---

## Features

- **Multi-Source Business Intake:** Collect business name, city, website URL, Google Business Profile link, Instagram/Facebook links, quick notes/bio, optional web search, and up to 10 uploaded files (`PDF`, `JPG`, `PNG`, `WEBP`, up to 10 MB each).
- **Live Background Source Reading:** Processes each uploaded document, photo, link, or search query via Laravel's `database` queue (`ReadSourceJob`) with 2-second live status polling on `/p/{token}/sources`.
- **Facts-First Review (In-Place AJAX):** Confirm your business category, pick the right business listing, review extracted menu/price-list rows side-by-side with uploaded photos (auto-saving edits and highlighting <80% confidence rows), resolve mismatches via **Live Fact Debate**, edit/confirm/reject facts inline, fill or skip gaps, and inspect change history — all saving in place without jumping to the top.
- **Deterministic Conflict Resolution & Verification:** Normalizes phone numbers (E.164 via `giggsey/libphonenumber-for-php`), emails, addresses, and URLs, and scores conflicting answers deterministically across corroboration, authority, freshness, and evidence. `FactChecker` verifies generated and edited claims against confirmed facts without using a second LLM.
- **Structured AI Site Generation:** `SiteGenerator` builds structured JSON copy strictly from confirmed facts and confirmed menu items, omitting sections without verified facts.
- **3-Pane Visual Editor & Theme Presets:** Toggle section visibility, preview live at Desktop (`1280px`) and Mobile (`390px`), inspect **Trust View** highlights and **Accuracy Check Report**, edit copy or run per-section AI rewrites, switch across **6 per-category site theme presets**, and optionally toggle a **Dark version of this site** (`sites.dark_mode`).
- **Builder Dark Mode:** Light and dark theme in the builder UI (`html[data-theme="dark"]`) with an accessible sun/moon toggle, `localStorage` persistence, `prefers-color-scheme` default, and an inline `<head>` anti-flash script. Published and previewed sites stay independent on their own preset.
- **Publishing & Light Launch Kit:** One-click publish to `/s/{slug}`, isolated approved media route (`/s/{slug}/media/{source}`), scannable white-tile QR code (with SVG download), copyable WhatsApp share message, and a printable PDF poster view (`/p/{token}/poster`).
- **Download website (ZIP):** Export any published site as a standalone ZIP (`index.html` with inlined CSS, relative `images/`, and `README.txt`) with zero private tokens, ready to open in a browser or deploy to Netlify or GitHub Pages.

---

## Edge Cases Handled

- **Same-name businesses:** `SearchReader` extracts candidate listings with source URLs from web search results; the Review screen blocks site generation (`needs_candidate_selection`) until you pick which listing belongs to your business.
- **Conflicting values:** `ConflictDetector` groups differing values per field with deterministic evidence chips, source tooltips, and quotes. You can pick one option, keep both (primary + secondary), or enter your own answer; rejected values stay preserved in `fact_audit` change history.
- **Blocked social pages:** When Instagram or Facebook returns HTTP 401/403/429/999 or a login wall, `SocialReader` marks the source `blocked` and reveals an inline **Paste bio/details** box instead of brittle scraping.
- **Missing information:** Sections lacking verified facts are omitted from generated sites rather than filled with invented text, and the Review screen prompts you in **Help us fill the gaps** where you can supply answers or click **Skip**.
- **Unreadable files:** `PdfImageReader` validates file type/size and flags blank, corrupt, or blurry uploads (`unreadable: true`) so you see a clear retry/manual-entry prompt instead of bad extractions.
- **AI rate limits & quotas:** `GeminiClient` paces calls (`GEMINI_CALL_DELAY_SECONDS`, default `2`s), caches raw AI JSON in `sources.ai_response_json` so retries/reloads don't repeat calls, honors `RetryInfo.retryDelay` (capped at `60`s) or `[5s, 15s, 30s]` backoff on transient 429/503 responses, falls back to `GEMINI_FALLBACK_MODEL` if configured, stops retrying immediately on daily quota or `limit: 0` tool errors, and maps technical exceptions through `FriendlyError` to plain-language UI messages and retry cooldowns while keeping technical logs in `storage/logs`.

---

## Design & Themes

- **Builder UI Theme:** Uses **Bricolage Grotesque** (700/800) headings, **Nunito Sans** (400/600/700) body text, `20px` card corners, and pill action buttons across all 6 workflow steps. Supports **Light mode** (`#F5F5FF` / `#FFFFFF` / `#4338F0` / `#D7F55C`) and **Dark mode** (`#0F0E24` / `#1A1838` / `#7C73FF` / `#D7F55C`) via CSS custom properties, including high-contrast QR tiles kept dark-on-white for reliable scanning.
- **Generated Site Theme Presets (`config/themes.php`):** Generated and published sites use their own preset selected automatically from the confirmed business category (or switched live in the Editor), unaffected by the builder's dark mode:
  - **Fresh Minimal** (`fresh-minimal` — default, Cafe/Restaurant, Salon/Spa, Other)
  - **Industrial** (`industrial` — Hardware/Industrial)
  - **Clinic Clean** (`clinic-clean` — Clinic)
  - **Royal Classic** (`royal-classic` — Jewellery/Premium)
  - **Bold Studio** (`bold-studio` — Gym/Studio, dark by default)
  - **Playful Retail** (`playful-retail` — Retail Shop)
- Each preset also defines a `dark_colors` palette so owners can enable **"Dark version of this site"** (`sites.dark_mode`) from the Editor.

---

## Architecture Overview

| Layer | Responsibility | Key Files |
| :--- | :--- | :--- |
| **Intake & Sources** | Upload PDFs/images (max 10 MB), collect links/notes, dispatch database queue jobs, poll live status every 2s | `ProjectIntakeController`, `SourceController`, `ReadSourceJob`, `app/Services/SourceReader/*` |
| **Web Search & Caching** | Query `serper` or `tavily` (`WebSearchClient`), extract facts + verbatim evidence + menu items via Gemini, cache per source in `sources.ai_response_json` | `WebSearchClient`, `GeminiClient`, `FactExtractor`, `PdfImageReader`, `WebsiteReader`, `SocialReader`, `SearchReader` |
| **Category, Conflicts & Review** | Heuristic category suggestion (`BusinessCategoryDetector`), E.164/URL normalization & scoring (`ConflictDetector`), in-place AJAX Review updates, `fact_audit` log | `ConflictDetector`, `BusinessCategoryDetector`, `ReviewController`, `FactAudit` |
| **AI Generation** | Single structured JSON generation from confirmed facts + confirmed menu items only; omits sections lacking data; retries once on invalid JSON | `SiteGenerator`, `GenerateSiteJob`, `GenerationController` |
| **Trust Receipts & Visual Editor** | Deterministic PHP `FactChecker` flags unsupported claims; 3-pane editor with section visibility, desktop/mobile preview, theme presets, site dark switch, per-section rewrite, `I confirm this` / `Remove`, `Facts Used` | `FactChecker`, `EditorController`, `resources/views/projects/editor.blade.php` |
| **Publishing & Launch Kit** | Public site at `/s/{slug}`, isolated public media route, QR code SVG (`simple-qrcode`), copyable WhatsApp share text, Print-to-PDF launch poster, friendly error mapper | `PublishController`, `LaunchKit`, `FriendlyError`, `resources/views/sites/show.blade.php`, `published.blade.php`, `poster.blade.php` |

---

## Requirements

- PHP **8.2+** (tested on PHP 8.3 with `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`)
- Composer **2.x**
- MySQL **8.0+**
- Node.js **20+** & npm
- A Google **Gemini API key**
- Optional: a **Serper** or **Tavily** API key for web search

---

## Local Setup

1. **Install PHP & JS dependencies**
   ```bash
   composer install --no-security-blocking
   npm install
   ```
   *(Note: `--no-security-blocking` allows Composer 2.11+ to install `laravel/framework:^11.0` cleanly. Windows builds also include a `@rollup/wasm-node` override in `package.json` so Vite builds cleanly under Windows Application Control.)*

2. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Edit `.env` and set your MySQL credentials and API keys (see **Environment variables** below). Always set `APP_URL` to your active local or deployed domain so `/s/{slug}` links, QR codes, and WhatsApp share text use the right URL.

3. **Create the MySQL database & run migrations**
   ```sql
   CREATE DATABASE ai_website_builder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   ```bash
   php artisan migrate
   ```

4. **Verify Gemini connectivity (optional)**
   ```bash
   php artisan gemini:test
   ```

5. **Build frontend assets**
   ```bash
   npm run build
   ```

6. **Run the application & database queue worker (two terminals)**
   ```bash
   php artisan serve
   ```
   ```bash
   php artisan queue:work --sleep=1 --tries=2
   ```
   Open [http://127.0.0.1:8000](http://127.0.0.1:8000).

---

## How to Get a Gemini API Key

1. Sign in to [Google AI Studio](https://aistudio.google.com/).
2. Click **Create API key** and copy the key.
3. Paste it into `.env` as `GEMINI_API_KEY` (never commit `.env`).
4. Run `php artisan config:clear` and restart `php artisan queue:work` if the worker was already running.

---

## How to Get a Web Search Key

Web search uses `WebSearchClient` (`serper` or `tavily`) to look up public business listings before Gemini parses the returned snippets.

1. Sign up at [serper.dev](https://serper.dev/) (or [tavily.com](https://tavily.com/)) and create an API key.
2. In your local `.env`, set `SEARCH_PROVIDER` to `serper` (or `tavily`) and set `SEARCH_API_KEY` to your key.
3. Run `php artisan config:clear` and restart `php artisan queue:work`.

**What happens if it is missing:** If `SEARCH_PROVIDER` or `SEARCH_API_KEY` is empty (and `GEMINI_GROUNDING_FALLBACK` remains `false`), `SearchReader` safely skips the online search, marks the search source `ok` (`"We skipped the online search this time. Adding your website or Google Maps link helps us find more."`), and continues processing your uploaded files, links, and pasted notes without failing the project.

---

## Pre-Commit Secret Protection

Because `.git/hooks/` is not cloned with the repository, enable the included secret-scanning pre-commit hook after cloning:

```bash
cp scripts/pre-commit-secret-check.sh .git/hooks/pre-commit && chmod +x .git/hooks/pre-commit
```

This blocks staging `.env` files (other than `.env.example`) as well as known API key prefixes (`AIza...`, `tvly-...`, `sk-...`, `ghp_...`) or non-empty secret assignments outside `.env.example`.

---

## Environment variables

All secrets and credentials are configured locally in your untracked `.env` file or in your hosting dashboard (**Railway** or **Render**), never in this repository. Copy `.env.example` as a template and provide values for the variables below:

- **Application:** `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_TIMEZONE`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`, `APP_MAINTENANCE_STORE`, `BCRYPT_ROUNDS`, `VITE_APP_NAME`
- **Logging, Cache, Session & Queue:** `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE`, `CACHE_PREFIX`, `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`
- **Database (MySQL):** `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- **Google Gemini AI:** `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_FALLBACK_MODEL`, `GEMINI_BASE_URL`, `GEMINI_CALL_DELAY_SECONDS`, `GEMINI_GROUNDING_FALLBACK`
- **Web Search (`serper` or `tavily`):** `SEARCH_PROVIDER`, `SEARCH_API_KEY`
- **Optional Mail / Redis / Memcached / S3:** `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`, `MEMCACHED_HOST`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT`

---

## Running Tests

```bash
php artisan test
```

All tests use `DatabaseTransactions` against the configured database and fake external HTTP calls with `Http::fake()` and `GuzzleHttp\Handler\MockHandler`.

---

## Deployment Guide (Railway — Single App Service)

1. Provision a managed **MySQL** service in your Railway project.
2. Attach a persistent **Railway Volume** mounted at `/app/storage/app` so uploaded PDFs and photos in `storage/app/projects` persist across redeploys.
3. Configure environment variables in the Railway service dashboard (never in Git):
   - **App:** `APP_NAME`, `APP_ENV`, `APP_KEY` (from `php artisan key:generate --show`), `APP_DEBUG` (`false`), `APP_URL` (`https://your-app-domain`), `SESSION_SECURE_COOKIE` (`true`), `LOG_LEVEL` (`info`)
   - **Database & Drivers:** `DB_CONNECTION` (`mysql`), `DB_URL` (or `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), `QUEUE_CONNECTION` (`database`), `SESSION_DRIVER` (`database`), `CACHE_STORE` (`database`)
   - **AI & Search:** `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_FALLBACK_MODEL`, `GEMINI_CALL_DELAY_SECONDS`, `GEMINI_GROUNDING_FALLBACK`, `SEARCH_PROVIDER`, `SEARCH_API_KEY`
4. **Build (`railway.json`, `.node-version`, `composer.json`, `package.json`):** Railpack reads `.node-version` (`20`), `package.json` (`engines.node >=20`), and `composer.json` (`php ^8.2` + `ext-*`), then runs:
   ```bash
   composer install --no-dev --optimize-autoloader --no-interaction --no-security-blocking && npm ci --include=dev --no-audit --no-fund && npm run build
   ```
5. **Startup (`railway.json` / `Procfile` → `start.sh`):** Runs `php artisan migrate --force`, `php artisan storage:link`, caches config/routes/views, starts `php artisan queue:work --sleep=3 --tries=2 --max-time=3600` in a restart loop, and serves the app via `php artisan serve --host=0.0.0.0 --port=$PORT` (forcing `https` URLs in `AppServiceProvider` when `APP_ENV=production`).

---

## Demo and live links

- **Demo video:** [add link]
- **Live app:** [add link or "not deployed, run locally"]

---

## Known Limitations

- **Queue worker required:** Asynchronous source reading and site generation require a running `php artisan queue:work` process (unless `QUEUE_CONNECTION=sync` is used for single-process local testing).
- **Free-tier Gemini & search quotas:** Free-tier `GEMINI_API_KEY` and `SEARCH_API_KEY` accounts have strict per-minute and daily rate limits; burst runs may trigger wait cooldowns or require switching models/retrying once quota resets.
- **No user authentication:** Projects are accessed via random 32-character `/p/{token}` links without owner accounts, passwords, or multi-user permissions.
- **Social pages are not scraped:** `SocialReader` does not bypass Instagram or Facebook anti-bot/login walls; blocked profiles require pasting your bio/details manually via the inline fallback.
