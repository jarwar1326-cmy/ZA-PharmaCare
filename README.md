# ZA-PharmaCare

An offline-ready pharmacy management and point-of-sale (POS) web application for Pakistani pharmacies. ZA-PharmaCare brings medicine inventory, counter billing, customer credit (`Udhar`), and business reports into one responsive workspace.

## Features

- **Dashboard:** Sales and profit summaries, stock and expiry alerts, refill reminders, and inventory charts.
- **POS and sales:** Fast billing, multiple payment methods, partial payments and Udhar, receipts, returns, and refunds.
- **Inventory:** Medicine catalog, batch and expiry tracking, stock levels, and restocking.
- **Customers and suppliers:** Customer profiles, Udhar ledger, supplier balances, purchase receiving, and near-expiry returns.
- **Reports and backups:** Sales and profit reports, CSV exports, and database backup/restore.
- **Software updates:** Admins can check for and install published stable GitHub Releases from Settings. Application updates preserve pharmacy data, reports, and uploads.
- **Access control:** Admin, POS Manager, and Inventory Manager roles with server-side access checks.
- **Responsive interface:** Mobile-friendly pages and persistent light/dark themes. Frontend libraries and icons are bundled locally.

## Technology

- PHP 8+
- Apache (XAMPP supported)
- PDO SQLite (`pdo_sqlite`) and PHP `zip` extensions
- PHP `curl` extension for update checks and downloads
- CSV files for persistent data, loaded into an in-memory SQLite/PDO database for each request

MySQL is **not** required at runtime. The optional `scripts/migrate_mysql_to_csv.php` script imports data from a legacy MySQL installation.

> The CSV storage uses a request-wide file lock and is intended for local or single-user deployments. It is not designed for high-concurrency or crash-atomic multi-table writes.

## Run locally with XAMPP

1. Clone or copy this repository into your XAMPP `htdocs` directory.
2. Enable `pdo_sqlite`, `zip`, and `curl` in the PHP configuration used by Apache, then restart Apache.
3. Give the web server write access to the `database/`, `data/`, and `uploads/` directories.
4. Optionally set `ZA_ADMIN_PASSWORD` in the Apache/PHP environment **before the first request**. On a fresh database, this creates the initial `admin` account. If it is unset, no default admin password is created.
5. Open `http://localhost/ZA-PharmaCare/login.php`.

The application initializes its CSV database on the first request. Set any secrets in the server environment; never commit them to the repository.

## Publishing software updates

The updater checks only published stable releases in this GitHub repository. To prepare an update, increment `VERSION.txt` to a new `MAJOR.MINOR.PATCH` version, commit the change, and create/publish a matching GitHub Release tag (for example, `v1.0.1`). The release workflow attaches a ZIP containing application code and its SHA-256 checksum. Admins can then check and install it from **Settings → Updates**; each installation needs internet only while checking/downloading. The package excludes the local database, report exports, uploads, environment files, and development scripts. Do not publish a release until its code and version file have been committed.

## Environment variables

| Variable | Purpose |
| --- | --- |
| `ZA_ADMIN_PASSWORD` | Optional password for creating the initial `admin` account on a fresh database. |
| `ZA_DEV_MASTER_KEY` | Optional developer master key for the security-lock screen. |
| `ZA_DEV_EMAIL` | Email address used for security-lock alerts. |
| `ZA_DEV_PHONE` | WhatsApp contact used by the security-lock screen. |
| `ZA_DEV_WEBHOOK_URL` | Optional webhook URL for security-lock notifications; supports the `{MSG}` placeholder. |

## Data and backups

Runtime records are stored in `database/*.csv`; generated Excel-compatible reports are stored in `data/`, and uploaded files are stored in `uploads/`. These local data files and uploads are excluded from Git. Use the Admin backup page to export or restore the CSV database.

## User roles

- **Admin:** Full application access and configuration.
- **POS Manager:** Dashboard and point-of-sale.
- **Inventory Manager:** Dashboard, inventory, and restocking.

## License

See the in-app Software License information and contact the project owner for deployment or redistribution terms.
