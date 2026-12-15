# Architecture & Deployment Guide: AI Landing Page

This document outlines the complete architectural layout of the project, including repository structure, hosting infrastructure, domain configuration, and data flow between all components.

---

## 1. System Overview & Connectivity

```mermaid
flowchart TD
    subgraph Clients["Clients"]
        Mobile["📱 Flutter Mobile App<br/>(iOS & Android)"]
        Browser["🌐 Web Visitors / Clients"]
    end

    subgraph DNS["DNS Layer (Spaceship nameservers)"]
        Apex["ai-landing-page.xyz (A → Render, 301 to www)"]
        WWW["www.ai-landing-page.xyz (CNAME → Render)"]
        API_DNS["api.ai-landing-page.xyz (CNAME → Render)"]
    end

    subgraph Hosting["Cloud Hosting Layer"]
        Render["⚙️ Render.com (Docker, Cloudflare-fronted edge)<br/>Laravel 13 / PHP 8.3: API, landing, legal pages, admin,<br/>published sites, and the editor canvas (renderer build in backend/public)<br/>Auto deploy on git push"]
        GHPages["🚀 GitHub Pages<br/>Renderer build from CI<br/>(not on the custom domain; unused by the app)"]
    end

    subgraph DataStore["Neon Cloud Infrastructure (eu-central-1)"]
        NeonPG["🐘 Neon PostgreSQL Database<br/>(20 tables, unpooled/pooled)"]
        NeonS3["📦 Neon Object Storage<br/>(S3 'assets' bucket)"]
    end

    subgraph External["External APIs"]
        OpenRouter["🤖 OpenRouter / Gemini Flash"]
        Stripe["💳 Stripe Payment Gateway"]
    end

    %% DNS Mappings
    Browser --> Apex --> WWW --> Render
    Browser --> API_DNS --> Render
    Mobile -->|HTTPS REST API| API_DNS

    %% Internal Connections
    Render <-->|DATABASE_URL| NeonPG
    Render <-->|AWS S3 SDK| NeonS3
    Render <-->|HTTP API| OpenRouter
    Render <-->|Webhooks & Charges| Stripe

    %% Mobile & Renderer
    Mobile -.->|WebView: www.ai-landing-page.xyz/?editor=true| WWW
```

---

## 2. Repository Directory Structure

```text
ai_builder2/
├── .github/
│   └── workflows/
│       ├── deploy-renderer.yml       # GitHub Actions: builds renderer & deploys to GitHub Pages (not on the custom domain)
│       └── scheduled-draft-reminders.yml # Daily 10:00 UTC call to the cron webhook (uses CRON_SECRET)
├── backend/                          # Laravel 13 API Backend
│   ├── app/
│   │   ├── Http/Controllers/        # Auth, Templates, AI, Websites, Stripe, Admin
│   │   ├── Models/                  # Eloquent models (User, Website, Template, etc.)
│   │   └── Services/                # AI Engine, Billing, Compilers, Hosting
│   ├── config/                      # database.php (Neon), filesystems.php (Neon S3)
│   ├── database/
│   │   ├── migrations/              # 20 database migrations
│   │   └── seeders/                 # Seeders for templates, categories, users
│   ├── public/                      # Includes the committed renderer build (index.html + assets/) served at /canvas and /?editor=true
│   ├── routes/                      # api.php, web.php
│   ├── Dockerfile                   # Production Docker image for Render
│   └── entrypoint.sh                # Container entrypoint (migrations + serve)
├── renderer/                         # React 19 + Vite Static Renderer
│   ├── public/
│   │   └── CNAME                    # GitHub Pages custom-domain file (www); DNS for www actually points to Render
│   ├── src/
│   │   ├── components/              # Modular section components (Hero, Features, etc.)
│   │   ├── engine/                  # Theme engine, layout compiler, WebsiteRenderer
│   │   └── types/schema.ts          # Strongly typed website document schema
│   ├── package.json
│   └── vite.config.ts
├── mobile/                           # Flutter Mobile Application
│   ├── lib/
│   │   ├── core/
│   │   │   ├── network/api_client.dart # Configured with production baseUrl
│   │   │   ├── services/stripe_service.dart
│   │   │   └── storage/session_manager.dart
│   │   └── features/
│   │       ├── ai_creation/         # AI website creation screens
│   │       ├── editor/              # Real-time visual canvas editor
│   │       ├── dashboard/           # Project management dashboard
│   │       └── website_config/      # Custom domain and DNS management
│   └── pubspec.yaml
├── neon.ts                           # Infrastructure-as-Code for Neon (Postgres + S3 bucket)
├── render.yaml                       # Blueprint configuration for Render deployment
└── ARCHITECTURE.md                   # This documentation file
```

---

## 3. Hosting & Infrastructure Breakdown

### A. Frontend (Renderer, Landing Page, Legal Pages)
- **Host**: **Render.com**, through the same Laravel service as the API. `www.ai-landing-page.xyz` and the apex domain both resolve to Render (the apex 301-redirects to `www`).
- **What Laravel serves on `www`** (`backend/routes/web.php`):
  - `/`: the marketing landing page (Blade view `landing`)
  - `/canvas` and `/?editor=true`: the React renderer, served from `backend/public/index.html` + `backend/public/assets/`
  - `/privacy`, `/terms`, `/delete-account` (with `-policy` / `-of-service` / `account-deletion` 301 aliases), `/app-ads.txt`, `/.well-known/assetlinks.json`, `/admin/*`
- **Updating the renderer in production**: there is no automatic copy step. Build `renderer/` (`npm run build`), copy `renderer/dist/index.html` and `renderer/dist/assets/` into `backend/public/`, commit, and push. Render then redeploys.
- **GitHub Pages**: `.github/workflows/deploy-renderer.yml` still builds `renderer/dist` and deploys it to GitHub Pages on every push to `main`. The custom domain's DNS does not point there, so neither the app nor visitors use that copy.

### B. Backend API (Laravel)
- **Host**: **Render.com** (Free Tier Web Service)
- **Domain**: `https://api.ai-landing-page.xyz` (and `https://www.ai-landing-page.xyz`)
- **Technology**: PHP 8.3 CLI Alpine container (`backend/Dockerfile`).
- **Domains**: `api.ai-landing-page.xyz` and `www.ai-landing-page.xyz` both point to this one service. Render sits behind Cloudflare's edge, which is why responses show `server: cloudflare`.
- **Configuration**: Defined in [`render.yaml`](render.yaml). Runs automatically on git pushes to `main`. Secrets (`DATABASE_URL`, `APP_KEY`, Stripe, OpenRouter, S3 keys, `CRON_SECRET`) are set in the Render dashboard (`sync: false`).
- **Boot Sequence**: `backend/entrypoint.sh` automatically runs pending migrations, caches configs and routes, and boots the HTTP server on port 8080.

### C. Database & Object Storage
- **Host**: **Neon.tech Cloud** (`eu-central-1`)
- **Database**: Serverless PostgreSQL managed via [`neon.ts`](neon.ts).
- **Object Storage**: S3-compatible bucket named `assets` hosted directly within the Neon project branch.
- **Integration**: Connected via Laravel's native PDO PostgreSQL driver and Flysystem AWS S3 driver (`league/flysystem-aws-s3-v3`).

---

## 4. DNS Routing (Spaceship)

Nameservers: `ns1.nameslink.com` / `ns2.nameslink.com` (Spaceship).

| Type | Host | Target Value | Purpose |
|---|---|---|---|
| `A` | `@` | `216.24.57.1` | Apex → Render (301 to `www`) |
| `CNAME` | `www` | `ai-builder-api.onrender.com` | Landing, legal pages, admin, editor canvas (Laravel on Render) |
| `CNAME` | `api` | `ai-builder-api.onrender.com` | REST API (Laravel on Render) |

> Verified with `dig` on 2026-12-07. Render issues the SSL certificates for these custom domains.

### Scheduled jobs
- `.github/workflows/scheduled-draft-reminders.yml` runs daily at 10:00 UTC and sends `POST https://api.ai-landing-page.xyz/api/v1/cron/remind-drafts` with an `X-Cron-Secret` header.
- The value comes from the GitHub Actions repository secret `CRON_SECRET`, and must match the `CRON_SECRET` env var on Render. If either is missing, the endpoint returns 401.

---

## 5. How Everything Connects

### 1. User & Mobile App to Backend
- The mobile app (`ApiClient`) makes authenticated HTTPS calls to `https://api.ai-landing-page.xyz/api/v1`.
- Authentication is handled via **Laravel Sanctum** bearer tokens stored in secure local storage (`SessionManager`).

### 2. Mobile Editor to Renderer Canvas
- Inside the Flutter app, the editor embeds the web renderer via an interactive WebView loading `https://www.ai-landing-page.xyz/?editor=true` (`EditorController.rendererUrl`; `http://<host>:3000/?editor=true` when running against a local backend).
- Communication uses a two-way JavaScript bridge (`AndroidBridge` / `webkit.messageHandlers`):
  - Mobile app sends the updated `WebsiteDocument` JSON to the renderer.
  - Renderer renders pixel-perfect DOM in milliseconds without page refreshes.
  - When a user taps a section on the canvas, the renderer emits `SECTION_SELECTED` events back to Flutter to open the contextual property inspector.

### 3. AI Modification Flow
1. User types an edit instruction in the mobile app (e.g. *"Change color theme to emerald and rewrite headline"*).
2. Flutter forwards the request to `POST https://api.ai-landing-page.xyz/api/v1/ai/edit`.
3. Laravel's `StructuredAiEditor` merges the current document AST with the prompt and calls OpenRouter / Gemini.
4. The modified document is validated against the schema and returned to the client for immediate live preview with **Discard** and **Apply** controls.

### 4. File Upload & Media Flow
- Images and assets uploaded by users are sent to `/api/v1/media-assets`.
- Laravel stores them in the Neon Object Storage `assets` bucket using S3 path-style addressing.
- Returns a durable public/signed URL stored in the website document.

### 5. Website Publishing & Public CDN Delivery Flow
- When a user clicks **Publish** in the app or via `POST /api/v1/websites/{id}/publish`:
  1. `CloudflareHostingService` (despite the name, it writes to Neon S3, not Cloudflare) compiles the website document into standalone production HTML, CSS (`style.css`), and JavaScript (`main.js`).
  2. The compiled assets are uploaded to the persistent **Neon S3 Object Storage** (`assets` bucket) under `hosting/sites/{website_id}/live/` and versioned under `hosting/sites/{website_id}/deployments/{deployment_id}/`.
  3. The website's live status and subdomain routes are updated.
- When any visitor opens `https://api.ai-landing-page.xyz/sites/{subdomain}` or `https://api.ai-landing-page.xyz/{subdomain}`:
  1. `PublicSiteController` resolves the website model by slug or subdomain.
  2. It serves the compiled HTML/assets directly from Neon S3 with automatic `<base href>` injection for asset isolation, proper MIME types, and 1-hour public cache headers.
  3. Because files reside in Neon S3 rather than the container's ephemeral disk, published sites survive Render redeploys and restarts permanently.
