# AI Landing Page — Official Platform Links

This file contains all live production URLs, App Store & Google Play Console compliance links, admin endpoints, and repository references for **AI Landing Page** (LandingCraft AI).

---

## 📱 Google Play & Apple App Store Submission URLs

Use these links when filling out your store listings, **Data Safety** form, and **App Content** compliance sections:

| Requirement | Live URL | Purpose |
|---|---|---|
| **Privacy Policy URL** | https://www.ai-landing-page.xyz/privacy | Required by Google Play & App Store |
| **Account Deletion URL** | https://www.ai-landing-page.xyz/delete-account | Required by Google Play Data Safety policy |
| **Terms of Service URL** | https://www.ai-landing-page.xyz/terms | Legal agreement & acceptable use policy |
| **Marketing / Website URL** | https://www.ai-landing-page.xyz | Main store page website link |
| **Support / Contact Email** | `privacy@aibuilder.app` / `legal@aibuilder.app` | Developer contact info |

---

## 🔒 Legal & Compliance Pages

### 1. Privacy Policy
- **Primary URL:** https://www.ai-landing-page.xyz/privacy
- **Apex Domain:** https://ai-landing-page.xyz/privacy
- **Redirect Alias:** https://www.ai-landing-page.xyz/privacy-policy *(301 permanent redirect)*
- **Static Edge Fallback:** https://www.ai-landing-page.xyz/privacy.html

### 2. Account & Data Deletion
- **Primary URL:** https://www.ai-landing-page.xyz/delete-account
- **Apex Domain:** https://ai-landing-page.xyz/delete-account
- **Redirect Alias:** https://www.ai-landing-page.xyz/account-deletion *(301 permanent redirect)*
- **Static Edge Fallback:** https://www.ai-landing-page.xyz/delete-account.html

### 3. Terms of Service
- **Primary URL:** https://www.ai-landing-page.xyz/terms
- **Apex Domain:** https://ai-landing-page.xyz/terms
- **Redirect Alias:** https://www.ai-landing-page.xyz/terms-of-service *(301 permanent redirect)*
- **Static Edge Fallback:** https://www.ai-landing-page.xyz/terms.html

---

## 🌐 Main Application & Edge Hosting

- **Homepage & Web Canvas:** https://www.ai-landing-page.xyz
- **Editor Canvas (WebView):** https://www.ai-landing-page.xyz/canvas *(or `https://www.ai-landing-page.xyz/?editor=true`)*
- **User Published Websites (Path):** `https://www.ai-landing-page.xyz/sites/{subdomain}`
- **User Published Websites (Subdomain):** `https://{subdomain}.ai-landing-page.xyz`

---

## 🛠️ Developer & Admin Endpoints

- **Admin Portal Login:** https://www.ai-landing-page.xyz/admin/login
- **API Health Check:** https://api.ai-landing-page.xyz/api/v1/health *(also answers on `www`)*
- **Templates API:** https://api.ai-landing-page.xyz/api/v1/templates
- **Mobile Ad Network Crawlers:** https://www.ai-landing-page.xyz/app-ads.txt
- **Android App Links (Digital Asset Links):** https://www.ai-landing-page.xyz/.well-known/assetlinks.json

---

## 📦 Source Code & Hosting Infrastructure

- **GitHub Repository:** https://github.com/aymendouibi/ai-landing-page
- **Render Backend Host:** `ai-builder-api.onrender.com` (serves both `www.` and `api.ai-landing-page.xyz`)
- **Domain DNS:** Spaceship (`ns1/ns2.nameslink.com`)
- **Edge:** Render's Cloudflare-fronted edge (responses show `server: cloudflare`; there is no Cloudflare account for this domain)
- **Database & File Storage:** Neon (Postgres + S3 `assets` bucket, eu-central-1)
