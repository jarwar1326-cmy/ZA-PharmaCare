<?php

const ZA_DATABASE_TABLES = [
    'users', 'medicines', 'manufacturers', 'customers', 'suppliers', 'purchases', 'purchase_items',
    'sales', 'sale_items', 'sales_returns', 'udhar_transactions', 'pharmacy_settings',
    'system_security', 'security_logs', 'stock_alert_dismissals', 'medicine_order_requests'
];

const ZA_OPTIONAL_IMPORT_TABLES = [
    'manufacturers', 'udhar_transactions', 'stock_alert_dismissals', 'medicine_order_requests'
];

const ZA_DROPPED_LEGACY_COLUMNS = [
    'pharmacy_settings' => ['delivery_fee', 'free_delivery_min', 'pharmacist_whatsapp', 'store_enabled']
];

class MysqlBackedPDO extends PDO
{
    public function __construct(bool $seedNewDatabase = true)
    {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('The PDO MySQL extension is required. Enable pdo_mysql and restart PHP.');
        }

        $localConfigPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'db-config.php';
        $localConfig = [];
        if (is_file($localConfigPath)) {
            $loadedConfig = require $localConfigPath;
            if (!is_array($loadedConfig)) {
                throw new RuntimeException('database/db-config.php must return an array.');
            }
            $localConfig = $loadedConfig;
        }

        $host = $_ENV['ZA_DB_HOST'] ?? getenv('ZA_DB_HOST');
        $database = $_ENV['ZA_DB_NAME'] ?? getenv('ZA_DB_NAME');
        $username = $_ENV['ZA_DB_USER'] ?? getenv('ZA_DB_USER');
        $password = $_ENV['ZA_DB_PASSWORD'] ?? getenv('ZA_DB_PASSWORD');
        $port = $_ENV['ZA_DB_PORT'] ?? getenv('ZA_DB_PORT');
        $host = $host === false ? ($localConfig['host'] ?? false) : $host;
        $database = $database === false ? ($localConfig['name'] ?? false) : $database;
        $username = $username === false ? ($localConfig['user'] ?? false) : $username;
        $password = $password === false ? ($localConfig['password'] ?? false) : $password;
        $port = $port === false ? ($localConfig['port'] ?? false) : $port;
        $port = $port === false || $port === '' ? '3306' : $port;

        if ($host === false || trim($host) === ''
            || $database === false || trim($database) === ''
            || $username === false || trim($username) === '') {
            throw new RuntimeException('Set ZA_DB_HOST, ZA_DB_NAME, and ZA_DB_USER in the PHP environment or database/db-config.php. ZA_DB_PASSWORD may be empty for a local account.');
        }
        if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)
            || !preg_match('/^[A-Za-z0-9_]+$/', $database)
            || !ctype_digit($port)
            || (int)$port < 1
            || (int)$port > 65535) {
            throw new RuntimeException('MySQL host, database name, or port has an invalid format.');
        }

        parent::__construct(
            "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4",
            $username,
            $password === false ? '' : $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        $this->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
        $schemaWasCreated = $this->initializeSchema();
        if ($schemaWasCreated && $seedNewDatabase && !$this->hasApplicationData()) {
            $this->beginTransaction();
            try {
                $this->seedDefaults();
                $this->backfillManufacturerCatalog();
                $this->prepare('INSERT INTO za_schema_migrations (version) VALUES (1)')->execute();
                $this->commit();
            } catch (Throwable $error) {
                if ($this->inTransaction()) {
                    $this->rollBack();
                }
                throw $error;
            }
        }
    }

    public function getTableNames(): array
    {
        return ZA_DATABASE_TABLES;
    }

    public function exportTableCsv(string $table): string
    {
        $this->assertTable($table);
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Could not prepare a database CSV export.');
        }

        fwrite($stream, "\xEF\xBB\xBF");
        $columns = $this->tableColumns($table);
        fputcsv($stream, $columns);
        $rows = $this->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $row) {
            fputcsv($stream, array_map([$this, 'encodeCsvValue'], $row));
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        if ($content === false) {
            throw new RuntimeException('Could not read the generated database CSV export.');
        }
        return $content;
    }

    public function restoreCsvTables(array $contents): void
    {
        foreach (ZA_DATABASE_TABLES as $table) {
            if (!isset($contents[$table . '.csv']) || !is_string($contents[$table . '.csv'])) {
                if (in_array($table, ZA_OPTIONAL_IMPORT_TABLES, true)) {
                    continue;
                }
                throw new RuntimeException('The backup is missing ' . $table . '.csv.');
            }
        }

        $this->beginTransaction();
        try {
            foreach (array_reverse(ZA_DATABASE_TABLES) as $table) {
                $this->exec("DELETE FROM `$table`");
            }
            foreach (ZA_DATABASE_TABLES as $table) {
                if (!isset($contents[$table . '.csv']) || !is_string($contents[$table . '.csv'])) {
                    continue;
                }
                $stream = fopen('php://temp', 'w+b');
                if ($stream === false) {
                    throw new RuntimeException('Could not open a temporary stream for database restore.');
                }
                try {
                    fwrite($stream, $contents[$table . '.csv']);
                    rewind($stream);
                    $this->importCsvTable($table, $stream);
                } finally {
                    fclose($stream);
                }
            }
            $this->backfillManufacturerCatalog();
            $this->commit();
        } catch (Throwable $error) {
            if ($this->inTransaction()) {
                $this->rollBack();
            }
            throw $error;
        }
    }

    public function importCsvTable(string $table, $stream): int
    {
        $this->assertTable($table);
        $headers = fgetcsv($stream);
        if (!is_array($headers) || !$headers) {
            throw new RuntimeException("The $table.csv database file has no header row.");
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
        $columnMetadata = $this->tableColumnMetadata($table);
        $columns = array_keys($columnMetadata);
        $importIndexes = [];
        $importHeaders = [];
        foreach ($headers as $index => $header) {
            if (in_array($header, $columns, true)) {
                $importIndexes[] = $index;
                $importHeaders[] = $header;
            } elseif (!in_array($header, ZA_DROPPED_LEGACY_COLUMNS[$table] ?? [], true)) {
                throw new RuntimeException("The $table.csv file contains an unknown column: $header.");
            }
        }
        if (!$importHeaders) {
            throw new RuntimeException("The $table.csv file has no columns supported by this database.");
        }

        $quotedHeaders = array_map(static function (string $header): string {
            return '`' . str_replace('`', '``', $header) . '`';
        }, $importHeaders);
        $placeholders = implode(',', array_fill(0, count($importHeaders), '?'));
        $insert = $this->prepare("INSERT INTO `$table` (" . implode(',', $quotedHeaders) . ") VALUES ($placeholders)");
        $imported = 0;
        $line = 1;
        while (($row = fgetcsv($stream)) !== false) {
            $line++;
            if (count($row) !== count($headers)) {
                throw new RuntimeException("$table.csv has an invalid row at line $line.");
            }
            $importRow = [];
            foreach ($importIndexes as $position => $index) {
                $value = $this->decodeCsvValue($row[$index]);
                $header = $importHeaders[$position];
                if ($value === '' && $columnMetadata[$header]['Null'] === 'YES') {
                    $value = null;
                }
                $importRow[] = $value;
            }
            $insert->execute($importRow);
            $imported++;
        }
        return $imported;
    }

    public function rowCountForTable(string $table): int
    {
        $this->assertTable($table);
        return (int)$this->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }

    public function backfillManufacturerCatalog(): void
    {
        $this->exec("INSERT IGNORE INTO manufacturers (company_name)
            SELECT DISTINCT TRIM(manufacturer)
            FROM medicines
            WHERE manufacturer IS NOT NULL AND TRIM(manufacturer) <> ''");
        $this->exec("UPDATE medicines m
            INNER JOIN manufacturers mf ON LOWER(TRIM(m.manufacturer)) = LOWER(TRIM(mf.company_name))
            SET m.manufacturer = mf.company_name
            WHERE m.manufacturer <> mf.company_name");
    }

    private function hasApplicationData(): bool
    {
        foreach (ZA_DATABASE_TABLES as $table) {
            if ($this->rowCountForTable($table) > 0) {
                return true;
            }
        }
        return false;
    }

    private function initializeSchema(): bool
    {
        $this->exec("CREATE TABLE IF NOT EXISTS za_schema_migrations (
            version INT UNSIGNED NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $version = (int)$this->query('SELECT COALESCE(MAX(version), 0) FROM za_schema_migrations')->fetchColumn();
        if ($version >= 1) {
            return false;
        }

        $schema = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(190) NOT NULL,
                username VARCHAR(190) NOT NULL,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(40) DEFAULT 'Admin',
                profile_image VARCHAR(255) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_users_username (username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS medicines (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                generic_name VARCHAR(255) DEFAULT NULL,
                strength VARCHAR(100) DEFAULT NULL,
                manufacturer VARCHAR(190) DEFAULT NULL,
                category VARCHAR(100) NOT NULL,
                batch_no VARCHAR(100) NOT NULL,
                manufacturing_date DATE DEFAULT NULL,
                expiry_date DATE NOT NULL,
                quantity INT NOT NULL DEFAULT 0,
                cost_price DECIMAL(12,2) NOT NULL DEFAULT 0,
                selling_price DECIMAL(12,2) NOT NULL DEFAULT 0,
                requires_rx TINYINT(1) NOT NULL DEFAULT 0,
                is_cold_chain TINYINT(1) NOT NULL DEFAULT 0,
                min_stock INT NOT NULL DEFAULT 15,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_medicines_expiry (expiry_date),
                KEY idx_medicines_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS manufacturers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                company_name VARCHAR(190) NOT NULL,
                contact_person VARCHAR(190) DEFAULT NULL,
                phone VARCHAR(50) DEFAULT NULL,
                email VARCHAR(190) DEFAULT NULL,
                website VARCHAR(255) DEFAULT NULL,
                address TEXT DEFAULT NULL,
                city VARCHAR(120) DEFAULT NULL,
                license_no VARCHAR(120) DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_manufacturers_company_name (company_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS customers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(190) NOT NULL,
                phone VARCHAR(50) DEFAULT NULL,
                city VARCHAR(120) DEFAULT 'Lahore',
                address TEXT DEFAULT NULL,
                allergies TEXT DEFAULT NULL,
                chronic_condition TEXT DEFAULT NULL,
                next_refill_date DATE DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                total_spent DECIMAL(12,2) NOT NULL DEFAULT 0,
                udhar_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
                visits INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_customers_phone (phone),
                KEY idx_customers_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS suppliers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                company_name VARCHAR(190) NOT NULL,
                contact_person VARCHAR(190) DEFAULT NULL,
                phone VARCHAR(50) DEFAULT NULL,
                email VARCHAR(190) DEFAULT NULL,
                city VARCHAR(120) DEFAULT 'Lahore',
                license_no VARCHAR(120) DEFAULT NULL,
                balance DECIMAL(12,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS purchases (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                supplier_id INT UNSIGNED NOT NULL,
                invoice_no VARCHAR(100) NOT NULL,
                entry_type VARCHAR(30) NOT NULL DEFAULT 'Purchase',
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                payment_status VARCHAR(30) NOT NULL DEFAULT 'Paid',
                notes TEXT DEFAULT NULL,
                received_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_purchases_supplier (supplier_id),
                KEY idx_purchases_created_at (created_at),
                CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS purchase_items (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                purchase_id INT UNSIGNED NOT NULL,
                medicine_id INT UNSIGNED NOT NULL,
                medicine_name VARCHAR(255) NOT NULL,
                batch_no VARCHAR(100) NOT NULL,
                manufacturing_date DATE DEFAULT NULL,
                expiry_date DATE NOT NULL,
                quantity INT NOT NULL,
                unit_cost DECIMAL(12,2) NOT NULL,
                total_cost DECIMAL(12,2) NOT NULL,
                KEY idx_purchase_items_purchase (purchase_id),
                CONSTRAINT fk_purchase_items_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                invoice_no VARCHAR(100) NOT NULL,
                customer_id INT UNSIGNED DEFAULT NULL,
                customer_name VARCHAR(190) DEFAULT 'Walk-in Customer',
                customer_phone VARCHAR(50) DEFAULT NULL,
                doctor_name VARCHAR(190) DEFAULT NULL,
                prescription_ref VARCHAR(120) DEFAULT NULL,
                subtotal DECIMAL(12,2) NOT NULL,
                discount DECIMAL(12,2) NOT NULL DEFAULT 0,
                tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(12,2) NOT NULL,
                paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                udhar_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                payment_method VARCHAR(40) DEFAULT 'Cash',
                fbr_invoice_no VARCHAR(120) DEFAULT NULL,
                sold_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sales_invoice_no (invoice_no),
                KEY idx_sales_created_at (created_at),
                KEY idx_sales_customer (customer_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sale_items (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                sale_id INT UNSIGNED NOT NULL,
                medicine_id INT UNSIGNED NOT NULL,
                medicine_name VARCHAR(255) NOT NULL,
                quantity INT NOT NULL,
                unit_price DECIMAL(12,2) NOT NULL,
                unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
                total_price DECIMAL(12,2) NOT NULL,
                KEY idx_sale_items_sale (sale_id),
                CONSTRAINT fk_sale_items_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_returns (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                sale_id INT UNSIGNED NOT NULL,
                invoice_no VARCHAR(100) NOT NULL,
                medicine_id INT UNSIGNED NOT NULL,
                medicine_name VARCHAR(255) NOT NULL,
                quantity INT NOT NULL,
                refund_amount DECIMAL(12,2) NOT NULL,
                reason TEXT DEFAULT NULL,
                restocked TINYINT(1) NOT NULL DEFAULT 1,
                processed_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_sales_returns_sale (sale_id),
                CONSTRAINT fk_sales_returns_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS udhar_transactions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NOT NULL,
                sale_id INT UNSIGNED DEFAULT NULL,
                txn_type VARCHAR(30) NOT NULL DEFAULT 'Udhar',
                amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                payment_method VARCHAR(40) DEFAULT 'Cash',
                note TEXT DEFAULT NULL,
                recorded_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_udhar_customer (customer_id),
                KEY idx_udhar_sale (sale_id),
                CONSTRAINT fk_udhar_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS pharmacy_settings (
                id INT UNSIGNED NOT NULL PRIMARY KEY,
                pharmacy_name VARCHAR(190) NOT NULL DEFAULT 'ZA-PharmaCare',
                tagline VARCHAR(255) DEFAULT 'Smart Pharmacy Suite',
                phone VARCHAR(50) DEFAULT '+92 300 0000000',
                address VARCHAR(500) NOT NULL DEFAULT 'Main Market, Pakistan',
                license_no VARCHAR(120) DEFAULT 'DRAP-LHR-001',
                fbr_pos_id VARCHAR(120) DEFAULT '',
                tax_rate DECIMAL(7,3) NOT NULL DEFAULT 0,
                footer_email VARCHAR(190) DEFAULT '',
                footer_credit VARCHAR(190) DEFAULT '',
                logo_path VARCHAR(255) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS system_security (
                id INT UNSIGNED NOT NULL PRIMARY KEY,
                is_locked TINYINT(1) NOT NULL DEFAULT 0,
                lock_reason TEXT DEFAULT NULL,
                unlock_token VARCHAR(64) DEFAULT NULL,
                locked_at DATETIME DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS security_logs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event_type VARCHAR(80) NOT NULL,
                details TEXT NOT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_security_logs_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_alert_dismissals (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                medicine_id INT UNSIGNED NOT NULL,
                expiry_date DATE NOT NULL,
                dismissed_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_stock_dismissal_medicine_expiry (medicine_id, expiry_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS medicine_order_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                medicine_name VARCHAR(255) NOT NULL,
                generic_name VARCHAR(255) DEFAULT NULL,
                manufacturer VARCHAR(190) DEFAULT NULL,
                category VARCHAR(100) NOT NULL DEFAULT 'Tablet',
                quantity INT NOT NULL DEFAULT 0,
                supplier_name VARCHAR(190) DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'Pending',
                added_by VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($schema as $statement) {
            $this->exec($statement);
        }
        return true;
    }

    private function seedDefaults(): void
    {
        $this->exec("INSERT INTO pharmacy_settings (id, pharmacy_name, tagline, phone, address) VALUES (1, 'ZA-PharmaCare', 'Smart Pharmacy Suite', '+92 300 0000000', 'Main Market, Pakistan')");
        $this->exec('INSERT INTO system_security (id, is_locked) VALUES (1, 0)');

        $defaultPassword = getenv('ZA_ADMIN_PASSWORD') ?: '';
        if ($defaultPassword !== '') {
            $this->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, 'Admin')")
                ->execute(['Administrator', 'admin', password_hash($defaultPassword, PASSWORD_DEFAULT)]);
        }

        $medicine = $this->prepare("INSERT INTO medicines (name, generic_name, manufacturer, category, batch_no, expiry_date, quantity, cost_price, selling_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $starterMedicines = [
            ['Panadol 500mg', 'Paracetamol', 'GSK Pakistan', 'Tablet', 'B-1042', '2027-09-15', 150, 28, 35],
            ['Augmentin 625mg', 'Amoxicillin + Clavulanic', 'GSK Pakistan', 'Antibiotic', 'B-2088', '2026-12-18', 8, 350, 420],
            ['Risek 20mg', 'Omeprazole', 'Getz Pharma', 'Capsule', 'B-3105', '2027-05-20', 65, 220, 280],
            ['Brufen Syrup 120ml', 'Ibuprofen', 'Abbott Pakistan', 'Syrup', 'B-4410', '2027-02-10', 12, 115, 150],
            ['Glucophage 500mg', 'Metformin', 'Merck / Martin Dow', 'Tablet', 'B-5591', '2028-01-30', 90, 95, 125],
            ['Azomax 500mg', 'Azithromycin', 'Sami Pharmaceuticals', 'Antibiotic', 'B-6612', '2026-11-10', 25, 410, 490]
        ];
        foreach ($starterMedicines as $values) {
            $medicine->execute($values);
        }

        $supplier = $this->prepare("INSERT INTO suppliers (company_name, contact_person, phone, city, license_no, balance) VALUES (?, ?, ?, ?, ?, 0)");
        $supplier->execute(['Muller & Phipps Pakistan', 'Kamran Siddiqui', '+92 321 445566', 'Lahore', 'DSL-LHR-8842']);
        $supplier->execute(['UDL Distribution (Pvt) Ltd', 'Tariq Mahmood', '+92 300 778899', 'Karachi', 'DSL-KHI-4410']);
    }

    private function tableColumns(string $table): array
    {
        $this->assertTable($table);
        return array_keys($this->tableColumnMetadata($table));
    }

    private function tableColumnMetadata(string $table): array
    {
        $this->assertTable($table);
        $columns = $this->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        $metadata = [];
        foreach ($columns as $column) {
            $metadata[$column['Field']] = $column;
        }
        return $metadata;
    }

    private function assertTable(string $table): void
    {
        if (!in_array($table, ZA_DATABASE_TABLES, true)) {
            throw new InvalidArgumentException('Unknown database table.');
        }
    }

    private function encodeCsvValue($value)
    {
        if ($value === null) {
            return '\N';
        }
        if (is_string($value) && str_starts_with($value, '\\')) {
            return '\\' . $value;
        }
        return $value;
    }

    private function decodeCsvValue($value)
    {
        if ($value === '\N') {
            return null;
        }
        if (is_string($value) && str_starts_with($value, '\\\\')) {
            return substr($value, 1);
        }
        return $value;
    }
}
