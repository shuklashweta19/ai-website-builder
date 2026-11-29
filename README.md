# AI Builds My Website (`ai-website-builder`)

A facts-first AI website builder powered by **Laravel 11**, **MySQL**, **Blade**, **Tailwind CSS**, **Alpine.js**, **Vite**, and the **Google Gemini API**. It gathers details from business links, PDFs, photos, and notes, verifies conflicts and menu prices with the owner before generation, and publishes a verified website with Trust Receipts.

**Golden Rule:** Never invent facts — every business claim, price, phone number, address, and opening hour comes from an inspected source or is explicitly requested from the owner.

---

## Live Demo & Links

- **Live app:** https://ai-website-builder-production-d10a9557.up.railway.app
- **Demo video:** https://drive.google.com/file/d/1suJZBLMVlvJAqi55ebLsGdG2-qJDicjW/view?usp=sharing
- **Repository:** https://github.com/shuklashweta19/ai-website-builder

> Note: The live app runs on a trial hosting plan with free-tier AI and search limits and may be paused later.

---

## Features

- **Multi-Source Intake:** Collect business name, city, website URL, Google Business Profile link, Instagram/Facebook links, pasted notes, optional web search, and up to 10 uploaded files (`PDF`, `JPG`, `PNG`, `WEBP`, up to 10 MB each).
- **Source Reading with Live Status:** Processes uploaded files, links, and search queries via Laravel's `database` queue (`ReadSourceJob`) with 2-second status polling on `/p/{token}/sources`.
- **Blocked Social Detection & Paste Fallback:** Detects login walls or HTTP `401`/`403`/`429`/`999` blocks on Instagram and Facebook (`SocialReader`) and reveals an inline **Paste bio/details** box.
- **Web Search with Candidate Picker:** Queries Serper or Tavily (`WebSearchClient`), extracts candidate listings (`SearchReader`), and pauses generation until you select your business listing when same-name matches appear.
- **Conflict Resolution with Evidence & Audit History:** Normalizes phone numbers (E.164 via `giggsey/libphonenumber-for-php`), emails, addresses, and URLs, scores conflicting answers in **Live Fact Debate**, lets you pick one, keep both, or enter a custom answer in place via AJAX, and records changes in `fact_audit`.
- **Menu Photo Confirmation:** Displays extracted menu/price-list rows side-by-side with uploaded photos, highlights low-confidence rows (`<80%`), and saves edits and confirmations in place.
- **Facts Table with Provenance:** Stores source reference, normalized value, confidence score, status (`unverified`, `confirmed`, `user_provided`, `rejected`), and verbatim evidence quote for every extracted fact.
- **Business Category Confirmation:** Suggests one of 8 business categories deterministically (`BusinessCategoryDetector`) and lets the owner confirm or switch it on the Review screen.
- **Six Theme Presets for Generated Sites:** Maps categories across **Fresh Minimal**, **Industrial**, **Clinic Clean**, **Royal Classic**, **Bold Studio**, and **Playful Retail** (`config/themes.php`), switchable live in the Editor.
- **Trust Receipts & Trust Score:** Runs deterministic PHP verification (`FactChecker`) against confirmed facts after AI generation and manual edits, showing verified highlights, unsupported-claim warnings, **I confirm this** / **Remove** actions, and an overall **Trust Score**.
- **Visual Editor & Per-Section AI Regeneration:** Toggle section visibility, edit copy directly, or regenerate individual sections using custom owner instructions grounded strictly in confirmed facts.
- **Desktop & Mobile Preview:** Switch live between `1280px` desktop and `390px` mobile previews in the 3-pane Editor.
- **One-Click Publish & Isolated Media:** Publishes visible sections to `/s/{slug}` and serves only approved source images via `/s/{slug}/media/{source}`, never exposing private tokens or raw extracted text.
- **Launch Kit:** Provides a scannable white-tile QR code (with SVG download), a copyable WhatsApp share message built from verified facts, and a printable PDF poster view (`/p/{token}/poster`).
- **Download Website (ZIP):** Exports any published site (`StaticSiteExporter`) as a standalone ZIP containing `index.html` with inlined CSS, local `images/` files rewritten to relative paths, and `README.txt` with zero private tokens or internal IDs.
- **Builder Dark Mode & Optional Site Dark Mode:** Persists the builder shell's Light/Dark theme (`localStorage` + `prefers-color-scheme`) independently from each published site's optional **Dark version of this site** toggle (`sites.dark_mode`).
- **Plain-Language Error Messages:** Maps technical exceptions and provider quota errors through `FriendlyError` into readable UI messages and cooldowns while logging diagnostics server-side in `storage/logs`.

---

## Edge Cases Handled

- **Same-name businesses:** `SearchReader` extracts candidate listings with source URLs and `ReviewController` enforces `needs_candidate_selection` until you confirm which listing is yours.
- **Conflicting values:** `ConflictDetector` groups normalized variants per field with evidence tooltips and advisory scores; every choice updates `fact_audit` without discarding history.
- **Blocked social sites:** `SocialReader` marks blocked Instagram/Facebook profiles as `blocked` and switches cleanly to the inline bio-paste workflow.
- **Missing information:** Sections without verified facts are omitted rather than fabricated, and the Review screen lists missing essentials in **Help us fill the gaps** (add or skip).
- **Unreadable files:** `PdfImageReader` checks file integrity/MIME/size and flags blank, corrupt, or unreadable uploads so owners can retry or enter details manually.
- **AI rate limits:** `GeminiClient` enforces pacing between requests (`GEMINI_CALL_DELAY_SECONDS`), caches raw model JSON in `sources.ai_response_json`, respects `RetryInfo.retryDelay` (capped at `60s`) or `[5s, 15s, 30s]` backoff on `429`/`503`, falls back to `GEMINI_FALLBACK_MODEL` if configured, and stops retrying immediately on daily quota or `limit: 0` responses.

---

## How the Golden Rule Is Enforced

1. **Provenance-tracked facts (`facts` & `fact_audit`):** `FactExtractor` stores each extracted field together with its `source_id`, verbatim `evidence` quote, `confidence`, `normalized_value`, and `source_updated_at`.
2. **Deterministic conflict detection (`ConflictDetector`):** Uses pure PHP normalization and scoring (corroboration, authority, freshness, evidence) rather than asking an LLM to resolve its own conflicts.
3. **Strict generation gate (`SiteGenerator`):** Queries only `Fact::usable()` (`confirmed` and `user_provided`) and `MenuItem::confirmed()`, instructing the prompt to omit any section lacking verified facts.
4. **Post-generation & post-edit verification (`FactChecker` & Trust Score):** Extracts numerical claims, prices, dates, phone numbers, emails, URLs, ordinals, and verified wording deterministically in PHP, flags anything unbacked by confirmed facts, and updates `sites.trust_score`.

---

## Tech Stack & Architecture

- **Backend:** PHP 8.3+, Laravel 11, MySQL 8+ (database queue, cache, sessions), `giggsey/libphonenumber-for-php`, `simplesoftwareio/simple-qrcode`
- **Frontend:** Blade templates, Tailwind CSS, Alpine.js, Vite (with `@rollup/wasm-node` override in `package.json`)
- **AI & Search:** Google Gemini REST API (`GeminiClient`), optional Serper or Tavily REST API (`WebSearchClient`)

Key folders and services:

| Path | Purpose |
| :--- | :--- |
| `app/Http/Controllers/` | `ProjectIntakeController`, `SourceController`, `ReviewController`, `GenerationController`, `EditorController`, `PublishController` |
| `app/Http/Requests/` | `StoreProjectRequest` (URL normalization, 10-file / 10 MB upload rules) |
| `app/Jobs/` | `ReadSourceJob`, `GenerateSiteJob` (background database queue workers) |
| `app/Models/` | `Project`, `Source`, `Fact`, `Candidate`, `MenuItem`, `Site`, `Section`, `FactAudit` |
| `app/Services/` | `GeminiClient`, `WebSearchClient`, `FactExtractor`, `ConflictDetector`, `BusinessCategoryDetector`, `SiteGenerator`, `FactChecker`, `LaunchKit`, `StaticSiteExporter` |
| `app/Services/SourceReader/` | `PdfImageReader`, `WebsiteReader`, `SocialReader`, `SearchReader`, `SourcePayloadFormatter` |
| `app/Support/` | `AppUrl` (defensive `APP_URL` sanitizer), `FriendlyError` (user-facing error mapper) |
| `config/` | `themes.php` (6 presets + dark palettes), `database.php`, `services.php`, `app.php`, `filesystems.php` |
| `database/migrations/` | 14 migrations covering Laravel system tables and all domain tables |
| `resources/views/` | Builder steps (`projects/*`), public site (`sites/show.blade.php`), reusable Blade components |
| `scripts/` | `pre-commit-secret-check.sh` |

---

## Requirements & Local Setup

**Prerequisites:** PHP `^8.3` (with `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`), Composer 2.x, MySQL 8.0+, Node.js 20+ & npm, a Gemini API key, and optionally a Serper or Tavily API key.

1. **Clone the repository**
   ```bash
   git clone https://github.com/shuklashweta19/ai-website-builder.git
   cd ai-website-builder
   ```

2. **Install PHP and Node dependencies**
   ```bash
   composer install
   npm install
   ```

3. **Create `.env` and generate the application key**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Create the MySQL database and configure `.env`**
   ```sql
   CREATE DATABASE ai_website_builder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   Set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `GEMINI_API_KEY`, and optionally `SEARCH_PROVIDER` / `SEARCH_API_KEY` in `.env`.

5. **Run migrations and build frontend assets**
   ```bash
   php artisan migrate
   npm run build
   ```

6. **Start the web server and queue worker (two terminals)**
   ```bash
   # Terminal 1
   php artisan serve

   # Terminal 2
   php artisan queue:work --sleep=1 --tries=2
   ```
   Open http://127.0.0.1:8000.

---

## Environment Variables

**No secrets or real credentials are stored in this repository.** Copy `.env.example` for local development or configure these names in Railway Variables:

| Variable | Purpose | Where to Get It |
| :--- | :--- | :--- |
| `APP_NAME`, `APP_ENV`, `APP_DEBUG` | App title, environment (`local`/`production`), debug toggle | Set locally or in Railway |
| `APP_KEY` | Laravel encryption key | Generated via `php artisan key:generate` |
| `APP_URL` | Base URL for `/s/{slug}`, QR codes, and WhatsApp links | `http://127.0.0.1:8000` locally or your Railway public URL |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_URL` | MySQL connection settings (also supports `MYSQL_*` / `DATABASE_URL` fallbacks) | Local MySQL or Railway MySQL service |
| `QUEUE_CONNECTION`, `SESSION_DRIVER`, `CACHE_STORE`, `FILESYSTEM_DISK` | Use `database` for queue/sessions/cache and `local` for uploads | Configured in `.env.example` / Railway |
| `GEMINI_API_KEY` | Authenticates Gemini API requests | [Google AI Studio](https://aistudio.google.com/) |
| `GEMINI_MODEL`, `GEMINI_FALLBACK_MODEL`, `GEMINI_BASE_URL`, `GEMINI_CALL_DELAY_SECONDS`, `GEMINI_GROUNDING_FALLBACK` | Model selection, pacing delay, fallback model, grounding toggle | Optional overrides (defaults in `config/services.php`) |
| `SEARCH_PROVIDER`, `SEARCH_API_KEY` | Optional web search (`serper` or `tavily`) | [serper.dev](https://serper.dev/) or [tavily.com](https://tavily.com/) |

---

## Deployment on Railway

The repository deploys to Railway as a **single app service** using [railway.json](railway.json), a multi-stage [Dockerfile](Dockerfile), and [start.sh](start.sh) (it does **not** use Nixpacks or Railpack; `Procfile` also points to `bash start.sh`):

- **Build stage (`Dockerfile`):**
  - Stage 1 (`node:20-bookworm-slim`) runs `npm ci --include=dev --no-audit --no-fund && npm run build`.
  - Stage 2 (`php:8.3-cli`) installs `gd` (with FreeType, JPEG, WebP), `intl`, `pdo_mysql`, and `zip` alongside built-in `curl`, `fileinfo`, `mbstring`, and `openssl`, installs production Composer dependencies (`--no-dev`), copies `public/build`, and runs `CMD ["bash", "start.sh"]`.
- **Runtime (`start.sh`):**
  - Ensures `storage/app/projects` and `storage/app/public` exist.
  - Runs `php artisan migrate --force` (with up to 10 retries, 3s apart, for MySQL startup readiness).
  - Links storage (`storage:link`) and caches config, routes, and views.
  - Starts `php artisan queue:work --sleep=3 --tries=2 --max-time=3600` in a background restart loop inside the **same container**.
  - Starts `php -S 0.0.0.0:${PORT:-8000}` serving `public/`.

**Railway setup steps:**
1. Create a Railway project from this GitHub repository and add a managed **MySQL** service.
2. On the Laravel app service, add/reference the MySQL connection variables (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, or `DB_URL` / Railway's `MYSQL_*` variables).
3. Set `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `SEARCH_PROVIDER`, and `SEARCH_API_KEY`.
4. Generate a public domain under **Networking** (targeting `8000` or your configured `PORT`).
5. *(Recommended)* Attach a persistent **Railway Volume** mounted at `/app/storage/app` so uploaded PDFs and images in `storage/app/projects` survive redeploys.

---

## Running Tests

```bash
php artisan test
```

Latest verified suite run: **52 passed (602 assertions)**. Tests use database transactions against MySQL and fake external HTTP requests via `Http::fake()` and `GuzzleHttp\Handler\MockHandler`.

---

## Secret Protection

Install the included pre-commit hook after cloning (`.git/hooks/` is not tracked by Git):

```bash
cp scripts/pre-commit-secret-check.sh .git/hooks/pre-commit && chmod +x .git/hooks/pre-commit
```

The hook blocks staging `.env` / `.env.*` files (except `.env.example`), real `APP_KEY=base64:...` values, known provider key prefixes (`AIza...`, `tvly-...`, `sk-...`, `ghp_...`), and non-placeholder `*_API_KEY` or `DB_PASSWORD` assignments.

---

## Known Limitations

- **Free-tier AI & search limits:** Gemini and Serper/Tavily free tiers impose strict per-minute and daily request limits.
- **No user authentication:** Workspaces are accessed via random 32-character `/p/{token}` links without owner accounts or passwords.
- **Social pages are not scraped:** `SocialReader` does not bypass Instagram or Facebook login walls or anti-bot blocks; blocked pages use the inline paste fallback.
- **Ephemeral filesystem without a volume:** Uploaded PDFs and photos require mounting a persistent Railway Volume at `/app/storage/app` to survive redeploys.
- **Shared quota on public demo:** A publicly deployed instance of the builder uses the host's `GEMINI_API_KEY` and `SEARCH_API_KEY` quota.

---

## What's Next

- Browser Web Speech API voice note input (`hi-IN`, `mr-IN`, `en-IN`) feeding the existing text extraction pipeline
- Section drag-and-drop reordering in the visual editor
- Optional owner authentication and custom domain mapping for published sites
- Scheduled source re-checks and a facts-only "Ask this business" chat widget
