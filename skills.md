# ZA-PharmaCare — Project Skills & Architecture Blueprint

> **Living Document:** This file defines the complete structure, architecture, database schema, security model, and features of **ZA-PharmaCare**. It is automatically kept in sync via `AGENTS.md` (AI workflow rule), `.agents/skills/update-project-skills/SKILL.md`, and `scripts/sync_skills.ps1` (also wired to `.git/hooks/pre-commit`).

---

## 1. Project Overview

**ZA-PharmaCare** is a PHP Pharmacy Management & Point-of-Sale (POS) web application tailored for Pakistani pharmacies. MySQL/InnoDB is the primary store for operational data; generated CSV reports remain available for Excel. It supports PKR billing, batch & expiry tracking, role-based access for Admin, POS Manager, and Inventory Manager, a developer-protected credential lock, and admin-triggered GitHub Release updates. PHP `pdo_mysql` and `zip` are required for normal application use; `curl` is required only for update checks/downloads.

### Tech Stack & Offline Assets
- **Backend:** Procedural PHP 8+ with prepared statements, RBAC, and `MysqlBackedPDO` in `includes/mysql_database.php`.
- **Database:** MySQL/InnoDB stores the 16 operational tables. The database connection is configured with `ZA_DB_*` environment variables; schema version 1 is initialized by `MysqlBackedPDO`. A request-wide lock at `database/.database.lock` is retained, and stock-changing operations use PDO transactions plus MySQL `FOR UPDATE` row locks.
- **Excel reports:** `data/*.csv` files are derived, Excel-compatible reports, not the primary database. The Admin backup page can also export MySQL tables as CSV and restore a CSV-table ZIP into MySQL. Existing `database/*.csv` files are one-time migration sources; retain them until import verification and a full MySQL backup are complete.
- **Frontend Styling & UI:** Local offline assets in `assets/` (zero CDN dependency at runtime):
  - `assets/js/tailwind.min.js` — Tailwind CSS
  - `assets/fontawesome/css/all.min.css` & `assets/fontawesome/webfonts/fa-solid-900.woff2` — FontAwesome icons
  - `assets/js/sweetalert2.all.min.js` — SweetAlert2 toast notifications & confirmation modals
  - `assets/js/chart.umd.min.js` — Chart.js analytics charts (7-day / 30-day sales & category stock)
- **Design System:** Multi-Color Indigo & Crisp Alabaster SaaS theme pairing a Deep Midnight Indigo sidebar (`#1E1B4B`) with Electric Indigo (`#4F46E5`), Ocean Cyan (`#0E7490`), Warm Amber (`#B45309`), Emerald (`#059669`), Violet (`#7C3AED`), and Rose (`#E11D48`) module accents on Crisp Alabaster (`#F8FAFC`) surfaces (dark mode `#0F172A` / `#1E293B`), applied globally via [assets/css/theme.css](./assets/css/theme.css), [includes/layout_top.php](./includes/layout_top.php), [includes/layout_bottom.php](./includes/layout_bottom.php), and public/security pages. Typography pairs Outfit (headings), Geist (UI/body), and Geist Mono (currency `Rs.` & tabular figures) with local fallbacks.

---

## 2. Environment & Configuration (`config.php`)

Developer security keys and fresh-install bootstrap credentials are read from environment variables:
MySQL connection values are read from `$_ENV` first, with `getenv()` as a fallback for PHP configurations that do not populate `$_ENV`. Shared hosts without environment-variable configuration can use the ignored `database/db-config.php`; direct HTTP access to `database/` is denied.

| Env Variable | Default | Purpose |
| :--- | :--- | :--- |
| `ZA_DB_HOST` | none | MySQL hostname; required |
| `ZA_DB_NAME` | none | Existing MySQL database name; required |
| `ZA_DB_USER` | none | MySQL username; required |
| `ZA_DB_PASSWORD` | `""` | MySQL password; can be empty for a local XAMPP root account |
| `ZA_DB_PORT` | `3306` | MySQL server port |
| `ZA_ADMIN_PASSWORD` | `""` | Optional bootstrap password for the first `admin` account on a fresh MySQL database; no default credential is created if unset |
| `ZA_DEV_EMAIL` | `za.software.solutions1326@gmail.com` | Developer email for security lock alerts (`@mail`) |
| `ZA_DEV_PHONE` | `03103932884` | Developer WhatsApp number for `locked.php` approval link |
| `ZA_DEV_MASTER_KEY` | `""` | Optional developer master unlock key checked on `locked.php`; set this in the deployment environment |
| `ZA_DEV_WEBHOOK_URL` | `""` | Optional webhook URL (`{MSG}` placeholder) for lock notifications |

`DEV_NAME` and `DEV_COMPANY` in `config.php` define fixed developer identity. The configured `pharmacy_settings.pharmacy_name` is the dynamic pharmacy brand displayed throughout the application, including page headings, dashboard branding, installer, welcome screen, and backups.

### Fresh Installation & Legal Pages
- A database is treated as uninstalled until `database/.installed` exists or an existing user account is present.
- `install.php` is the exclusive fresh-install route. It validates PHP/PDO MySQL/ZIP requirements, creates the first Admin account, configures pharmacy details, requires both legal acceptance checks, writes a restricted JSON marker, and redirects to sign-in.
- `terms.php` contains the standalone public **Terms & Conditions** page linked from `login.php` and `install.php`. `privacy.php` contains the standalone signed-in **Privacy Policy** page using the shared sidebar layout (`includes/layout_top.php` / `includes/layout_bottom.php`) and linked in the sidebar, mobile menu, and quick page search. `legal.php` remains as a redirect to `terms.php` (or `privacy.php` with `?section=privacy`).
- Successful sign-in redirects to the protected `welcome.php` branded welcome screen, which forwards to the dashboard after 2 seconds. `developer.php` is a signed-in profile page with the developer contact details and skills demonstrated by this software.

---

## 3. Core Architecture & Subsystems

### A. Authentication & Role-Based Access Control (RBAC)
- **Session-based auth:** Managed in `config.php` (`$_SESSION['user_id']`, `$_SESSION['user_name']`, `$_SESSION['username']`, `$_SESSION['role']`).
- **Case-insensitive usernames:** MySQL tables use `utf8mb4_unicode_ci`; login and username uniqueness are case-insensitive.
- **Roles:**
  - `Admin` (**Full Access**): Full access to all application pages and management actions.
  - `POS Manager`: Dashboard (`index.php`) and POS (`pos.php`) only; can complete sales using `api_checkout.php`.
  - `Inventory Manager`: Dashboard (`index.php`), Inventory (`inventory.php`), Manufacturer Management (`manufacturers.php`), and the dedicated Restock subpage (`restock.php`); can manage medicines and manufacturers.
  - Existing `Staff` accounts are migrated to `POS Manager` at startup so legacy users receive only the POS role's permitted access.
- **Guard Helpers in `config.php`:**
  - `requireLogin()` — Runs `checkSystemLock($pdo)`, enforces `$_SESSION['user_id']`, and refreshes the current role from the database so changed/deleted accounts lose access on their next request.
  - `requireRole($roles)` — Enforces one or more allowed roles after login.
  - `isAdmin()` — Returns `true` if `$_SESSION['role'] === 'Admin'`.
  - `isPosManager()` / `isInventoryManager()` — Check the manager roles; `canManageInventory()` permits Admin and Inventory Manager inventory writes.
  - `requireAdmin()` — Restricts access to `Admin`.
  - `e($str)` — XSS output escaping (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).

### B. Developer Security Lock System
- Protects against unauthorized Admin credential changes or Admin account creation/promotion.
- **Triggers (`triggerSecurityLock($pdo, $reason)`):**
  1. Admin updates their own `username` or `password` in `settings.php` (`action=update_profile`).
  2. Admin creates a new `Admin` user in `settings.php` (`action=add_user`).
  3. Admin assigns the `Admin` role to a user in `settings.php` (`action=update_role`).
  4. Admin changes their own password or resets another Admin user's password in `settings.php`.
- **Behavior:**
  - Generates an 8-char hex `unlock_token`, sets `system_security.is_locked = 1`, logs `SECURITY_LOCK` in `security_logs`, sends email/webhook if configured, and redirects to `locked.php`.
  - `checkSystemLock($pdo)` blocks all pages (except `locked.php` and `unlock.php`), and `api_checkout.php` rejects checkout requests when `is_locked = 1`.
  - **Unlock paths:** Enter `DEV_MASTER_KEY` or `unlock_token` on `locked.php` (`SECURITY_LOGS` -> `UNLOCKED`), or click the 1-click link `unlock.php?token=...` (`UNLOCKED_LINK`).

### C. Excel / CSV Auto-Sync Engine (`data/` folder)
- Automatically creates `data/` and `uploads/` folders on startup and writes UTF-8 BOM CSV files (MS Excel compatible) via `writeCsvFile()`:
  - `data/pos.csv` (`syncPosExcel`) — Itemized line items joined with `sales` (updated on checkout in `api_checkout.php` and sale deletion in `sales.php`).
  - `data/sales.csv` (`syncSalesExcel`) — Invoice summaries with returned medicines, refunded totals, paid/udhar breakdown, and net sales after refunds (updated on checkout, returns, and sale deletion).
  - `data/inventory.csv` (`syncInventoryExcel`) — `medicines` stock table including strength, manufacturer, batch, manufacturing/expiry dates, quantity, pricing, Rx, and cold-chain flags.
  - `data/settings.csv` (`syncSettingsExcel`) — Pharmacy branding & registered users list.
  - `data/customers.csv` (`syncCustomersExcel`) — Customer/patient profiles, chronic conditions, refill schedules, and `udhar_balance`.
  - `data/purchases.csv` (`syncPurchasesExcel`) — Supplier purchase GRNs and near-expiry supplier returns.
  - `data/udhar.csv` (`syncUdharExcel`) — Customer Udhar & Vasooli Khata transaction ledger.
  - `syncAllExcelFiles($pdo)` — Rebuilds all 7 report CSVs after a full database restore or manual sync in `backup.php`.

### D. MySQL Database (`includes/mysql_database.php`)
- `MysqlBackedPDO` connects to MySQL with `ZA_DB_HOST`, `ZA_DB_NAME`, `ZA_DB_USER`, `ZA_DB_PASSWORD`, and optional `ZA_DB_PORT`, falling back to the ignored `database/db-config.php` for shared hosting; it creates the 16 InnoDB application tables and tracks schema version in `za_schema_migrations`.
- The request-wide lock in `database/.database.lock` is preserved, and stock-changing paths retain transaction boundaries and `SELECT ... FOR UPDATE` row locks.
- `getTableNames()`, `exportTableCsv()`, and `restoreCsvTables()` preserve Admin table exports and ZIP restore. The seven business report files under `data/` continue to be regenerated from MySQL by `sync*Excel($pdo)`.
- `scripts/migrate_csv_to_mysql.php --confirm` imports existing `database/*.csv` files only into an empty MySQL database, verifies imported row counts, and leaves source CSV files untouched. Do not remove those source files until the import has been verified and a full backup is available. The `database/` folder remains denied direct HTTP access by `.htaccess`.

### E. Shared Checkout & Udhar Transaction (`config.php`)
- `medicineDisplayDetails()` and `medicineVariantGroupKey()` normalize product names and strengths consistently across Inventory, POS, and sale snapshots.
- `executeSaleTransaction($pdo, $items, $meta)` — Transaction engine used by `api_checkout.php` (POS), capturing the selected strength in the persisted medicine-name snapshot alongside `unit_cost`, `tax_amount`, `fbr_invoice_no`, `doctor_name`, `paid_amount`, and `udhar_amount`; it updates `customers.total_spent`/`udhar_balance` and logs `Udhar` entries in `udhar_transactions`. InnoDB transactions, row locks, and the request-wide lock serialize stock and balance changes.

### F. Stable GitHub Release Updater (`includes/updater.php`)
- `currentAppVersion()` reads the semantic version from `VERSION.txt`; `getLatestRelease($forceRefresh)` checks the public latest stable release in `jarwar1326-cmy/ZA-PharmaCare`, caching successful checks for six hours in the protected `database/.update-cache.json`.
- `settings.php?tab=updates` is Admin-only for checking/installing updates. Update POST actions require a session CSRF token. Downloaded release assets are restricted to HTTPS GitHub hosts; the ZIP is SHA-256 verified and checked for safe paths, file count, and expanded size before installation.
- The updater creates a code-only backup in `database/update-backups/` before replacing application PHP, `includes/`, `assets/`, and `VERSION.txt`. Release packages exclude `.env*`, `database/`, `data/`, `uploads/`, `scripts/`, and GitHub workflow files. Pharmacy records, report CSVs, uploads, and local environment configuration are never included in the package.
- `.github/workflows/release.yml` packages and attaches the application ZIP and checksum only after a stable GitHub Release is published. `scripts/package_release.py` requires the release tag to match `VERSION.txt`. The application remains usable offline; checking or installing requires internet access.

### G. Shared UI Layout, Quick Page Search & Responsive Navigation
- `includes/layout_top.php` renders the `<head>` (local Tailwind, FontAwesome, SweetAlert2, Chart.js, shared `assets/css/theme.css` and `assets/js/theme.js`), a `260px` Deep Midnight Indigo (`#1E1B4B`) sidebar (`#sidebar`) with `#2E296B` hover and Electric Indigo (`#4F46E5`) active pills; it collapses to a 76px icon rail on desktop and is hidden on mobile, where the bottom navigation provides page access. Privacy Policy (`privacy.php`) and Developer Profile appear in the sidebar before Settings for Admins. A pill-shaped hamburger toggle moves into the rail when collapsed on desktop. The layout constrains `<main id="pageContent">` to `max-w-7xl` with a sticky 64px top command bar (`#FFFFFF`), compact page title, 280px-max role-aware **Quick Page Search Bar** (`#quickPageSearch`, `Ctrl+K`), theme toggle, live clock (`#liveClock`), emerald online badge, and current-user photo/name pill dropdown. At mobile widths the header uses a compact single-row grid, expands search when focused, hides secondary status details on narrow screens, and reserves safe space above the fixed bottom navigation.
- `includes/layout_top.php` initializes SweetAlert2 with a close button and Escape dismissal for application alerts and confirmation dialogs. `includes/layout_bottom.php` closes `<main>`, renders the minimal centered 2-line **App Footer** (`.app-footer`: `About Developer` links to `developer.php`, `Software License` opens its modal, fixed `DEV_COMPANY | DEV_NAME` credit, WhatsApp `DEV_PHONE`, and copyright `<pharmacy_name>`), renders role-based mobile navigation featuring an elevated circular Dashboard action with a distinct violet idle state and blue selected/tap feedback plus blue tap feedback for other buttons, and a `More` upward menu; initializes sidebar/search/dropdown behaviors, closes the topmost custom modal on Escape, updates `#liveClock`, displays `$_SESSION['flash']` via SweetAlert2 toast, and shows a one-time post-login low-stock/expiry popup when `$_SESSION['show_stock_alert']` is set. Changing the pharmacy name in General Settings updates shared and page-specific branding.
- `assets/js/ajax-navigation.js` fetches same-origin PHP page links and standard GET/POST forms without a full reload, swaps only the server-rendered `#pageContent`, reinitializes page scripts, updates navigation/title state (including `sidebar-link-active` and mobile `More` active checks), supports browser Back/Forward, file uploads, and session flash messages, and falls back to normal navigation for downloads, authentication boundaries, and unavailable AJAX responses. `includes/layout_top.php` detects the `XMLHttpRequest` header and returns only the page fragment; `includes/layout_bottom.php` appends any flash metadata and skips the shared shell for fragment responses.
- `assets/js/theme.js` restores the saved light/dark mode from browser storage, updates accessible theme toggles, preserves the preference across pages, and updates Chart.js through its raw configuration so charts cannot block theme switching. `assets/css/theme.css` applies the Multi-Color Indigo & Crisp Alabaster palette across shared and public pages (`#F8FAFC` light canvas / `#0F172A` dark canvas, `#FFFFFF` / `#1E293B` tonal cards with `1px` `#CBD5E1` / `#334155` borders, multi-color `.box-*` top-accented panels, `16px` card / `12px` input / `9999px` pill button geometry, `120ms` state-change and `220ms` surface-enter motion, reduced-motion support, and white print styling); pages add the stylesheet modification time to its URL to avoid stale cached theme rules.
- `settings.php` presents role-aware Security, Users, Updates, and General tabs. Security edits the signed-in profile and opens a CSRF-protected password-change dialog that verifies the current password; Admin-only Users supports an animated Add User dialog and per-user password reset dialogs, with password confirmation, server-side role checks, and developer-lock verification for Admin password changes. Updates checks and installs stable GitHub Releases for Admins. The General tab shows current 30-day expiry and 7-day refill dashboard thresholds as read-only defaults.

---

## 4. Database Schema (MySQL/InnoDB)

The 16 application tables are declared by `MysqlBackedPDO::initializeSchema()` in `includes/mysql_database.php`; all use InnoDB and `utf8mb4_unicode_ci`. `za_schema_migrations` is internal schema-version metadata. MySQL is the only runtime source of truth; `data/*.csv` are generated reports, while legacy `database/*.csv` files are only retained as migration inputs until verified.

1. **`users`** — `id`, `name`, `username` (UNIQUE), `password` (bcrypt hash), `role` (`Admin` | `POS Manager` | `Inventory Manager`), `profile_image` (optional uploaded photo path), `created_at`
2. **`medicines`** — `id`, `name`, `generic_name`, `strength`, `manufacturer`, `category`, `batch_no`, `manufacturing_date`, `expiry_date`, `quantity`, `cost_price`, `selling_price`, `requires_rx`, `is_cold_chain`, `min_stock`, `created_at`
3. **`manufacturers`** — `id`, `company_name` (UNIQUE, case-insensitive), `contact_person`, `phone`, `email`, `website`, `address`, `city`, `license_no`, `notes`, `created_at`; legacy non-empty medicine manufacturer values are migrated into this catalog.
4. **`customers`** — `id`, `name`, `phone`, `city`, `address`, `allergies`, `chronic_condition`, `next_refill_date`, `notes`, `total_spent`, `udhar_balance`, `visits`, `created_at`
5. **`suppliers`** — `id`, `company_name`, `contact_person`, `phone`, `email`, `city`, `license_no`, `balance`, `created_at`
6. **`purchases`** — `id`, `supplier_id` (FK -> `suppliers.id`), `invoice_no`, `entry_type` (`Purchase` | `Return`), `total_amount`, `paid_amount`, `payment_status`, `notes`, `received_by`, `created_at`
7. **`purchase_items`** — `id`, `purchase_id` (FK -> `purchases.id` `ON DELETE CASCADE`), `medicine_id`, `medicine_name`, `batch_no`, `manufacturing_date`, `expiry_date`, `quantity`, `unit_cost`, `total_cost`
8. **`sales`** — `id`, `invoice_no` (UNIQUE, e.g. `ZA-YYMMDD-NNN`), `customer_id`, `customer_name`, `customer_phone`, `doctor_name`, `prescription_ref`, `subtotal`, `discount`, `tax_amount`, `total_amount`, `paid_amount`, `udhar_amount`, `payment_method`, `fbr_invoice_no`, `sold_by`, `created_at`
9. **`sale_items`** — `id`, `sale_id` (FK -> `sales.id` `ON DELETE CASCADE`), `medicine_id`, `medicine_name`, `quantity`, `unit_price`, `unit_cost`, `total_price`
10. **`sales_returns`** — `id`, `sale_id` (FK -> `sales.id` `ON DELETE CASCADE`), `invoice_no`, `medicine_id`, `medicine_name`, `quantity`, `refund_amount`, `reason`, `restocked`, `processed_by`, `created_at`
11. **`udhar_transactions`** — `id`, `customer_id` (FK -> `customers.id` `ON DELETE CASCADE`), `sale_id` (nullable), `txn_type` (`Udhar` | `Payment`), `amount`, `payment_method`, `note`, `recorded_by`, `created_at`
12. **`pharmacy_settings`** — `id` (`1`), `pharmacy_name`, `tagline`, `phone`, `address`, `license_no`, `fbr_pos_id`, `tax_rate`, `footer_email`, legacy `footer_credit` (retained for CSV compatibility; no longer used in the UI), `logo_path`
13. **`system_security`** — `id` (`1`), `is_locked`, `lock_reason`, `unlock_token`, `locked_at`
14. **`security_logs`** — `id`, `event_type`, `details`, `ip_address`, `created_at`
15. **`stock_alert_dismissals`** — `id`, `medicine_id`, `expiry_date`, `dismissed_by`, `created_at`; unique `(medicine_id, expiry_date)` keeps individually discarded expiry batches out of automatic alerts until the medicine expiry date changes.
16. **`medicine_order_requests`** — `id`, `medicine_name`, `generic_name`, `manufacturer`, `category`, `quantity`, `supplier_name`, `notes`, `status` (`Pending` | `Received`), `added_by`, `created_at`

---

## 5. Pages, APIs & Feature Modules

| File | Access | Key Responsibilities & Endpoints |
| :--- | :--- | :--- |
| `index.php` | `Admin`, `POS Manager`, `Inventory Manager` | Control Center Dashboard: Deep Midnight Indigo (`#1E1B4B` -> `#4F46E5`) hero banner, five multi-color top-accented tonal KPI cards (Electric Indigo Today's Sales & Profit, Rose Customer Udhar, Warm Amber Low Stock, Ocean Cyan Medicine Catalog, Violet Expiry & Chronic Refills Due) with matching animated hover/focus color tints and lift, strength-aware low-stock/expiry alerts, Indigo/Cyan/multi-color revenue and stock charts, recent invoices, role-aware Open POS and Manage Inventory pill shortcuts (Admin sees both); Admin dashboard displays a cached newer-release notice. |
| `pos.php` | `Admin`, `POS Manager` | POS Billing Terminal: uses a narrower medicine catalog with compact typography (clear full medicine names) and a wider Current Bill panel. Matching normalized medicine records are grouped into one product card; strength/batch selectors appear only when multiple variants exist, and selecting a variant updates its price, stock, expiry and Rx/cold-chain indicators. The bill also shows a strength/batch selector per line only when that product has multiple in-stock variants; switching selection updates the exact medicine record, unit price, stock limit and line total, while insufficient stock is rejected. Single-variant products do not show a selector. Add and bill quick-search put the selected exact variant in the bill; checkout charges the database price and deducts stock from that record. Strength-aware catalog search and the separate Current Bill quick-search remain available, as do per-item remove-from-bill control, strength-bearing sale item snapshots, Cash/Card/EasyPaisa/**Udhar** payment (with partial cash paid & remaining Udhar), PKR discount capped at subtotal and persisted in the sale record, customer selector with allergy alert, Doctor Name & Tax % calculation, checkout via `api_checkout.php`, full on-screen DRAP/FBR/Udhar/Cold-Chain receipt modal, and a separate 80mm monochrome thermal receipt for printing. |
| `restock.php` | `Admin`, `Inventory Manager` | Dedicated Inventory subpage for restocking: search medicines by name, generic formula, or strength in a live autocomplete list or choose directly from a synced dropdown selector, add quantity, and update batch, manufacturing, and expiry dates; syncs `inventory.csv`. |
| `low_stock.php` | `Admin`, `Inventory Manager` | Low / New Stock alert workspace: automatically derives low-stock and 30-day expiry records from `medicines`, shows medicine strengths, lets staff discard a medicine expiry record, add and track new-medicine supplier requests, filter Print/CSV/PDF output, and confirms supplier receipt. Restocked medicines disappear from the low-stock section automatically. |
| `api_checkout.php` | `Admin`, `POS Manager` (JSON) | Transactional Checkout API: Validates system lock, session, and current database role; delegates to `executeSaleTransaction($pdo, ...)` (supporting Udhar credit) and returns JSON receipt payload. |
| `inventory.php` | `Admin`, `Inventory Manager` | Medicine Inventory: displays each normalized product once; a compact strength/batch selector with prices appears only when multiple variants exist and changing it updates that variant's stock, dates, and selling price. Single-variant products show the strength without a dropdown, and the Selling Price column shows the selected strength's exact price. Every row provides a View details dialog; Admin and Inventory Manager also have working Edit and confirmed Delete actions for the selected strength/batch, with validated record IDs and explicit not-found feedback. Add/Edit forms and confirmed deletes use normal POST navigation rather than AJAX; inventory action handlers, including Add Strength and modal close, are explicitly exposed for dynamic page navigation. Editing preserves nullable manufacturing dates for existing records. Add Medicine captures shared product details once and supports multiple strengths, each with its own batch, manufacturing/expiry dates, stock, cost/selling prices, and minimum stock; each strength remains a separate stock record for safe POS checkout. Brand names are normalized and checked for duplicates before manual add/import and when renaming a product; duplicate brands are rejected with a flash alert, while generic names may be shared across different brands and multiple strength variants for the same product remain supported. Search covers every strength and batch; category and stock filters apply to the selected variant. Admin and Inventory Manager POST actions: `add`, `edit`, `delete`, and `import`; edit updates the selected strength and shared product details, with separate `Save Medicine` and `Update Medicine` button labels. `GET ?download=template` downloads the blank Excel-compatible CSV template. Spreadsheet imports (max 10 MB) support CSV, XLS, XLSX, XLSM, XLSX/XLTM templates, ODS, SLK, and Gnumeric; flexible header aliases are detected anywhere in the first 30 rows, missing optional fields receive safe defaults, unknown manufacturers are added automatically, and every row is validated before a single all-or-nothing transaction. Successful changes sync `inventory.csv`. Rx/cold-chain flags remain stored for POS handling. Restocking is handled by `restock.php`. |
| `manufacturers.php` | `Admin`, `Inventory Manager` | Manufacturer Management: add/edit contact, phone, email, website, address, city, license and notes; search manufacturers, view their linked medicine/strength/stock list, and delete only manufacturers with no linked medicines. Renaming a manufacturer updates linked medicine records and syncs `inventory.csv`; new manufacturers immediately appear in medicine entry and CSV import validation. |
| `customers.php` | `Admin` | Customer Management & Udhar Khata: Overview header with date badge, 2 tonal KPI cards (`Total Customers` amber & `Total Outstanding Debt` rose), search + sort (`Name A-Z`, `Highest Debt`, `Udhar Pending Only`, `Refill Due`, `Newest`), `Print / Save PDF`, `Add Udhar`, `Add Customer`, Midnight Indigo table header (`SR #`, `Customer Name`, `Contact Info`, `Address`, `Outstanding Debt`, `Actions` with Vasooli, outstanding Udhar Details (pending POS invoices and saved medicine/syrup line-items plus manual/opening entries), `Del Udhar`, Khata Ledger modal & WhatsApp reminder), `POST action=udhar_entry` (manual Udhar optionally records medicine/syrup details in the transaction note; when `Payment` / Vasooli is recorded, settles pending POS Udhar invoices or creates a paid `ZA-VAS-...` invoice so it automatically appears in `sales.php`; balance clamping uses MySQL scalar `GREATEST()`), `POST action=delete_udhar_txn` (deletes individual Udhar/Vasooli entries and reverses linked balances/unpaid POS sales), `POST action=clear_udhar` (deletes a customer's full Udhar record/unpaid POS sales), `GET ?ajax_udhar_details=<customer_id>` loads outstanding invoices and sale-item snapshots; `GET ?ajax_ledger=<customer_id>` loads the transaction ledger; syncs `customers.csv`, `udhar.csv`, `sales.csv`, and `pos.csv`. |
| `purchases.php` | `Admin` | Suppliers, Purchase GRN & Returns: Distributor ledger with searchable/editable supplier profiles, email/contact/city/license, order count and recorded purchase totals, plus balance payments; Stock Receiving (`Purchase` updates qty/batch/manufacturing/expiry/cost), Near-Expiry Supplier Returns (`Return` deducts stock + credits balance), 60-day near-expiry candidates, syncs `purchases.csv` & `inventory.csv`. |
| `sales.php` | `Admin` | Sales History & Returns: shows paid invoices only (`COALESCE(s.udhar_amount, 0) = 0`; unpaid Udhar bills stay exclusively in `customers.php` until collected via Vasooli), exact-date filter, net totals after refunds, compact separate Product, Strength (saved from `medicines.strength` or strength-bearing `sale_items.medicine_name` pill badge), Amount, Quantity, and persisted Discount columns for itemized sales; each product's saved name includes the sold strength, unchanged if inventory details are later edited. Includes returned status on rows/invoices, filtered CSV export and print-to-PDF, `GET ?ajax_id=<id>` return-aware receipt loader, `POST action=return_sale` (partial/full refund with optional inventory restock), `POST action=delete_sale` and bulk `POST action=delete_selected` (`Delete Selected` toolbar button + per-row `Delete` buttons with white hover text; restores stock for real medicines while safely skipping synthetic `Udhar Vasooli` `medicine_id <= 0` items). Sales and inventory table rows use soft indigo hover (`#EEF2FF`) in light mode and `#334155` hover in dark mode; payment labels remain readable. |
| `reports.php` | `Admin` | Reports, Profit & Closing: period filter (`today`, `7days`, `30days`, `all`) or exact sales date (`?date=YYYY-MM-DD`), Gross Profit & Margin %, COGS, Returns, Cash/Card/EasyPaisa closing breakdown, Top Selling Medicines, filtered CSV export (`?export=1`), print-to-PDF, charts & stock finder. |
| `backup.php` | `Admin` | CSV Database & Excel Data: `GET ?action=download_database` downloads all 16 canonical table CSVs in a ZIP; `POST action=restore_database` restores a full ZIP and accepts legacy archives without `manufacturers.csv`, migrating existing manufacturer names; `GET ?download_table=<table>` downloads a canonical table; `GET ?download_csv=pos\|sales\|inventory\|settings\|customers\|purchases\|udhar` downloads derived reports; `POST action=sync_excel` refreshes reports; security audit logs. |
| `settings.php` | All signed-in roles for own profile; `Admin` for management | Four tabs: Security (`?tab=security`) edits own profile and changes own password in a CSRF-protected dialog after verifying the current password; Users (`?tab=users`) lets Admin upload/update photos, create accounts in an animated details form, reset another user's password in a dialog, update roles, and delete users. `add_user` and `change_user_password` require Admin and a valid session CSRF token; Admin password changes retain the security lock trigger. Updates (`?tab=updates`) checks/installs stable GitHub Releases using CSRF-protected actions; General (`?tab=general`, legacy `?tab=branding`) manages pharmacy info, DRAP license, FBR POS ID, tax %, `footer_email`, and logo. The developer/owner footer-credit field is removed (legacy CSV column is preserved). |
| `includes/updater.php` | Included by dashboard/settings | Reads local semantic version, checks/caches public release metadata, validates GitHub asset URLs, verifies SHA-256 and safe ZIP paths, creates a protected code backup, and installs application files without touching local pharmacy data. |
| `.github/workflows/release.yml` | GitHub Actions | On stable release publication, verifies the tag against `VERSION.txt` and attaches `za-pharmacare-update.zip` plus its `.sha256` checksum. |
| `scripts/package_release.py` | Developer/GitHub Actions | Builds an application-only update ZIP; excludes runtime data, uploads, environment files, and development scripts. |
| `login.php` | `Public` | Responsive full-screen sign-in matching the supplied split showcase design: Deep Midnight Indigo brand panel with a locally stored pharmacy illustration and live pharmacy branding (shown on top on mobile widths `<=760px`), plus a centered Crisp Alabaster login panel (shown below on mobile); includes animated entrance, image hover, focus, and button feedback with reduced-motion support, persistent light/dark mode, and light/dark-safe legal consent. Requires acceptance of Terms & Conditions (`terms.php`) before authenticating (server-side enforced) and shows only the Terms & Conditions link. Includes lock check, optional `ZA_ADMIN_PASSWORD` bootstrap, case-insensitive username lookup, `password_verify()` login, sets the post-login stock-alert session flag, and redirects to `welcome.php`. |
| `logout.php` | `Public` | Destroys PHP session and redirects to `login.php`. |
| `locked.php` | `Public` | Security Lock screen with persistent light/dark mode toggle, lock reason/time, WhatsApp notify link (`DEV_PHONE`), and Master Key / Approval Code unlock form. |
| `unlock.php` | `Public` | 1-click Developer unlock endpoint (`GET ?token=...`) with persistent light/dark mode toggle. |
| `install.php` | `Public; fresh database only` | First-run installation wizard: server requirements, pharmacy branding/address/license, first Admin account, Terms & Privacy acceptance, installation marker. |
| `legal.php` | `Public` | Legacy redirect helper that forwards to `terms.php` (or `privacy.php` when `?section=privacy`). |
| `terms.php` | `Public` | Standalone Terms & Conditions page with Multi-Color Indigo hero header, categorized cards, dark mode toggle, and return button to `login.php` / `install.php`. |
| `privacy.php` | `Signed-in roles` | Standalone Privacy Policy page rendered inside the shared sidebar layout (`includes/layout_top.php` / `includes/layout_bottom.php`) with categorized data-protection cards. |
| `welcome.php` | `Signed-in roles` | Displays a compact Deep Midnight Indigo to Electric Indigo branded welcome splash with the pharmacy name, signed-in user, and 2-second progress indicator before redirecting to the dashboard. |
| `developer.php` | `Signed-in roles` | Developer profile for ZA Software Solutions / Zohaib Aslam with glowing indigo gradient hero, rounded portrait & verified badge, WhatsApp/Email quick-action pills, contact cards, highlight badges, and multi-color skills grid; linked in the footer, sidebar, and quick page search. |

---

## 6. Auto-Synchronized Project Structure & Symbols

<!-- AUTO-STRUCTURE:START -->
_Last synced automatically by `scripts/sync_skills.ps1` on `2026-12-23 11:09:08`._

### Directory Tree
```text
ZA-PharmaCare/
├── .agents/
│   └── skills/
│       └── update-project-skills/
│           └── SKILL.md
├── .github/
│   └── workflows/
│       ├── main.yml
│       └── release.yml
├── assets/
│   ├── css/
│   │   └── theme.css
│   ├── fontawesome/
│   │   ├── css/
│   │   │   └── all.min.css
│   │   └── webfonts/
│   │       └── fa-solid-900.woff2
│   ├── images/
│   │   ├── developer-zohaib-aslam.png
│   │   └── login-pharmacy-illustration.png
│   └── js/
│       ├── ajax-navigation.js
│       ├── chart.umd.min.js
│       ├── sweetalert2.all.min.js
│       ├── tailwind.min.js
│       └── theme.js
├── includes/
│   ├── layout_bottom.php
│   ├── layout_top.php
│   ├── mysql_database.php
│   └── updater.php
├── scripts/
│   ├── migrate_csv_to_mysql.php
│   ├── package_release.py
│   └── sync_skills.ps1
├── .gitignore
├── AGENTS.md
├── api_checkout.php
├── backup.php
├── composer.json
├── composer.lock
├── config.php
├── customers.php
├── developer.php
├── index.php
├── install.php
├── inventory.php
├── legal.php
├── locked.php
├── login.php
├── logout.php
├── low_stock.php
├── manufacturers.php
├── pos.php
├── privacy.php
├── purchases.php
├── README.md
├── reports.php
├── restock.php
├── sales.php
├── settings.php
├── skills.md
├── terms.php
├── unlock.php
├── VERSION.txt
├── welcome.php
└── za_pharmacare_mobile_design_system.md
```

### Discovered PHP Routes & Actions
| File | Auth Guard | Page Title | POST Actions / GET Params |
| :--- | :--- | :--- | :--- |
| `api_checkout.php` | `JSON Session + Lock` | `-` | JSON `POST` (`items`, `customer_name`, `payment_method`, `discount`) |
| `backup.php` | `requireAdmin()` | `MySQL Backup & Excel Data` | POST: `sync_excel`, `restore_database`; GET: `download_csv`, `download_table`, `action` |
| `config.php` | `Core Bootstrap` | `-` | - |
| `customers.php` | `requireAdmin()` | `Customer Management` | POST: `add`, `edit`, `udhar_entry`, `delete_udhar_txn`, `clear_udhar`, `delete`; GET: `ajax_udhar_details`, `ajax_ledger`, `filter` |
| `database/db-config.example.php` | `Public` | `-` | - |
| `developer.php` | `requireLogin()` | `Developer Profile` | - |
| `includes/layout_bottom.php` | `Partial` | `-` | - |
| `includes/layout_top.php` | `Partial` | `-` | - |
| `includes/mysql_database.php` | `Partial` | `-` | - |
| `includes/updater.php` | `Partial` | `-` | - |
| `index.php` | `requireRole()` | `Dashboard` | - |
| `install.php` | `Public` | `-` | POST (`csrf`, `pharmacy_name`, `tagline`, `phone`, `address`, `license_no`, `admin_name`, `username`, `password`, `password_confirm`, `accept_terms`, `accept_privacy`) |
| `inventory.php` | `requireRole()` | `Medicine Inventory` | POST: `import`, `edit`, `add`, `delete`; GET: `download` |
| `legal.php` | `Public` | `-` | GET: `section` |
| `locked.php` | `Public` | `-` | POST (`approval_code`) |
| `login.php` | `Public` | `-` | POST (`accept_legal`, `username`, `password`) |
| `logout.php` | `Public` | `-` | - |
| `low_stock.php` | `requireRole()` | `Low / New Stock` | POST: `dismiss_expiry`, `add_order`, `mark_received`, `delete_order` |
| `manufacturers.php` | `requireRole()` | `Manufacturer Management` | POST: `add`, `edit`, `delete` |
| `pos.php` | `requireRole()` | `POS / Billing Terminal` | - |
| `privacy.php` | `requireLogin()` | `Privacy Policy` | - |
| `purchases.php` | `requireAdmin()` | `Suppliers, Purchase GRN & Returns` | POST: `add_supplier`, `edit_supplier`, `pay_supplier`, `add_purchase` |
| `reports.php` | `requireAdmin()` | `Financial Reports` | GET: `date`, `period`, `export` |
| `restock.php` | `requireRole()` | `Restock Inventory` | POST (`medicine_id`, `add_qty`, `batch_no`, `manufacturing_date`, `expiry_date`) |
| `sales.php` | `requireAdmin()` | `Sales History & Transaction Log` | POST: `delete_sale`, `delete_selected`, `return_sale`; GET: `ajax_id`, `date`, `period`, `export` |
| `scripts/migrate_csv_to_mysql.php` | `Public` | `-` | - |
| `settings.php` | `requireAdmin()` | `-` | POST: `update_own_password`, `check_updates`, `update_profile`, `update_branding`, `update_user_photo`, `add_user`, `change_user_password`, `update_role`, `delete_user`; GET: `tab` |
| `terms.php` | `Public` | `-` | - |
| `unlock.php` | `Public` | `-` | GET: `token` |
| `vendor/autoload.php` | `Public` | `-` | - |
| `vendor/composer/autoload_classmap.php` | `Public` | `-` | - |
| `vendor/composer/autoload_files.php` | `Public` | `-` | - |
| `vendor/composer/autoload_namespaces.php` | `Public` | `-` | - |
| `vendor/composer/autoload_psr4.php` | `Public` | `-` | - |
| `vendor/composer/autoload_real.php` | `Public` | `-` | - |
| `vendor/composer/autoload_static.php` | `Public` | `-` | - |
| `vendor/composer/ClassLoader.php` | `Public` | `-` | - |
| `vendor/composer/installed.php` | `Public` | `-` | - |
| `vendor/composer/InstalledVersions.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchAllResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchAllStrictGroupsResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchAllWithOffsetsResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchStrictGroupsResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/MatchWithOffsetsResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PcreException.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/InvalidRegexPatternRule.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/PregMatchFlags.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/PregMatchParameterOutTypeExtension.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/PregMatchTypeSpecifyingExtension.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/PregReplaceCallbackClosureTypeExtension.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/PHPStan/UnsafeStrictGroupsCallRule.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/Preg.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/Regex.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/ReplaceResult.php` | `Public` | `-` | - |
| `vendor/composer/pcre/src/UnexpectedNullMatchException.php` | `Public` | `-` | - |
| `vendor/composer/platform_check.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.autoload.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.autoload-legacy.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.composer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.func.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.includes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.kses.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.path.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier.safe-includes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Arborize.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrCollections.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Clone.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/AlphaValue.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Background.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/BackgroundPosition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Border.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Color.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Composite.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/DenyElementDecorator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Filter.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Font.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/FontFamily.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Ident.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/ImportantDecorator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Length.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/ListStyle.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Multiple.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Number.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Percentage.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/Ratio.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/TextDecoration.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/CSS/URI.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Enum.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Bool.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Class.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Color.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/ContentEditable.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/FrameTarget.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/ID.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Length.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/LinkTypes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/MultiLength.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Nmtokens.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/HTML/Pixels.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Integer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Lang.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Switch.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/Text.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI/Email.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI/Email/SimpleCheck.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI/Host.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI/IPv4.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrDef/URI/IPv6.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Background.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/BdoDir.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/BgColor.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/BoolToCSS.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Border.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/EnumToCSS.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/ImgRequired.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/ImgSpace.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Input.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Lang.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Length.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Name.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/NameSync.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Nofollow.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/SafeEmbed.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/SafeObject.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/SafeParam.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/ScriptRequired.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/TargetBlank.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/TargetNoopener.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/TargetNoreferrer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTransform/Textarea.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrTypes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/AttrValidator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Bootstrap.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Chameleon.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Custom.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Empty.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/List.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Optional.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Required.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/StrictBlockquote.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ChildDef/Table.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Config.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Builder/ConfigSchema.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Builder/Xml.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Exception.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Interchange.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Interchange/Directive.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Interchange/Id.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/InterchangeBuilder.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/Validator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ConfigSchema/ValidatorAtom.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ContentSets.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Context.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/CSSDefinition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Definition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Decorator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Decorator/Cleanup.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Decorator/Memory.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Null.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCache/Serializer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DefinitionCacheFactory.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Doctype.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/DoctypeRegistry.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ElementDef.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Encoder.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/EntityLookup.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/EntityParser.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ErrorCollector.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/ErrorStruct.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Exception.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Filter.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Filter/ExtractStyleBlocks.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Filter/YouTube.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Generator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLDefinition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Bdo.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/CommonAttributes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Edit.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Forms.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Hypertext.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Iframe.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Image.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Legacy.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/List.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Name.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Nofollow.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/NonXMLCommonAttributes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Object.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Presentation.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Proprietary.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Ruby.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/SafeEmbed.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/SafeObject.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/SafeScripting.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Scripting.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/StyleAttribute.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tables.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Target.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/TargetBlank.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/TargetNoopener.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/TargetNoreferrer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Text.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/Name.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/Proprietary.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/Strict.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/Transitional.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/XHTML.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/Tidy/XHTMLAndHTML4.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModule/XMLCommonAttributes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/HTMLModuleManager.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/IDAccumulator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/AutoParagraph.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/DisplayLinkURI.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/Linkify.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/PurifierLinkify.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/RemoveEmpty.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/RemoveSpansWithoutAttributes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Injector/SafeObject.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Language.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Language/messages/en.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/LanguageFactory.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Length.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Lexer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Lexer/DirectLex.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Lexer/DOMLex.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Lexer/PH5P.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Node.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Node/Comment.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Node/Element.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Node/Text.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/PercentEncoder.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Printer.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Printer/ConfigForm.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Printer/CSSDefinition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Printer/HTMLDefinition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/PropertyList.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/PropertyListIterator.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Queue.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/Composite.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/Core.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/FixNesting.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/MakeWellFormed.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/RemoveForeignElements.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Strategy/ValidateAttributes.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/StringHash.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/StringHashParser.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/TagTransform.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/TagTransform/Font.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/TagTransform/Simple.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/Comment.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/Empty.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/End.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/Start.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/Tag.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Token/Text.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/TokenFactory.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/UnitConverter.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URI.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIDefinition.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/DisableExternal.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/DisableExternalResources.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/DisableResources.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/HostBlacklist.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/MakeAbsolute.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/Munge.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIFilter/SafeIframe.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIParser.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/data.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/file.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/ftp.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/http.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/https.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/mailto.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/news.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/nntp.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URIScheme/tel.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/URISchemeRegistry.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/VarParser.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/VarParser/Flexible.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/VarParser/Native.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/VarParserException.php` | `Public` | `-` | - |
| `vendor/ezyang/htmlpurifier/library/HTMLPurifier/Zipper.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/.php-cs-fixer.dist.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Bigint.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/DeflateStream.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/EncodingException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/FileNotFoundException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/FileNotReadableException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/IncompatibleOptionsException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/OverflowException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Exception/StreamNotReadableException.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/File.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Option/Archive.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Option/File.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Option/Method.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Option/Version.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/Stream.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/src/ZipStream.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/test/BigintTest.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/test/bootstrap.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/test/bug/BugHonorFileTimeTest.php` | `Public` | `-` | - |
| `vendor/maennchen/zipstream-php/test/ZipStreamTest.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/classes/src/Complex.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/classes/src/Exception.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/classes/src/Functions.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/classes/src/Operations.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/examples/complexTest.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/examples/testFunctions.php` | `Public` | `-` | - |
| `vendor/markbaker/complex/examples/testOperations.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/buildPhar.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Builder.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Decomposition/Decomposition.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Decomposition/LU.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Decomposition/QR.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Div0Exception.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Exception.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Functions.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Matrix.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operations.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/Addition.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/DirectSum.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/Division.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/Multiplication.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/Operator.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/classes/src/Operators/Subtraction.php` | `Public` | `-` | - |
| `vendor/markbaker/matrix/examples/test.php` | `Public` | `-` | - |
| `vendor/myclabs/php-enum/src/Enum.php` | `Public` | `-` | - |
| `vendor/myclabs/php-enum/src/PHPUnit/Comparator.php` | `Public` | `-` | - |
| `vendor/myclabs/php-enum/stubs/Stringable.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/ArrayEnabled.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/BinaryComparison.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Calculation.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Category.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DatabaseAbstract.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DAverage.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DCount.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DCountA.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DGet.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DMax.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DMin.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DProduct.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DStDev.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DStDevP.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DSum.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DVar.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Database/DVarP.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTime.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Constants.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Current.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Date.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/DateParts.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/DateValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Days.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Days360.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Difference.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Helpers.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Month.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/NetworkDays.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Time.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/TimeParts.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/TimeValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/Week.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/WorkDay.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/DateTimeExcel/YearFrac.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/ArrayArgumentHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/ArrayArgumentProcessor.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/BranchPruner.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/CyclicReferenceStack.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/FormattedNumber.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/Logger.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/Operands/Operand.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engine/Operands/StructuredReference.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/BesselI.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/BesselJ.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/BesselK.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/BesselY.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/BitWise.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/Compare.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/Complex.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ComplexFunctions.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ComplexOperations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/Constants.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertBinary.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertDecimal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertHex.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertOctal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ConvertUOM.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/EngineeringValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/Erf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Engineering/ErfC.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Exception.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/ExceptionHandler.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Amortization.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/CashFlowValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Constant/Periodic.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Constant/Periodic/Cumulative.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Constant/Periodic/Interest.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Constant/Periodic/InterestAndPrincipal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Constant/Periodic/Payments.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Single.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Variable/NonPeriodic.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/CashFlow/Variable/Periodic.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Constants.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Coupons.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Depreciation.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Dollar.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/FinancialValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Helpers.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/InterestRate.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Securities/AccruedInterest.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Securities/Price.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Securities/Rates.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Securities/SecurityValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/Securities/Yields.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Financial/TreasuryBill.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/FormulaParser.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/FormulaToken.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Functions.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Information/ErrorValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Information/ExcelError.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Information/Value.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Internal/MakeMatrix.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Internal/WildcardMatch.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Logical.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Logical/Boolean.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Logical/Conditional.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Logical/Operations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Address.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/ExcelMatch.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Filter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Formula.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Helpers.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/HLookup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Hyperlink.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Indirect.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Lookup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/LookupBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/LookupRefValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Matrix.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Offset.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/RowColumnInformation.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Selection.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Sort.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/Unique.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/LookupRef/VLookup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Absolute.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Angle.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Arabic.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Base.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Ceiling.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Combinations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Exp.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Factorial.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Floor.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Gcd.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Helpers.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/IntClass.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Lcm.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Logarithms.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/MatrixFunctions.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Operations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Random.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Roman.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Round.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/SeriesSum.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Sign.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Sqrt.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Subtotal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Sum.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/SumSquares.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Cosecant.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Cosine.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Cotangent.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Secant.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Sine.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trig/Tangent.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/MathTrig/Trunc.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/AggregateBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Averages.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Averages/Mean.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Conditional.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Confidence.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Counts.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Deviations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Beta.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Binomial.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/ChiSquared.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/DistributionValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Exponential.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/F.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Fisher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Gamma.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/GammaBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/HyperGeometric.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/LogNormal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/NewtonRaphson.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Normal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Poisson.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/StandardNormal.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/StudentT.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Distributions/Weibull.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Maximum.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/MaxMinBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Minimum.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Percentiles.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Permutations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Size.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/StandardDeviations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Standardize.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/StatisticalValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Trends.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/VarianceBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Statistical/Variances.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/CaseConvert.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/CharacterConvert.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Concatenate.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Extract.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Format.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Helpers.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Replace.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Search.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Text.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/TextData/Trim.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Token/Stack.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Web.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Calculation/Web/Service.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/AddressHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/AddressRange.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/AdvancedValueBinder.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/Cell.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/CellAddress.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/CellRange.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/ColumnRange.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/Coordinate.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/DataType.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/DataValidation.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/DataValidator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/DefaultValueBinder.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/Hyperlink.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/IgnoredErrors.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/IValueBinder.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/RowRange.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Cell/StringValueBinder.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/CellReferenceHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Axis.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/AxisText.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Chart.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/ChartColor.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/DataSeries.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/DataSeriesValues.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Exception.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/GridLines.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Layout.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Legend.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/PlotArea.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/IRenderer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/JpGraph.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/JpGraphRendererBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/MtJpGraphRenderer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Title.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/TrendLine.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Collection/Cells.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Collection/CellsFactory.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Collection/Memory/SimpleCache1.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Collection/Memory/SimpleCache3.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Comment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/DefinedName.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Document/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Document/Security.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Exception.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/HashTable.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Dimension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Downloader.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Handler.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Html.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Sample.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Size.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/TextGrid.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/IComparable.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/NamedFormula.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/NamedRange.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/BaseReader.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Csv.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Csv/Delimiter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/DefaultReadFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Exception.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Gnumeric.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Gnumeric/PageSetup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Gnumeric/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Gnumeric/Styles.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Html.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/IReader.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/IReadFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/AutoFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/BaseLoader.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/DefinedNames.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/FormulaTranslator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/PageSettings.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Ods/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Security/XmlScanner.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Slk.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Color.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Color/BIFF5.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Color/BIFF8.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Color/BuiltIn.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/ConditionalFormatting.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/DataValidationHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/ErrorCode.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Escher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/MD5.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/RC4.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Style/Border.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Style/CellAlignment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Style/CellFont.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xls/Style/FillPattern.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/AutoFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/BaseParserClass.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Chart.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/ColumnAndRowAttributes.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/ConditionalStyles.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/DataValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Hyperlinks.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Namespaces.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/PageSetup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/SharedFormula.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/SheetViewOptions.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/SheetViews.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Styles.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/TableReader.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/Theme.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xlsx/WorkbookView.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/DataValidations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/PageSettings.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Properties.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/Alignment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/Border.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/Fill.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/Font.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/NumberFormat.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/Xml/Style/StyleBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/ReferenceHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/RichText/ITextElement.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/RichText/RichText.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/RichText/Run.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/RichText/TextElement.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Settings.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/CodePage.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Date.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Drawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DgContainer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DgContainer/SpgrContainer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DgContainer/SpgrContainer/SpContainer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DggContainer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DggContainer/BstoreContainer.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DggContainer/BstoreContainer/BSE.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Escher/DggContainer/BstoreContainer/BSE/Blip.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/File.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Font.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/IntOrFloat.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE/ChainedBlockStream.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE/PPS.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE/PPS/File.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE/PPS/Root.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLE/PPSTreeNode.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/OLERead.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/PasswordHasher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/StringHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/TimeZone.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/BestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/ExponentialBestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/LinearBestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/LogarithmicBestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/PolynomialBestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/PowerBestFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Trend/Trend.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/Xls.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Shared/XMLWriter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Alignment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Border.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Borders.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Color.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Conditional.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/CellMatcher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/CellStyleAssessor.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/ConditionalDataBar.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/ConditionalDataBarExtension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/ConditionalFormattingRuleExtension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/ConditionalFormatValueObject.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/StyleMerger.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/Blanks.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/CellValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/DateValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/Duplicates.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/Errors.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/Expression.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/TextValue.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/WizardAbstract.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/ConditionalFormatting/Wizard/WizardInterface.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Fill.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Font.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/BaseFormatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/DateFormatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Formatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/FractionFormatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/NumberFormatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/PercentageFormatter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Accounting.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Currency.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Date.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/DateTime.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/DateTimeWizard.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Duration.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Locale.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Number.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/NumberBase.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Percentage.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Scientific.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Time.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/NumberFormat/Wizard/Wizard.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Protection.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/RgbTint.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Style.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Style/Supervisor.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Theme.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/AutoFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/AutoFilter/Column.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/AutoFilter/Column/Rule.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/AutoFit.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/BaseDrawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/CellIterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Column.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/ColumnCellIterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/ColumnDimension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/ColumnIterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Dimension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Drawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Drawing/Shadow.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/HeaderFooter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/HeaderFooterDrawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Iterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/MemoryDrawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/PageBreak.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/PageMargins.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/PageSetup.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Protection.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Row.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/RowCellIterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/RowDimension.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/RowIterator.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/SheetView.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Table.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Table/Column.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Table/TableStyle.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Validations.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Worksheet/Worksheet.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/BaseWriter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Csv.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Exception.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Html.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/IWriter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/AutoFilters.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Cell/Comment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Cell/Style.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Content.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Formula.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Meta.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/MetaInf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Mimetype.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/NamedExpressions.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Settings.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Styles.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/Thumbnails.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Ods/WriterPart.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Pdf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Pdf/Dompdf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Pdf/Mpdf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Pdf/Tcpdf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/BIFFwriter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/CellDataValidation.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/ConditionalHelper.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/ErrorCode.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Escher.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Font.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Parser.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Style/CellAlignment.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Style/CellBorder.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Style/CellFill.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Style/ColorMap.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Workbook.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Worksheet.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xls/Xf.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/AutoFilter.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Chart.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Comments.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/ContentTypes.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/DefinedNames.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/DocProps.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Drawing.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/FunctionPrefix.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Rels.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/RelsRibbon.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/RelsVBA.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/StringTable.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Style.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Table.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Theme.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Workbook.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/Worksheet.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Xlsx/WriterPart.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/ZipStream0.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/ZipStream2.php` | `Public` | `-` | - |
| `vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/ZipStream3.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/MessageInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/RequestInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/ResponseInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/ServerRequestInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/StreamInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/UploadedFileInterface.php` | `Public` | `-` | - |
| `vendor/psr/http-message/src/UriInterface.php` | `Public` | `-` | - |
| `vendor/psr/simple-cache/src/CacheException.php` | `Public` | `-` | - |
| `vendor/psr/simple-cache/src/CacheInterface.php` | `Public` | `-` | - |
| `vendor/psr/simple-cache/src/InvalidArgumentException.php` | `Public` | `-` | - |
| `welcome.php` | `requireLogin()` | `-` | - |

### Discovered `config.php` Helper Functions
- `isAppInstalled($pdo)`
- `requireFreshInstall()`
- `writeCsvFile($filename, $headers, $rows)`
- `syncPosExcel($pdo)`
- `syncSalesExcel($pdo)`
- `syncInventoryExcel($pdo)`
- `medicineDisplayDetails(array $medicine)`
- `medicineVariantGroupKey(array $medicine)`
- `syncSettingsExcel($pdo)`
- `syncCustomersExcel($pdo)`
- `syncUdharExcel($pdo)`
- `syncPurchasesExcel($pdo)`
- `syncAllExcelFiles($pdo)`
- `executeSaleTransaction($pdo, array $items, array $meta = [])`
- `getPharmacySettings($pdo)`
- `checkSystemLock($pdo)`
- `triggerSecurityLock($pdo, $reason)`
- `requireLogin()`
- `isPosManager()`
- `isInventoryManager()`
- `canManageInventory()`
- `requireRole($roles)`
- `isAdmin()`
- `requireAdmin()`
- `e($str)`

### Discovered Database Tables
- `pharmacy_settings` (`includes/mysql_database.php`)
- `sales_returns` (`includes/mysql_database.php`)
- `suppliers` (`includes/mysql_database.php`)
- `purchases` (`includes/mysql_database.php`)
- `customers` (`includes/mysql_database.php`)
- `medicines` (`includes/mysql_database.php`)
- `manufacturers` (`includes/mysql_database.php`)
- `stock_alert_dismissals` (`includes/mysql_database.php`)
- `udhar_transactions` (`includes/mysql_database.php`)
- `za_schema_migrations` (`includes/mysql_database.php`)
- `medicine_order_requests` (`includes/mysql_database.php`)
- `security_logs` (`includes/mysql_database.php`)
- `sale_items` (`includes/mysql_database.php`)
- `sales` (`includes/mysql_database.php`)
- `users` (`includes/mysql_database.php`)
- `system_security` (`includes/mysql_database.php`)
- `purchase_items` (`includes/mysql_database.php`)
<!-- AUTO-STRUCTURE:END -->

---

## 7. Conventions for Adding Future Features

1. **Bootstrap & Auth:** Start every new page with `require_once 'config.php';` followed by `requireLogin();` or `requireAdmin();`. For JSON APIs, check `system_security.is_locked` and `$_SESSION['user_id']` (see `api_checkout.php`).
2. **Layout & Styling:** Wrap UI pages with `include 'includes/layout_top.php';` and `include 'includes/layout_bottom.php';` and follow [za_pharmacare_mobile_design_system.md](file:///c:/xampp/htdocs/ZA-PharmaCare/za_pharmacare_mobile_design_system.md). Keep all assets local under `assets/`.
3. **Database & Excel Sync:** Add a table/column migration to `MysqlBackedPDO::initializeSchema()` in `includes/mysql_database.php`; update CSV table snapshot import/export and full backup/restore as needed. Call the relevant `sync*Excel($pdo)` helper after mutations.
4. **Auto-Update `skills.md`:** Whenever a feature, file, table, or action is added or modified, update Sections 3–5 of `skills.md` and run `powershell -ExecutionPolicy Bypass -File scripts/sync_skills.ps1` (also triggered automatically on `git commit` via `.git/hooks/pre-commit`).
