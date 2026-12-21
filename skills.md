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
- **Design System:** Teal Green (`#0E7E75`) & cool mint (`#F2F9F7`) clinical theme documented in [za_pharmacare_mobile_design_system.md](./za_pharmacare_mobile_design_system.md), applied globally via [assets/css/theme.css](./assets/css/theme.css), [includes/layout_top.php](./includes/layout_top.php), and sign-in/security pages.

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
- `legal.php` contains both Terms & Conditions and Privacy Policy. The login consent is mandatory and checked server-side; links are shown on login and in the signed-in sidebar, not the footer. The installer links to the same legal page.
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
- `executeSaleTransaction($pdo, $items, $meta)` — Transaction engine used by `api_checkout.php` (POS), capturing `unit_cost`, `tax_amount`, `fbr_invoice_no`, `doctor_name`, `paid_amount`, `udhar_amount`, updating `customers.total_spent`/`udhar_balance`, and logging `Udhar` entries in `udhar_transactions`. InnoDB transactions, row locks, and the request-wide lock serialize stock and balance changes.

### F. Stable GitHub Release Updater (`includes/updater.php`)
- `currentAppVersion()` reads the semantic version from `VERSION.txt`; `getLatestRelease($forceRefresh)` checks the public latest stable release in `jarwar1326-cmy/ZA-PharmaCare`, caching successful checks for six hours in the protected `database/.update-cache.json`.
- `settings.php?tab=updates` is Admin-only for checking/installing updates. Update POST actions require a session CSRF token. Downloaded release assets are restricted to HTTPS GitHub hosts; the ZIP is SHA-256 verified and checked for safe paths, file count, and expanded size before installation.
- The updater creates a code-only backup in `database/update-backups/` before replacing application PHP, `includes/`, `assets/`, and `VERSION.txt`. Release packages exclude `.env*`, `database/`, `data/`, `uploads/`, `scripts/`, and GitHub workflow files. Pharmacy records, report CSVs, uploads, and local environment configuration are never included in the package.
- `.github/workflows/release.yml` packages and attaches the application ZIP and checksum only after a stable GitHub Release is published. `scripts/package_release.py` requires the release tag to match `VERSION.txt`. The application remains usable offline; checking or installing requires internet access.

### G. Shared UI Layout, Quick Page Search & Responsive Navigation
- `includes/layout_top.php` renders the `<head>` (local Tailwind, FontAwesome, SweetAlert2, Chart.js, shared `assets/css/theme.css` and `assets/js/theme.js`), a 240px deep-green sidebar (`#sidebar`) with 15px semibold Segoe UI Variable navigation links and slightly larger click areas; it collapses to a 76px icon rail on desktop and is fully hidden with its toggle on mobile, where the bottom navigation provides page access. Terms & Privacy appears at the end of the sidebar for non-admin roles and immediately before Settings for Admins. A teal-green hamburger toggle moves into the rail when collapsed on desktop. The layout also provides shared green brand actions and mint surfaces, a sticky top header with compact page titles and a 260px-max role-aware **Quick Page Search Bar** (`#quickPageSearch`, `Ctrl+K`), theme toggle, live clock (`#liveClock`), online badge, and current-user photo/name dropdown. At mobile widths the header uses a compact single-row grid, expands search when focused, hides secondary status details on narrow screens, and reserves safe space above the fixed bottom navigation.
- `includes/layout_top.php` initializes SweetAlert2 with a close button and Escape dismissal for application alerts and confirmation dialogs. `includes/layout_bottom.php` closes `<main>`, renders the minimal centered 2-line **App Footer** (`.app-footer`: `About Developer` links to `developer.php`, `Software License` opens its modal, fixed `DEV_COMPANY | DEV_NAME` credit, WhatsApp `DEV_PHONE`, and copyright `<pharmacy_name>`), renders role-based mobile navigation, initializes sidebar/search/dropdown behaviors, closes the topmost custom modal on Escape, updates `#liveClock`, displays `$_SESSION['flash']` via SweetAlert2 toast, and shows a one-time post-login low-stock/expiry popup when `$_SESSION['show_stock_alert']` is set. Changing the pharmacy name in General Settings updates shared and page-specific branding.
- `assets/js/ajax-navigation.js` fetches same-origin PHP page links and standard GET/POST forms without a full reload, swaps only the server-rendered `#pageContent`, reinitializes page scripts, updates navigation/title state, supports browser Back/Forward, file uploads, and session flash messages, and falls back to normal navigation for downloads, authentication boundaries, and unavailable AJAX responses. `includes/layout_top.php` detects the `XMLHttpRequest` header and returns only the page fragment; `includes/layout_bottom.php` appends any flash metadata and skips the shared shell for fragment responses. The visible layout and page styling remain unchanged.
- `assets/js/theme.js` restores the saved light/dark mode from browser storage, updates accessible theme toggles, preserves the preference across pages, and updates Chart.js through its raw configuration so charts cannot block theme switching. `assets/css/theme.css` applies the teal-green/mint palette across shared and public pages, green-charcoal dark surfaces, high-contrast muted and semantic text colors, including the active mobile `More` button, consistent 280ms `cubic-bezier` hover lift/shadow transitions for cards/buttons/rows, reduced-motion support, quick-search, input, and print colors; pages add the stylesheet modification time to its URL to avoid stale cached theme rules. Dashboard POS and Inventory quick actions use explicit high-contrast dark-mode colors.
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
| `index.php` | `Admin`, `POS Manager`, `Inventory Manager` | Control Center Dashboard: five distinct-color, high-contrast KPI cards (Today's Sales & Profit, Admin-only Customer Udhar Khata total, Low Stock, Medicine Catalog, Expiry & Chronic Refills Due), strength-aware low-stock/expiry rows, green-accented revenue and stock charts, recent invoices, role-aware Open POS and Manage Inventory shortcuts (Admin sees both); Admin dashboard displays a cached newer-release notice. |
| `pos.php` | `Admin`, `POS Manager` | POS Billing Terminal: groups matching medicine records into one product card with a strength/batch selector; selecting a variant updates its price, stock, expiry and Rx/cold-chain indicators, while checkout deducts from the selected stock record. Strength-aware catalog search and the separate Current Bill quick-search remain available, as do per-item remove-from-bill control, Generic Salt Alternatives modal with each product's strength and price, strength-bearing sale item snapshots, Cash/Card/EasyPaisa/**Udhar** payment (with partial cash paid & remaining Udhar), PKR discount capped at subtotal and persisted in the sale record, customer selector with allergy alert, Doctor Name & Tax % calculation, checkout via `api_checkout.php`, full on-screen DRAP/FBR/Udhar/Cold-Chain receipt modal, and a separate 80mm monochrome thermal receipt for printing. |
| `restock.php` | `Admin`, `Inventory Manager` | Dedicated Inventory subpage for restocking: search medicines by name, generic formula, or strength in a live autocomplete list, select a result, add quantity, and update batch, manufacturing, and expiry dates; syncs `inventory.csv`. |
| `low_stock.php` | `Admin`, `Inventory Manager` | Low / New Stock alert workspace: automatically derives low-stock and 30-day expiry records from `medicines`, shows medicine strengths, lets staff discard a medicine expiry record, add and track new-medicine supplier requests, filter Print/CSV/PDF output, and confirms supplier receipt. Restocked medicines disappear from the low-stock section automatically. |
| `api_checkout.php` | `Admin`, `POS Manager` (JSON) | Transactional Checkout API: Validates system lock, session, and current database role; delegates to `executeSaleTransaction($pdo, ...)` (supporting Udhar credit) and returns JSON receipt payload. |
| `inventory.php` | `Admin`, `Inventory Manager` | Medicine Inventory: Search + category + stock filters. Admin and Inventory Manager POST actions: `add`, `edit`, `delete`, and `import`; adding a medicine captures shared product details once and supports multiple strength variants, each with its own batch, manufacturing/expiry dates, stock, cost/selling prices, and minimum stock. Each strength is persisted as a separate medicine stock record so POS pricing and stock remain variant-specific. `GET ?download=template` downloads the blank Excel-compatible CSV template. CSV imports (max 5 MB) validate headers, dates, numeric fields, flags, and existing manufacturer names before a single all-or-nothing transaction; successful changes sync `inventory.csv`. Rx/cold-chain flags remain stored for POS handling. Restocking is handled by `restock.php`. |
| `manufacturers.php` | `Admin`, `Inventory Manager` | Manufacturer Management: add/edit contact, phone, email, website, address, city, license and notes; search manufacturers, view their linked medicine/strength/stock list, and delete only manufacturers with no linked medicines. Renaming a manufacturer updates linked medicine records and syncs `inventory.csv`; new manufacturers immediately appear in medicine entry and CSV import validation. |
| `customers.php` | `Admin` | Customer Management & Udhar Khata: Overview header with date badge, 2 outlined KPI cards (`Total Customers` amber & `Total Outstanding Debt` red), search + sort (`Name A-Z`, `Highest Debt`, `Udhar Pending Only`, `Refill Due`, `Newest`), `Print / Save PDF`, `Add Udhar`, `Add Customer`, burnt-amber table header (`SR #`, `Customer Name`, `Contact Info`, `Address`, `Outstanding Debt`, `Actions` with Vasooli, `Del Udhar`, Khata Ledger modal & WhatsApp reminder), `POST action=udhar_entry` (when `Payment` / Vasooli is recorded, settles pending POS Udhar invoices or creates a paid `ZA-VAS-...` invoice so it automatically appears in `sales.php`), `POST action=delete_udhar_txn` (deletes individual Udhar/Vasooli entries and reverses linked balances/unpaid POS sales), `POST action=clear_udhar` (deletes a customer's full Udhar record/unpaid POS sales), syncs `customers.csv`, `udhar.csv`, `sales.csv`, and `pos.csv`. |
| `purchases.php` | `Admin` | Suppliers, Purchase GRN & Returns: Distributor ledger with searchable/editable supplier profiles, email/contact/city/license, order count and recorded purchase totals, plus balance payments; Stock Receiving (`Purchase` updates qty/batch/manufacturing/expiry/cost), Near-Expiry Supplier Returns (`Return` deducts stock + credits balance), 60-day near-expiry candidates, syncs `purchases.csv` & `inventory.csv`. |
| `sales.php` | `Admin` | Sales History & Returns: shows paid invoices only (`COALESCE(s.udhar_amount, 0) = 0`; unpaid Udhar bills stay exclusively in `customers.php` until collected via Vasooli), exact-date filter, net totals after refunds, compact separate Product, Amount, Quantity, and persisted Discount columns for itemized sales, returned status on rows/invoices, filtered CSV export and print-to-PDF, `GET ?ajax_id=<id>` return-aware receipt loader, `POST action=return_sale` (partial/full refund with optional inventory restock), `POST action=delete_sale` and bulk `POST action=delete_selected` (`Delete Selected` toolbar button + per-row `Delete` buttons with white hover text; restores stock for real medicines while safely skipping synthetic `Udhar Vasooli` `medicine_id <= 0` items). Sales and inventory table rows use a light mint hover in light mode and a contrasting teal hover in dark mode; payment labels remain readable. |
| `reports.php` | `Admin` | Reports, Profit & Closing: period filter (`today`, `7days`, `30days`, `all`) or exact sales date (`?date=YYYY-MM-DD`), Gross Profit & Margin %, COGS, Returns, Cash/Card/EasyPaisa closing breakdown, Top Selling Medicines, filtered CSV export (`?export=1`), print-to-PDF, charts & stock finder. |
| `backup.php` | `Admin` | CSV Database & Excel Data: `GET ?action=download_database` downloads all 16 canonical table CSVs in a ZIP; `POST action=restore_database` restores a full ZIP and accepts legacy archives without `manufacturers.csv`, migrating existing manufacturer names; `GET ?download_table=<table>` downloads a canonical table; `GET ?download_csv=pos\|sales\|inventory\|settings\|customers\|purchases\|udhar` downloads derived reports; `POST action=sync_excel` refreshes reports; security audit logs. |
| `settings.php` | All signed-in roles for own profile; `Admin` for management | Four tabs: Security (`?tab=security`) edits own profile and changes own password in a CSRF-protected dialog after verifying the current password; Users (`?tab=users`) lets Admin upload/update photos, create accounts in an animated details form, reset another user's password in a dialog, update roles, and delete users. `add_user` and `change_user_password` require Admin and a valid session CSRF token; Admin password changes retain the security lock trigger. Updates (`?tab=updates`) checks/installs stable GitHub Releases using CSRF-protected actions; General (`?tab=general`, legacy `?tab=branding`) manages pharmacy info, DRAP license, FBR POS ID, tax %, `footer_email`, and logo. The developer/owner footer-credit field is removed (legacy CSV column is preserved). |
| `includes/updater.php` | Included by dashboard/settings | Reads local semantic version, checks/caches public release metadata, validates GitHub asset URLs, verifies SHA-256 and safe ZIP paths, creates a protected code backup, and installs application files without touching local pharmacy data. |
| `.github/workflows/release.yml` | GitHub Actions | On stable release publication, verifies the tag against `VERSION.txt` and attaches `za-pharmacare-update.zip` plus its `.sha256` checksum. |
| `scripts/package_release.py` | Developer/GitHub Actions | Builds an application-only update ZIP; excludes runtime data, uploads, environment files, and development scripts. |
| `login.php` | `Public` | Refreshed responsive split-screen sign-in with Aptos/Segoe UI system typography, teal/mint surfaces, and a form-first mobile layout; requires acceptance of both legal documents before authenticating (server-side enforced), with an initially checked, user-toggleable checkbox and inline links to the respective sections of `legal.php`. Includes persistent light/dark mode toggle, lock check, optional `ZA_ADMIN_PASSWORD` bootstrap, case-insensitive username lookup, `password_verify()` login, sets the post-login stock-alert session flag, and redirects to `welcome.php`. |
| `logout.php` | `Public` | Destroys PHP session and redirects to `login.php`. |
| `locked.php` | `Public` | Security Lock screen with persistent light/dark mode toggle, lock reason/time, WhatsApp notify link (`DEV_PHONE`), and Master Key / Approval Code unlock form. |
| `unlock.php` | `Public` | 1-click Developer unlock endpoint (`GET ?token=...`) with persistent light/dark mode toggle. |
| `install.php` | `Public; fresh database only` | First-run installation wizard: server requirements, pharmacy branding/address/license, first Admin account, Terms & Privacy acceptance, installation marker. |
| `legal.php` | `Public` | Combined Terms & Conditions and Privacy Policy page, linked from login, the first-run installer, and signed-in sidebar. |
| `welcome.php` | `Signed-in roles` | Displays a compact teal branded welcome splash with the pharmacy name, signed-in user, and 2-second progress indicator before redirecting to the dashboard. |
| `developer.php` | `Signed-in roles` | Developer profile for ZA Software Solutions / Zohaib Aslam with rounded portrait, configured contact details and software-related skill areas; linked in the footer, sidebar, and quick page search. |

---

## 6. Auto-Synchronized Project Structure & Symbols

<!-- AUTO-STRUCTURE:START -->
_Last synced automatically by `scripts/sync_skills.ps1` on `2026-12-21 12:15:39`._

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
│   │   └── developer-zohaib-aslam.png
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
├── purchases.php
├── README.md
├── reports.php
├── restock.php
├── sales.php
├── settings.php
├── skills.md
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
| `customers.php` | `requireAdmin()` | `Customer Management` | POST: `add`, `edit`, `udhar_entry`, `delete_udhar_txn`, `clear_udhar`, `delete`; GET: `ajax_ledger`, `filter` |
| `database/db-config.example.php` | `Public` | `-` | - |
| `developer.php` | `requireLogin()` | `Developer Profile` | - |
| `includes/layout_bottom.php` | `Partial` | `-` | - |
| `includes/layout_top.php` | `Partial` | `-` | - |
| `includes/mysql_database.php` | `Partial` | `-` | - |
| `includes/updater.php` | `Partial` | `-` | - |
| `index.php` | `requireRole()` | `Dashboard` | - |
| `install.php` | `Public` | `-` | POST (`csrf`, `pharmacy_name`, `tagline`, `phone`, `address`, `license_no`, `admin_name`, `username`, `password`, `password_confirm`, `accept_terms`, `accept_privacy`) |
| `inventory.php` | `requireRole()` | `Medicine Inventory` | POST: `import`, `edit`, `add`, `delete`; GET: `download` |
| `legal.php` | `Public` | `-` | - |
| `locked.php` | `Public` | `-` | POST (`approval_code`) |
| `login.php` | `Public` | `-` | POST (`accept_legal`, `username`, `password`) |
| `logout.php` | `Public` | `-` | - |
| `low_stock.php` | `requireRole()` | `Low / New Stock` | POST: `dismiss_expiry`, `add_order`, `mark_received`, `delete_order` |
| `manufacturers.php` | `requireRole()` | `Manufacturer Management` | POST: `add`, `edit`, `delete` |
| `pos.php` | `requireRole()` | `POS / Billing Terminal` | - |
| `purchases.php` | `requireAdmin()` | `Suppliers, Purchase GRN & Returns` | POST: `add_supplier`, `edit_supplier`, `pay_supplier`, `add_purchase` |
| `reports.php` | `requireAdmin()` | `Financial Reports` | GET: `date`, `period`, `export` |
| `restock.php` | `requireRole()` | `Restock Inventory` | POST (`medicine_id`, `add_qty`, `batch_no`, `manufacturing_date`, `expiry_date`) |
| `sales.php` | `requireAdmin()` | `Sales History & Transaction Log` | POST: `delete_sale`, `delete_selected`, `return_sale`; GET: `ajax_id`, `date`, `period`, `export` |
| `scripts/migrate_csv_to_mysql.php` | `Public` | `-` | - |
| `settings.php` | `requireAdmin()` | `-` | POST: `update_own_password`, `check_updates`, `update_profile`, `update_branding`, `update_user_photo`, `add_user`, `change_user_password`, `update_role`, `delete_user`; GET: `tab` |
| `unlock.php` | `Public` | `-` | GET: `token` |
| `welcome.php` | `requireLogin()` | `-` | - |

### Discovered `config.php` Helper Functions
- `isAppInstalled($pdo)`
- `requireFreshInstall()`
- `writeCsvFile($filename, $headers, $rows)`
- `syncPosExcel($pdo)`
- `syncSalesExcel($pdo)`
- `syncInventoryExcel($pdo)`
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
