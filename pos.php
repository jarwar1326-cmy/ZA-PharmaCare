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
foreach ($medicines as $m) {
    $g = strtolower(trim((string)($m['generic_name'] ?? '')));
    if ($g !== '') {
        $byGeneric[$g][] = [
            'id' => (int)$m['id'], 'name' => $m['name'],
                'manufacturer' => $m['manufacturer'] ?: '',
            'price' => (float)$m['selling_price'], 'qty' => (int)$m['quantity'],
            'rx' => (int)$m['requires_rx'], 'cold' => (int)$m['is_cold_chain']
        ];
    }
}

include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 no-print">
  <div class="animate-fade-up lg:col-span-2 box-indigo bg-white p-6 rounded-2xl">
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">
      <div>
        <h3 class="font-extrabold text-lg text-slate-800">Select Medicines</h3>
        <p class="text-[11px] text-slate-400">Search by brand, salt formula, category, or manufacturer</p>
      </div>
      <div class="relative w-full sm:w-80">
        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400 text-sm"></i>
        <input type="text" id="posSearch" onkeyup="filterPos()" placeholder="Search brand, formula, or manufacturer..."
          class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-2 text-sm focus:outline-emerald-500 focus:bg-white">
      </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-5">
      <button onclick="setPosCat('all', this)" class="cat-pill px-3.5 py-1.5 rounded-full text-xs font-bold bg-emerald-600 text-white shadow-sm transition">All</button>
      <?php foreach ($categories as $cat): ?>
        <button onclick="setPosCat('<?= e($cat) ?>', this)" class="cat-pill px-3.5 py-1.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"><?= e($cat) ?></button>
      <?php endforeach; ?>
    </div>

    <div id="posGrid" class="grid grid-cols-1 gap-2 max-h-[580px] overflow-y-auto pr-1">
      <?php foreach ($medicines as $m):
        $genKey = strtolower(trim((string)($m['generic_name'] ?? '')));
        $altCount = ($genKey !== '' && isset($byGeneric[$genKey])) ? max(0, count($byGeneric[$genKey]) - 1) : 0;
      ?>
        <div class="pos-item border border-slate-100 rounded-xl p-3 hover:border-emerald-400 hover:shadow-md transition-all grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 bg-slate-50/50"
             data-id="<?= (int)$m['id'] ?>"
             data-cat="<?= e($m['category']) ?>"
             data-search="<?= e(strtolower($m['name'] . ' ' . $m['generic_name'] . ' ' . $m['manufacturer'] . ' ' . $m['category'])) ?>">
          <div class="min-w-0 flex flex-col sm:flex-row sm:items-center sm:gap-4">
            <div class="min-w-0 flex-1">
              <div class="flex items-center gap-2 min-w-0">
                <p class="font-bold text-slate-800 truncate"><?= e($m['name']) ?></p>
                <div class="flex items-center gap-1 shrink-0">
              <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full"><?= e($m['category']) ?></span>
              <?php if ((int)$m['requires_rx'] === 1): ?><span class="text-[10px] font-bold bg-rose-100 text-rose-700 px-1.5 py-0.5 rounded-full">Rx</span><?php endif; ?>
              <?php if ((int)$m['is_cold_chain'] === 1): ?><span class="text-[10px] font-bold bg-purple-100 text-purple-800 px-1.5 py-0.5 rounded-full"><i class="fa-solid fa-snowflake"></i> 2-8°C</span><?php endif; ?>
                </div>
              </div>
              <p class="text-[11px] text-slate-500 truncate"><?= e($m['generic_name']) ?> <?= $m['manufacturer'] ? '&bull; ' . e($m['manufacturer']) : '' ?></p>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1 sm:mt-0 sm:shrink-0">
              <span class="text-[11px] text-slate-400">Stock: <b class="text-slate-600"><?= (int)$m['quantity'] ?></b></span>
              <span class="text-[11px] text-slate-400">Exp: <?= e($m['expiry_date']) ?></span>
              <span class="text-sm font-extrabold text-emerald-600">Rs. <?= number_format((float)$m['selling_price'], 2) ?></span>
            </div>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <?php if ($altCount > 0): ?>
              <button onclick='showPosSubs(<?= (int)$m["id"] ?>, <?= json_encode($genKey) ?>, <?= json_encode($m["name"]) ?>)'
                class="bg-white border border-slate-200 text-slate-600 hover:text-[#420093] px-2.5 py-1.5 rounded-xl text-[11px] font-bold whitespace-nowrap">
                <?= $altCount ?> Salt Alt
              </button>
            <?php endif; ?>
            <button onclick='addToCart(<?= (int)$m["id"] ?>, <?= json_encode($m["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (float)$m["selling_price"] ?>, <?= (int)$m["quantity"] ?>, <?= (int)$m["requires_rx"] ?>, <?= (int)$m["is_cold_chain"] ?>)'
              class="pos-add-button bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-md active:scale-90 transition-all">
              <i class="fa-solid fa-plus mr-1"></i> Add
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="animate-fade-up delay-1 box-cyan bg-white p-6 rounded-2xl flex flex-col gap-4 h-fit sticky top-20">
    <div>
      <div class="flex justify-between items-center mb-3">
        <h3 class="font-extrabold text-lg text-slate-800 flex items-center gap-2"><i class="fa-solid fa-receipt text-emerald-600"></i> Current Bill</h3>
        <span id="cartCount" class="text-xs font-bold bg-emerald-100 text-emerald-700 px-2.5 py-1 rounded-full">0 Items</span>
      </div>

      <div id="posRxBanner" class="hidden bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 rounded-xl text-[11px] font-bold mb-2">
        <i class="fa-solid fa-prescription mr-1"></i> Contains DRAP Rx item(s) — verify prescription!
      </div>

      <div id="cartList" class="space-y-2.5 max-h-56 overflow-y-auto border-y border-slate-100 py-3 text-sm">
        <p class="text-slate-400 text-center py-6">Cart is empty. Select medicines.</p>
      </div>
    </div>

    <div class="space-y-2.5 text-sm">
      <div class="flex justify-between text-slate-500"><span>Subtotal</span><span id="subTotal" class="font-bold text-slate-700">Rs. 0.00</span></div>
      <div class="flex justify-between items-center text-slate-500"><span>Discount (PKR)</span><input type="number" id="discountInput" value="0" min="0" oninput="renderCart()" class="w-24 text-right bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1 text-sm font-semibold"></div>
      <?php if ((float)($pharmacy['tax_rate'] ?? 0) > 0): ?>
        <div class="flex justify-between text-slate-500 text-xs"><span>Tax (<?= (float)$pharmacy['tax_rate'] ?>%)</span><span id="taxTotal" class="font-bold">Rs. 0.00</span></div>
      <?php endif; ?>
      <div class="bg-emerald-50 p-3.5 rounded-xl flex justify-between items-center text-lg font-extrabold text-slate-800"><span>Total Payable</span><span id="grandTotal" class="text-emerald-700">Rs. 0.00</span></div>
      <label for="payMethod" class="block text-xs font-bold text-slate-500">Payment Method</label>
      <select id="payMethod" onchange="toggleUdharBox()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm">
        <option value="Cash">Cash</option><option value="Card">Card</option><option value="EasyPaisa/JazzCash">EasyPaisa / JazzCash</option><option value="Udhar">Udhar (Credit / Khata)</option>
      </select>
      <div id="udharBox" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-300 space-y-2 text-xs">
        <div class="flex justify-between items-center">
          <label for="paidNowInput" class="font-bold text-rose-800">Cash Paid Now (PKR)</label>
          <input type="number" id="paidNowInput" value="0" min="0" oninput="renderCart()" class="w-28 text-right bg-white border border-rose-300 rounded-lg px-2 py-1 font-bold text-slate-800">
        </div>
        <div class="flex justify-between font-extrabold text-rose-700">
          <span>Remaining Udhar:</span>
          <span id="udharDueText">Rs. 0.00</span>
        </div>
        <p class="text-[11px] text-rose-700 font-semibold">Select a customer or enter Name &amp; Phone below for Udhar Khata.</p>
      </div>
    </div>

    <section class="pt-4 border-t border-slate-100">
      <h4 class="font-bold text-sm text-slate-800 mb-3">Customer Details</h4>
      <div class="space-y-2 text-xs">
        <select id="custSelect" onchange="pickCustomer()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:outline-emerald-500">
          <option value="">-- Walk-in / New Customer --</option>
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" data-phone="<?= e($c['phone'] ?? '') ?>" data-allergy="<?= e($c['allergies'] ?? '') ?>">
              <?= e($c['name']) ?> <?= $c['phone'] ? '(' . e($c['phone']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div id="allergyWarn" class="hidden bg-rose-50 border border-rose-200 text-rose-700 p-2 rounded-xl font-bold"></div>
        <div class="grid grid-cols-2 gap-2">
          <input type="text" id="custName" placeholder="Customer Name" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm">
          <input type="text" id="custPhone" placeholder="Phone (Auto-saves)" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm">
          <input type="text" id="doctorName" placeholder="Doctor Name (Rx)" class="col-span-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm">
        </div>
      </div>
    </section>

    <button onclick="processCheckout()" id="checkoutBtn" class="w-full bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-extrabold py-3.5 rounded-xl shadow-lg transition-all">
      <i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print
    </button>
  </div>
</div>

<!-- Substitutes Modal -->
<div id="posSubModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl">
    <div class="flex justify-between items-center border-b pb-3 mb-3">
      <div><h3 class="font-extrabold text-base">Generic Salt Alternatives</h3><p id="posSubTitle" class="text-xs text-slate-500"></p></div>
      <button onclick="document.getElementById('posSubModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <div id="posSubList" class="space-y-2 max-h-72 overflow-y-auto text-xs"></div>
  </div>
</div>

<!-- Detailed Printable Receipt Modal -->
<div id="receiptModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl animate-scale-in">
    <div id="receiptBody" class="text-sm space-y-2"></div>
    <div class="flex gap-2 mt-5 no-print">
      <button onclick="window.print()" class="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 rounded-xl font-bold"><i class="fa-solid fa-print mr-1"></i> Print Receipt</button>
      <button onclick="location.reload()" class="flex-1 bg-slate-200 hover:bg-slate-300 py-2.5 rounded-xl font-bold">New Sale</button>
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
const POS_GENERICS = <?= json_encode($byGeneric) ?>;
let cart = [], activeCat = 'all';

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
  document.querySelectorAll('.cat-pill').forEach(p => { p.classList.remove('bg-emerald-600', 'text-white'); p.classList.add('bg-slate-100', 'text-slate-600'); });
  btn.classList.remove('bg-slate-100', 'text-slate-600'); btn.classList.add('bg-emerald-600', 'text-white');
  filterPos();
}
function filterPos() {
  const input = document.getElementById('posSearch');
  const q = input.value.trim().toLowerCase();
  const items = document.querySelectorAll('.pos-item');
  items.forEach(el => {
    el.style.display = (el.dataset.search.includes(q) && (activeCat === 'all' || el.dataset.cat === activeCat)) ? 'flex' : 'none';
  });
}
function addToCart(id, name, price, maxStock, rx = 0, cold = 0) {
  const item = cart.find(c => c.id === id);
  if (item) {
    if (item.qty < maxStock) item.qty++;
    else Swal.fire({ icon: 'warning', title: 'Stock Limit Reached', timer: 1300, showConfirmButton: false });
  } else { cart.push({ id, name, price, qty: 1, maxStock, rx, cold }); }
  renderCart();
}
function showPosSubs(currId, genKey, currName) {
  const alts = (POS_GENERICS[genKey] || []).filter(a => a.id !== currId);
  document.getElementById('posSubTitle').textContent = 'Same active salt as ' + currName;
  document.getElementById('posSubList').innerHTML = alts.map(a => `
    <div class="p-3 rounded-xl bg-slate-50 border flex justify-between items-center">
      <div><p class="font-bold">${a.name}</p><p class="text-slate-500">${a.manufacturer} &bull; Stock: ${a.qty}</p></div>
      <div class="text-right"><p class="font-extrabold text-[#420093]">Rs. ${a.price.toFixed(2)}</p>
        <button onclick='addToCart(${a.id}, ${JSON.stringify(a.name)}, ${a.price}, ${a.qty}, ${a.rx}, ${a.cold}); document.getElementById("posSubModal").classList.add("hidden");' class="mt-1 px-3 py-1 rounded-lg bg-emerald-600 text-white font-bold">Select</button>
      </div>
    </div>`).join('');
  document.getElementById('posSubModal').classList.remove('hidden');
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
function renderCart() {
  const list = document.getElementById('cartList');
  document.getElementById('cartCount').textContent = cart.reduce((s, i) => s + i.qty, 0) + ' Items';
  document.getElementById('posRxBanner').classList.toggle('hidden', !cart.some(i => i.rx === 1));

  list.innerHTML = cart.length ? cart.map((item, i) => `
    <div class="flex justify-between items-center bg-slate-50 p-2.5 rounded-xl border border-slate-100">
      <div class="pr-2"><p class="font-bold text-slate-700 text-xs">${item.name}</p><p class="text-[11px] text-slate-400">Rs. ${item.price} each</p></div>
      <div class="flex items-center gap-1.5">
        <button onclick="updateQty(${i}, -1)" class="w-6 h-6 rounded-lg bg-white border font-bold text-slate-600">-</button>
        <span class="font-bold w-5 text-center text-xs">${item.qty}</span>
        <button onclick="updateQty(${i}, 1)" class="w-6 h-6 rounded-lg bg-white border font-bold text-slate-600">+</button>
        <span class="font-extrabold text-emerald-700 ml-1 w-16 text-right text-xs">Rs. ${(item.price * item.qty).toFixed(0)}</span>
      </div>
    </div>`).join('') : `<p class="text-slate-400 text-center py-6">Cart is empty. Select medicines.</p>`;

  const sub = cart.reduce((s, i) => s + (i.price * i.qty), 0);
  const disc = Math.max(0, parseFloat(document.getElementById('discountInput').value) || 0);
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
    const totalQty = sale.items.reduce((s, i) => s + parseInt(i.quantity), 0);
    const hasCold = sale.items.some(i => parseInt(i.is_cold_chain) === 1);
    const logoHtml = PHARMACY.logo ? `<img src="${PHARMACY.logo}" class="w-12 h-12 mx-auto rounded-xl object-cover mb-1 border">` : '';

    document.getElementById('receiptBody').innerHTML = `
      <div class="text-center border-b border-dashed border-slate-300 pb-3 mb-2">
        ${logoHtml}
        <h2 class="text-xl font-extrabold text-emerald-700">${PHARMACY.name}</h2>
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
              <td class="py-1.5 text-center font-extrabold text-emerald-700">${i.quantity}</td>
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
          <span>Total Bill</span><span class="text-emerald-700">Rs. ${parseFloat(sale.total_amount).toFixed(2)}</span>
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
