<?php
require_once 'config.php';
header('Content-Type: application/json');

$sec = $pdo->query("SELECT is_locked FROM system_security WHERE id = 1")->fetch();
if ($sec && (int)$sec['is_locked'] === 1) {
    echo json_encode(['success' => false, 'message' => 'Website is locked by Security Policy!']);
    exit;
}
if (empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$items = $input['items'] ?? [];
$customer = trim($input['customer_name'] ?? 'Walk-in Customer');
$payment = trim($input['payment_method'] ?? 'Cash');
$discount = max(0, (float)($input['discount'] ?? 0));

if (empty($items)) { echo json_encode(['success' => false, 'message' => 'Cart is empty']); exit; }

try {
    $pdo->beginTransaction();
    $subtotal = 0; $verifiedItems = [];

    foreach ($items as $req) {
        $medId = (int)$req['id']; $qty = (int)$req['qty'];
        if ($qty <= 0) throw new Exception("Invalid quantity");

        $stmt = $pdo->prepare("SELECT * FROM medicines WHERE id = ? FOR UPDATE");
        $stmt->execute([$medId]);
        $med = $stmt->fetch();

        if (!$med) throw new Exception("Medicine not found");
        if ($med['quantity'] < $qty) throw new Exception("Insufficient stock for " . $med['name']);

        $pdo->prepare("UPDATE medicines SET quantity = quantity - ? WHERE id = ?")->execute([$qty, $medId]);
        $lineTotal = $med['selling_price'] * $qty;
        $subtotal += $lineTotal;

        $verifiedItems[] = ['medicine_id' => $medId, 'medicine_name' => $med['name'], 'quantity' => $qty, 'unit_price' => $med['selling_price'], 'total_price' => $lineTotal];
    }

    $totalAmount = max(0, $subtotal - $discount);
    $invoiceNo = 'ZA-' . date('ymd') . '-' . rand(100, 999);
    $cashier = $_SESSION['user_name'] ?? 'Admin';

    $pdo->prepare("INSERT INTO sales (invoice_no, customer_name, subtotal, discount, total_amount, payment_method, sold_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$invoiceNo, $customer, $subtotal, $discount, $totalAmount, $payment, $cashier]);
    $saleId = $pdo->lastInsertId();

    $insItem = $pdo->prepare("INSERT INTO sale_items (sale_id, medicine_id, medicine_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($verifiedItems as $vi) {
        $insItem->execute([$saleId, $vi['medicine_id'], $vi['medicine_name'], $vi['quantity'], $vi['unit_price'], $vi['total_price']]);
    }

    $pdo->commit();

    // Auto-sync POS, Sales & Inventory Excel files in data/ folder
    syncPosExcel($pdo);
    syncSalesExcel($pdo);
    syncInventoryExcel($pdo);

    echo json_encode([
        'success' => true,
        'sale' => [
            'invoice_no' => $invoiceNo, 'customer_name' => $customer, 'payment_method' => $payment,
            'cashier' => $cashier, 'subtotal' => $subtotal, 'discount' => $discount,
            'total_amount' => $totalAmount, 'date' => date('d M Y, h:i A'), 'items' => $verifiedItems
        ]
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>