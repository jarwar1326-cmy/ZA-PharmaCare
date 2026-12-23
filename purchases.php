<?php
require_once 'config.php';
requireAdmin();
$pageTitle = 'Suppliers, Purchase GRN & Returns';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_supplier') {
        $pdo->prepare("INSERT INTO suppliers (company_name, contact_person, phone, email, city, license_no) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([trim($_POST['company_name']), trim($_POST['contact_person']), trim($_POST['phone']), trim($_POST['email'] ?? ''), trim($_POST['city'] ?? 'Lahore'), trim($_POST['license_no'] ?? '')]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Distributor / Supplier added!'];
    } elseif ($action === 'edit_supplier') {
        $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
        $companyName = trim($_POST['company_name'] ?? '');
        if (!$supplierId || $companyName === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a supplier and enter its company name.'];
        } else {
            $supplierCheck = $pdo->prepare('SELECT id FROM suppliers WHERE id = ?');
            $supplierCheck->execute([$supplierId]);
            if (!$supplierCheck->fetchColumn()) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Supplier not found.'];
            } else {
                $pdo->prepare('UPDATE suppliers SET company_name = ?, contact_person = ?, phone = ?, email = ?, city = ?, license_no = ? WHERE id = ?')
                    ->execute([$companyName, trim($_POST['contact_person'] ?? ''), trim($_POST['phone'] ?? ''), trim($_POST['email'] ?? ''), trim($_POST['city'] ?? ''), trim($_POST['license_no'] ?? ''), $supplierId]);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Supplier details updated.'];
            }
        }
    } elseif ($action === 'pay_supplier') {
        $supId = (int)$_POST['supplier_id'];
        $amt = max(0, (float)$_POST['amount']);
        $pdo->prepare("UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?")->execute([$amt, $supId]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Supplier payment recorded!'];
    } elseif ($action === 'add_purchase') {
        $supId = (int)$_POST['supplier_id'];
        $entryType = ($_POST['entry_type'] ?? 'Purchase') === 'Return' ? 'Return' : 'Purchase';
        $invNo = trim($_POST['invoice_no'] ?? '') ?: (($entryType === 'Return' ? 'RET-' : 'PO-') . date('ymd') . '-' . random_int(10, 99));
        $medId = (int)$_POST['medicine_id'];
        $qty = max(1, (int)$_POST['quantity']);
        $unitCost = max(0, (float)$_POST['unit_cost']);
        $batchNo = trim($_POST['batch_no'] ?? '');
        $manufacturingDate = trim($_POST['manufacturing_date'] ?? '');
        $expiryDate = $_POST['expiry_date'] ?? date('Y-m-d', strtotime('+1 year'));
        $paidAmt = max(0, (float)($_POST['paid_amount'] ?? 0));
        $notes = trim($_POST['notes'] ?? '');

        try {
            $manufactured = DateTimeImmutable::createFromFormat('!Y-m-d', $manufacturingDate);
            $manufacturingErrors = DateTimeImmutable::getLastErrors();
            $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
            $expiryErrors = DateTimeImmutable::getLastErrors();
            $validManufacturingDate = $manufactured
                && ($manufacturingErrors === false || ($manufacturingErrors['warning_count'] === 0 && $manufacturingErrors['error_count'] === 0))
                && $manufactured->format('Y-m-d') === $manufacturingDate;
            $validExpiryDate = $expiry
                && ($expiryErrors === false || ($expiryErrors['warning_count'] === 0 && $expiryErrors['error_count'] === 0))
                && $expiry->format('Y-m-d') === $expiryDate;
            if (!$validManufacturingDate || !$validExpiryDate || $manufactured > $expiry) {
                throw new Exception('Enter valid manufacturing and expiry dates; manufacturing date must not be after expiry.');
            }

            $pdo->beginTransaction();
            $mStmt = $pdo->prepare("SELECT * FROM medicines WHERE id = ? FOR UPDATE");
            $mStmt->execute([$medId]);
            $med = $mStmt->fetch();
            if (!$med) throw new Exception('Selected medicine not found.');

            $totalCost = round($qty * $unitCost, 2);
            if ($entryType === 'Return') {
                if ((int)$med['quantity'] < $qty) throw new Exception("Cannot return $qty units; only {$med['quantity']} in stock.");
                $pdo->prepare("UPDATE medicines SET quantity = quantity - ? WHERE id = ?")->execute([$qty, $medId]);
                $pdo->prepare("UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?")->execute([$totalCost, $supId]);
                $payStatus = 'Credit Note';
                $paidAmt = $totalCost;
            } else {
                $pdo->prepare("UPDATE medicines SET quantity = quantity + ?, batch_no = ?, manufacturing_date = ?, expiry_date = ?, cost_price = ? WHERE id = ?")
                    ->execute([$qty, $batchNo ?: $med['batch_no'], $manufacturingDate, $expiryDate, $unitCost, $medId]);
                $due = max(0, $totalCost - $paidAmt);
                $pdo->prepare("UPDATE suppliers SET balance = balance + ? WHERE id = ?")->execute([$due, $supId]);
                $payStatus = $due <= 0 ? 'Paid' : ($paidAmt > 0 ? 'Partial' : 'Credit');
            }

            $pdo->prepare("INSERT INTO purchases (supplier_id, invoice_no, entry_type, total_amount, paid_amount, payment_status, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$supId, $invNo, $entryType, $totalCost, $paidAmt, $payStatus, $notes ?: null, $_SESSION['user_name'] ?? 'Admin']);
            $purchaseId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO purchase_items (purchase_id, medicine_id, medicine_name, batch_no, manufacturing_date, expiry_date, quantity, unit_cost, total_cost) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$purchaseId, $medId, $med['name'] . (!empty($med['strength']) ? ' (' . $med['strength'] . ')' : ''), $batchNo ?: $med['batch_no'], $manufacturingDate, $expiryDate, $qty, $unitCost, $totalCost]);

            $pdo->commit();
            syncInventoryExcel($pdo);
            syncPurchasesExcel($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "$entryType ($invNo) saved & inventory updated!"];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
    }
    header("Location: purchases.php"); exit;
}

$suppliers = $pdo->query("
    SELECT s.*, COUNT(DISTINCT CASE WHEN p.entry_type = 'Purchase' THEN p.id END) AS purchase_count,
           COALESCE(SUM(CASE WHEN p.entry_type = 'Purchase' THEN p.total_amount ELSE 0 END), 0) AS purchase_total
    FROM suppliers s
    LEFT JOIN purchases p ON p.supplier_id = s.id
    GROUP BY s.id
    ORDER BY s.id DESC
")->fetchAll();
$medicines = $pdo->query("SELECT * FROM medicines ORDER BY name ASC")->fetchAll();
$nearExpiry = $pdo->query("SELECT * FROM medicines WHERE quantity > 0 AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY) ORDER BY expiry_date ASC")->fetchAll();
$purchases = $pdo->query("
    SELECT p.*, s.company_name, pi.medicine_name, pi.batch_no, pi.expiry_date, pi.quantity
    FROM purchases p
    JOIN suppliers s ON s.id = p.supplier_id
    LEFT JOIN purchase_items pi ON pi.purchase_id = p.id
    ORDER BY p.id DESC LIMIT 40
")->fetchAll();

include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <!-- Log Purchase GRN or Near-Expiry Supplier Return -->
  <div class="animate-fade-up lg:col-span-2 box-cyan bg-white p-6 rounded-2xl">
    <h3 class="font-bold text-lg text-slate-900 mb-4"><i class="fa-solid fa-truck-ramp-box text-[#0E7490] mr-1.5"></i> Stock Receiving (GRN) / Supplier Return</h3>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-sm">
      <input type="hidden" name="action" value="add_purchase">
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Entry Type *</label>
        <select name="entry_type" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
          <option value="Purchase">Purchase Stock In (GRN)</option>
          <option value="Return">Near-Expiry / Return to Supplier</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Distributor / Supplier *</label>
        <select name="supplier_id" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
          <?php foreach ($suppliers as $sup): ?>
            <option value="<?= (int)$sup['id'] ?>"><?= e($sup['company_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Supplier Invoice #</label>
        <input type="text" name="invoice_no" placeholder="Auto if empty" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div class="sm:col-span-2">
        <label class="block text-xs font-bold text-slate-500 mb-1">Medicine *</label>
        <select name="medicine_id" id="poMed" onchange="fillMedMeta()" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
          <?php foreach ($medicines as $m): ?>
            <option value="<?= (int)$m['id'] ?>" data-batch="<?= e($m['batch_no']) ?>" data-manufacturing="<?= e($m['manufacturing_date'] ?? '') ?>" data-exp="<?= e($m['expiry_date']) ?>" data-cost="<?= (float)$m['cost_price'] ?>">
              <?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?> (Stock: <?= (int)$m['quantity'] ?> | Exp: <?= e($m['expiry_date']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Quantity *</label>
        <input type="number" name="quantity" min="1" required value="10" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label>
        <input type="text" name="batch_no" id="poBatch" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Manufacturing Date *</label>
        <input type="date" name="manufacturing_date" id="poManufacturing" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label>
        <input type="date" name="expiry_date" id="poExp" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Unit Cost (PKR) *</label>
        <input type="number" step="0.01" name="unit_cost" id="poCost" min="0" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Paid Amount (PKR)</label>
        <input type="number" step="0.01" name="paid_amount" value="0" min="0" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
      </div>
      <div class="sm:col-span-2 flex items-end gap-2">
        <input type="text" name="notes" placeholder="Notes (e.g. Bonus strips, expiry return)..." class="flex-1 border border-[#CBD5E1] rounded-xl px-3 py-2">
        <button type="submit" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold px-5 py-2.5 rounded-full shrink-0 transition">Save Entry</button>
      </div>
    </form>
  </div>

  <!-- Add Supplier + Near-Expiry Candidates -->
  <div class="space-y-6">
    <div class="animate-fade-up delay-1 box-indigo bg-white p-5 rounded-2xl">
      <h3 class="font-bold text-base text-slate-900 mb-3">Add Distributor / Supplier</h3>
      <form method="POST" class="space-y-2.5 text-xs">
        <input type="hidden" name="action" value="add_supplier">
        <input type="text" name="company_name" required placeholder="Company Name (e.g. M&P)" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2">
        <div class="grid grid-cols-2 gap-2">
          <input type="text" name="contact_person" placeholder="Rep Name" class="border border-[#CBD5E1] rounded-xl px-3 py-2">
          <input type="tel" name="phone" placeholder="Phone" class="border border-[#CBD5E1] rounded-xl px-3 py-2">
          <input type="email" name="email" placeholder="Email" class="border border-[#CBD5E1] rounded-xl px-3 py-2">
          <input type="text" name="city" value="Lahore" placeholder="City" class="border border-[#CBD5E1] rounded-xl px-3 py-2">
          <input type="text" name="license_no" placeholder="DSL License #" class="border border-[#CBD5E1] rounded-xl px-3 py-2">
        </div>
        <button type="submit" class="w-full bg-[#0E7490] hover:bg-[#155E75] text-white font-bold py-2.5 rounded-full transition">Add Supplier</button>
      </form>
    </div>

    <div class="animate-fade-up delay-2 box-rose bg-white p-5 rounded-2xl">
      <h3 class="font-bold text-sm text-[#9F1239] mb-2"><i class="fa-solid fa-clock-rotate-left mr-1"></i> Near-Expiry Return Candidates (&le;60d)</h3>
      <div class="space-y-2 max-h-44 overflow-y-auto text-xs">
        <?php foreach ($nearExpiry as $ne): ?>
          <div class="p-2.5 rounded-xl bg-[#FFE4E6] border border-rose-200 flex justify-between items-center">
            <div><p class="font-bold text-[#9F1239]"><?= e($ne['name']) ?></p><p class="text-[11px] text-[#9F1239] font-mono">Batch: <?= e($ne['batch_no']) ?> &bull; Exp: <?= e($ne['expiry_date']) ?></p></div>
            <span class="font-mono font-bold text-[#9F1239]"><?= (int)$ne['quantity'] ?> left</span>
          </div>
        <?php endforeach; ?>
        <?php if (empty($nearExpiry)): ?><p class="text-slate-400">No items expiring within 60 days.</p><?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Suppliers Ledger & Purchase History -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden">
    <div class="p-4 border-b border-slate-200 space-y-3">
      <div class="flex justify-between items-center gap-2"><h3 class="font-bold text-slate-900">Suppliers Ledger</h3><span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-[#CFFAFE] text-[#155E75]"><?= count($suppliers) ?> suppliers</span></div>
      <input id="supplierSearch" oninput="filterSuppliers()" type="search" placeholder="Search supplier or contact..." class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2 text-xs">
    </div>
    <div class="divide-y divide-slate-100 text-xs">
      <?php foreach ($suppliers as $sup): ?>
        <div class="supplier-card p-4 space-y-2" data-search="<?= e(strtolower($sup['company_name'] . ' ' . $sup['contact_person'] . ' ' . $sup['phone'] . ' ' . $sup['email'] . ' ' . $sup['city'] . ' ' . $sup['license_no'])) ?>">
          <div class="flex justify-between items-start">
            <div>
              <p class="font-bold text-sm text-slate-900"><?= e($sup['company_name']) ?></p>
              <p class="text-slate-500"><?= e($sup['contact_person'] ?: 'No contact person') ?> &bull; <?= e($sup['phone'] ?: 'No phone') ?></p>
              <?php if ($sup['email']): ?><p class="text-slate-500"><?= e($sup['email']) ?></p><?php endif; ?>
              <p class="text-slate-400"><?= e($sup['city'] ?: 'City not set') ?> &bull; <?= (int)$sup['purchase_count'] ?> purchase orders</p>
              <p class="text-[10px] text-slate-400 font-mono">License: <?= e($sup['license_no'] ?: 'N/A') ?></p>
            </div>
            <span class="font-mono font-bold text-sm <?= (float)$sup['balance'] > 0 ? 'text-[#E11D48]' : 'text-[#059669]' ?>">Rs. <?= number_format((float)$sup['balance'], 0) ?></span>
          </div>
          <p class="text-[11px] text-slate-500">Recorded purchases: <strong class="font-mono">Rs. <?= number_format((float)$sup['purchase_total'], 2) ?></strong></p>
          <details>
            <summary class="cursor-pointer text-xs font-bold text-[#4F46E5]">Edit supplier details</summary>
            <form method="POST" class="grid grid-cols-2 gap-2 mt-2">
              <input type="hidden" name="action" value="edit_supplier"><input type="hidden" name="supplier_id" value="<?= (int)$sup['id'] ?>">
              <input name="company_name" required value="<?= e($sup['company_name']) ?>" placeholder="Company name" class="col-span-2 border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <input name="contact_person" value="<?= e($sup['contact_person']) ?>" placeholder="Contact person" class="border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <input name="phone" value="<?= e($sup['phone']) ?>" placeholder="Phone" class="border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <input name="email" type="email" value="<?= e($sup['email']) ?>" placeholder="Email" class="border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <input name="city" value="<?= e($sup['city']) ?>" placeholder="City" class="border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <input name="license_no" value="<?= e($sup['license_no']) ?>" placeholder="DSL License" class="col-span-2 border border-[#CBD5E1] rounded-xl px-2 py-1.5">
              <button class="col-span-2 rounded-full bg-[#4F46E5] text-white py-1.5 font-bold">Save Supplier Details</button>
            </form>
          </details>
          <?php if ((float)$sup['balance'] > 0): ?>
            <form method="POST" class="flex gap-2">
              <input type="hidden" name="action" value="pay_supplier"><input type="hidden" name="supplier_id" value="<?= (int)$sup['id'] ?>">
              <input type="number" step="0.01" name="amount" max="<?= (float)$sup['balance'] ?>" value="<?= (float)$sup['balance'] ?>" class="flex-1 border border-[#CBD5E1] rounded-xl px-2 py-1">
              <button type="submit" class="px-4 py-1 rounded-full bg-[#1E1B4B] text-white font-bold">Pay</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden">
    <div class="p-4 border-b border-slate-200"><h3 class="font-bold text-slate-900">Recent Purchase &amp; Return Entries</h3></div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="bg-[#F1F5F9] text-slate-600 uppercase"><tr><th class="p-3">Invoice</th><th class="p-3">Type</th><th class="p-3">Supplier</th><th class="p-3">Medicine / Batch</th><th class="p-3">Qty</th><th class="p-3">Total</th><th class="p-3">Status</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($purchases as $p): ?>
            <tr>
              <td class="p-3 font-mono font-bold text-[#4F46E5]"><?= e($p['invoice_no']) ?></td>
              <td class="p-3"><span class="px-2.5 py-0.5 rounded-full font-bold <?= $p['entry_type'] === 'Return' ? 'bg-[#FFE4E6] text-[#9F1239]' : 'bg-[#D1FAE5] text-[#065F46]' ?>"><?= e($p['entry_type']) ?></span></td>
              <td class="p-3 font-semibold"><?= e($p['company_name']) ?></td>
              <td class="p-3"><?= e($p['medicine_name']) ?> <span class="text-slate-400 font-mono">(<?= e($p['batch_no']) ?>)</span></td>
              <td class="p-3 font-mono font-bold"><?= (int)$p['quantity'] ?></td>
              <td class="p-3 font-mono font-bold tabular-nums">Rs. <?= number_format((float)$p['total_amount'], 2) ?></td>
              <td class="p-3"><?= e($p['payment_status']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($purchases)): ?><tr><td colspan="7" class="p-6 text-center text-slate-400">No purchase or supplier return entries recorded yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function filterSuppliers() {
  const query = document.getElementById('supplierSearch').value.trim().toLowerCase();
  document.querySelectorAll('.supplier-card').forEach(card => {
    card.style.display = card.dataset.search.includes(query) ? '' : 'none';
  });
}
function fillMedMeta() {
  const sel = document.getElementById('poMed');
  const opt = sel.options[sel.selectedIndex];
  if (!opt) return;
  document.getElementById('poBatch').value = opt.dataset.batch || '';
  document.getElementById('poManufacturing').value = opt.dataset.manufacturing || '';
  document.getElementById('poExp').value = opt.dataset.exp || '';
  document.getElementById('poCost').value = opt.dataset.cost || '0';
}
fillMedMeta();
</script>

<?php include 'includes/layout_bottom.php'; ?>
