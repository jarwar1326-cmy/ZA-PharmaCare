<?php
require_once 'config.php';
requireLogin();
$pharmacy = getPharmacySettings($pdo);
$pageTitle = 'POS / Billing Terminal';

$medicines = $pdo->query("SELECT * FROM medicines WHERE quantity > 0 AND expiry_date >= CURDATE() ORDER BY name ASC")->fetchAll();
$categories = array_unique(array_column($medicines, 'category'));
include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 no-print">
  <div class="animate-fade-up lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">
      <h3 class="font-extrabold text-lg text-slate-800">Select Medicines</h3>
      <div class="relative w-full sm:w-72">
        <i class="fa-solid fa-search absolute left-3.5 top-3 text-slate-400 text-sm"></i>
        <input type="text" id="posSearch" onkeyup="filterPos()" placeholder="Search medicine or formula..."
          class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-2 text-sm focus:outline-emerald-500 focus:bg-white">
      </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-5">
      <button onclick="setPosCat('all', this)" class="cat-pill px-3.5 py-1.5 rounded-full text-xs font-bold bg-emerald-600 text-white shadow-sm transition">All</button>
      <?php foreach ($categories as $cat): ?>
        <button onclick="setPosCat('<?= e($cat) ?>', this)" class="cat-pill px-3.5 py-1.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"><?= e($cat) ?></button>
      <?php endforeach; ?>
    </div>

    <div id="posGrid" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 max-h-[560px] overflow-y-auto pr-1">
      <?php foreach ($medicines as $m): ?>
        <div class="pos-item border border-slate-100 rounded-2xl p-4 hover:border-emerald-400 hover:shadow-lg transition-all flex justify-between items-center bg-slate-50/50"
             data-cat="<?= e($m['category']) ?>" data-search="<?= e(strtolower($m['name'] . ' ' . $m['generic_name'] . ' ' . $m['category'])) ?>">
          <div>
            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full"><?= e($m['category']) ?></span>
            <p class="font-bold text-slate-800 mt-1.5"><?= e($m['name']) ?></p>
            <p class="text-xs text-slate-400">Stock: <b class="text-slate-600"><?= (int)$m['quantity'] ?></b> &bull; Exp: <?= e($m['expiry_date']) ?></p>
            <p class="text-base font-extrabold text-emerald-600 mt-1">Rs. <?= number_format($m['selling_price'], 2) ?></p>
          </div>
          <button onclick='addToCart(<?= (int)$m["id"] ?>, <?= json_encode($m["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (float)$m["selling_price"] ?>, <?= (int)$m["quantity"] ?>)'
            class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 rounded-xl text-xs font-bold shadow-md active:scale-90 transition-all">
            <i class="fa-solid fa-plus mr-1"></i> Add
          </button>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="animate-fade-up delay-1 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 flex flex-col justify-between h-fit sticky top-24">
    <div>
      <div class="flex justify-between items-center mb-4">
        <h3 class="font-extrabold text-lg text-slate-800 flex items-center gap-2"><i class="fa-solid fa-receipt text-emerald-600"></i> Current Bill</h3>
        <span id="cartCount" class="text-xs font-bold bg-emerald-100 text-emerald-700 px-2.5 py-1 rounded-full">0 Items</span>
      </div>
      <div class="grid grid-cols-2 gap-2 mb-4">
        <input type="text" id="custName" placeholder="Customer Name" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-emerald-500">
        <select id="payMethod" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-emerald-500">
          <option value="Cash">Cash</option><option value="Card">Card</option><option value="EasyPaisa/JazzCash">EasyPaisa / JazzCash</option>
        </select>
      </div>
      <div id="cartList" class="space-y-2.5 max-h-64 overflow-y-auto border-y border-slate-100 py-3 text-sm">
        <p class="text-slate-400 text-center py-6">Cart is empty. Select medicines.</p>
      </div>
    </div>

    <div class="mt-4 space-y-3 text-sm">
      <div class="flex justify-between text-slate-500"><span>Subtotal</span><span id="subTotal" class="font-bold text-slate-700">Rs. 0.00</span></div>
      <div class="flex justify-between items-center text-slate-500"><span>Discount (PKR)</span><input type="number" id="discountInput" value="0" min="0" oninput="renderCart()" class="w-24 text-right bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1 text-sm font-semibold"></div>
      <div class="bg-emerald-50 p-3.5 rounded-xl flex justify-between items-center text-lg font-extrabold text-slate-800"><span>Total Payable</span><span id="grandTotal" class="text-emerald-700">Rs. 0.00</span></div>
      <button onclick="processCheckout()" id="checkoutBtn" class="w-full bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-extrabold py-3.5 rounded-xl shadow-lg transition-all">
        <i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print
      </button>
    </div>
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
  logo: <?= json_encode(!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path']) ? $pharmacy['logo_path'] : '') ?>
};

let cart = [], activeCat = 'all';

function setPosCat(cat, btn) {
  activeCat = cat;
  document.querySelectorAll('.cat-pill').forEach(p => { p.classList.remove('bg-emerald-600', 'text-white'); p.classList.add('bg-slate-100', 'text-slate-600'); });
  btn.classList.remove('bg-slate-100', 'text-slate-600'); btn.classList.add('bg-emerald-600', 'text-white');
  filterPos();
}
function filterPos() {
  const q = document.getElementById('posSearch').value.toLowerCase();
  document.querySelectorAll('.pos-item').forEach(el => {
    el.style.display = (el.dataset.search.includes(q) && (activeCat === 'all' || el.dataset.cat === activeCat)) ? 'flex' : 'none';
  });
}
function addToCart(id, name, price, maxStock) {
  const item = cart.find(c => c.id === id);
  if (item) {
    if (item.qty < maxStock) item.qty++;
    else Swal.fire({ icon: 'warning', title: 'Stock Limit Reached', timer: 1300, showConfirmButton: false });
  } else { cart.push({ id, name, price, qty: 1, maxStock }); }
  renderCart();
}
function updateQty(idx, delta) {
  const next = cart[idx].qty + delta;
  if (next <= 0) cart.splice(idx, 1);
  else if (next <= cart[idx].maxStock) cart[idx].qty = next;
  renderCart();
}
function renderCart() {
  const list = document.getElementById('cartList');
  document.getElementById('cartCount').textContent = cart.reduce((s, i) => s + i.qty, 0) + ' Items';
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
  document.getElementById('subTotal').textContent = 'Rs. ' + sub.toFixed(2);
  document.getElementById('grandTotal').textContent = 'Rs. ' + Math.max(0, sub - disc).toFixed(2);
}

async function processCheckout() {
  if (cart.length === 0) return Swal.fire('Empty Cart', 'Please add medicines first!', 'info');
  const btn = document.getElementById('checkoutBtn');
  btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Processing...';

  try {
    const res = await fetch('api_checkout.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        customer_name: document.getElementById('custName').value.trim() || 'Walk-in Customer',
        payment_method: document.getElementById('payMethod').value,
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
    const logoHtml = PHARMACY.logo ? `<img src="${PHARMACY.logo}" class="w-12 h-12 mx-auto rounded-xl object-cover mb-1 border">` : '';

    document.getElementById('receiptBody').innerHTML = `
      <div class="text-center border-b border-dashed border-slate-300 pb-3 mb-2">
        ${logoHtml}
        <h2 class="text-xl font-extrabold text-emerald-700">${PHARMACY.name}</h2>
        <p class="text-[11px] text-slate-500">${PHARMACY.address}</p>
        <p class="text-[11px] font-semibold text-slate-600"><i class="fa-solid fa-phone text-[10px]"></i> ${PHARMACY.phone}</p>
        <div class="mt-2 pt-2 border-t border-slate-100 text-xs flex justify-between">
          <span>Inv: <b>${sale.invoice_no}</b></span>
          <span>${sale.date}</span>
        </div>
        <div class="text-xs flex justify-between text-slate-600 mt-0.5">
          <span>Customer: <b>${sale.customer_name}</b></span>
          <span>Pay: <b>${sale.payment_method}</b></span>
        </div>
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
        <div class="flex justify-between text-base font-extrabold text-slate-900 pt-1.5 border-t border-slate-200">
          <span>Total Paid</span><span class="text-emerald-700">Rs. ${parseFloat(sale.total_amount).toFixed(2)}</span>
        </div>
      </div>
      <p class="text-center text-[11px] text-slate-400 pt-2">Cashier: ${sale.cashier} &bull; Thank you!</p>`;
    document.getElementById('receiptModal').classList.remove('hidden');
  } catch (err) {
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check-double mr-1"></i> Complete Sale &amp; Print';
    Swal.fire('Error', 'Server communication failed', 'error');
  }
}
</script>

<?php include 'includes/layout_bottom.php'; ?>