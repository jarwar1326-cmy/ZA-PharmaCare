<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DEV_EMAIL', getenv('ZA_DEV_EMAIL') ?: 'za.software.solutions1326@gmail.com');
define('DEV_PHONE', getenv('ZA_DEV_PHONE') ?: '03103932884');
define('DEV_NAME', 'Zohaib Aslam');
define('DEV_COMPANY', 'ZA Software Solutions');
define('DEV_MASTER_KEY', getenv('ZA_DEV_MASTER_KEY') ?: '');
define('DEV_WEBHOOK_URL', getenv('ZA_DEV_WEBHOOK_URL') ?: '');

$databaseDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'database';
if (!is_dir($databaseDirectory) && !mkdir($databaseDirectory, 0755, true) && !is_dir($databaseDirectory)) {
    throw new RuntimeException('Could not create the database folder.');
}
$databaseLock = fopen($databaseDirectory . DIRECTORY_SEPARATOR . '.database.lock', 'c');
if ($databaseLock === false) {
    throw new RuntimeException('Could not lock the database for this request.');
}
if (!flock($databaseLock, LOCK_EX)) {
    fclose($databaseLock);
    throw new RuntimeException('Could not lock the database for this request.');
}
register_shutdown_function(static function () use (&$databaseLock): void {
    if (is_resource($databaseLock)) {
        flock($databaseLock, LOCK_UN);
        fclose($databaseLock);
        $databaseLock = null;
    }
});

require_once __DIR__ . '/includes/mysql_database.php';
$pdo = new MysqlBackedPDO();

foreach (['data', 'uploads'] as $directory) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $directory);
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        throw new RuntimeException("Could not create the $directory folder.");
    }
}

define('APP_INSTALL_MARKER', __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '.installed');

function isAppInstalled($pdo) {
    if (is_file(APP_INSTALL_MARKER)) {
        return true;
    }
    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    return $userCount > 0;
}

function requireFreshInstall() {
    global $pdo;
    $current = basename($_SERVER['PHP_SELF']);
    $publicInstallerPages = ['install.php', 'legal.php', 'terms.php', 'locked.php', 'unlock.php'];
    if (!isAppInstalled($pdo) && !in_array($current, $publicInstallerPages, true)) {
        header('Location: install.php');
        exit;
    }
}

requireFreshInstall();

function writeCsvFile($filename, $headers, $rows) {
    $dir = __DIR__ . '/data';
    $fp = fopen($dir . '/' . $filename, 'w');
    if (!$fp) {
        throw new RuntimeException("Could not write data/$filename.");
    }
    fwrite($fp, "\xEF\xBB\xBF");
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
               COALESCE((SELECT SUM(sr.refund_amount) FROM sales_returns sr WHERE sr.sale_id = s.id), 0) as refunded_total,
               s.total_amount - COALESCE((SELECT SUM(sr.refund_amount) FROM sales_returns sr WHERE sr.sale_id = s.id), 0) as net_total,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(sr.medicine_name, ' (Qty: ', sr.quantity, ')') SEPARATOR ' | ') FROM sales_returns sr WHERE sr.sale_id = s.id), '') as returns_detail,
               s.subtotal, s.discount, s.tax_amount, s.total_amount, s.paid_amount, s.udhar_amount, s.payment_method, s.sold_by
        FROM sales s
        ORDER BY s.id DESC
    ")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('sales.csv', ['Invoice No', 'Date & Time', 'Customer Name', 'Medicines & Quantities', 'Refunded (PKR)', 'Net Sales (PKR)', 'Returned Medicines', 'Subtotal (PKR)', 'Discount (PKR)', 'Tax (PKR)', 'Original Total (PKR)', 'Paid (PKR)', 'Udhar (PKR)', 'Payment Method', 'Cashier'], $rows);
}

function syncInventoryExcel($pdo) {
    $rows = $pdo->query("SELECT id, name, generic_name, strength, manufacturer, category, batch_no, manufacturing_date, expiry_date, quantity, cost_price, selling_price, requires_rx, is_cold_chain FROM medicines ORDER BY id DESC")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('inventory.csv', ['ID', 'Medicine Name', 'Generic Formula', 'Strength', 'Manufacturer', 'Category', 'Batch No', 'Manufacturing Date', 'Expiry Date', 'Stock Qty', 'Cost Price (PKR)', 'Selling Price (PKR)', 'Rx Required', 'Cold Chain'], $rows);
}

function medicineDisplayDetails(array $medicine): array {
    $name = trim((string)($medicine['name'] ?? ''));
    $strength = trim((string)($medicine['strength'] ?? ''));
    if (preg_match('/^(.*?)\s+((?:\d+(?:\.\d+)?\s*)(?:mg|mcg|g|ml|iu)(?:\s*\/\s*\d+(?:\.\d+)?\s*(?:mg|mcg|g|ml))?)$/i', $name, $parts)) {
        $name = trim($parts[1]) ?: $name;
        if ($strength === '') $strength = trim($parts[2]);
    }
    return ['name' => $name, 'strength' => $strength];
}

function medicineVariantGroupKey(array $medicine): string {
    $details = medicineDisplayDetails($medicine);
    return implode("\x1F", [
        strtolower($details['name']),
        strtolower(trim((string)($medicine['generic_name'] ?? ''))),
        strtolower(trim((string)($medicine['manufacturer'] ?? ''))),
        strtolower(trim((string)($medicine['category'] ?? '')))
    ]);
}

function syncSettingsExcel($pdo) {
    $pharmacy = getPharmacySettings($pdo);
    $users = $pdo->query("SELECT id, name, username, role, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_NUM);
    $rows = [
        ['PHARMACY BRANDING', 'Pharmacy Name', $pharmacy['pharmacy_name'], 'Phone', $pharmacy['phone'], 'Address', $pharmacy['address']],
        ['---', '---', '---', '---', '---', '---', '---'],
        ['USER ID', 'Full Name', 'Username', 'Role / Access', 'Created At', '', '']
    ];
    foreach ($users as $user) {
        $rows[] = [$user[0], $user[1], $user[2], $user[3], $user[4], '', ''];
    }
    writeCsvFile('settings.csv', ['Section / ID', 'Field / Name', 'Value / Username', 'Info / Role', 'Detail / Date', 'Extra 1', 'Extra 2'], $rows);
}

function syncCustomersExcel($pdo) {
    $rows = $pdo->query("SELECT id, name, phone, city, chronic_condition, next_refill_date, allergies, visits, total_spent, udhar_balance, created_at FROM customers ORDER BY id DESC")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('customers.csv', ['ID', 'Patient/Customer Name', 'Phone', 'City', 'Chronic Condition', 'Next Refill Date', 'Allergies', 'Visits', 'Total Spent (PKR)', 'Udhar Balance (PKR)', 'Created At'], $rows);
}

function syncUdharExcel($pdo) {
    $rows = $pdo->query("
        SELECT u.id, c.name, c.phone, u.txn_type, u.amount, u.payment_method, u.note, u.recorded_by, u.created_at
        FROM udhar_transactions u
        JOIN customers c ON c.id = u.customer_id
        ORDER BY u.id DESC
    ")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('udhar.csv', ['Txn ID', 'Customer Name', 'Phone', 'Type', 'Amount (PKR)', 'Method', 'Note', 'Recorded By', 'Date & Time'], $rows);
}

function syncPurchasesExcel($pdo) {
    $rows = $pdo->query("
        SELECT p.invoice_no, p.entry_type, sup.company_name, p.total_amount, p.paid_amount, p.payment_status, p.received_by, p.created_at
        FROM purchases p
        JOIN suppliers sup ON sup.id = p.supplier_id
        ORDER BY p.id DESC
    ")->fetchAll(PDO::FETCH_NUM);
    writeCsvFile('purchases.csv', ['Supplier Invoice', 'Type', 'Supplier Company', 'Total (PKR)', 'Paid (PKR)', 'Status', 'Handled By', 'Date & Time'], $rows);
}

function syncAllExcelFiles($pdo) {
    syncPosExcel($pdo);
    syncSalesExcel($pdo);
    syncInventoryExcel($pdo);
    syncSettingsExcel($pdo);
    syncCustomersExcel($pdo);
    syncPurchasesExcel($pdo);
    syncUdharExcel($pdo);
}

function executeSaleTransaction($pdo, array $items, array $meta = []) {
    if (empty($items)) {
        throw new Exception('Cart is empty');
    }

    $pharmacy = getPharmacySettings($pdo);
    $customerName = trim($meta['customer_name'] ?? '') ?: 'Walk-in Customer';
    $customerPhone = trim($meta['customer_phone'] ?? '');
    $customerId = !empty($meta['customer_id']) ? (int)$meta['customer_id'] : null;
    $doctorName = trim($meta['doctor_name'] ?? '');
    $prescriptionRef = trim($meta['prescription_ref'] ?? '');
    $paymentMethod = trim($meta['payment_method'] ?? '') ?: 'Cash';
    $discount = max(0, round((float)($meta['discount'] ?? 0), 2));
    $cashier = trim($meta['cashier'] ?? ($_SESSION['user_name'] ?? 'Admin'));

    $pdo->beginTransaction();
    try {
        $subtotal = 0;
        $verifiedItems = [];

        foreach ($items as $requestedItem) {
            $medicineId = (int)($requestedItem['id'] ?? $requestedItem['medicine_id'] ?? 0);
            $quantity = (int)($requestedItem['qty'] ?? $requestedItem['quantity'] ?? 0);
            if ($medicineId <= 0 || $quantity <= 0) {
                throw new Exception('Invalid medicine or quantity');
            }

            $stmt = $pdo->prepare('SELECT * FROM medicines WHERE id = ? FOR UPDATE');
            $stmt->execute([$medicineId]);
            $medicine = $stmt->fetch();
            if (!$medicine) {
                throw new Exception("Medicine not found (#$medicineId)");
            }
            if ((int)$medicine['quantity'] < $quantity) {
                throw new Exception('Insufficient stock for ' . $medicine['name'] . ' (Available: ' . $medicine['quantity'] . ')');
            }

            $pdo->prepare('UPDATE medicines SET quantity = quantity - ? WHERE id = ?')->execute([$quantity, $medicineId]);
            $lineTotal = round((float)$medicine['selling_price'] * $quantity, 2);
            $subtotal += $lineTotal;
            $displayDetails = medicineDisplayDetails($medicine);
            $verifiedItems[] = [
                'medicine_id' => $medicineId,
                'medicine_name' => $displayDetails['name'] . ($displayDetails['strength'] !== '' ? ' (' . $displayDetails['strength'] . ')' : ''),
                'quantity' => $quantity,
                'unit_price' => (float)$medicine['selling_price'],
                'unit_cost' => (float)$medicine['cost_price'],
                'total_price' => $lineTotal,
                'requires_rx' => (int)$medicine['requires_rx'],
                'is_cold_chain' => (int)$medicine['is_cold_chain']
            ];
        }

        if ($discount > $subtotal) {
            throw new Exception('Discount cannot be greater than the sale subtotal.');
        }

        $taxable = max(0, $subtotal - $discount);
        $taxRate = max(0, (float)($pharmacy['tax_rate'] ?? 0));
        $taxAmount = isset($meta['tax_amount']) ? max(0, (float)$meta['tax_amount']) : round($taxable * ($taxRate / 100), 2);
        $totalAmount = round($taxable + $taxAmount, 2);
        $isUdhar = strcasecmp($paymentMethod, 'Udhar') === 0;
        $paidAmount = $isUdhar ? round(min($totalAmount, max(0, (float)($meta['paid_amount'] ?? 0))), 2) : $totalAmount;
        $udharAmount = round(max(0, $totalAmount - $paidAmount), 2);
        $invoiceNo = 'ZA-' . date('ymd') . '-' . random_int(100, 999);
        $fbrInvoiceNo = !empty($pharmacy['fbr_pos_id']) ? ($pharmacy['fbr_pos_id'] . '-' . date('ymdHis') . '-' . random_int(10, 99)) : null;

        if ($udharAmount > 0 && !$customerId && $customerPhone === '' && strcasecmp($customerName, 'Walk-in Customer') === 0) {
            throw new Exception('Please select a customer or enter Customer Name & Phone for Udhar billing.');
        }

        if (!$customerId && ($customerPhone !== '' || $udharAmount > 0)) {
            if ($customerPhone !== '') {
                $customerStatement = $pdo->prepare('SELECT id FROM customers WHERE phone = ? LIMIT 1');
                $customerStatement->execute([$customerPhone]);
                $existingCustomerId = $customerStatement->fetchColumn();
            } else {
                $customerStatement = $pdo->prepare('SELECT id FROM customers WHERE LOWER(name) = LOWER(?) LIMIT 1');
                $customerStatement->execute([$customerName]);
                $existingCustomerId = $customerStatement->fetchColumn();
            }
            if ($existingCustomerId) {
                $customerId = (int)$existingCustomerId;
            } else {
                $pdo->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)')->execute([$customerName, $customerPhone ?: null]);
                $customerId = (int)$pdo->lastInsertId();
            }
        }
        if ($customerId) {
            $pdo->prepare('UPDATE customers SET total_spent = total_spent + ?, udhar_balance = udhar_balance + ?, visits = visits + 1 WHERE id = ?')
                ->execute([$totalAmount, $udharAmount, $customerId]);
        }

        $pdo->prepare('INSERT INTO sales (invoice_no, customer_id, customer_name, customer_phone, doctor_name, prescription_ref, subtotal, discount, tax_amount, total_amount, paid_amount, udhar_amount, payment_method, fbr_invoice_no, sold_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$invoiceNo, $customerId, $customerName, $customerPhone ?: null, $doctorName ?: null, $prescriptionRef ?: null, $subtotal, $discount, $taxAmount, $totalAmount, $paidAmount, $udharAmount, $paymentMethod, $fbrInvoiceNo, $cashier]);
        $saleId = (int)$pdo->lastInsertId();
        $insertItem = $pdo->prepare('INSERT INTO sale_items (sale_id, medicine_id, medicine_name, quantity, unit_price, unit_cost, total_price) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($verifiedItems as $item) {
            $insertItem->execute([$saleId, $item['medicine_id'], $item['medicine_name'], $item['quantity'], $item['unit_price'], $item['unit_cost'], $item['total_price']]);
        }
        if ($udharAmount > 0 && $customerId) {
            $pdo->prepare("INSERT INTO udhar_transactions (customer_id, sale_id, txn_type, amount, payment_method, note, recorded_by) VALUES (?, ?, 'Udhar', ?, 'Udhar', ?, ?)")
                ->execute([$customerId, $saleId, $udharAmount, "POS Invoice $invoiceNo (Total: Rs. $totalAmount, Paid: Rs. $paidAmount)", $cashier]);
        }
        $pdo->commit();
    } catch (Exception $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    syncPosExcel($pdo);
    syncSalesExcel($pdo);
    syncInventoryExcel($pdo);
    if ($customerId) {
        syncCustomersExcel($pdo);
    }
    if ($udharAmount > 0) {
        syncUdharExcel($pdo);
    }

    return [
        'id' => $saleId,
        'invoice_no' => $invoiceNo,
        'fbr_invoice_no' => $fbrInvoiceNo,
        'customer_name' => $customerName,
        'customer_phone' => $customerPhone,
        'doctor_name' => $doctorName,
        'prescription_ref' => $prescriptionRef,
        'payment_method' => $paymentMethod,
        'cashier' => $cashier,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'tax_amount' => $taxAmount,
        'total_amount' => $totalAmount,
        'paid_amount' => $paidAmount,
        'udhar_amount' => $udharAmount,
        'date' => date('d M Y, h:i A'),
        'items' => $verifiedItems
    ];
}

function getPharmacySettings($pdo) {
    $stmt = $pdo->query('SELECT * FROM pharmacy_settings WHERE id = 1');
    return $stmt->fetch() ?: [
        'pharmacy_name' => 'Pharmacy', 'tagline' => 'Smart Pharmacy Suite',
        'phone' => '+92 300 0000000', 'address' => 'Pakistan', 'logo_path' => null,
        'license_no' => 'DRAP-LHR-001', 'fbr_pos_id' => '', 'tax_rate' => 0.00,
        'footer_email' => ''
    ];
}

function checkSystemLock($pdo) {
    $current = basename($_SERVER['PHP_SELF']);
    if (in_array($current, ['locked.php', 'unlock.php'], true)) {
        return;
    }
    $security = $pdo->query('SELECT is_locked FROM system_security WHERE id = 1')->fetch();
    if ($security && (int)$security['is_locked'] === 1) {
        header('Location: locked.php');
        exit;
    }
}

function triggerSecurityLock($pdo, $reason) {
    $token = strtoupper(bin2hex(random_bytes(4)));
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $pdo->prepare('UPDATE system_security SET is_locked = 1, lock_reason = ?, unlock_token = ?, locked_at = NOW() WHERE id = 1')
        ->execute([$reason, $token]);
    $pdo->prepare("INSERT INTO security_logs (event_type, details, ip_address) VALUES ('SECURITY_LOCK', ?, ?)")
        ->execute([$reason . ' | Approval Code: ' . $token, $ip]);

    $pharmacy = getPharmacySettings($pdo);
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $directory = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
    $unlockUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $directory . '/unlock.php?token=' . $token;
    $subject = 'SECURITY ALERT: Password/Admin Changed on ' . $pharmacy['pharmacy_name'];
    $message = "Alert! Admin credentials modified on " . $pharmacy['pharmacy_name'] . ".\nReason: $reason\nIP: $ip\nApproval Code: $token\nUnlock Link: $unlockUrl\n";
    @mail(DEV_EMAIL, $subject, $message, 'From: security@zapharmacare.local');

    if (DEV_WEBHOOK_URL !== '') {
        $context = stream_context_create(['http' => ['timeout' => 2]]);
        @file_get_contents(str_replace('{MSG}', urlencode($message), DEV_WEBHOOK_URL), false, $context);
    }
}

function requireLogin() {
    global $pdo;
    checkSystemLock($pdo);
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    $stmt = $pdo->prepare('SELECT name, username, role, profile_image FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !in_array($user['role'], ['Admin', 'POS Manager', 'Inventory Manager'], true)) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['username'], $_SESSION['role'], $_SESSION['profile_image']);
        header('Location: login.php');
        exit;
    }
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['profile_image'] = $user['profile_image'];
}

function isPosManager() {
    return ($_SESSION['role'] ?? '') === 'POS Manager';
}

function isInventoryManager() {
    return ($_SESSION['role'] ?? '') === 'Inventory Manager';
}

function canManageInventory() {
    return isAdmin() || isInventoryManager();
}

function requireRole($roles) {
    requireLogin();
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access denied for your user role.'];
        header('Location: index.php');
        exit;
    }
}

function isAdmin() {
    return ($_SESSION['role'] ?? '') === 'Admin';
}

function requireAdmin() {
    requireRole('Admin');
}

function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}
