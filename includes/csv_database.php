<?php

class CsvBackedPDO extends PDO
{
    private const TABLES = [
        'users', 'medicines', 'manufacturers', 'customers', 'suppliers', 'purchases', 'purchase_items',
        'sales', 'sale_items', 'sales_returns',
        'udhar_transactions', 'pharmacy_settings', 'system_security', 'security_logs',
        'stock_alert_dismissals', 'medicine_order_requests'
    ];
    private const OPTIONAL_MIGRATION_TABLES = ['manufacturers', 'udhar_transactions', 'stock_alert_dismissals', 'medicine_order_requests'];
    private const DROPPED_LEGACY_COLUMNS = [
        'pharmacy_settings' => ['delivery_fee', 'free_delivery_min', 'pharmacist_whatsapp', 'store_enabled']
    ];

    private $directory;
    private $lockHandle;
    private $initialChanges = 0;
    private $needsInitialExport = false;
    private $hasPersisted = false;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if (!is_dir($this->directory) && !mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create the database folder.');
        }

        $this->lockHandle = fopen($this->directory . DIRECTORY_SEPARATOR . '.database.lock', 'c');
        if ($this->lockHandle === false || !flock($this->lockHandle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the CSV database for this request.');
        }

        try {
            parent::__construct('sqlite::memory:', null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            $this->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
            $this->sqliteCreateFunction('CURDATE', static function (): string {
                return date('Y-m-d');
            }, 0);
            $this->sqliteCreateFunction('NOW', static function (): string {
                return date('Y-m-d H:i:s');
            }, 0);
            $this->sqliteCreateFunction('CONCAT', static function (...$values) {
                foreach ($values as $value) {
                    if ($value === null) {
                        return null;
                    }
                }
                return implode('', array_map('strval', $values));
            }, -1);

            $existingFiles = 0;
            $missingRequired = false;
            $missingOptional = false;
            foreach (self::TABLES as $table) {
                if (is_file($this->csvPath($table))) {
                    $existingFiles++;
                } elseif (in_array($table, self::OPTIONAL_MIGRATION_TABLES, true)) {
                    $missingOptional = true;
                } else {
                    $missingRequired = true;
                }
            }
            if ($existingFiles !== 0 && $missingRequired) {
                throw new RuntimeException('The CSV database is incomplete; restore all table files from a full backup.');
            }
            $this->needsInitialExport = ($existingFiles === 0) || $missingOptional;

            $this->createSchema();
            foreach (self::TABLES as $table) {
                $path = $this->csvPath($table);
                if (is_file($path)) {
                    $this->importCsvFile($table, $path, false);
                }
            }
            if ($existingFiles === 0) {
                $this->seedDefaults();
            } else {
                // Backfill paid_amount on legacy sales rows that lacked udhar columns
                $this->exec("UPDATE sales SET paid_amount = total_amount WHERE paid_amount = 0 AND udhar_amount = 0 AND total_amount > 0 AND payment_method != 'Udhar'");
            }
            $this->migrateManufacturerCatalog();

            $this->initialChanges = $this->changeCount();
            register_shutdown_function(function (): void {
                $this->persistAndUnlock();
            });
        } catch (Throwable $error) {
            $this->unlock();
            throw $error;
        }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query = $this->rewriteSql($query);
        if ($fetchMode === null) {
            return parent::query($query);
        }
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->rewriteSql($query), $options);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->rewriteSql($statement));
    }

    public function getTableNames(): array
    {
        return self::TABLES;
    }

    public function csvDirectory(): string
    {
        return $this->directory;
    }

    public function exportTableCsv(string $table): string
    {
        $this->assertTable($table);
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Could not prepare a database CSV export.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $columns = $this->columns($table);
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
        foreach (self::TABLES as $table) {
            if (!isset($contents[$table . '.csv']) || !is_string($contents[$table . '.csv'])) {
                if (in_array($table, self::OPTIONAL_MIGRATION_TABLES, true)) {
                    continue;
                }
                throw new RuntimeException('The backup is missing ' . $table . '.csv.');
            }
        }

        $this->beginTransaction();
        try {
            foreach (array_reverse(self::TABLES) as $table) {
                $this->exec("DELETE FROM `$table`");
            }
            foreach (self::TABLES as $table) {
                if (!isset($contents[$table . '.csv']) || !is_string($contents[$table . '.csv'])) {
                    continue;
                }
                $stream = fopen('php://temp', 'w+b');
                if ($stream === false) {
                    throw new RuntimeException('Could not open a temporary stream for database restore.');
                }
                fwrite($stream, $contents[$table . '.csv']);
                rewind($stream);
                $this->importCsvStream($table, $stream);
                fclose($stream);
            }
            $this->migrateManufacturerCatalog();
            $this->commit();
        } catch (Throwable $error) {
            if ($this->inTransaction()) {
                $this->rollBack();
            }
            throw $error;
        }
    }

    private function createSchema(): void
    {
        $schema = [
            "CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, username TEXT NOT NULL UNIQUE,
                password TEXT NOT NULL, role TEXT DEFAULT 'Admin', profile_image TEXT DEFAULT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE medicines (
                id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT DEFAULT NULL,
                strength TEXT DEFAULT NULL, manufacturer TEXT DEFAULT NULL, category TEXT NOT NULL, batch_no TEXT NOT NULL,
                manufacturing_date TEXT DEFAULT NULL, expiry_date TEXT NOT NULL, quantity INTEGER NOT NULL DEFAULT 0,
                cost_price NUMERIC NOT NULL DEFAULT 0, selling_price NUMERIC NOT NULL DEFAULT 0,
                requires_rx INTEGER NOT NULL DEFAULT 0, is_cold_chain INTEGER NOT NULL DEFAULT 0,
                min_stock INTEGER NOT NULL DEFAULT 15, created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE manufacturers (
                id INTEGER PRIMARY KEY AUTOINCREMENT, company_name TEXT NOT NULL UNIQUE COLLATE NOCASE,
                contact_person TEXT DEFAULT NULL, phone TEXT DEFAULT NULL, email TEXT DEFAULT NULL,
                website TEXT DEFAULT NULL, address TEXT DEFAULT NULL, city TEXT DEFAULT NULL,
                license_no TEXT DEFAULT NULL, notes TEXT DEFAULT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, phone TEXT DEFAULT NULL,
                city TEXT DEFAULT 'Lahore', address TEXT DEFAULT NULL, allergies TEXT DEFAULT NULL,
                chronic_condition TEXT DEFAULT NULL, next_refill_date TEXT DEFAULT NULL, notes TEXT DEFAULT NULL,
                total_spent NUMERIC NOT NULL DEFAULT 0, udhar_balance NUMERIC NOT NULL DEFAULT 0,
                visits INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE suppliers (
                id INTEGER PRIMARY KEY AUTOINCREMENT, company_name TEXT NOT NULL, contact_person TEXT DEFAULT NULL,
                phone TEXT DEFAULT NULL, email TEXT DEFAULT NULL, city TEXT DEFAULT 'Lahore',
                license_no TEXT DEFAULT NULL, balance NUMERIC NOT NULL DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE purchases (
                id INTEGER PRIMARY KEY AUTOINCREMENT, supplier_id INTEGER NOT NULL, invoice_no TEXT NOT NULL,
                entry_type TEXT NOT NULL DEFAULT 'Purchase', total_amount NUMERIC NOT NULL DEFAULT 0,
                paid_amount NUMERIC NOT NULL DEFAULT 0, payment_status TEXT NOT NULL DEFAULT 'Paid',
                notes TEXT DEFAULT NULL, received_by TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT
            )",
            "CREATE TABLE purchase_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_id INTEGER NOT NULL, medicine_id INTEGER NOT NULL,
                medicine_name TEXT NOT NULL, batch_no TEXT NOT NULL, manufacturing_date TEXT DEFAULT NULL,
                expiry_date TEXT NOT NULL, quantity INTEGER NOT NULL, unit_cost NUMERIC NOT NULL,
                total_cost NUMERIC NOT NULL,
                FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE
            )",
            "CREATE TABLE sales (
                id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_no TEXT NOT NULL UNIQUE, customer_id INTEGER DEFAULT NULL,
                customer_name TEXT DEFAULT 'Walk-in Customer', customer_phone TEXT DEFAULT NULL,
                doctor_name TEXT DEFAULT NULL, prescription_ref TEXT DEFAULT NULL, subtotal NUMERIC NOT NULL,
                discount NUMERIC DEFAULT 0, tax_amount NUMERIC NOT NULL DEFAULT 0, total_amount NUMERIC NOT NULL,
                paid_amount NUMERIC NOT NULL DEFAULT 0, udhar_amount NUMERIC NOT NULL DEFAULT 0,
                payment_method TEXT DEFAULT 'Cash', fbr_invoice_no TEXT DEFAULT NULL, sold_by TEXT NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE sale_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INTEGER NOT NULL, medicine_id INTEGER NOT NULL,
                medicine_name TEXT NOT NULL, quantity INTEGER NOT NULL, unit_price NUMERIC NOT NULL,
                unit_cost NUMERIC NOT NULL DEFAULT 0, total_price NUMERIC NOT NULL,
                FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
            )",
            "CREATE TABLE sales_returns (
                id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INTEGER NOT NULL, invoice_no TEXT NOT NULL,
                medicine_id INTEGER NOT NULL, medicine_name TEXT NOT NULL, quantity INTEGER NOT NULL,
                refund_amount NUMERIC NOT NULL, reason TEXT DEFAULT NULL, restocked INTEGER NOT NULL DEFAULT 1,
                processed_by TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
            )",
            "CREATE TABLE udhar_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, sale_id INTEGER DEFAULT NULL,
                txn_type TEXT NOT NULL DEFAULT 'Udhar', amount NUMERIC NOT NULL DEFAULT 0,
                payment_method TEXT DEFAULT 'Cash', note TEXT DEFAULT NULL, recorded_by TEXT NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
            )",
            "CREATE TABLE pharmacy_settings (
                id INTEGER PRIMARY KEY DEFAULT 1, pharmacy_name TEXT NOT NULL DEFAULT 'ZA-PharmaCare',
                tagline TEXT DEFAULT 'Smart Pharmacy Suite', phone TEXT DEFAULT '+92 300 0000000',
                address TEXT DEFAULT 'Main Market, Pakistan', license_no TEXT DEFAULT 'DRAP-LHR-001',
                fbr_pos_id TEXT DEFAULT '', tax_rate NUMERIC NOT NULL DEFAULT 0,
                footer_email TEXT DEFAULT '', footer_credit TEXT DEFAULT '', logo_path TEXT DEFAULT NULL
            )",
            "CREATE TABLE system_security (
                id INTEGER PRIMARY KEY DEFAULT 1, is_locked INTEGER NOT NULL DEFAULT 0,
                lock_reason TEXT DEFAULT NULL, unlock_token TEXT DEFAULT NULL, locked_at TEXT DEFAULT NULL
            )",
            "CREATE TABLE security_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT NOT NULL, details TEXT NOT NULL,
                ip_address TEXT DEFAULT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE stock_alert_dismissals (
                id INTEGER PRIMARY KEY AUTOINCREMENT, medicine_id INTEGER NOT NULL,
                expiry_date TEXT NOT NULL, dismissed_by TEXT NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(medicine_id, expiry_date)
            )",
            "CREATE TABLE medicine_order_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, medicine_name TEXT NOT NULL,
                generic_name TEXT DEFAULT NULL, manufacturer TEXT DEFAULT NULL,
                category TEXT NOT NULL DEFAULT 'Tablet', quantity INTEGER NOT NULL DEFAULT 0,
                supplier_name TEXT DEFAULT NULL, notes TEXT DEFAULT NULL,
                status TEXT NOT NULL DEFAULT 'Pending', added_by TEXT NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )"
        ];
        $this->exec('PRAGMA foreign_keys = OFF');
        foreach ($schema as $statement) {
            $this->exec($statement);
        }
        $this->exec('PRAGMA foreign_keys = ON');
    }

    private function seedDefaults(): void
    {
        $this->exec("INSERT INTO pharmacy_settings (id, pharmacy_name, tagline, phone, address) VALUES (1, 'ZA-PharmaCare', 'Smart Pharmacy Suite', '+92 300 0000000', 'Main Market, Pakistan')");
        $this->exec("INSERT INTO system_security (id, is_locked) VALUES (1, 0)");

        $defaultPassword = getenv('ZA_ADMIN_PASSWORD') ?: '';
        if ($defaultPassword !== '') {
            $this->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)")
                ->execute(['Administrator', 'admin', password_hash($defaultPassword, PASSWORD_DEFAULT), 'Admin']);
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
        $supplier->execute(['Muller & Phipps Pakistan', 'Kamran Siddiqui', '+92 321 4455667', 'Lahore', 'DSL-LHR-8842']);
        $supplier->execute(['UDL Distribution (Pvt) Ltd', 'Tariq Mahmood', '+92 300 7788990', 'Karachi', 'DSL-KHI-4410']);
    }

    private function migrateManufacturerCatalog(): void
    {
        $insert = $this->prepare('INSERT OR IGNORE INTO manufacturers (company_name) VALUES (?)');
        foreach ($this->query("SELECT DISTINCT TRIM(manufacturer) FROM medicines WHERE manufacturer IS NOT NULL AND TRIM(manufacturer) <> ''")->fetchAll(PDO::FETCH_COLUMN) as $companyName) {
            $insert->execute([$companyName]);
        }
        $normalize = $this->prepare('UPDATE medicines SET manufacturer = ? WHERE lower(trim(manufacturer)) = lower(trim(?)) AND manufacturer <> ?');
        foreach ($this->query('SELECT company_name FROM manufacturers')->fetchAll(PDO::FETCH_COLUMN) as $companyName) {
            $normalize->execute([$companyName, $companyName, $companyName]);
        }
    }

    private function importCsvFile(string $table, string $path, bool $replace): void
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException("Could not read database file $table.csv.");
        }
        $this->importCsvStream($table, $stream, $replace);
        fclose($stream);
    }

    private function importCsvStream(string $table, $stream, bool $replace = false): void
    {
        $this->assertTable($table);
        $headers = fgetcsv($stream);
        if (!is_array($headers) || !$headers) {
            throw new RuntimeException("The $table.csv database file has no header row.");
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
        $columns = $this->columns($table);
        $importIndexes = [];
        $importHeaders = [];
        foreach ($headers as $index => $header) {
            if (in_array($header, $columns, true)) {
                $importIndexes[] = $index;
                $importHeaders[] = $header;
            } elseif (in_array($header, self::DROPPED_LEGACY_COLUMNS[$table] ?? [], true)) {
                $this->needsInitialExport = true;
            } else {
                throw new RuntimeException("The $table.csv file contains an unknown column: $header.");
            }
        }
        if (count($headers) !== count($columns)) {
            $this->needsInitialExport = true;
        }
        if ($replace) {
            $this->exec("DELETE FROM `$table`");
        }
        $quotedHeaders = array_map(static function (string $header): string {
            return '`' . str_replace('`', '``', $header) . '`';
        }, $importHeaders);
        $placeholders = implode(',', array_fill(0, count($importHeaders), '?'));
        $insert = $this->prepare("INSERT INTO `$table` (" . implode(',', $quotedHeaders) . ") VALUES ($placeholders)");
        $line = 1;
        while (($row = fgetcsv($stream)) !== false) {
            $line++;
            if (count($row) !== count($headers)) {
                throw new RuntimeException("$table.csv has an invalid row at line $line.");
            }
            $importRow = [];
            foreach ($importIndexes as $index) {
                $importRow[] = $row[$index];
            }
            $insert->execute(array_map([$this, 'decodeCsvValue'], $importRow));
        }
    }

    private function columns(string $table): array
    {
        $this->assertTable($table);
        $result = $this->query("PRAGMA table_info(`$table`)")->fetchAll(PDO::FETCH_ASSOC);
        return array_column($result, 'name');
    }

    private function csvPath(string $table): string
    {
        $this->assertTable($table);
        return $this->directory . DIRECTORY_SEPARATOR . $table . '.csv';
    }

    private function assertTable(string $table): void
    {
        if (!in_array($table, self::TABLES, true)) {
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

    private function rewriteSql(string $sql): string
    {
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql);
        $sql = preg_replace_callback('/\bDATE_ADD\(\s*CURDATE\(\)\s*,\s*INTERVAL\s+(\d+)\s+(DAY|MONTH|YEAR)\s*\)/i', static function (array $match): string {
            return "date(CURDATE(), '+" . $match[1] . ' ' . strtolower($match[2]) . "')";
        }, $sql);
        $sql = preg_replace_callback('/\bDATE_SUB\(\s*CURDATE\(\)\s*,\s*INTERVAL\s+(\d+)\s+(DAY|MONTH|YEAR)\s*\)/i', static function (array $match): string {
            return "date(CURDATE(), '-" . $match[1] . ' ' . strtolower($match[2]) . "')";
        }, $sql);
        $sql = preg_replace_callback('/\bGROUP_CONCAT\((.*?)\s+SEPARATOR\s+([\'"])(.*?)\2\)/is', static function (array $match): string {
            return 'GROUP_CONCAT(' . $match[1] . ', ' . $match[2] . $match[3] . $match[2] . ')';
        }, $sql);
        $sql = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql);
        $sql = preg_replace('/\bGREATEST\s*\(/i', 'MAX(', $sql);
        $sql = preg_replace('/\bCURDATE\s*\(\s*\)/i', "date('now', 'localtime')", $sql);
        $sql = preg_replace('/\bNOW\s*\(\s*\)/i', "datetime('now', 'localtime')", $sql);
        return $sql;
    }

    private function changeCount(): int
    {
        return (int)$this->query('SELECT total_changes()')->fetchColumn();
    }

    private function persistAndUnlock(): void
    {
        if ($this->hasPersisted) {
            return;
        }
        $this->hasPersisted = true;
        try {
            if ($this->inTransaction()) {
                $this->rollBack();
            }
            if ($this->needsInitialExport || $this->changeCount() !== $this->initialChanges) {
                foreach (self::TABLES as $table) {
                    $temporaryPath = $this->csvPath($table) . '.tmp';
                    $content = $this->exportTableCsv($table);
                    if (file_put_contents($temporaryPath, $content, LOCK_EX) === false
                        || !rename($temporaryPath, $this->csvPath($table))) {
                        throw new RuntimeException("Could not save database file $table.csv.");
                    }
                }
            }
        } catch (Throwable $error) {
            error_log('CSV database save failed: ' . $error->getMessage());
        } finally {
            $this->unlock();
        }
    }

    private function unlock(): void
    {
        if (is_resource($this->lockHandle)) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
            $this->lockHandle = null;
        }
    }
}
