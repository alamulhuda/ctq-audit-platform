# CTQ Audit Platform

A **CTQ Audit** web platform (RQC, TQC, and CTQ Document management) for footwear production lines — built as a unified **AdonisJS v6 (TypeScript) + PostgreSQL + Inertia 2 + Vue 3** monorepo.

## Core Modules

- **Auditor Dashboard (`/`, `/dashboard/*`)** — Interactive RQC Inline, TQC EOL, Master 50:50, Combined, Defect CTQ (USP), and Immediate Action views (read-only for `auditor`, full access for `admin`).
- **Mobile-First RQC Input (`/rqc/*`)** — Model picker, multi-area RQC inspection wizard, client-compressed defect and action-plan photo uploads, and inspection history for `roving` users (PWA-enabled).
- **CTQ Document Portal (`/ctq-documents/*`, `/d/*`)** — Per-model audit documents, assessment points, photo/file evidence, and QR Barcode access (authenticated with automatic post-login redirect to the scanned URL and per-model authorization).
- **Admin Panel (`/admin/*`)** — Master CTQ setup, articles, purchase orders, TQC production calendar, XLSX/CSV import & export (RQC & TQC), CTQ Document management, users & roles, dashboard settings, and in-app notifications (`shadcn-vue`).

## Tech Stack

- **Backend:** Node.js 22+, TypeScript 5.8, AdonisJS v6 (`@adonisjs/core`, `@adonisjs/lucid`, `@adonisjs/auth`, `@adonisjs/session`, `@adonisjs/shield`, `@vinejs/vine`)
- **Database:** PostgreSQL (`pg`)
- **Frontend:** Inertia 2 (`@inertiajs/vue3`) + Vue 3 (`<script setup>`) + Vite 6 + Tailwind CSS v3 + `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `@unovis/vue`)
- **Charts & Files:** ECharts (`vue-echarts`), ExcelJS, `csv-parse`, `qrcode`, `archiver`
- **Testing & Quality:** Japa (`@japa/runner`), ESLint, Prettier, TypeScript (`tsc --noEmit`)

## Getting Started

```bash
# 1. Install dependencies
npm install

# 2. Copy the environment file and configure PostgreSQL credentials
cp .env.example .env

# 3. Run database migrations
node ace migration:run

# 4. (Optional) Seed demo data / initial admin account
node ace db:seed

# 5. Start the development server (AdonisJS + Vite HMR)
npm run dev
```

## Available Scripts

```bash
npm run dev              # Development server + Vite HMR
npm run build            # Production build (TypeScript + Vite assets)
npm run start            # Start the production build
npm run test             # Run the test suite (Japa)
npm run typecheck        # Run TypeScript type checking (tsc --noEmit)
npm run lint             # Run ESLint
npm run format           # Format code with Prettier
npm run tunnel           # Expose local demo via Cloudflare Tunnel
npm run tunnel:tailscale # Expose local demo via Tailscale Funnel
```

## User Roles (RBAC)

- **`admin`**: Full access to the `/admin` panel, auditor dashboard, CTQ Document portal, and RQC entry on behalf of roving inspectors.
- **`document`**: Manages CTQ Documents under `/admin/ctq-documents` and views the `/ctq-documents` portal.
- **`auditor`**: Read-only access to the dashboard and/or CTQ Documents based on access flags (`can_access_dashboard`, `can_access_documents`) and model restrictions (`model_user`).
- **`roving`**: Restricted to RQC input and own history under `/rqc` for admin-assigned models (`model_user`).

## Documentation

See the [docs/](docs/README.md) folder for the PRD, database schema, and design plans, as well as [AGENTS.md](AGENTS.md) for code conventions and domain rules.
