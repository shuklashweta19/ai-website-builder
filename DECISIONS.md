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
   - All Gemini text, JSON mode, Vision/PDF multimodal extraction, and Google Search grounding calls go through `app/Services/GeminiClient.php`.
   - Responses are cached per source in `sources.ai_response_json` so retries and reloads never waste API quota or hit unnecessary rate limits.

4. **Database Queue + 2-Second Polling (No Redis / WebSockets)**
   - Uses Laravel's built-in `database` queue driver (`jobs` table) and lightweight 2-second Alpine.js polling on `/p/{token}/sources/status` and `/p/{token}/generating/status`. This keeps local setup and deployment on managed MySQL simple with zero Redis or WebSocket daemon overhead.

5. **Token-Based Workspace Access & Public Media Isolation**
   - Projects use a random 32-character `/p/{token}` URL instead of full user authentication so owners can resume builds effortlessly without login friction.
   - Published sites at `/s/{slug}` serve only `visible = true` sections and expose approved images via `/s/{slug}/media/{source}`, never leaking the private project token, `raw_text`, or API keys.

6. **Single Focused Theme (Fresh Minimal)**
   - Focused on one cohesive design system (`Cormorant Garamond` + `Nunito Sans`, `#F7FAF7` / `#0F766E` / `#F9A8D4` palette, `24px` radius on the published site, `12px` radius in the builder) rather than spreading time thin across multiple themes.

---

## What Was Reduced or Cut

- **Instagram & Facebook scraping:** Social platforms aggressively block bots with 403s and login walls. Instead of brittle scrapers, `SocialReader` detects blocks gracefully and provides an inline paste-your-bio fallback.
- **User accounts / login:** Replaced with shareable `/p/{token}` project links.
- **Extra themes, section drag-reordering, & version history:** Focused on section visibility toggles, inline editing, and per-section AI regeneration with Trust Receipts.
- **Server-side PDF generation for posters:** Built a clean `@media print` poster view (`/p/{token}/poster`) using the browser's native Print / Save as PDF instead of heavy headless PDF dependencies.
- **Standalone PDF text parser (`smalot/pdfparser`):** PDFs and menu photos go straight through Gemini Vision multimodal input (`extractFromMedia`).
- **Voice note input (Web Speech API) & multilingual site output:** Deferred so core reliability, Trust Receipts, and edge-case handling stayed solid within the deadline.

---

## Known Limitations & What Is Next

- **Queue worker requirement:** Asynchronous source reading and site generation require `php artisan queue:work` (or `QUEUE_CONNECTION=sync` for single-process testing).
- **Gemini API dependency:** Live extraction, grounded business search, and site generation require a valid `GEMINI_API_KEY` in `.env` (free-tier keys may encounter HTTP 429 rate limits on rapid burst runs).
- **Windows Vite Rollup build:** `package.json` includes an override to `@rollup/wasm-node` so `vite build` succeeds cleanly on Windows machines with Application Control policies blocking unsigned native `.node` binaries.
- **Next enhancements:**
  - Browser Web Speech API mic button (`hi-IN`, `mr-IN`, `en-IN`) feeding the existing pasted-text extraction pipeline.
  - Multiple theme presets & section drag-and-drop reordering.
  - Optional owner authentication and custom domain mapping.
  - Scheduled source re-checks and a facts-only "Ask this business" chat widget.
