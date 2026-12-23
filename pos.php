<?php
require_once 'config.php';
requireRole(['Admin', 'POS Manager']);
$pharmacy = getPharmacySettings($pdo);
$pageTitle = 'POS / Billing Terminal';

$medicines = $pdo->query("SELECT * FROM medicines WHERE quantity > 0 AND expiry_date >= CURDATE() ORDER BY name ASC")->fetchAll();
$categories = array_unique(array_column($medicines, 'category'));
$customers = $pdo->query("SELECT id, name, phone, allergies FROM customers ORDER BY name ASC")->fetchAll();

// Map generic substitutes
$byGeneric = [];
$posGroups = [];
$posMedicineLabels = [];
$posMedicineGroupKeys = [];
foreach ($medicines as $m) {
    $displayDetails = medicineDisplayDetails($m);
    $displayName = $displayDetails['name'];
    $displayStrength = $displayDetails['strength'];
    $posMedicineLabels[(int)$m['id']] = ['name' => $displayName, 'strength' => $displayStrength];
    $groupKey = medicineVariantGroupKey($m);
    $posMedicineGroupKeys[(int)$m['id']] = $groupKey;
    if (!isset($posGroups[$groupKey])) {
        $posGroups[$groupKey] = [
            'name' => $displayName,
            'generic_name' => $m['generic_name'] ?: '',
            'manufacturer' => $m['manufacturer'] ?: '',
            'category' => $m['category'],
            'variants' => []
        ];
    }
    $posGroups[$groupKey]['variants'][] = [
        'id' => (int)$m['id'],
        'strength' => $displayStrength,
        'batch_no' => $m['batch_no'],
        'expiry_date' => $m['expiry_date'],
        'price' => (float)$m['selling_price'],
        'qty' => (int)$m['quantity'],
        'rx' => (int)$m['requires_rx'],
        'cold' => (int)$m['is_cold_chain']
    ];

    $g = strtolower(trim((string)($m['generic_name'] ?? '')));
    if ($g !== '') {
        $byGeneric[$g][] = [
            'id' => (int)$m['id'], 'name' => $displayName,
            'strength' => $displayStrength,
            'manufacturer' => $m['manufacturer'] ?: '',
            'price' => (float)$m['selling_price'], 'qty' => (int)$m['quantity'],
            'rx' => (int)$m['requires_rx'], 'cold' => (int)$m['is_cold_chain']
        ];
    }
}

include 'includes/layout_top.php';
?>

<style>
  #thermalReceipt { display: none; }
  @page { size: 80mm auto; margin: 4mm; }
  @media print {
    body.pos-print-mode {
      width: 80mm !important;
      margin: 0 !important;
      padding: 0 !important;
      background: #fff !important;
      color: #000 !important;
    }
    body.pos-print-mode * { visibility: hidden !important; }
    body.pos-print-mode #thermalReceipt,
    body.pos-print-mode #thermalReceipt * { visibility: visible !important; }
    body.pos-print-mode #thermalReceipt {
      display: block !important;
      position: absolute !important;
      top: 0 !important;
      left: 0 !important;
      width: 72mm !important;
      margin: 0 !important;
      padding: 0 !important;
      background: #fff !important;
      color: #000 !important;
      font: 10pt/1.35 "Courier New", monospace !important;
    }
    body.pos-print-mode #thermalReceipt * {
      box-shadow: none !important;
      color: #000 !important;
      font-family: "Courier New", monospace !important;
    }
    .thermal-header { text-align: center; }
    .thermal-pharmacy-name { font-size: 12pt; font-weight: 700; }
    .thermal-divider { border: 0; border-top: 1px dashed #000; margin: 3mm 0; }
    .thermal-total-row {
      display: flex;
      justify-content: space-between;
      gap: 2mm;
    }
    .thermal-total-row span:first-child { flex: 1; }
    .thermal-total-row span:last-child { text-align: right; }
    .thermal-items-header, .thermal-item-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 9mm 19mm;
      gap: 1mm;
    }
    .thermal-items-header { font-weight: 700; border-bottom: 1px dashed #000; padding-bottom: 1mm; }
    .thermal-item-row { padding: 1mm 0; }
    .thermal-item-name { overflow-wrap: anywhere; }
    .thermal-item-qty, .thermal-item-amount { text-align: right; }
    .thermal-total-grand { font-weight: 700; font-size: 11pt; }
    .thermal-thanks { text-align: center; margin-top: 3mm; }
  }
</style>

<div id="thermalReceipt" class="thermal-receipt" aria-hidden="true"></div>

<div class="grid grid-cols-1 lg:grid-cols-5 gap-5 no-print">
  <div class="animate-fade-up lg:col-span-3 box-indigo bg-white p-4 rounded-2xl">
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-2.5 mb-3">
      <div>
        <h3 class="font-bold text-sm text-slate-900">Select Medicines</h3>
        <p class="text-[10px] text-slate-500">Search by brand, salt formula, category, or manufacturer</p>
      </div>
      <div class="relative w-full sm:w-64">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs"></i>
        <input type="text" id="posSearch" onkeyup="filterPos()" placeholder="Search brand, formula, or manufacturer..."
          class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl pl-8 pr-3 py-1.5 text-xs focus:outline-none focus:border-[#4F46E5] focus:bg-white">
      </div>
    </div>

    <div class="flex flex-wrap gap-1.5 mb-3.5">
      <button onclick="setPosCat('all', this)" class="cat-pill px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#4F46E5] text-white transition">All</button>
      <?php foreach ($categories as $cat): ?>
        <button onclick="setPosCat('<?= e($cat) ?>', this)" class="cat-pill px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#F1F5F9] text-slate-600 hover:bg-[#EEF2FF] hover:text-[#3730A3] transition"><?= e($cat) ?></button>
      <?php endforeach; ?>
    </div>

    <div id="posGrid" class="grid grid-cols-1 gap-1.5 max-h-[580px] overflow-y-auto pr-1">
      <?php foreach ($posGroups as $group):
        usort($group['variants'], static function ($a, $b) {
            return strcmp($a['strength'], $b['strength']) ?: strcmp($a['expiry_date'], $b['expiry_date']);
        });
        $firstVariant = $group['variants'][0];
        $searchText = strtolower($group['name'] . ' ' . $group['generic_name'] . ' ' . $group['manufacturer'] . ' ' . $group['category']);
        foreach ($group['variants'] as $variant) {
            $searchText .= ' ' . strtolower($variant['strength'] . ' ' . $variant['batch_no']);
        }
      ?>
        <div class="pos-item border border-[#CBD5E1] rounded-xl px-2.5 py-2 hover:border-[#4F46E5] transition-all grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 bg-[#F8FAFC]"
             data-qty="1"
             data-medicine-id="<?= (int)$firstVariant['id'] ?>"
             data-cat="<?= e($group['category']) ?>"
             data-search="<?= e($searchText) ?>">
          <div class="min-w-0 flex flex-col gap-1">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                <p class="text-xs font-bold text-slate-900 leading-tight break-words"><?= e($group['name']) ?></p>
                <span class="text-[9px] font-bold uppercase tracking-wider text-[#155E75] bg-[#CFFAFE] px-1.5 py-0.5 rounded-full shrink-0"><?= e($group['category']) ?></span>
                <span class="pos-rx-badge text-[9px] font-bold bg-[#FFE4E6] text-[#9F1239] px-1.5 py-0.5 rounded-full shrink-0 <?= $firstVariant['rx'] ? '' : 'hidden' ?>">Rx</span>
                <span class="pos-cold-badge text-[9px] font-bold bg-[#F3E8FF] text-[#5B21B6] px-1.5 py-0.5 rounded-full shrink-0 <?= $firstVariant['cold'] ? '' : 'hidden' ?>"><i class="fa-solid fa-snowflake"></i> 2-8°C</span>
              </div>
              <p class="text-[9.5px] text-slate-500 truncate mt-0.5"><?= e($group['generic_name']) ?> <?= $group['manufacturer'] ? '&bull; ' . e($group['manufacturer']) : '' ?></p>
            </div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
              <?php if (count($group['variants']) > 1): ?>
                <label class="sr-only" for="posStrength<?= (int)$firstVariant['id'] ?>">Strength and price for <?= e($group['name']) ?></label>
                <select id="posStrength<?= (int)$firstVariant['id'] ?>" class="pos-strength-select max-w-44 bg-white border border-[#CBD5E1] rounded-lg px-1.5 py-0.5 text-[9.5px] font-semibold">
                  <?php foreach ($group['variants'] as $variant): ?>
                    <option value="<?= (int)$variant['id'] ?>" data-price="<?= $variant['price'] ?>" data-qty="<?= (int)$variant['qty'] ?>" data-rx="<?= (int)$variant['rx'] ?>" data-cold="<?= (int)$variant['cold'] ?>" data-expiry="<?= e($variant['expiry_date']) ?>">
                      <?= e($variant['strength'] ?: 'Unspecified strength') ?> · <?= e($variant['batch_no']) ?> · Rs. <?= number_format($variant['price'], 2) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php else: ?>
                <span class="text-[9.5px] font-semibold text-slate-600"><?= e($firstVariant['strength'] ?: 'Unspecified strength') ?></span>
              <?php endif; ?>
              <span class="text-[9.5px] text-slate-500">Stock: <b class="pos-stock-count text-slate-700 font-mono"><?= (int)$firstVariant['qty'] ?></b></span>
              <span class="text-[9.5px] text-slate-500">Exp: <b class="pos-expiry text-slate-700 font-mono"><?= e($firstVariant['expiry_date']) ?></b></span>
              <span class="text-[11px] font-bold text-[#4F46E5] font-mono tabular-nums">Rs. <b class="pos-price"><?= number_format($firstVariant['price'], 2) ?></b></span>
            </div>
          </div>
          <div class="flex items-center shrink-0">
            <button type="button" class="pos-add-button bg-[#4F46E5] hover:bg-[#3730A3] text-white px-2.5 py-1 rounded-full text-[10px] font-bold active:scale-95 transition-all whitespace-nowrap">
              <i class="fa-solid fa-plus mr-0.5"></i> Add
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="animate-fade-up delay-1 lg:col-span-2 box-cyan bg-white p-5 rounded-2xl flex flex-col gap-4 h-fit sticky top-20">
    <div>
      <div class="flex justify-between items-center mb-3">
        <h3 class="font-bold text-base text-slate-900 flex items-center gap-2"><i class="fa-solid fa-receipt text-[#0E7490]"></i> Current Bill</h3>
        <span id="cartCount" class="text-xs font-bold bg-[#EEF2FF] text-[#3730A3] px-3 py-1 rounded-full">0 Items</span>
      </div>

      <div class="relative mb-3">
        <label for="billMedicineSearch" class="sr-only">Search medicine to add to bill</label>
        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400 text-sm" aria-hidden="true"></i>
        <input type="search" id="billMedicineSearch" autocomplete="off" aria-controls="billMedicineResults" aria-expanded="false"
          placeholder="Search medicine to add..."
          class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl pl-10 pr-3 py-2.5 text-sm focus:outline-none focus:border-[#4F46E5] focus:bg-white">
        <div id="billMedicineResults" class="hidden absolute z-20 top-full left-0 right-0 mt-1 max-h-64 overflow-y-auto rounded-xl border border-[#CBD5E1] bg-white shadow-lg" role="list" aria-label="Medicine search results"></div>
      </div>

      <div id="posRxBanner" class="hidden bg-[#FEF3C7] border border-amber-300 text-[#92400E] px-3 py-2 rounded-xl text-[11px] font-bold mb-2">
        <i class="fa-solid fa-prescription mr-1"></i> Contains DRAP Rx item(s) — verify prescription!
      </div>

      <div id="cartList" class="space-y-2.5 max-h-56 overflow-y-auto border-y border-slate-200 py-3 text-sm">
        <p class="text-slate-400 text-center py-6">Cart is empty. Select medicines.</p>
      </div>
    </div>

    <div class="space-y-2.5 text-sm">
      <div class="flex justify-between text-slate-600"><span>Subtotal</span><span id="subTotal" class="font-mono font-bold text-slate-800 tabular-nums">Rs. 0.00</span></div>
      <div class="flex justify-between items-center text-slate-600"><label for="discountInput">Discount (PKR)</label><input type="number" id="discountInput" value="0" min="0" step="0.01" oninput="renderCart()" class="w-24 text-right bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-2.5 py-1 text-sm font-mono font-semibold"></div>
      <?php if ((float)($pharmacy['tax_rate'] ?? 0) > 0): ?>
        <div class="flex justify-between text-slate-500 text-xs"><span>Tax (<?= (float)$pharmacy['tax_rate'] ?>%)</span><span id="taxTotal" class="font-mono font-bold tabular-nums">Rs. 0.00</span></div>
      <?php endif; ?>
      <div class="bg-[#EEF2FF] border border-[#C7D2FE] p-3.5 rounded-xl flex justify-between items-center text-lg font-bold text-[#1E1B4B]"><span>Total Payable</span><span id="grandTotal" class="text-[#4F46E5] font-mono tabular-nums">Rs. 0.00</span></div>
      <label for="payMethod" class="block text-xs font-bold text-slate-600">Payment Method</label>
      <select id="payMethod" onchange="toggleUdharBox()" class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-sm">
        <option value="Cash">Cash</option><option value="Card">Card</option><option value="EasyPaisa/JazzCash">EasyPaisa / JazzCash</option><option value="Udhar">Udhar (Credit / Khata)</option>
      </select>
      <div id="udharBox" class="hidden p-3 rounded-xl bg-[#FFE4E6] border border-rose-300 space-y-2 text-xs">
        <div class="flex justify-between items-center">
          <label for="paidNowInput" class="font-bold text-[#9F1239]">Cash Paid Now (PKR)</label>
          <input type="number" id="paidNowInput" value="0" min="0" oninput="renderCart()" class="w-28 text-right bg-white border border-rose-300 rounded-xl px-2 py-1 font-mono font-bold text-slate-800">
        </div>
        <div class="flex justify-between font-bold text-[#9F1239]">
          <span>Remaining Udhar:</span>
          <span id="udharDueText" class="font-mono tabular-nums">Rs. 0.00</span>
        </div>
        <p class="text-[11px] text-[#9F1239] font-semibold">Select a customer or enter Name &amp; Phone below for Udhar Khata.</p>
      </div>
    </div>

    <section class="pt-4 border-t border-slate-200">
      <h4 class="font-bold text-sm text-slate-900 mb-3">Customer Details</h4>
      <div class="space-y-2 text-xs">
        <select id="custSelect" onchange="pickCustomer()" class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 focus:outline-none focus:border-[#4F46E5]">
          <option value="">-- Walk-in / New Customer --</option>
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" data-phone="<?= e($c['phone'] ?? '') ?>" data-allergy="<?= e($c['allergies'] ?? '') ?>">
              <?= e($c['name']) ?> <?= $c['phone'] ? '(' . e($c['phone']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div id="allergyWarn" class="hidden bg-[#FFE4E6] border border-rose-300 text-[#9F1239] p-2.5 rounded-xl font-bold"></div>
        <div class="grid grid-cols-2 gap-2">
          <input type="text" id="custName" placeholder="Customer Name" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-sm">
          <input type="text" id="custPhone" placeholder="Phone (Auto-saves)" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-sm">
          <input type="text" id="doctorName" placeholder="Doctor Name (Rx)" class="col-span-2 bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-sm">
        </div>
      </div>
    </section>

    <button onclick="processCheckout()" id="checkoutBtn" class="w-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold py-3.5 rounded-full transition-all">
      <i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print
    </button>
  </div>
</div>

<!-- Detailed Printable Receipt Modal -->
<div id="receiptModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl animate-scale-in">
    <button type="button" onclick="closeReceiptModal()" aria-label="Close receipt and start a new sale"
      class="absolute top-3 right-3 z-10 rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-800 no-print">
      <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
    </button>
    <div id="receiptBody" class="text-sm space-y-2"></div>
    <div class="flex gap-2 mt-5 no-print">
      <button onclick="printPosReceipt()" class="flex-1 bg-[#4F46E5] hover:bg-[#3730A3] text-white py-2.5 rounded-full font-bold"><i class="fa-solid fa-print mr-1"></i> Print Receipt</button>
      <button onclick="closeReceiptModal()" class="flex-1 bg-[#F1F5F9] hover:bg-[#E2E8F0] text-slate-700 py-2.5 rounded-full font-bold">New Sale</button>
    </div>
  </div>
</div>

<script>
const PHARMACY = {
  name: <?= json_encode($pharmacy['pharmacy_name']) ?>,
  tagline: <?= json_encode($pharmacy['tagline']) ?>,
  phone: <?= json_encode($pharmacy['phone']) ?>,
  address: <?= json_encode($pharmacy['address']) ?>,
  license: <?= json_encode($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?>,
  taxRate: <?= (float)($pharmacy['tax_rate'] ?? 0) ?>,
  logo: <?= json_encode(!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path']) ? $pharmacy['logo_path'] : '') ?>
};
const POS_MEDICINES = <?= json_encode(array_map(static function ($m) use ($posMedicineLabels, $posMedicineGroupKeys) {
    $label = $posMedicineLabels[(int)$m['id']] ?? ['name' => (string)$m['name'], 'strength' => (string)($m['strength'] ?? '')];
    return [
        'id' => (int)$m['id'],
        'name' => $label['name'],
        'generic_name' => (string)($m['generic_name'] ?? ''),
        'strength' => $label['strength'],
        'batch_no' => (string)($m['batch_no'] ?? ''),
        'expiry_date' => (string)($m['expiry_date'] ?? ''),
        'group_key' => $posMedicineGroupKeys[(int)$m['id']] ?? '',
        'manufacturer' => (string)($m['manufacturer'] ?? ''),
        'category' => (string)($m['category'] ?? ''),
        'price' => (float)$m['selling_price'],
        'qty' => (int)$m['quantity'],
        'rx' => (int)$m['requires_rx'],
        'cold' => (int)$m['is_cold_chain']
    ];
}, $medicines), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const POS_GENERICS = <?= json_encode($byGeneric) ?>;
let cart = [], activeCat = 'all';
let billSearchMatches = [];

function pickCustomer() {
  const sel = document.getElementById('custSelect');
  const opt = sel.options[sel.selectedIndex];
  const warn = document.getElementById('allergyWarn');
  if (!opt.value) { warn.classList.add('hidden'); return; }
  document.getElementById('custName').value = opt.dataset.name || '';
  document.getElementById('custPhone').value = opt.dataset.phone || '';
  if (opt.dataset.allergy) {
    warn.textContent = 'Allergy Alert: ' + opt.dataset.allergy;
    warn.classList.remove('hidden');
  } else {
    warn.classList.add('hidden');
  }
}

function setPosCat(cat, btn) {
  activeCat = cat;
  document.querySelectorAll('.cat-pill').forEach(p => { p.classList.remove('bg-[#4F46E5]', 'text-white'); p.classList.add('bg-[#F1F5F9]', 'text-slate-600'); });
  btn.classList.remove('bg-[#F1F5F9]', 'text-slate-600'); btn.classList.add('bg-[#4F46E5]', 'text-white');
  filterPos();
}
function filterPos() {
  const input = document.getElementById('posSearch');
  const q = input.value.trim().toLowerCase();
  const items = document.querySelectorAll('.pos-item');
  items.forEach(el => {
    el.style.display = (parseInt(el.dataset.qty, 10) > 0 && el.dataset.search.includes(q) && (activeCat === 'all' || el.dataset.cat === activeCat)) ? '' : 'none';
  });
}
function updatePosVariantCard(card) {
  const select = card.querySelector('.pos-strength-select');
  const medicineId = select ? parseInt(select.value, 10) : parseInt(card.dataset.medicineId, 10);
  const medicine = POS_MEDICINES.find(item => item.id === medicineId);
  if (!medicine) return;
  card.dataset.medicineId = String(medicine.id);
  card.querySelector('.pos-stock-count').textContent = String(medicine.qty);
  card.querySelector('.pos-expiry').textContent = medicine.expiry_date || '';
  card.querySelector('.pos-price').textContent = Number(medicine.price).toFixed(2);
  card.querySelector('.pos-rx-badge').classList.toggle('hidden', medicine.rx !== 1);
  card.querySelector('.pos-cold-badge').classList.toggle('hidden', medicine.cold !== 1);
  card.dataset.qty = select
    ? (Array.from(select.options).some(item => parseInt(item.dataset.qty, 10) > 0) ? '1' : '0')
    : (medicine.qty > 0 ? '1' : '0');
}
document.querySelectorAll('.pos-strength-select').forEach(select => {
  select.addEventListener('change', () => updatePosVariantCard(select.closest('.pos-item')));
});
document.querySelectorAll('.pos-add-button').forEach(button => {
  button.addEventListener('click', () => {
    const card = button.closest('.pos-item');
    const select = card.querySelector('.pos-strength-select');
    const medicineId = select ? parseInt(select.value, 10) : parseInt(card.dataset.medicineId, 10);
    const medicine = POS_MEDICINES.find(item => item.id === medicineId);
    if (!medicine) {
      return Swal.fire({ icon: 'error', title: 'Medicine unavailable', text: 'Reload the POS and try again.' });
    }
    addToCart(medicine.id, medicine.name + (medicine.strength ? ' (' + medicine.strength + ')' : ''), medicine.price, medicine.qty, medicine.rx, medicine.cold);
  });
});
function searchBillMedicines() {
  const input = document.getElementById('billMedicineSearch');
  const results = document.getElementById('billMedicineResults');
  const query = input.value.trim().toLowerCase();
  results.replaceChildren();
  billSearchMatches = query ? POS_MEDICINES.filter(m => m.qty > 0 &&
    `${m.name} ${m.generic_name} ${m.strength} ${m.manufacturer} ${m.category}`.toLowerCase().includes(query)
  ).slice(0, 8) : [];

  if (!query) {
    results.classList.add('hidden');
    input.setAttribute('aria-expanded', 'false');
    return;
  }

  if (billSearchMatches.length === 0) {
    const empty = document.createElement('p');
    empty.className = 'px-3 py-3 text-xs text-slate-500';
    empty.textContent = 'No matching in-stock medicines.';
    results.appendChild(empty);
  } else {
    billSearchMatches.forEach(medicine => {
      const row = document.createElement('div');
      row.className = 'flex items-center justify-between gap-2 border-b border-slate-100 px-3 py-2 last:border-b-0';
      row.setAttribute('role', 'listitem');

      const details = document.createElement('div');
      details.className = 'min-w-0';
      const name = document.createElement('p');
      name.className = 'truncate text-xs font-bold text-slate-800';
      name.textContent = medicine.name;
      const meta = document.createElement('p');
      meta.className = 'truncate text-[11px] text-slate-500';
      meta.textContent = `${medicine.generic_name || medicine.category}${medicine.strength ? ' · ' + medicine.strength : ''} | Stock: ${medicine.qty} | Rs. ${medicine.price.toFixed(2)}`;
      details.append(name, meta);

      const addButton = document.createElement('button');
      addButton.type = 'button';
      addButton.className = 'shrink-0 rounded-full bg-[#4F46E5] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#3730A3]';
      addButton.textContent = 'Add';
      addButton.addEventListener('click', () => {
        addToCart(medicine.id, medicine.name + (medicine.strength ? ' (' + medicine.strength + ')' : ''), medicine.price, medicine.qty, medicine.rx, medicine.cold);
        document.getElementById('billMedicineSearch').value = '';
        searchBillMedicines();
        input.focus();
      });

      row.append(details, addButton);
      results.appendChild(row);
    });
  }
  results.classList.remove('hidden');
  input.setAttribute('aria-expanded', 'true');
}
document.getElementById('billMedicineSearch').addEventListener('input', searchBillMedicines);
document.getElementById('billMedicineSearch').addEventListener('keydown', event => {
  if (event.key === 'Enter' && billSearchMatches.length > 0) {
    event.preventDefault();
    const medicine = billSearchMatches[0];
    addToCart(medicine.id, medicine.name + (medicine.strength ? ' (' + medicine.strength + ')' : ''), medicine.price, medicine.qty, medicine.rx, medicine.cold);
    event.currentTarget.value = '';
    searchBillMedicines();
  } else if (event.key === 'Escape') {
    event.currentTarget.value = '';
    searchBillMedicines();
  }
});
function addToCart(id, name, price, maxStock, rx = 0, cold = 0) {
  const medicine = POS_MEDICINES.find(item => item.id === id);
  if (medicine) maxStock = Math.min(maxStock, medicine.qty);
  if (maxStock < 1) {
    Swal.fire({ icon: 'warning', title: 'Out of Stock', timer: 1300, showConfirmButton: false });
    return;
  }
  const item = cart.find(c => c.id === id);
  if (item) {
    if (item.qty < maxStock) item.qty++;
    else Swal.fire({ icon: 'warning', title: 'Stock Limit Reached', timer: 1300, showConfirmButton: false });
  } else {
    cart.push({
      id, name, price, qty: 1, maxStock, rx, cold,
      groupKey: medicine ? medicine.group_key : ''
    });
  }
  renderCart();
}
function updateMedicineStock(soldItems) {
  soldItems.forEach(soldItem => {
    const medicineId = parseInt(soldItem.medicine_id, 10);
    const quantitySold = parseInt(soldItem.quantity, 10);
    const medicine = POS_MEDICINES.find(item => item.id === medicineId);
    if (!medicine || !Number.isFinite(quantitySold)) return;

    medicine.qty = Math.max(0, medicine.qty - quantitySold);
    Object.values(POS_GENERICS).forEach(alternatives => {
      const alternative = alternatives.find(item => item.id === medicineId);
      if (alternative) alternative.qty = medicine.qty;
    });

    const option = document.querySelector(`.pos-strength-select option[value="${medicineId}"]`);
    if (option) {
      option.dataset.qty = String(medicine.qty);
      option.disabled = medicine.qty === 0;
      const card = option.closest('.pos-item');
      const select = card.querySelector('.pos-strength-select');
      if (select.value === String(medicineId) && medicine.qty === 0) {
        const nextAvailable = Array.from(select.options).find(item => parseInt(item.dataset.qty, 10) > 0);
        if (nextAvailable) select.value = nextAvailable.value;
      }
      updatePosVariantCard(card);
    } else {
      const card = document.querySelector(`.pos-item[data-medicine-id="${medicineId}"]`);
      if (card) updatePosVariantCard(card);
    }
  });
  filterPos();
}
function removeFromCart(index) {
  cart.splice(index, 1);
  renderCart();
}
function changeCartVariant(index, medicineId) {
  const currentItem = cart[index];
  const nextMedicine = POS_MEDICINES.find(item => item.id === medicineId);
  if (!currentItem || !nextMedicine || nextMedicine.qty < currentItem.qty) {
    Swal.fire({ icon: 'warning', title: 'Not enough stock', text: 'This strength or batch does not have enough stock for the bill.' });
    renderCart();
    return;
  }

  const existingItem = cart.find((item, itemIndex) => itemIndex !== index && item.id === medicineId);
  if (existingItem) {
    const combinedQuantity = existingItem.qty + currentItem.qty;
    if (combinedQuantity > nextMedicine.qty) {
      Swal.fire({ icon: 'warning', title: 'Stock limit reached', text: 'The selected strength or batch does not have enough stock for both bill lines.' });
      renderCart();
      return;
    }
    existingItem.qty = combinedQuantity;
    cart.splice(index, 1);
    renderCart();
    return;
  }

  currentItem.id = nextMedicine.id;
  currentItem.name = nextMedicine.name + (nextMedicine.strength ? ' (' + nextMedicine.strength + ')' : '');
  currentItem.price = nextMedicine.price;
  currentItem.maxStock = nextMedicine.qty;
  currentItem.rx = nextMedicine.rx;
  currentItem.cold = nextMedicine.cold;
  currentItem.groupKey = nextMedicine.group_key;
  renderCart();
}
function escapePosHtml(value) {
  const element = document.createElement('span');
  element.textContent = value == null ? '' : String(value);
  return element.innerHTML;
}
function updateQty(idx, delta) {
  const next = cart[idx].qty + delta;
  if (next <= 0) cart.splice(idx, 1);
  else if (next <= cart[idx].maxStock) cart[idx].qty = next;
  renderCart();
}
function toggleUdharBox() {
  const isUdhar = document.getElementById('payMethod').value === 'Udhar';
  document.getElementById('udharBox').classList.toggle('hidden', !isUdhar);
  renderCart();
}
function closeReceiptModal() {
  document.getElementById('receiptModal').classList.add('hidden');
  cart = [];
  document.getElementById('discountInput').value = '0';
  document.getElementById('payMethod').value = 'Cash';
  document.getElementById('paidNowInput').value = '0';
  document.getElementById('custSelect').value = '';
  document.getElementById('custName').value = '';
  document.getElementById('custPhone').value = '';
  document.getElementById('doctorName').value = '';
  pickCustomer();
  toggleUdharBox();

  const checkoutButton = document.getElementById('checkoutBtn');
  checkoutButton.disabled = false;
  checkoutButton.innerHTML = '<i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print';
}
function renderCart() {
  const list = document.getElementById('cartList');
  document.getElementById('cartCount').textContent = cart.reduce((s, i) => s + i.qty, 0) + ' Items';
  document.getElementById('posRxBanner').classList.toggle('hidden', !cart.some(i => i.rx === 1));

  list.innerHTML = cart.length ? cart.map((item, i) => {
    const variantOptions = POS_MEDICINES.filter(medicine => medicine.group_key === item.groupKey && medicine.qty > 0);
    const variantSelector = variantOptions.length > 1
      ? `<label class="sr-only" for="cartVariant${i}">Strength and batch for ${escapePosHtml(item.name)}</label>
         <select id="cartVariant${i}" class="cart-variant-select mt-1 max-w-full bg-white border border-[#CBD5E1] rounded-lg px-1.5 py-1 text-[10px] font-semibold" data-cart-index="${i}">
           ${variantOptions.map(medicine => `<option value="${medicine.id}" ${medicine.id === item.id ? 'selected' : ''}>${escapePosHtml(medicine.strength || 'Unspecified strength')} · ${escapePosHtml(medicine.batch_no)} · Rs. ${Number(medicine.price).toFixed(2)}</option>`).join('')}
         </select>`
      : '';
    return `
    <div class="flex justify-between items-center gap-2 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
      <div class="min-w-0 flex-1 pr-1"><p class="font-bold text-slate-700 text-xs truncate">${escapePosHtml(item.name)}</p>${variantSelector}<p class="text-[11px] text-slate-400 mt-0.5">Rs. ${Number(item.price).toFixed(2)} each</p></div>
      <div class="flex items-center gap-1 shrink-0">
        <button onclick="updateQty(${i}, -1)" class="w-6 h-6 rounded-lg bg-white border font-bold text-slate-600">-</button>
        <span class="font-bold w-5 text-center text-xs">${item.qty}</span>
        <button onclick="updateQty(${i}, 1)" class="w-6 h-6 rounded-lg bg-white border font-bold text-slate-600">+</button>
        <span class="font-bold text-[#4F46E5] font-mono ml-1 min-w-14 text-right text-xs tabular-nums">Rs. ${(item.price * item.qty).toFixed(2)}</span>
        <button type="button" onclick="removeFromCart(${i})" aria-label="Remove medicine from bill" title="Remove medicine"
          class="ml-1 inline-flex h-6 w-6 items-center justify-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </div>
    </div>`;
  }).join('') : `<p class="text-slate-400 text-center py-6">Cart is empty. Select medicines.</p>`;

  list.querySelectorAll('.cart-variant-select').forEach(select => {
    select.addEventListener('change', () => changeCartVariant(
      Number(select.dataset.cartIndex),
      Number(select.value)
    ));
  });

  const sub = cart.reduce((s, i) => s + (i.price * i.qty), 0);
  const discountInput = document.getElementById('discountInput');
  discountInput.max = sub.toFixed(2);
  const enteredDiscount = Math.max(0, parseFloat(discountInput.value) || 0);
  const disc = Math.min(enteredDiscount, sub);
  if (enteredDiscount > sub) discountInput.value = sub.toFixed(2);
  const taxable = Math.max(0, sub - disc);
  const tax = taxable * (PHARMACY.taxRate / 100);
  document.getElementById('subTotal').textContent = 'Rs. ' + sub.toFixed(2);
  const taxEl = document.getElementById('taxTotal');
  if (taxEl) taxEl.textContent = 'Rs. ' + tax.toFixed(2);
  const totalPayable = taxable + tax;
  document.getElementById('grandTotal').textContent = 'Rs. ' + totalPayable.toFixed(2);
  const paidNowEl = document.getElementById('paidNowInput');
  const udharDueEl = document.getElementById('udharDueText');
  if (paidNowEl && udharDueEl) {
    const paidNow = Math.min(totalPayable, Math.max(0, parseFloat(paidNowEl.value) || 0));
    udharDueEl.textContent = 'Rs. ' + Math.max(0, totalPayable - paidNow).toFixed(2);
  }
}

function escapeReceiptValue(value) {
  const element = document.createElement('span');
  element.textContent = value === null || typeof value === 'undefined' ? '' : String(value);
  return element.innerHTML;
}
function formatReceiptAmount(value) {
  const amount = Number(value);
  return (Number.isFinite(amount) ? amount : 0).toFixed(2);
}
function buildThermalReceipt(sale) {
  const items = sale.items.map(item => `
    <div class="thermal-item-row">
      <span class="thermal-item-name">${escapeReceiptValue(item.medicine_name)}</span>
      <span class="thermal-item-qty">${escapeReceiptValue(item.quantity)}</span>
      <span class="thermal-item-amount">${formatReceiptAmount(item.total_price)}</span>
    </div>`).join('');
  const hasDiscount = Number(sale.discount) > 0;
  const hasTax = Number(sale.tax_amount) > 0;
  const isUdhar = Number(sale.udhar_amount) > 0;
  const paymentLabel = isUdhar ? 'Paid Now' : `Paid (${escapeReceiptValue(sale.payment_method)})`;

  document.getElementById('thermalReceipt').innerHTML = `
    <div class="thermal-header">
      <div class="thermal-pharmacy-name">${escapeReceiptValue(PHARMACY.name)}</div>
      ${PHARMACY.address ? `<div>${escapeReceiptValue(PHARMACY.address)}</div>` : ''}
      ${PHARMACY.phone ? `<div>Tel: ${escapeReceiptValue(PHARMACY.phone)}</div>` : ''}
    </div>
    <hr class="thermal-divider">
    <div>Inv #: <b>${escapeReceiptValue(sale.invoice_no)}</b></div>
    <div>Date: ${escapeReceiptValue(sale.date)}</div>
    <div>Customer: ${escapeReceiptValue(sale.customer_name)}</div>
    <div>Cashier: ${escapeReceiptValue(sale.cashier)}</div>
    <hr class="thermal-divider">
    <div class="thermal-items-header"><span>Item</span><span class="thermal-item-qty">Qty</span><span class="thermal-item-amount">Amt</span></div>
    ${items}
    <hr class="thermal-divider">
    <div class="thermal-total-row"><span>Subtotal</span><span>Rs. ${formatReceiptAmount(sale.subtotal)}</span></div>
    ${hasDiscount ? `<div class="thermal-total-row"><span>Discount</span><span>- Rs. ${formatReceiptAmount(sale.discount)}</span></div>` : ''}
    ${hasTax ? `<div class="thermal-total-row"><span>Tax</span><span>Rs. ${formatReceiptAmount(sale.tax_amount)}</span></div>` : ''}
    <div class="thermal-total-row thermal-total-grand"><span>Grand Total</span><span>Rs. ${formatReceiptAmount(sale.total_amount)}</span></div>
    <div class="thermal-total-row"><span>${paymentLabel}</span><span>Rs. ${formatReceiptAmount(sale.paid_amount)}</span></div>
    ${isUdhar ? `<div class="thermal-total-row"><span>Udhar Due</span><span>Rs. ${formatReceiptAmount(sale.udhar_amount)}</span></div>` : ''}
    <hr class="thermal-divider">
    <div class="thermal-thanks">Thank you for shopping with us!</div>`;
}
function printPosReceipt() {
  document.body.classList.add('pos-print-mode');
  window.addEventListener('afterprint', () => document.body.classList.remove('pos-print-mode'), { once: true });
  window.print();
}

async function processCheckout() {
  if (cart.length === 0) return Swal.fire('Empty Cart', 'Please add medicines first!', 'info');
  const payMethod = document.getElementById('payMethod').value;
  const custSelectVal = document.getElementById('custSelect').value;
  const custNameVal = document.getElementById('custName').value.trim();
  const custPhoneVal = document.getElementById('custPhone').value.trim();
  if (payMethod === 'Udhar' && !custSelectVal && custNameVal === '' && custPhoneVal === '') {
    return Swal.fire('Customer Required', 'Udhar billing requires selecting a customer or entering Name & Phone.', 'warning');
  }
  const btn = document.getElementById('checkoutBtn');
  btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Processing...';

  try {
    const res = await fetch('api_checkout.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        customer_id: custSelectVal || null,
        customer_name: custNameVal || 'Walk-in Customer',
        customer_phone: custPhoneVal,
        doctor_name: document.getElementById('doctorName').value.trim(),
        payment_method: payMethod,
        paid_amount: payMethod === 'Udhar' ? (parseFloat(document.getElementById('paidNowInput').value) || 0) : null,
        discount: parseFloat(document.getElementById('discountInput').value) || 0,
        items: cart.map(c => ({ id: c.id, qty: c.qty }))
      })
    });
    const data = await res.json();
    if (!data.success) {
      btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print';
      return Swal.fire('Error', data.message || 'Checkout failed', 'error');
    }
    Swal.fire({ icon: 'success', title: 'Sale Completed & Saved to Excel!', timer: 1200, showConfirmButton: false });
    const sale = data.sale;
    updateMedicineStock(sale.items);
    buildThermalReceipt(sale);
    const totalQty = sale.items.reduce((s, i) => s + parseInt(i.quantity), 0);
    const hasCold = sale.items.some(i => parseInt(i.is_cold_chain) === 1);
    const logoHtml = PHARMACY.logo ? `<img src="${PHARMACY.logo}" class="w-12 h-12 mx-auto rounded-xl object-cover mb-1 border">` : '';

    document.getElementById('receiptBody').innerHTML = `
      <div class="text-center border-b border-dashed border-slate-300 pb-3 mb-2">
        ${logoHtml}
        <h2 class="text-xl font-bold text-[#4F46E5]">${PHARMACY.name}</h2>
        <p class="text-[11px] text-slate-500">${PHARMACY.address}</p>
        <p class="text-[11px] font-semibold text-slate-600"><i class="fa-solid fa-phone text-[10px]"></i> ${PHARMACY.phone} &bull; Lic: ${PHARMACY.license}</p>
        <div class="mt-2 pt-2 border-t border-slate-100 text-xs flex justify-between">
          <span>Inv: <b>${sale.invoice_no}</b></span>
          <span>${sale.date}</span>
        </div>
        ${sale.fbr_invoice_no ? `<p class="text-[10px] font-mono text-slate-500 text-left">FBR IRN: ${sale.fbr_invoice_no}</p>` : ''}
        <div class="text-xs flex justify-between text-slate-600 mt-0.5">
          <span>Customer: <b>${sale.customer_name}</b></span>
          <span>Pay: <b>${sale.payment_method}</b></span>
        </div>
        ${sale.doctor_name ? `<p class="text-[11px] text-left text-slate-500">Prescribed by: Dr. ${sale.doctor_name}</p>` : ''}
      </div>

      <table class="w-full text-xs border-b border-dashed border-slate-300">
        <thead>
          <tr class="text-slate-500 border-b border-slate-200">
            <th class="py-1.5 text-left">Medicine</th>
            <th class="py-1.5 text-center">Qty</th>
            <th class="py-1.5 text-right">Rate</th>
            <th class="py-1.5 text-right">Total</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          ${sale.items.map(i => `
            <tr>
              <td class="py-1.5 font-semibold text-slate-800">${i.medicine_name}</td>
              <td class="py-1.5 text-center font-bold text-[#4F46E5]">${i.quantity}</td>
              <td class="py-1.5 text-right text-slate-500">${parseFloat(i.unit_price).toFixed(0)}</td>
              <td class="py-1.5 text-right font-bold">Rs. ${parseFloat(i.total_price).toFixed(2)}</td>
            </tr>`).join('')}
        </tbody>
      </table>

      <div class="pt-2 space-y-1 text-xs">
        <div class="flex justify-between text-slate-600"><span>Total Medicine Quantity</span><span class="font-bold">${totalQty} Units</span></div>
        <div class="flex justify-between text-slate-600"><span>Subtotal</span><span>Rs. ${parseFloat(sale.subtotal).toFixed(2)}</span></div>
        <div class="flex justify-between text-slate-600"><span>Discount</span><span>- Rs. ${parseFloat(sale.discount).toFixed(2)}</span></div>
        ${parseFloat(sale.tax_amount) > 0 ? `<div class="flex justify-between text-slate-600"><span>Tax</span><span>+ Rs. ${parseFloat(sale.tax_amount).toFixed(2)}</span></div>` : ''}
        <div class="flex justify-between text-base font-extrabold text-slate-900 pt-1.5 border-t border-slate-200">
          <span>Total Bill</span><span class="text-[#4F46E5] font-mono">Rs. ${parseFloat(sale.total_amount).toFixed(2)}</span>
        </div>
        ${parseFloat(sale.udhar_amount || 0) > 0 ? `
          <div class="flex justify-between text-slate-600"><span>Paid Now</span><span>Rs. ${parseFloat(sale.paid_amount || 0).toFixed(2)}</span></div>
          <div class="flex justify-between font-extrabold text-rose-700"><span>Added to Udhar Khata</span><span>Rs. ${parseFloat(sale.udhar_amount).toFixed(2)}</span></div>
        ` : ''}
      </div>
      ${hasCold ? `<p class="text-[11px] text-center bg-purple-50 text-purple-900 p-1.5 rounded-lg font-semibold mt-2">Cold-Chain Notice: Store temperature-sensitive item(s) at 2°C–8°C.</p>` : ''}
      <p class="text-center text-[11px] text-slate-400 pt-2">Cashier: ${sale.cashier} &bull; Thank you!</p>`;
    document.getElementById('receiptModal').classList.remove('hidden');
  } catch (err) {
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print';
    Swal.fire('Error', 'Server communication failed', 'error');
  }
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
