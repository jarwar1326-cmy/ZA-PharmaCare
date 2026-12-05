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
$roleStmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$roleStmt->execute([(int)$_SESSION['user_id']]);
$role = $roleStmt->fetchColumn();
if (!in_array($role, ['Admin', 'POS Manager'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'POS Manager access is required']);
    exit;
}
$_SESSION['role'] = $role;

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$items = $input['items'] ?? [];

try {
    $sale = executeSaleTransaction($pdo, $items, [
        'customer_id' => $input['customer_id'] ?? null,
        'customer_name' => $input['customer_name'] ?? 'Walk-in Customer',
        'customer_phone' => $input['customer_phone'] ?? '',
        'doctor_name' => $input['doctor_name'] ?? '',
        'prescription_ref' => $input['prescription_ref'] ?? '',
        'payment_method' => $input['payment_method'] ?? 'Cash',
        'paid_amount' => $input['paid_amount'] ?? null,
        'discount' => $input['discount'] ?? 0,
        'cashier' => $_SESSION['user_name'] ?? 'Admin'
    ]);
    echo json_encode(['success' => true, 'sale' => $sale]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
