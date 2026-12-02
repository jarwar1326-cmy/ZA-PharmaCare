<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================================
// DEVELOPER / OWNER PROTECTION SETTINGS
// ============================================================
define('DEV_EMAIL', getenv('ZA_DEV_EMAIL') ?: '');
define('DEV_PHONE', getenv('ZA_DEV_PHONE') ?: '');
define('DEV_MASTER_KEY', getenv('ZA_DEV_MASTER_KEY') ?: '');
define('DEV_WEBHOOK_URL', getenv('ZA_DEV_WEBHOOK_URL') ?: '');

$host = getenv('ZA_DB_HOST') ?: 'localhost';
$dbname = getenv('ZA_DB_NAME') ?: 'za_pharmacare';
$username = getenv('ZA_DB_USER') ?: 'root';
$password = getenv('ZA_DB_PASSWORD') ?: '';

try {
    // Connect without DB first to auto-create database if missing
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$dbname`");

    // Auto-install tables & default data on first run
    autoInstallSystem($pdo);
} catch (PDOException $e) {
    die("Database Connection Failed: " . $e->getMessage());
}

function autoInstallSystem($pdo) {
    $hasSecurity = $pdo->query("SHOW TABLES LIKE 'system_security'")->rowCount() > 0;
    $isFreshUsers = $pdo->query("SHOW TABLES LIKE 'users'")->rowCount() === 0;

    if (!$hasSecurity || $isFreshUsers) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                username VARCHAR(50) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(20) DEFAULT 'Admin',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS medicines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                generic_name VARCHAR(150) DEFAULT NULL,
                category VARCHAR(50) NOT NULL,
                batch_no VARCHAR(50) NOT NULL,
                expiry_date DATE NOT NULL,
                quantity INT NOT NULL DEFAULT 0,
                cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS sales (
                id INT AUTO_INCREMENT PRIMARY KEY,
                invoice_no VARCHAR(30) NOT NULL UNIQUE,
                customer_name VARCHAR(100) DEFAULT 'Walk-in Customer',
                subtotal DECIMAL(10,2) NOT NULL,
                discount DECIMAL(10,2) DEFAULT 0.00,
                total_amount DECIMAL(10,2) NOT NULL,
                payment_method VARCHAR(30) DEFAULT 'Cash',
                sold_by VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE IF NOT EXISTS sale_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sale_id INT NOT NULL,
                medicine_id INT NOT NULL,
                medicine_name VARCHAR(150) NOT NULL,
                quantity INT NOT NULL,
                unit_price DECIMAL(10,2) NOT NULL,
                total_price DECIMAL(10,2) NOT NULL,
                FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
            );
            CREATE TABLE IF NOT EXISTS pharmacy_settings (
                id INT PRIMARY KEY DEFAULT 1,
                pharmacy_name VARCHAR(150) NOT NULL DEFAULT 'ZA-PharmaCare',
                tagline VARCHAR(150) DEFAULT 'Smart Pharmacy Suite',
                phone VARCHAR(50) DEFAULT '+92 300 0000000',
                address VARCHAR(255) DEFAULT 'Main Market, Pakistan',
                logo_path VARCHAR(255) DEFAULT NULL
            );
            CREATE TABLE IF NOT EXISTS system_security (
                id INT PRIMARY KEY DEFAULT 1,
                is_locked TINYINT(1) NOT NULL DEFAULT 0,
                lock_reason VARCHAR(255) DEFAULT NULL,
                unlock_token VARCHAR(100) DEFAULT NULL,
                locked_at DATETIME DEFAULT NULL
            );
            CREATE TABLE IF NOT EXISTS security_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                event_type VARCHAR(100) NOT NULL,
                details TEXT NOT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ");

        $pdo->exec("INSERT IGNORE INTO pharmacy_settings (id, pharmacy_name, tagline, phone, address) VALUES (1, 'ZA-PharmaCare', 'Smart Pharmacy Suite', '+92 300 0000000', 'Main Market, Pakistan')");
        $pdo->exec("INSERT IGNORE INTO system_security (id, is_locked) VALUES (1, 0)");

        $defaultPassword = getenv('ZA_ADMIN_PASSWORD') ?: '';
        if ($defaultPassword !== '' && $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() == 0) {
            $pdo->prepare("INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)")
                ->execute(['Administrator', 'admin', password_hash($defaultPassword, PASSWORD_DEFAULT), 'Admin']);
        }

        if ($isFreshUsers && $pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn() == 0) {
            $pdo->exec("
                INSERT INTO medicines (name, generic_name, category, batch_no, expiry_date, quantity, cost_price, selling_price) VALUES
                ('Panadol 500mg', 'Paracetamol', 'Tablet', 'B-1042', '2027-09-15', 150, 28.00, 35.00),
                ('Augmentin 625mg', 'Amoxicillin + Clavulanic', 'Antibiotic', 'B-2088', '2026-12-18', 8, 350.00, 420.00),
                ('Risek 20mg', 'Omeprazole', 'Capsule', 'B-3105', '2027-05-20', 65, 220.00, 280.00),
                ('Brufen Syrup 120ml', 'Ibuprofen', 'Syrup', 'B-4410', '2027-02-10', 12, 115.00, 150.00),
                ('Glucophage 500mg', 'Metformin', 'Tablet', 'B-5591', '2028-01-30', 90, 95.00, 125.00),
                ('Azomax 500mg', 'Azithromycin', 'Antibiotic', 'B-6612', '2026-11-10', 25, 410.00, 490.00);
            ");
        }
    }

    // Auto-create data folder & Excel CSV files if missing
    $dataDir = __DIR__ . '/data';
    if (!is_dir($dataDir)) @mkdir($dataDir, 0755, true);
    if (!is_dir(__DIR__ . '/uploads')) @mkdir(__DIR__ . '/uploads', 0755, true);

    if (!file_exists($dataDir . '/pos.csv') || !file_exists($dataDir . '/sales.csv') || !file_exists($dataDir . '/inventory.csv') || !file_exists($dataDir . '/settings.csv')) {
        syncAllExcelFiles($pdo);
    }
}

// ============================================================
// EXCEL (CSV) AUTO-SYNC ENGINE -> data/ folder
// ============================================================
function writeCsvFile($filename, $headers, $rows) {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fp = @fopen($dir . '/' . $filename, 'w');
    if (!$fp) return;
    fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for MS Excel
    fputcsv($fp, $headers);
    foreach ($rows as $row) {
        fputcsv($fp, $row);
    }
    fclose($fp);
}

function syncPosExcel($pdo) {
    $rows = $pdo->query("
        SELECT s.invoice_no, s.created_at, s.customer_name, si.medicine_name, si.quantity, si.unit_price, si.total_price, s.payment_method, s.sold_by
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        ORDER BY s.id DESC, si.id ASC
    ")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('pos.csv', ['Invoice No', 'Date & Time', 'Customer', 'Medicine Name', 'Quantity', 'Unit Price (PKR)', 'Line Total (PKR)', 'Payment Method', 'Cashier'], $rows);
}

function syncSalesExcel($pdo) {
    $rows = $pdo->query("
        SELECT s.invoice_no, s.created_at, s.customer_name,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (Qty: ', si.quantity, ')') SEPARATOR ' | ') FROM sale_items si WHERE si.sale_id = s.id), 'N/A') as items_detail,
               s.subtotal, s.discount, s.total_amount, s.payment_method, s.sold_by
        FROM sales s
        ORDER BY s.id DESC
    ")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('sales.csv', ['Invoice No', 'Date & Time', 'Customer Name', 'Medicines & Quantities', 'Subtotal (PKR)', 'Discount (PKR)', 'Total Paid (PKR)', 'Payment Method', 'Cashier'], $rows);
}

function syncInventoryExcel($pdo) {
    $rows = $pdo->query("SELECT id, name, generic_name, category, batch_no, expiry_date, quantity, cost_price, selling_price FROM medicines ORDER BY id DESC")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('inventory.csv', ['ID', 'Medicine Name', 'Generic Formula', 'Category', 'Batch No', 'Expiry Date', 'Stock Qty', 'Cost Price (PKR)', 'Selling Price (PKR)'], $rows);
}

function syncSettingsExcel($pdo) {
    $p = getPharmacySettings($pdo);
    $users = $pdo->query("SELECT id, name, username, role, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_NUM);
    $rows = [
        ['PHARMACY BRANDING', 'Pharmacy Name', $p['pharmacy_name'], 'Phone', $p['phone'], 'Address', $p['address']],
        ['---', '---', '---', '---', '---', '---', '---'],
        ['USER ID', 'Full Name', 'Username', 'Role / Access', 'Created At', '', '']
    ];
    foreach ($users as $u) {
        $rows[] = [$u[0], $u[1], $u[2], $u[3], $u[4], '', ''];
    }
    writeCsvFile('settings.csv', ['Section / ID', 'Field / Name', 'Value / Username', 'Info / Role', 'Detail / Date', 'Extra 1', 'Extra 2'], $rows);
}

function syncAllExcelFiles($pdo) {
    syncPosExcel($pdo);
    syncSalesExcel($pdo);
    syncInventoryExcel($pdo);
    syncSettingsExcel($pdo);
}

// ============================================================
// HELPERS & SECURITY
// ============================================================
function getPharmacySettings($pdo) {
    $stmt = $pdo->query("SELECT * FROM pharmacy_settings WHERE id = 1");
    return $stmt->fetch() ?: ['pharmacy_name' => 'ZA-PharmaCare', 'tagline' => 'Smart Pharmacy Suite', 'phone' => '+92 300 0000000', 'address' => 'Pakistan', 'logo_path' => null];
}

function checkSystemLock($pdo) {
    $current = basename($_SERVER['PHP_SELF']);
    if (in_array($current, ['locked.php', 'unlock.php'])) return;
    $sec = $pdo->query("SELECT is_locked FROM system_security WHERE id = 1")->fetch();
    if ($sec && (int)$sec['is_locked'] === 1) {
        header("Location: locked.php");
        exit;
    }
}

function triggerSecurityLock($pdo, $reason) {
    $token = strtoupper(bin2hex(random_bytes(4)));
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $pdo->prepare("UPDATE system_security SET is_locked = 1, lock_reason = ?, unlock_token = ?, locked_at = NOW() WHERE id = 1")->execute([$reason, $token]);
    $pdo->prepare("INSERT INTO security_logs (event_type, details, ip_address) VALUES ('SECURITY_LOCK', ?, ?)")->execute([$reason . " | Approval Code: " . $token, $ip]);

    $pharmacy = getPharmacySettings($pdo);
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $dir = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
    $unlockUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/unlock.php?token=' . $token;

    $subject = "SECURITY ALERT: Password/Admin Changed on " . $pharmacy['pharmacy_name'];
    $message = "Alert! Admin credentials modified on " . $pharmacy['pharmacy_name'] . ".\nReason: $reason\nIP: $ip\nApproval Code: $token\nUnlock Link: $unlockUrl\n";
    @mail(DEV_EMAIL, $subject, $message, "From: security@zapharmacare.local");

    if (DEV_WEBHOOK_URL !== '') {
        $ctx = stream_context_create(['http' => ['timeout' => 2]]);
        @file_get_contents(str_replace('{MSG}', urlencode($message), DEV_WEBHOOK_URL), false, $ctx);
    }
}

function requireLogin() {
    global $pdo;
    checkSystemLock($pdo);
    if (empty($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}

function isAdmin() {
    return ($_SESSION['role'] ?? '') === 'Admin';
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access Denied! Admin permission required.'];
        header("Location: pos.php");
        exit;
    }
}

function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}
?>