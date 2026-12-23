# ZA-PharmaCare

An offline-ready pharmacy management and point-of-sale (POS) web application for Pakistani pharmacies. ZA-PharmaCare brings medicine inventory, counter billing, customer credit (`Udhar`), and business reports into one responsive workspace.

## Features

- **Dashboard:** Sales and profit summaries, stock and expiry alerts, refill reminders, and inventory charts.
- **POS and sales:** Fast billing, multiple payment methods, partial payments and Udhar, receipts, returns, and refunds.
- **Inventory:** Medicine catalog, batch and expiry tracking, stock levels, restocking, and bulk spreadsheet imports for CSV, XLS, XLSX, XLSM, ODS, SLK, and Gnumeric files.
- **Customers and suppliers:** Customer profiles, Udhar ledger, supplier balances, purchase receiving, and near-expiry returns.
- **Reports and backups:** Sales and profit reports, CSV exports, and database backup/restore.
- **Software updates:** Admins can check for and install published stable GitHub Releases from Settings. Application updates preserve pharmacy data, reports, and uploads.
- **Access control:** Admin, POS Manager, and Inventory Manager roles with server-side access checks.
- **Responsive interface:** Mobile-friendly pages and persistent light/dark themes. Frontend libraries and icons are bundled locally.

## Technology

- PHP 8+
- Apache (XAMPP supported)
- PDO MySQL (`pdo_mysql`) and PHP `zip` extensions
- PHP `curl` extension for update checks and downloads
- MySQL with InnoDB is the primary database
- Excel-compatible CSV reports are generated in `data/`

The application keeps a request-wide lock and uses MySQL transactions and row locks for stock changes. It writes derived CSV reports for opening in Excel; these reports are not the primary database.

## Run locally with XAMPP

1. Install/start Apache and MySQL (or MariaDB), then clone or copy this repository into XAMPP `htdocs`.
2. Enable `pdo_mysql`, `zip`, and `curl` in the PHP configuration used by Apache, then restart Apache.
3. Create an empty database, for example `za_pharmacare`, using phpMyAdmin or the MySQL client:
   `CREATE DATABASE za_pharmacare CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
4. Create a dedicated MySQL account with access only to this database (do not use the MySQL root account for the website):
   `CREATE USER 'za_pharmacare_app'@'localhost' IDENTIFIED BY 'use-a-strong-password';`
   `GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON za_pharmacare.* TO 'za_pharmacare_app'@'localhost';`
5. Configure `ZA_DB_HOST`, `ZA_DB_NAME`, `ZA_DB_USER`, `ZA_DB_PASSWORD`, and optionally `ZA_DB_PORT` in the PHP/Apache environment. On shared hosts that do not support custom environment variables, copy `database/db-config.example.php` to `database/db-config.php` and enter the values from the hosting control panel. `database/` is blocked from direct web access, and `database/db-config.php` is ignored by Git. Never commit real database credentials. Restart Apache after changing environment variables.
6. To preserve existing local CSV records, configure the database variables and run `php scripts/migrate_csv_to_mysql.php --confirm` **before opening the app**. The importer refuses a non-empty MySQL database and leaves the CSV source files untouched.
7. Give the web server write access to `database/`, `data/`, and `uploads/`, then open `http://localhost/ZA-PharmaCare/login.php`.

The application creates the MySQL tables on its first request. On a new installation, `ZA_ADMIN_PASSWORD` optionally creates the initial `admin` account. If it is unset, create the first Admin through `install.php`. Set all secrets in the server environment; never commit them to the repository.

## Publishing software updates

The updater checks only published stable releases in this GitHub repository. To prepare an update, increment `VERSION.txt` to a new `MAJOR.MINOR.PATCH` version, commit the change, and create/publish a matching GitHub Release tag (for example, `v1.0.1`). The release workflow attaches a ZIP containing application code and its SHA-256 checksum. Admins can then check and install it from **Settings → Updates**; each installation needs internet only while checking/downloading. The package excludes the local database, report exports, uploads, environment files, and development scripts. Do not publish a release until its code and version file have been committed.

## Environment variables

| Variable | Purpose |
| --- | --- |
| `ZA_DB_HOST` | MySQL server hostname. |
| `ZA_DB_NAME` | Existing MySQL database name. |
| `ZA_DB_USER` | MySQL database username. |
| `ZA_DB_PASSWORD` | MySQL database password; may be empty for a local XAMPP root account. |
| `ZA_DB_PORT` | Optional MySQL port; defaults to `3306`. |
| `ZA_ADMIN_PASSWORD` | Optional password for creating the initial `admin` account on a fresh database. |
| `ZA_DEV_MASTER_KEY` | Optional developer master key for the security-lock screen. |
| `ZA_DEV_EMAIL` | Email address used for security-lock alerts. |
| `ZA_DEV_PHONE` | WhatsApp contact used by the security-lock screen. |
| `ZA_DEV_WEBHOOK_URL` | Optional webhook URL for security-lock notifications; supports the `{MSG}` placeholder. |

For shared hosting, `database/db-config.example.php` shows the private config file format. Use the exact MySQL hostname, database name, username, and password displayed in the hosting control panel; do not assume the hostname is `localhost`.

## Data and backups

Runtime records are stored in MySQL. Excel-compatible reports are regenerated as CSV files in `data/`, and uploaded files are stored in `uploads/`. The Admin backup page can export each MySQL table as CSV, download a full CSV-table ZIP, and restore that ZIP into MySQL. Existing `database/*.csv` files are migration sources only: keep them until the importer reports a verified import. Local data files and uploads are excluded from Git.

## User roles

- **Admin:** Full application access and configuration.
- **POS Manager:** Dashboard and point-of-sale.
- **Inventory Manager:** Dashboard, inventory, and restocking.

## License

See the in-app Software License information and contact the project owner for deployment or redistribution terms.
