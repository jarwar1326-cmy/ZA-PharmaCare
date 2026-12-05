<?php
require_once 'config.php';
requireRole(['Admin', 'Inventory Manager']);
$pageTitle = 'Restock Inventory';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!canManageInventory()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access denied. Inventory Manager access is required.'];
        header('Location: restock.php'); exit;
    }

    $medicineId = filter_var($_POST['medicine_id'] ?? null, FILTER_VALIDATE_INT);
    $addQty = filter_var($_POST['add_qty'] ?? null, FILTER_VALIDATE_INT);
    $batchNo = trim($_POST['batch_no'] ?? '');
    $manufacturingDate = trim($_POST['manufacturing_date'] ?? '');
    $expiryDate = trim($_POST['expiry_date'] ?? '');
    $manufactured = DateTimeImmutable::createFromFormat('!Y-m-d', $manufacturingDate);
    $manufacturingErrors = DateTimeImmutable::getLastErrors();
    $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validManufacturingDate = $manufactured
        && ($manufacturingErrors === false || ($manufacturingErrors['warning_count'] === 0 && $manufacturingErrors['error_count'] === 0))
        && $manufactured->format('Y-m-d') === $manufacturingDate;
    $validExpiry = $expiry
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $expiry->format('Y-m-d') === $expiryDate;

    if (!$medicineId || !$addQty || $addQty < 1 || $batchNo === '' || !$validManufacturingDate || !$validExpiry || $manufactured > $expiry) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Choose a medicine and enter a valid quantity, batch number, manufacturing date, and expiry date.'];
    } else {
        $check = $pdo->prepare("SELECT id FROM medicines WHERE id = ?");
        $check->execute([$medicineId]);
        if (!$check->fetchColumn()) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The selected medicine was not found.'];
        } else {
            $pdo->prepare("UPDATE medicines SET quantity = quantity + ?, batch_no = ?, manufacturing_date = ?, expiry_date = ? WHERE id = ?")
                ->execute([$addQty, $batchNo, $manufacturingDate, $expiryDate, $medicineId]);
            syncInventoryExcel($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "+$addQty units restocked successfully!"];
        }
    }

    header('Location: restock.php'); exit;
}

$medicines = $pdo->query("SELECT id, name, generic_name, batch_no, manufacturing_date, expiry_date, quantity FROM medicines ORDER BY name ASC")->fetchAll();
include 'includes/layout_top.php';
?>

<div class="animate-fade-up max-w-3xl">
  <div class="bg-white p-6 md:p-8 rounded-2xl border border-slate-100 mb-5">
    <div class="flex items-start gap-4 mb-6">
      <div class="w-12 h-12 shrink-0 rounded-2xl bg-purple-100 text-purple-700 flex items-center justify-center text-xl">
        <i class="fa-solid fa-boxes-stacked"></i>
      </div>
      <div>
        <h3 class="font-extrabold text-lg text-slate-800">Add Stock to Inventory</h3>
        <p class="text-sm text-slate-500">Choose a medicine, enter the received quantity, and update its batch details.</p>
      </div>
    </div>

    <?php if ($medicines): ?>
    <form method="POST" class="space-y-4">
      <div>
        <label for="restockMedicine" class="block text-xs font-bold text-slate-500 mb-1">Medicine *</label>
        <select id="restockMedicine" name="medicine_id" required onchange="updateRestockMedicine()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
          <option value="">Select a medicine</option>
          <?php foreach ($medicines as $medicine): ?>
            <option value="<?= (int)$medicine['id'] ?>"
              data-stock="<?= (int)$medicine['quantity'] ?>"
              data-batch="<?= e($medicine['batch_no']) ?>"
              data-manufacturing="<?= e($medicine['manufacturing_date'] ?? '') ?>"
              data-expiry="<?= e($medicine['expiry_date']) ?>">
              <?= e($medicine['name']) ?><?= $medicine['generic_name'] ? ' · ' . e($medicine['generic_name']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="bg-purple-50 border border-purple-100 rounded-xl px-4 py-3 text-sm text-purple-900">
        Current stock: <strong id="currentStock">—</strong> units
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
          <label for="addQty" class="block text-xs font-bold text-slate-500 mb-1">Add Quantity *</label>
          <input id="addQty" type="number" name="add_qty" min="1" step="1" required placeholder="e.g. 50" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="batchNo" class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label>
          <input id="batchNo" type="text" name="batch_no" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="manufacturingDate" class="block text-xs font-bold text-slate-500 mb-1">Manufacturing Date *</label>
          <input id="manufacturingDate" type="date" name="manufacturing_date" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="expiryDate" class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label>
          <input id="expiryDate" type="date" name="expiry_date" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
        </div>
      </div>

      <div class="flex flex-wrap justify-between items-center gap-3 pt-2">
        <a href="inventory.php" class="text-sm font-bold text-slate-500 hover:text-purple-700">
          <i class="fa-solid fa-arrow-left mr-1"></i> Back to Inventory
        </a>
        <button type="submit" class="bg-gradient-to-r from-emerald-600 to-teal-500 text-white font-bold px-6 py-3 rounded-xl shadow-md transition">
          <i class="fa-solid fa-plus mr-1"></i> Add to Stock
        </button>
      </div>
    </form>
    <?php else: ?>
      <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-xl text-sm">
        No medicines are available to restock. Add a medicine from Inventory first.
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
function updateRestockMedicine() {
  const option = document.getElementById('restockMedicine').selectedOptions[0];
  document.getElementById('currentStock').textContent = option.value ? option.dataset.stock : '—';
  document.getElementById('batchNo').value = option.value ? option.dataset.batch : '';
  document.getElementById('manufacturingDate').value = option.value ? option.dataset.manufacturing : '';
  document.getElementById('expiryDate').value = option.value ? option.dataset.expiry : '';
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
