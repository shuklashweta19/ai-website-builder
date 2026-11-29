# Architectural Decisions (`DECISIONS.md`)

## Key Technical Choices

1. **Facts-First Provenance Pipeline**
   - Every extracted detail is stored in `facts` with its `source_id`, verbatim `evidence` excerpt, `normalized_value`, `confidence`, and `source_updated_at`.
   - `SiteGenerator` queries only `Fact::usable()` (`confirmed` and `user_provided`) and `MenuItem::confirmed()`. Unconfirmed menu rows and rejected facts never enter generation prompts or published output.

2. **Deterministic Conflict Detection, Live Fact Debate & Fact Verification (No AI)**
   - **Why no AI for verification or conflicts:** Using an LLM to fact-check another LLM introduces circular hallucinations.
   - `ConflictDetector` normalizes phone numbers deterministically to E.164 via `giggsey/libphonenumber-for-php`, normalizes addresses/URLs/emails, and scores conflicting candidates across Corroboration, Source Authority, Freshness, and Evidence. The Live Fact Debate score is strictly advisory—users always choose one, keep both (primary/secondary), or type a custom value, while rejected values remain preserved in `fact_audit`.
   - `FactChecker` extracts prices, phone numbers, dates, percentages, emails, URLs, ordinals, and standalone quantities with boundary-safe regex and checks them against cited confirmed facts on both AI generation and manual editor saves.

3. **Single `GeminiClient` Wrapper & Database Response Caching**
   - All Gemini text, JSON mode, and Vision/PDF multimodal extraction calls go through `app/Services/GeminiClient.php` (sending `x-goog-api-key` in request headers so keys never appear in logged URLs).
   - Responses are cached per source in `sources.ai_response_json` so retries and reloads never waste API quota or hit unnecessary rate limits.

4. **Separate Web Search API (`WebSearchClient`) Instead of Default Gemini Grounding**
   - Gemini `google_search` grounding frequently failed on free-tier keys with HTTP 429 (`limit: 0`) quota errors.
   - `SearchReader` instead queries a dedicated search API via `app/Services/WebSearchClient.php` (`serper` or `tavily`, returning up to 8 results) and passes only those fetched titles, snippets, and URLs to `GeminiClient::json()` for strict extraction (returning `null` for missing fields). If search keys are unset, online search is cleanly skipped (`ok` status) rather than breaking intake. Gemini grounding remains strictly opt-in behind `GEMINI_GROUNDING_FALLBACK=false`.

5. **Database Queue + 2-Second Polling (No Redis / WebSockets)**
   - Uses Laravel's built-in `database` queue driver (`jobs` table) and lightweight 2-second Alpine.js polling on `/p/{token}/sources/status` and `/p/{token}/generating/status`. This keeps local setup and deployment on managed MySQL simple with zero Redis or WebSocket daemon overhead.

6. **Token-Based Workspace Access & Public Media Isolation**
   - Projects use a random 32-character `/p/{token}` URL instead of full user authentication so owners can resume builds effortlessly without login friction.
   - Published sites at `/s/{slug}` serve only `visible = true` sections and expose approved images via `/s/{slug}/media/{source}`, never leaking the private project token, `raw_text`, or API keys.

7. **Builder UI Theme & Dark Mode + Per-Category Generated-Site Theme Presets**
   - **Builder UI:** Uses a playful indigo-and-lime design (`Bricolage Grotesque` + `Nunito Sans`, CSS variables in `resources/css/app.css`) with full Light and Dark modes (`html[data-theme="dark"]`), persisted in `localStorage`, defaulting to `prefers-color-scheme`, and applied via an inline `<head>` script before first paint to prevent theme flash.
   - **Generated sites (`config/themes.php`):** Stay completely independent of the builder's dark mode and use **6 per-category presets** (`fresh-minimal`, `industrial`, `clinic-clean`, `royal-classic`, `bold-studio`, `playful-retail`). Each preset also defines a `dark_colors` palette controlled by an optional **"Dark version of this site"** toggle stored on `sites.dark_mode` (while `bold-studio` stays dark by default).

8. **User-Confirmed Business Category (`BusinessCategoryDetector`)**
   - Rather than silently guessing a site's visual look, `BusinessCategoryDetector` runs a deterministic PHP keyword match (with an optional Gemini fallback on confirmed facts only) to suggest one of 8 business categories, and asks the owner to confirm or switch the category chip on the Review screen (`projects.review.category`) to set the initial theme preset cleanly.

9. **Friendly User Errors With Server-Side Technical Logs (`FriendlyError`)**
   - Rate-limit codes (HTTP 429/503), `retryDelay` diagnostics, stack traces, and upstream provider payloads are written to `storage/logs` for debugging, while `app/Support/FriendlyError.php` maps raw technical errors into calm, plain-language messages and retry cooldowns on screen.

10. **In-Place AJAX Actions on the Review Screen (`ReviewController` + Alpine `fetch`)**
    - Confirming, editing, or rejecting facts, toggling/editing menu items, resolving conflicts, picking business categories/candidates, and adding/skipping missing fields submit JSON `fetch` requests (`Accept: application/json`) to `ReviewController` and update DOM state, badges, and sticky summary counts in place so the page never jumps back to the top. Non-JS submissions fall back to section-anchored redirects (`#category`, `#candidates`, `#menu`, `#conflicts`, `#facts`, `#gaps`) and `sessionStorage` scroll restoration.

11. **Standalone Static ZIP Export (`StaticSiteExporter`)**
    - Owners can click **Download website (ZIP)** on the Published screen to stream a self-contained ZIP (`index.html` with compiled CSS inlined, approved images in `images/` with relative paths, `README.txt`, and no project tokens or private data) so the site can be opened offline or hosted anywhere (e.g., Netlify or GitHub Pages). Because verified facts and contact details are baked into static HTML at export time, any later edits in the builder require generating a fresh ZIP export.

12. **Single-Service Railway Deployment (`Dockerfile` + `start.sh`)**
    - Uses a multi-stage [Dockerfile](Dockerfile) (`node:20-bookworm-slim` for Vite asset compilation + `php:8.3-cli` with `gd`, `intl`, `pdo_mysql`, `zip`, `curl`, `fileinfo`, `mbstring`, and `openssl`) declared in [railway.json](railway.json) (`"builder": "DOCKERFILE"`) rather than Railpack or Nixpacks, avoiding Node `mise install` out-of-memory failures (`exit 137`) while pinning PHP 8.3 and required extensions.
    - Runs both the web server and the database queue worker inside **one Railway app container** via [start.sh](start.sh): retries `php artisan migrate --force` for MySQL cold-start readiness, links storage, caches config/routes/views, runs `php artisan queue:work` in a background restart loop, and executes `php -S 0.0.0.0:${PORT:-8000}` serving `public/`.
    - [AppUrl](app/Support/AppUrl.php) sanitizes `APP_URL` safely for `config:cache`, [config/database.php](config/database.php) falls back to Railway's `MYSQL_*` / `DATABASE_URL` environment variables when `DB_*` are unset, [AppServiceProvider](app/Providers/AppServiceProvider.php) forces `https` in production, and mounting a persistent Railway Volume at `/app/storage/app` preserves uploaded PDFs and images across redeploys.

---

## What Was Reduced or Cut

- **Instagram & Facebook scraping:** Social platforms aggressively block bots with 403s and login walls. Instead of brittle scrapers, `SocialReader` detects blocks gracefully and provides an inline paste-your-bio fallback.
- **User accounts / login:** Replaced with shareable `/p/{token}` project links.
- **Section drag-reordering & full site snapshot rollback:** Focused on section visibility toggles, inline editing, per-section AI regeneration with Trust Receipts, and field-level `fact_audit` change history rather than drag-and-drop layout ordering or full-site version snapshots.
- **Server-side PDF generation for posters:** Built a clean `@media print` poster view (`/p/{token}/poster`) using the browser's native Print / Save as PDF instead of heavy headless PDF dependencies.
- **Standalone PDF text parser (`smalot/pdfparser`):** PDFs and menu photos go straight through Gemini Vision multimodal input (`extractFromMedia`).
- **Voice note input (Web Speech API) & multilingual site output:** Deferred so core reliability, Trust Receipts, and edge-case handling stayed solid within the deadline.

---

## Known Limitations & What Is Next

- **Queue worker requirement:** Asynchronous source reading and site generation require `php artisan queue:work` (or `QUEUE_CONNECTION=sync` for single-process testing).
- **Gemini & Search API dependencies:** Live extraction and generation require a valid `GEMINI_API_KEY` in `.env` (or hosting environment variables), and live web search requires `SEARCH_PROVIDER` + `SEARCH_API_KEY` (free-tier keys may hit HTTP 429 per-minute or daily quota limits; a public builder instance shares the host's quota).
- **Persistent upload storage:** Uploaded PDFs and photos require mounting a persistent Railway Volume at `/app/storage/app` so source files and public media survive redeploys.
- **Windows Vite Rollup build:** `package.json` includes an override to `@rollup/wasm-node` so `vite build` succeeds cleanly on Windows machines with Application Control policies blocking unsigned native `.node` binaries.
- **Next enhancements:**
  - Browser Web Speech API mic button (`hi-IN`, `mr-IN`, `en-IN`) feeding the existing pasted-text extraction pipeline.
  - Section drag-and-drop reordering in the visual editor.
  - Optional owner authentication and custom domain mapping.
  - Scheduled source re-checks and a facts-only "Ask this business" chat widget.
