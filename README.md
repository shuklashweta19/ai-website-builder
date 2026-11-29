# AI Builds My Website (`ai-website-builder`)

A facts-first AI website builder built with **Laravel 11**, **MySQL**, **Blade**, **Tailwind CSS**, **Alpine.js**, **Vite**, and the **Google Gemini API** using the **Fresh Minimal** design theme.

**Golden Rule:** Never invent facts. Every business detail, price, phone number, address, and quote is tracked to its source, conflicts are resolved by the owner with deterministic evidence scoring, and every generated or manually edited sentence is verified by a deterministic PHP `FactChecker` (**Trust Receipts**).

---

## Architecture Overview

| Layer | Responsibility | Key Files |
| :--- | :--- | :--- |
| **Intake & Sources** | Upload PDFs/images (max 10 MB), collect links/notes, dispatch database queue jobs, poll live status every 2s | `ProjectIntakeController`, `SourceController`, `ReadSourceJob`, `app/Services/SourceReader/*` |
| **Fact Extraction & Caching** | Extract facts + verbatim evidence + menu items via Gemini and cache responses per source in `sources.ai_response_json` | `GeminiClient`, `FactExtractor`, `PdfImageReader`, `WebsiteReader`, `SocialReader`, `SearchReader` |
| **Conflict Resolution & Live Fact Debate** | Normalize phones (E.164 via `libphonenumber-for-php`), addresses, URLs; compute advisory 0–100 deterministic evidence scores; resolve via choose/both/custom; preserve rejected values in `fact_audit` | `ConflictDetector`, `ReviewController`, `FactAudit` |
| **AI Generation** | Single structured JSON generation from confirmed facts + confirmed menu items only; omits sections lacking data; retries once on invalid JSON | `SiteGenerator`, `GenerateSiteJob`, `GenerationController` |
| **Trust Receipts & Visual Editor** | Deterministic PHP `FactChecker` flags unsupported numerical/date/phone/price claims; three-pane editor with section visibility, desktop/mobile iframe preview, per-section AI regeneration, `I confirm this` / `Remove`, and `Facts Used` panel | `FactChecker`, `EditorController`, `resources/views/projects/editor.blade.php` |
| **Publishing & Light Launch Kit** | Public Fresh Minimal site at `/s/{slug}`, isolated public media route, QR code SVG (`simple-qrcode`), copyable WhatsApp message, and Print-to-PDF launch poster | `PublishController`, `LaunchKit`, `resources/views/sites/show.blade.php`, `published.blade.php`, `poster.blade.php` |

---

## Requirements

- PHP **8.2+** (tested on PHP 8.3 with `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`)
- Composer **2.x**
- MySQL **8.0+**
- Node.js **20+** & npm
- A Google **Gemini API key**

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
   Edit `.env` and set your MySQL credentials and Gemini API key:
   - `DB_DATABASE=ai_website_builder`
   - `DB_USERNAME=root`
   - `DB_PASSWORD=...`
   - `APP_URL=http://127.0.0.1:8000` (**Important:** public `/s/{slug}` links, QR codes, and WhatsApp share messages use `config('app.url')` — set `APP_URL` to your deployed domain before going live)
   - `GEMINI_API_KEY=your_key_here`
   - `GEMINI_FALLBACK_MODEL=` (optional secondary Gemini model used after 429/503 retries are exhausted)
   - `QUEUE_CONNECTION=database`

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
4. Restart `php artisan queue:work` if the worker was already running.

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

## Deployment Guide (Railway / Render)

1. Provision a managed **MySQL** database and note the connection credentials (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
2. Configure environment variables on your host:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY` (generated via `php artisan key:generate --show`)
   - `APP_URL=https://your-app-domain` (**required** — public `/s/{slug}` links, QR codes, and WhatsApp share messages use `config('app.url')` from `APP_URL`)
   - `DB_CONNECTION=mysql` + MySQL credentials
   - `QUEUE_CONNECTION=database`
   - `GEMINI_API_KEY`, `GEMINI_MODEL=gemini-flash-lite-latest`, and optional `GEMINI_FALLBACK_MODEL`
3. Build step:
   ```bash
   composer install --no-dev --optimize-autoloader --no-security-blocking
   npm ci && npm run build
   ```
4. Release / startup step:
   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. Start both the web process and queue worker (`Procfile` included):
   - **Web:** `php artisan serve --host=0.0.0.0 --port=$PORT`
   - **Worker:** `php artisan queue:work --sleep=3 --tries=2 --max-time=3600`

---

## 5-Minute Demo Video Script

- **0:00 – 0:30 · Problem & Golden Rule**
  - Explain how typical AI website builders hallucinate fake phone numbers, prices, and reviews.
  - Show the Fresh Minimal intake screen and explain the Golden Rule: *every sentence traces back to a confirmed fact*.
- **0:30 – 2:00 · Business A (Clean Case)**
  - Enter a real local business (name, city, website URL, and upload a phone photo of a menu/price list).
  - Show live 2-second source polling completing via the database queue.
  - On **Review**, show the menu photo side-by-side with extracted rows, confirm the verified items, leave any low-confidence row unticked, and click **Generate website**.
  - Briefly open the Editor, click **Publish website**, open `/s/{slug}`, and show the Launch Kit QR code & WhatsApp share text.
- **2:00 – 4:00 · Business B (Messy Edge-Case Showcase)**
  - Enter a business with a common name, an Instagram link, and conflicting documents/notes with two different phone numbers.
  - Show Instagram gracefully marked **Blocked** with the inline **Paste fallback** box (no fake scraping).
  - On **Review**, pick the right listing in **Which business is yours?**, then inspect the **Live Fact Debate** card showing corroboration, freshness, evidence quotes, and the advisory deterministic score — pick a phone (or keep both) and show rejected values preserved in **Audit history**.
- **4:00 – 4:40 · Trust Receipts & Per-Section Regeneration**
  - In the Editor, toggle **Trust View ON** to show Green (verified) and Amber (wording) sentences with source hover tooltips.
  - Manually type a fake price (e.g. `₹9,999`) and save — show it immediately turn **Red (Unsupported)** and drop the Trust Score. Click **I confirm this** or **Remove**, then regenerate one section with a custom instruction (e.g. `"Make it warmer"`) and open the live `/s/{slug}` URL.
- **4:40 – 5:00 · MySQL Tables & DECISIONS.md**
  - Briefly show the 8 MySQL tables (`projects`, `sources`, `facts`, `candidates`, `menu_items`, `sites`, `sections`, `fact_audit`) and highlight key architectural choices in `DECISIONS.md`.
