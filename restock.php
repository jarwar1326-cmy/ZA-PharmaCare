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

$medicines = $pdo->query("SELECT id, name, generic_name, strength, batch_no, manufacturing_date, expiry_date, quantity FROM medicines ORDER BY name ASC, strength ASC")->fetchAll();
include 'includes/layout_top.php';
?>

<div class="animate-fade-up max-w-3xl">
  <div class="box-violet bg-white p-6 md:p-8 rounded-2xl mb-5">
    <div class="flex items-start gap-4 mb-6">
      <div class="w-12 h-12 shrink-0 rounded-xl bg-[#F3E8FF] text-[#5B21B6] flex items-center justify-center text-xl">
        <i class="fa-solid fa-boxes-stacked"></i>
      </div>
      <div>
        <h3 class="font-bold text-lg text-slate-900">Add Stock to Inventory</h3>
        <p class="text-sm text-slate-500">Choose a medicine, enter the received quantity, and update its batch details.</p>
      </div>
    </div>

    <?php if ($medicines): ?>
    <form method="POST" class="space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="restockMedicineSearch" class="block text-xs font-bold text-slate-500 mb-1">Search Medicine</label>
          <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3.5 text-slate-400 pointer-events-none"></i>
            <input id="restockMedicineSearch" type="text" autocomplete="off" placeholder="Search medicine name or formula..."
              class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl pl-10 pr-10 py-2.5 focus:outline-none focus:bg-white focus:border-[#4F46E5]"
              aria-controls="restockMedicineResults" aria-expanded="false">
            <input type="hidden" id="restockMedicine" name="medicine_id" required>
            <button type="button" id="restockSearchClear" onclick="clearRestockMedicine()" class="hidden absolute right-3 top-2.5 text-slate-400 hover:text-slate-700" title="Clear selection">
              <i class="fa-solid fa-xmark"></i>
            </button>
            <div id="restockMedicineResults" class="hidden absolute z-40 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-[#CBD5E1] bg-white shadow-xl"></div>
          </div>
        </div>
        <div>
          <label for="restockMedicineDropdown" class="block text-xs font-bold text-slate-500 mb-1">Or Select from Dropdown *</label>
          <select id="restockMedicineDropdown" onchange="selectRestockFromDropdown(this.value)"
            class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:bg-white focus:border-[#4F46E5]">
            <option value="">-- Choose a medicine --</option>
            <?php foreach ($medicines as $medicine): ?>
              <option value="<?= (int)$medicine['id'] ?>">
                <?= e($medicine['name']) ?><?= !empty($medicine['strength']) ? ' (' . e($medicine['strength']) . ')' : '' ?><?= !empty($medicine['generic_name']) ? ' · ' . e($medicine['generic_name']) : '' ?> — Stock: <?= (int)$medicine['quantity'] ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="bg-[#F3E8FF] border border-violet-200 rounded-xl px-4 py-3 text-sm text-[#5B21B6]">
        Current stock: <strong id="currentStock" class="font-mono">—</strong> units
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
          <label for="addQty" class="block text-xs font-bold text-slate-500 mb-1">Add Quantity *</label>
          <input id="addQty" type="number" name="add_qty" min="1" step="1" required placeholder="e.g. 50" class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="batchNo" class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label>
          <input id="batchNo" type="text" name="batch_no" required class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="manufacturingDate" class="block text-xs font-bold text-slate-500 mb-1">Manufacturing Date *</label>
          <input id="manufacturingDate" type="date" name="manufacturing_date" required class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3.5 py-2.5">
        </div>
        <div>
          <label for="expiryDate" class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label>
          <input id="expiryDate" type="date" name="expiry_date" required class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3.5 py-2.5">
        </div>
      </div>

      <div class="flex flex-wrap justify-between items-center gap-3 pt-2">
        <a href="inventory.php" class="text-sm font-bold text-slate-600 hover:text-[#4F46E5]">
          <i class="fa-solid fa-arrow-left mr-1"></i> Back to Inventory
        </a>
        <button type="submit" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold px-6 py-3 rounded-full transition">
          <i class="fa-solid fa-plus mr-1"></i> Add to Stock
        </button>
      </div>
    </form>
    <?php else: ?>
      <div class="bg-[#FEF3C7] border border-amber-200 text-[#92400E] p-4 rounded-xl text-sm">
        No medicines are available to restock. Add a medicine from Inventory first.
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
function updateRestockMedicine() {
  const hidden = document.getElementById('restockMedicine');
  const option = restockMedicines.find(medicine => String(medicine.id) === hidden.value);
  document.getElementById('currentStock').textContent = option ? option.stock : '—';
  document.getElementById('batchNo').value = option ? option.batch : '';
  document.getElementById('manufacturingDate').value = option ? option.manufacturing : '';
  document.getElementById('expiryDate').value = option ? option.expiry : '';
}

const restockMedicines = [
  <?php foreach ($medicines as $medicine): ?>
  {id: <?= (int)$medicine['id'] ?>, name: <?= json_encode($medicine['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, generic: <?= json_encode($medicine['generic_name'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, strength: <?= json_encode($medicine['strength'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, stock: <?= (int)$medicine['quantity'] ?>, batch: <?= json_encode($medicine['batch_no'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, manufacturing: <?= json_encode($medicine['manufacturing_date'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, expiry: <?= json_encode($medicine['expiry_date'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>},
  <?php endforeach; ?>
];

const restockSearch = document.getElementById('restockMedicineSearch');
const restockDropdown = document.getElementById('restockMedicineDropdown');
const restockResults = document.getElementById('restockMedicineResults');
const restockClear = document.getElementById('restockSearchClear');

function applyRestockMedicine(medicine) {
  const hidden = document.getElementById('restockMedicine');
  if (!medicine) {
    hidden.value = '';
    restockSearch.value = '';
    if (restockDropdown) restockDropdown.value = '';
    restockClear.classList.add('hidden');
  } else {
    hidden.value = String(medicine.id);
    restockSearch.value = medicine.name + (medicine.strength ? ' · ' + medicine.strength : '') + (medicine.generic ? ' · ' + medicine.generic : '');
    if (restockDropdown) restockDropdown.value = String(medicine.id);
    restockClear.classList.remove('hidden');
  }
  restockResults.classList.add('hidden');
  restockSearch.setAttribute('aria-expanded', 'false');
  updateRestockMedicine();
}

function selectRestockFromDropdown(id) {
  if (!id) {
    applyRestockMedicine(null);
    return;
  }
  const medicine = restockMedicines.find(item => String(item.id) === String(id));
  applyRestockMedicine(medicine || null);
}

function renderRestockResults(query) {
  const needle = query.trim().toLowerCase();
  const matches = restockMedicines.filter(medicine =>
    (medicine.name + ' ' + medicine.generic + ' ' + medicine.strength).toLowerCase().includes(needle)
  ).slice(0, 30);

  if (!needle) {
    restockResults.classList.add('hidden');
    restockSearch.setAttribute('aria-expanded', 'false');
    return;
  }

  if (!matches.length) {
    restockResults.innerHTML = '<div class="p-3 text-sm text-slate-400">No matching medicine found</div>';
  } else {
    restockResults.innerHTML = matches.map(medicine => `
      <button type="button" data-medicine-id="${medicine.id}" class="w-full text-left px-3.5 py-2.5 hover:bg-[#EEF2FF] border-b border-slate-100 last:border-0">
        <span class="block font-bold text-slate-800">${escapeRestockText(medicine.name)}</span>
        <span class="block text-xs text-slate-500">${[medicine.generic, medicine.strength].filter(Boolean).map(escapeRestockText).join(' · ') || 'No formula'} · Stock: ${medicine.stock}</span>
      </button>
    `).join('');
  }
  restockResults.classList.remove('hidden');
  restockSearch.setAttribute('aria-expanded', 'true');
}

function escapeRestockText(value) {
  const element = document.createElement('span');
  element.textContent = value;
  return element.innerHTML;
}

function clearRestockMedicine() {
  applyRestockMedicine(null);
}

restockSearch.addEventListener('input', () => renderRestockResults(restockSearch.value));
restockSearch.addEventListener('focus', () => {
  if (restockSearch.value) renderRestockResults(restockSearch.value);
});
restockResults.addEventListener('mousedown', event => {
  const button = event.target.closest('[data-medicine-id]');
  if (!button) return;
  event.preventDefault();
  const medicine = restockMedicines.find(item => String(item.id) === button.dataset.medicineId);
  if (!medicine) return;
  applyRestockMedicine(medicine);
});
restockSearch.closest('main').addEventListener('click', event => {
  if (!restockResults.contains(event.target) && event.target !== restockSearch) {
    restockResults.classList.add('hidden');
    restockSearch.setAttribute('aria-expanded', 'false');
  }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>
