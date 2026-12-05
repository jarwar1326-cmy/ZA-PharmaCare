<?php
require_once 'config.php';
header('Content-Type: application/json');

$sec = $pdo->query("SELECT is_locked FROM system_security WHERE id = 1")->fetch();
if ($sec && (int)$sec['is_locked'] === 1) {
    echo json_encode(['success' => false, 'message' => 'Storefront is temporarily locked by Security Policy.']);
    exit;
}

$pharmacy = getPharmacySettings($pdo);
if (isset($_GET['track'])) {
    $q = trim($_GET['track']);
    if ($q === '') {
        echo json_encode(['success' => false, 'message' => 'Enter Order No or Phone Number']);
        exit;
    }
    $stmt = $pdo->prepare("SELECT order_no, customer_name, city, delivery_type, payment_method, subtotal, delivery_fee, total_amount, requires_rx, status, pharmacist_notes, created_at, id FROM online_orders WHERE order_no = ? OR customer_phone = ? ORDER BY id DESC LIMIT 5");
    $stmt->execute([$q, $q]);
    $orders = $stmt->fetchAll();
    foreach ($orders as &$ord) {
        $itStmt = $pdo->prepare("SELECT medicine_name, quantity, unit_price, total_price FROM online_order_items WHERE order_id = ?");
        $itStmt->execute([$ord['id']]);
        $ord['items'] = $itStmt->fetchAll();
        unset($ord['id']);
    }
    echo json_encode(['success' => true, 'orders' => $orders]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if ((int)($pharmacy['store_enabled'] ?? 1) !== 1) {
    echo json_encode(['success' => false, 'message' => 'Online store is currently offline.']);
    exit;
}

$itemsRaw = $_POST['items'] ?? '[]';
$items = is_string($itemsRaw) ? json_decode($itemsRaw, true) : $itemsRaw;
$customerName = trim($_POST['customer_name'] ?? '');
$customerPhone = trim($_POST['customer_phone'] ?? '');
$city = trim($_POST['city'] ?? 'Lahore');
$address = trim($_POST['delivery_address'] ?? '');
$deliveryType = trim($_POST['delivery_type'] ?? 'Express 1-2 Hr');
$paymentMethod = trim($_POST['payment_method'] ?? 'COD');

$allowedDelivery = ['Express 1-2 Hr', 'Standard 24-48 Hr', 'Store Pickup'];
if (!in_array($deliveryType, $allowedDelivery, true)) $deliveryType = 'Express 1-2 Hr';

$allowedPayment = ['COD', 'EasyPaisa/JazzCash', 'Card'];
if (!in_array($paymentMethod, $allowedPayment, true)) $paymentMethod = 'COD';

if ($customerName === '' || $customerPhone === '' || $address === '') {
    echo json_encode(['success' => false, 'message' => 'Name, phone number, and delivery address are required.']);
    exit;
}
if (!is_array($items) || empty($items)) {
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

try {
    $subtotal = 0;
    $requiresRx = 0;
    $verifiedItems = [];

    foreach ($items as $req) {
        $medId = (int)($req['id'] ?? 0);
        $qty = (int)($req['qty'] ?? 0);
        if ($medId <= 0 || $qty <= 0) throw new Exception("Invalid item quantity.");

        $stmt = $pdo->prepare("SELECT * FROM medicines WHERE id = ? AND quantity > 0 AND expiry_date >= CURDATE()");
        $stmt->execute([$medId]);
        $med = $stmt->fetch();
        if (!$med) throw new Exception("Medicine #$medId is currently unavailable.");
        if ((int)$med['quantity'] < $qty) throw new Exception("Only {$med['quantity']} units available for {$med['name']}.");

        if ((int)$med['requires_rx'] === 1) $requiresRx = 1;
        $lineTotal = round((float)$med['selling_price'] * $qty, 2);
        $subtotal += $lineTotal;

        $verifiedItems[] = [
            'medicine_id' => $medId,
            'medicine_name' => $med['name'],
            'quantity' => $qty,
            'unit_price' => (float)$med['selling_price'],
            'total_price' => $lineTotal
        ];
    }

    // Handle prescription upload
    $prescriptionPath = null;
    if (!empty($_FILES['prescription']['name']) && $_FILES['prescription']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['prescription']['size'] > 5 * 1024 * 1024) {
            throw new Exception("Prescription file size must be under 5 MB.");
        }
        $ext = strtolower(pathinfo($_FILES['prescription']['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!in_array($ext, $allowedExt, true)) {
            throw new Exception("Invalid prescription file type. Use JPG, PNG, WEBP, or PDF.");
        }
        if ($ext !== 'pdf' && !@getimagesize($_FILES['prescription']['tmp_name'])) {
            throw new Exception("Uploaded prescription image is corrupted.");
        }
        $dir = __DIR__ . '/uploads/prescriptions';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $target = 'uploads/prescriptions/rx_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        if (!move_uploaded_file($_FILES['prescription']['tmp_name'], __DIR__ . '/' . $target)) {
            throw new Exception("Failed to save uploaded prescription.");
        }
        $prescriptionPath = $target;
    }

    if ($requiresRx === 1 && $prescriptionPath === null) {
        throw new Exception("One or more medicines require a Doctor's Prescription (DRAP Rx). Please upload a prescription photo or PDF.");
    }

    $baseFee = (float)($pharmacy['delivery_fee'] ?? 150.00);
    $freeMin = (float)($pharmacy['free_delivery_min'] ?? 2500.00);
    $deliveryFee = ($deliveryType === 'Store Pickup' || $subtotal >= $freeMin) ? 0.00 : $baseFee;
    $totalAmount = round($subtotal + $deliveryFee, 2);
    $orderNo = 'ZAO-' . date('ymd') . '-' . random_int(100, 999);
    $status = $requiresRx === 1 ? 'Rx Verification' : 'Pending';

    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO online_orders (order_no, customer_name, customer_phone, city, delivery_address, delivery_type, payment_method, subtotal, delivery_fee, total_amount, prescription_path, requires_rx, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$orderNo, $customerName, $customerPhone, $city, $address, $deliveryType, $paymentMethod, $subtotal, $deliveryFee, $totalAmount, $prescriptionPath, $requiresRx, $status]);
    $orderId = (int)$pdo->lastInsertId();

    $insItem = $pdo->prepare("INSERT INTO online_order_items (order_id, medicine_id, medicine_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($verifiedItems as $vi) {
        $insItem->execute([$orderId, $vi['medicine_id'], $vi['medicine_name'], $vi['quantity'], $vi['unit_price'], $vi['total_price']]);
    }
    $pdo->commit();

    syncOrdersExcel($pdo);

    echo json_encode([
        'success' => true,
        'order' => [
            'order_no' => $orderNo,
            'status' => $status,
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total_amount' => $totalAmount,
            'delivery_type' => $deliveryType,
            'requires_rx' => $requiresRx
        ]
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
