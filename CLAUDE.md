# AI Landing Page Builder — notes for Claude

A mobile-first AI website builder. Users describe a business in the Flutter app, the backend generates a landing page, they edit it in an in-app editor and publish it. Live at `www.ai-landing-page.xyz` (API: `api.ai-landing-page.xyz`).

Read `ARCHITECTURE.md` (hosting, DNS, deploy) and `README.md` (setup) for details. `links.md` lists dashboards and URLs.

## The three parts

| Folder | What | Stack |
|---|---|---|
| `backend/` | API, admin, landing/legal pages, published sites, AI generation | Laravel 13, PHP 8.3, Postgres (Neon), on Render (Docker) |
| `renderer/` | Renders a website document (JSON) to a page; also the editor canvas | React + Vite + TypeScript |
| `mobile/` | The user-facing app (dashboard, AI creation, editor, templates) | Flutter + GetX |

Everything is driven by one **website document** (JSON, `schema_version: 1`): `site` (name, theme, settings), `navigation`, `pages[].sections[]` (each section has `component`, `variant`, `props`, `styles`, `visible`). Templates are stored as documents in `template_versions`.

## Tests (run all before finishing a change)

```bash
(cd backend && php artisan test) && (cd renderer && npm test) && (cd mobile && flutter test)
```

Backend tests use SQLite in memory; migrations seed the curated templates, so tests that need a controlled catalog delete templates in `setUp`.

## Things that are easy to get wrong

- **Renderer in production is a committed copy.** The app's editor loads `www.../?editor=true`, served from `backend/public/index.html` + `backend/public/assets/`. After changing `renderer/`, run `npm run build` and copy `renderer/dist/index.html` and `renderer/dist/assets/` into `backend/public/` (delete the old hashed assets). The GitHub Pages deploy is unused.
- **AI generation is template-first** (`backend/app/Services/AI/TemplateFirstGenerator.php`): the AI picks a curated template, then rewrites only its text via `TemplateCopyExtractor`. Layout, theme and images stay. Testimonials are hidden, not invented. Free users only get non-premium templates. `AiWebsiteGenerator` is only the fallback when no templates exist. AI calls go through OpenRouter (`OpenRouterClient`) and use **free models only**: `FreeModelCatalog` ranks OpenRouter's live model list (cached 6h), `ModelSelector` takes the best one, and the client falls back down the list. Don't hard-code a model.
- **Editor chrome is deliberately minimal:** top bar is back / name / undo / more menu / publish; the dock is Edit, Sections, Style (tab index 0 = Add, reached from Sections). Put rarely used controls in `EditorMoreMenu`, not the bar.
- **AI edits are proposals:** the app doesn't send `website_id` to `/ai/edit`, so nothing is saved until the user applies. On failure show an error; never fake a result.
- **Translations:** every user-facing string in `mobile/` uses `'key'.tr`. Add each new key to all 8 files in `mobile/lib/core/localization/languages/` (`const Map<String,String>`, closed by `};`).
- **Editor opens in portrait**; landscape is opt-in via the rotate button and remembered (`SessionManager.editorPrefersLandscape`). The iOS log line "None of the requested orientations…" is harmless.
- **Leaving the editor goes through `EditorController.requestExit`**: an unpublished site gets a "not live yet / publish now" prompt. After AI generation the editor gets `justCreated: true` and shows a welcome card instead of the showcase tour.
- **Old template copy contains `<br>`** in headlines. It is converted to line breaks at render time (renderer `normalizeLineBreaks`, PHP compiler, app editor fields), not in the data.
- **Payments never trust the app.** Premium comes only from a Stripe PaymentIntent the backend fetches from Stripe (`BillingService::activateFromPaymentIntent`: succeeded, right amount, this user, not reused), a signed Stripe webhook, an authorized RevenueCat webhook, or RevenueCat's REST API (`/billing/revenuecat/sync`). Stripe payments are one-off prepaid months/years; `Subscription::currentlyActive()` enforces `current_period_end`. Mocks only run in `local`/`testing` with no Stripe key.
- **Mobile dart defines:** `USE_LOCAL_BACKEND`, `API_BASE_URL`, `USE_LOCAL_RENDERER`, `RENDERER_URL`. Without them the app talks to production.
- `backend/CLAUDE.md` / `AGENTS.md` contain generic Laravel Boost install boilerplate; Boost is not installed in this project.

## Production setup still required (as of 2026-12-07)

- `CRON_SECRET` must be set in GitHub Actions secrets and on Render; the draft-reminder cron endpoint is POST-only and checks the `X-Cron-Secret` header.
- No mail provider is configured on Render (`MAIL_*`), so forgot-password returns 503 "unavailable" until one is.
- The local `backend/.env` OpenRouter key is invalid (401); use a valid key to test real generation.

## Working rules

- The iOS simulator may be logged in to the owner's **real production account**: don't create, generate, publish or delete on it without asking, and revert any test edits.
- Don't commit to `main` directly; branch first.
