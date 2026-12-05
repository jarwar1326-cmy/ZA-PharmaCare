<?php
require_once 'config.php';
requireAdmin();
$pageTitle = 'Online Orders & Rx Verification';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

    if ($action === 'update_status' && $orderId > 0) {
        $allowed = ['Pending', 'Rx Verification', 'Approved', 'Dispatched', 'Delivered', 'Cancelled'];
        $status = in_array($_POST['status'] ?? '', $allowed, true) ? $_POST['status'] : 'Pending';
        $notes = trim($_POST['pharmacist_notes'] ?? '');
        $pdo->prepare("UPDATE online_orders SET status = ?, pharmacist_notes = ? WHERE id = ?")
            ->execute([$status, $notes ?: null, $orderId]);
        syncOrdersExcel($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Order status updated to $status!"];
    } elseif ($action === 'convert_to_sale' && $orderId > 0) {
        $ordStmt = $pdo->prepare("SELECT * FROM online_orders WHERE id = ?");
        $ordStmt->execute([$orderId]);
        $ord = $ordStmt->fetch();

        if (!$ord) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Order not found!'];
        } elseif (!empty($ord['converted_sale_id'])) {
            $_SESSION['flash'] = ['type' => 'info', 'msg' => 'Order is already billed & dispatched!'];
        } else {
            $itStmt = $pdo->prepare("SELECT medicine_id AS id, quantity AS qty FROM online_order_items WHERE order_id = ?");
            $itStmt->execute([$orderId]);
            $items = $itStmt->fetchAll();

            try {
                $sale = executeSaleTransaction($pdo, $items, [
                    'customer_name' => $ord['customer_name'],
                    'customer_phone' => $ord['customer_phone'],
                    'prescription_ref' => $ord['order_no'],
                    'payment_method' => $ord['payment_method'],
                    'discount' => 0,
                    'tax_amount' => 0,
                    'cashier' => $_SESSION['user_name'] ?? 'Pharmacist'
                ]);
                $notes = trim($_POST['pharmacist_notes'] ?? $ord['pharmacist_notes'] ?? '');
                $pdo->prepare("UPDATE online_orders SET status = 'Dispatched', pharmacist_notes = ?, converted_sale_id = ? WHERE id = ?")
                    ->execute([$notes ?: null, $sale['id'], $orderId]);
                syncOrdersExcel($pdo);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "Order converted to Invoice {$sale['invoice_no']} & Dispatched!"];
            } catch (Exception $e) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Dispatch failed: ' . $e->getMessage()];
            }
        }
    }
    header("Location: orders.php"); exit;
}

$statusFilter = $_GET['status'] ?? 'all';
$where = $statusFilter !== 'all' ? "WHERE o.status = " . $pdo->quote($statusFilter) : "";
$orders = $pdo->query("SELECT o.*, s.invoice_no AS sale_invoice FROM online_orders o LEFT JOIN sales s ON s.id = o.converted_sale_id $where ORDER BY o.id DESC")->fetchAll();

$allItems = $pdo->query("SELECT * FROM online_order_items")->fetchAll();
$itemsByOrder = [];
foreach ($allItems as $it) {
    $itemsByOrder[$it['order_id']][] = $it;
}

include 'includes/layout_top.php';
?>

<div class="animate-fade-up flex flex-wrap justify-between items-center gap-3 mb-6">
  <div class="flex flex-wrap gap-2">
    <?php foreach (['all' => 'All Orders', 'Rx Verification' => 'Rx Verification', 'Pending' => 'Pending', 'Approved' => 'Approved', 'Dispatched' => 'Dispatched', 'Delivered' => 'Delivered', 'Cancelled' => 'Cancelled'] as $key => $label): ?>
      <a href="orders.php?status=<?= urlencode($key) ?>" class="px-3.5 py-2 rounded-xl text-xs font-bold border <?= $statusFilter === $key ? 'bg-emerald-600 text-white border-transparent' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>
  <a href="store.php" target="_blank" class="bg-emerald-600 text-white px-4 py-2 rounded-xl text-xs font-bold">
    <i class="fa-solid fa-up-right-from-square mr-1"></i> Open Public Storefront
  </a>
</div>

<div class="space-y-4">
  <?php foreach ($orders as $o): $oItems = $itemsByOrder[$o['id']] ?? []; ?>
  <div class="animate-fade-up bg-white p-5 rounded-2xl border border-slate-200 flex flex-col lg:flex-row justify-between gap-4">
    <div class="space-y-2 flex-1">
      <div class="flex flex-wrap items-center gap-2">
        <span class="font-extrabold text-base text-[#420093]"><?= e($o['order_no']) ?></span>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= $o['status'] === 'Rx Verification' ? 'bg-rose-100 text-rose-700' : ($o['status'] === 'Dispatched' || $o['status'] === 'Delivered' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800') ?>">
          <?= e($o['status']) ?>
        </span>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700"><?= e($o['delivery_type']) ?></span>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-800"><?= e($o['payment_method']) ?></span>
        <?php if (!empty($o['sale_invoice'])): ?>
          <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700">Billed: <?= e($o['sale_invoice']) ?></span>
        <?php endif; ?>
      </div>
      <p class="text-sm font-bold text-slate-800"><?= e($o['customer_name']) ?> &bull; <span class="font-mono text-xs"><?= e($o['customer_phone']) ?></span></p>
      <p class="text-xs text-slate-500"><i class="fa-solid fa-location-dot mr-1"></i> <?= e($o['delivery_address']) ?>, <?= e($o['city']) ?> &bull; <?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></p>

      <div class="flex flex-wrap gap-1.5 pt-1">
        <?php foreach ($oItems as $it): ?>
          <span class="inline-flex items-center gap-1 bg-slate-50 border border-slate-200 px-2.5 py-1 rounded-lg text-xs font-semibold">
            <?= e($it['medicine_name']) ?> <b class="text-[#420093]">x<?= (int)$it['quantity'] ?></b> (Rs. <?= number_format((float)$it['total_price'], 0) ?>)
          </span>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="lg:w-80 flex flex-col justify-between gap-3 border-t lg:border-t-0 lg:border-l border-slate-100 pt-3 lg:pt-0 lg:pl-4">
      <div class="flex justify-between items-center">
        <div>
          <p class="text-[11px] text-slate-400">Subtotal: Rs. <?= number_format((float)$o['subtotal'], 0) ?> + Fee: Rs. <?= number_format((float)$o['delivery_fee'], 0) ?></p>
          <p class="text-lg font-extrabold text-[#420093] counter">Total: Rs. <?= number_format((float)$o['total_amount'], 2) ?></p>
        </div>
        <?php if (!empty($o['prescription_path']) && file_exists($o['prescription_path'])): ?>
          <button onclick="previewRx('<?= e($o['prescription_path']) ?>')" class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">
            <i class="fa-solid fa-file-medical mr-1"></i> View Rx
          </button>
        <?php endif; ?>
      </div>

      <form method="POST" class="space-y-2 text-xs">
        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
        <input type="text" name="pharmacist_notes" value="<?= e($o['pharmacist_notes'] ?? '') ?>" placeholder="Pharmacist verification notes..." class="w-full border border-slate-200 rounded-xl px-3 py-1.5">
        <div class="flex gap-2">
          <select name="status" class="flex-1 border border-slate-200 rounded-xl px-2.5 py-1.5">
            <?php foreach (['Pending', 'Rx Verification', 'Approved', 'Dispatched', 'Delivered', 'Cancelled'] as $st): ?>
              <option value="<?= $st ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" name="action" value="update_status" class="px-3 py-1.5 rounded-xl bg-slate-800 text-white font-bold">Save</button>
          <?php if (empty($o['converted_sale_id']) && $o['status'] !== 'Cancelled'): ?>
            <button type="submit" name="action" value="convert_to_sale" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white font-bold" title="Deduct Stock & Create Invoice">
              <i class="fa-solid fa-receipt mr-1"></i> Bill &amp; Dispatch
            </button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if (empty($orders)): ?>
    <div class="bg-white p-10 rounded-2xl border border-slate-200 text-center text-slate-400 text-sm">
      No online orders in this category yet. Share <a href="store.php" target="_blank" class="text-[#420093] font-bold underline">store.php</a> with customers to receive orders.
    </div>
  <?php endif; ?>
</div>

<div id="rxModal" class="hidden fixed inset-0 z-50 bg-slate-950/70 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-5">
    <div class="flex justify-between items-center border-b pb-3 mb-3">
      <h3 class="font-extrabold text-base">Uploaded Doctor Prescription</h3>
      <button onclick="document.getElementById('rxModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <div id="rxPreviewBody" class="max-h-[70vh] overflow-auto text-center"></div>
  </div>
</div>

<script>
function previewRx(path) {
  const isPdf = path.toLowerCase().endsWith('.pdf');
  document.getElementById('rxPreviewBody').innerHTML = isPdf
    ? `<iframe src="${path}" class="w-full h-96 rounded-xl border"></iframe>`
    : `<img src="${path}" class="max-w-full mx-auto rounded-xl border">`;
  document.getElementById('rxModal').classList.remove('hidden');
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
