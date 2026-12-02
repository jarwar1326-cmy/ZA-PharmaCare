<?php
require_once 'config.php';
requireLogin();
$pageTitle = 'Medicine Inventory';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access Denied! Only Admin can modify inventory.'];
        header("Location: inventory.php"); exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $pdo->prepare("INSERT INTO medicines (name, generic_name, category, batch_no, expiry_date, quantity, cost_price, selling_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([trim($_POST['name']), trim($_POST['generic_name']), trim($_POST['category']), trim($_POST['batch_no']), $_POST['expiry_date'], (int)$_POST['quantity'], (float)$_POST['cost_price'], (float)$_POST['selling_price']]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine added successfully!'];
    } elseif ($action === 'edit') {
        $pdo->prepare("UPDATE medicines SET name=?, generic_name=?, category=?, batch_no=?, expiry_date=?, quantity=?, cost_price=?, selling_price=? WHERE id=?")
            ->execute([trim($_POST['name']), trim($_POST['generic_name']), trim($_POST['category']), trim($_POST['batch_no']), $_POST['expiry_date'], (int)$_POST['quantity'], (float)$_POST['cost_price'], (float)$_POST['selling_price'], (int)$_POST['id']]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine updated successfully!'];
    } elseif ($action === 'restock') {
        $addQty = max(1, (int)$_POST['add_qty']);
        $pdo->prepare("UPDATE medicines SET quantity = quantity + ?, batch_no = ?, expiry_date = ? WHERE id = ?")
            ->execute([$addQty, trim($_POST['batch_no']), $_POST['expiry_date'], (int)$_POST['id']]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => "+$addQty units restocked successfully!"];
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM medicines WHERE id = ?")->execute([(int)$_POST['id']]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine deleted!'];
    }
    syncInventoryExcel($pdo);
    header("Location: inventory.php"); exit;
}

$medicines = $pdo->query("SELECT * FROM medicines ORDER BY quantity ASC, id DESC")->fetchAll();
include 'includes/layout_top.php';
?>

<div class="animate-fade-up bg-white p-4 rounded-2xl shadow-sm border border-slate-100 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3 mb-6">
  <div class="flex flex-col sm:flex-row gap-3 flex-1">
    <div class="relative flex-1">
      <i class="fa-solid fa-magnifying-glass absolute left-4 top-3.5 text-slate-400"></i>
      <input type="text" id="liveSearch" onkeyup="filterTable()" placeholder="Search medicine, generic or batch..."
        class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-11 pr-4 py-2.5 text-sm focus:outline-none focus:bg-white focus:border-emerald-500">
    </div>
    <select id="catFilter" onchange="filterTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-emerald-500">
      <option value="all">All Categories</option>
      <option value="Tablet">Tablet</option><option value="Capsule">Capsule</option>
      <option value="Syrup">Syrup</option><option value="Antibiotic">Antibiotic</option>
      <option value="Injection">Injection</option><option value="Drops">Drops</option>
    </select>
    <select id="statusFilter" onchange="filterTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-emerald-500">
      <option value="all">All Stock Status</option>
      <option value="out">Out of Stock (0)</option>
      <option value="low">Low Stock (&lt;15)</option>
      <option value="expiring">Expired / Expiring Soon</option>
    </select>
  </div>

  <?php if (isAdmin()): ?>
  <button onclick="openModal('add')" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transform hover:-translate-y-0.5 transition-all">
    <i class="fa-solid fa-plus mr-1.5"></i> Add Medicine
  </button>
  <?php else: ?>
  <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-xs font-bold flex items-center justify-center gap-2">
    <i class="fa-solid fa-lock"></i> View-Only Mode (Staff)
  </div>
  <?php endif; ?>
</div>

<div class="animate-fade-up delay-1 bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-sm" id="medTable">
      <thead class="bg-slate-50 text-slate-500 uppercase text-xs border-b border-slate-100">
        <tr>
          <th class="p-4">Medicine</th><th class="p-4">Category</th><th class="p-4">Batch</th>
          <th class="p-4">Expiry</th><th class="p-4">Stock</th><th class="p-4">Selling Price</th>
          <?php if (isAdmin()): ?><th class="p-4 text-center">Actions</th><?php endif; ?>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($medicines as $m): 
          $isExp = strtotime($m['expiry_date']) < time();
          $isSoon = !$isExp && strtotime($m['expiry_date']) <= strtotime('+30 days');
          $isOut = (int)$m['quantity'] === 0;
          $isLow = !$isOut && $m['quantity'] < 15;
        ?>
        <tr class="hover:bg-emerald-50/30 transition med-row" data-cat="<?= e($m['category']) ?>" data-out="<?= $isOut ? '1' : '0' ?>" data-low="<?= $isLow ? '1' : '0' ?>" data-exp="<?= ($isExp || $isSoon) ? '1' : '0' ?>">
          <td class="p-4">
            <div class="flex items-center gap-3">
              <div class="w-9 h-9 rounded-xl <?= $isOut ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' ?> flex items-center justify-center shrink-0"><i class="fa-solid fa-capsules"></i></div>
              <div><p class="font-bold text-slate-800"><?= e($m['name']) ?></p><p class="text-xs text-slate-400"><?= e($m['generic_name']) ?></p></div>
            </div>
          </td>
          <td class="p-4"><span class="px-2.5 py-1 rounded-full text-xs bg-slate-100 text-slate-600 font-semibold"><?= e($m['category']) ?></span></td>
          <td class="p-4 font-mono text-xs text-slate-500"><?= e($m['batch_no']) ?></td>
          <td class="p-4"><span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $isExp ? 'bg-rose-100 text-rose-700' : ($isSoon ? 'bg-orange-100 text-orange-700' : 'text-slate-600') ?>"><?= e($m['expiry_date']) ?> <?= $isExp ? '(Expired)' : '' ?></span></td>
          <td class="p-4">
            <?php if ($isOut): ?>
              <span class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-rose-100 text-rose-700 animate-pulse">Out of Stock (0)</span>
            <?php else: ?>
              <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $isLow ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>"><?= (int)$m['quantity'] ?> units</span>
            <?php endif; ?>
          </td>
          <td class="p-4 font-extrabold text-slate-800">Rs. <?= number_format($m['selling_price'], 2) ?></td>
          <?php if (isAdmin()): ?>
          <td class="p-4 text-center whitespace-nowrap space-x-1">
            <button onclick='openRestock(<?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="bg-emerald-100 hover:bg-emerald-600 text-emerald-700 hover:text-white px-2.5 py-1.5 rounded-xl text-xs font-bold transition" title="Add Stock">
              <i class="fa-solid fa-boxes-stacked mr-1"></i> Restock
            </button>
            <button onclick='openModal("edit", <?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600 hover:bg-blue-50 p-2 rounded-xl transition" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>
            <button onclick='confirmDelete(<?= (int)$m["id"] ?>, <?= json_encode($m["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-rose-600 hover:bg-rose-50 p-2 rounded-xl transition" title="Delete"><i class="fa-solid fa-trash"></i></button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (isAdmin()): ?>
<form id="deleteForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="deleteId"></form>

<!-- Restock Modal -->
<div id="restockModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl shadow-2xl max-w-sm w-full p-6 animate-scale-in">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 class="text-lg font-extrabold text-slate-800"><i class="fa-solid fa-boxes-stacked text-emerald-600 mr-1.5"></i> Restock Medicine</h3>
      <button onclick="document.getElementById('restockModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form method="POST" class="space-y-4 text-sm">
      <input type="hidden" name="action" value="restock">
      <input type="hidden" name="id" id="r_id">
      <div class="bg-emerald-50 p-3 rounded-xl">
        <p class="font-bold text-emerald-950" id="r_name"></p>
        <p class="text-xs text-emerald-700">Current Stock: <b id="r_curr"></b> units</p>
      </div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Add Quantity (+) *</label><input type="number" name="add_qty" min="1" required placeholder="e.g. 50" class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label><input type="text" name="batch_no" id="r_batch" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label><input type="date" name="expiry_date" id="r_expiry" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('restockModal').classList.add('hidden')" class="px-4 py-2.5 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">Add to Stock</button>
      </div>
    </form>
  </div>
</div>

<!-- Add/Edit Modal -->
<div id="medModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full p-6 transform transition-all scale-95 opacity-0" id="medModalBox">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 id="modalTitle" class="text-lg font-extrabold text-slate-800">Add Medicine</h3>
      <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
      <input type="hidden" name="action" id="formAction" value="add"><input type="hidden" name="id" id="medId">
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Medicine Name *</label><input type="text" name="name" id="f_name" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Generic / Formula</label><input type="text" name="generic_name" id="f_generic" class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Category *</label><select name="category" id="f_category" class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Antibiotic</option><option>Injection</option><option>Drops</option><option>Cream/Gel</option></select></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label><input type="text" name="batch_no" id="f_batch" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label><input type="date" name="expiry_date" id="f_expiry" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Stock Quantity *</label><input type="number" name="quantity" id="f_qty" min="0" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Cost Price (PKR) *</label><input type="number" step="0.01" name="cost_price" id="f_cost" min="0" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Selling Price (PKR) *</label><input type="number" step="0.01" name="selling_price" id="f_price" min="0" required class="w-full border border-slate-200 rounded-xl px-3.5 py-2.5 focus:outline-emerald-500"></div>
      <div class="sm:col-span-2 flex justify-end gap-2 mt-2">
        <button type="button" onclick="closeModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">Save Medicine</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
function filterTable() {
  const q = document.getElementById('liveSearch').value.toLowerCase();
  const cat = document.getElementById('catFilter').value;
  const st = document.getElementById('statusFilter').value;
  document.querySelectorAll('.med-row').forEach(row => {
    const matchText = row.innerText.toLowerCase().includes(q);
    const matchCat = (cat === 'all') || (row.dataset.cat === cat);
    let matchStatus = true;
    if (st === 'out') matchStatus = row.dataset.out === '1';
    if (st === 'low') matchStatus = row.dataset.low === '1';
    if (st === 'expiring') matchStatus = row.dataset.exp === '1';
    row.style.display = (matchText && matchCat && matchStatus) ? '' : 'none';
  });
}

<?php if (isAdmin()): ?>
function openRestock(data) {
  document.getElementById('r_id').value = data.id;
  document.getElementById('r_name').textContent = data.name;
  document.getElementById('r_curr').textContent = data.quantity;
  document.getElementById('r_batch').value = data.batch_no;
  document.getElementById('r_expiry').value = data.expiry_date;
  document.getElementById('restockModal').classList.remove('hidden');
}
function openModal(mode, data = null) {
  const modal = document.getElementById('medModal'), box = document.getElementById('medModalBox');
  modal.classList.remove('hidden');
  setTimeout(() => { box.classList.remove('scale-95', 'opacity-0'); box.classList.add('scale-100', 'opacity-100'); }, 10);
  if (mode === 'edit' && data) {
    document.getElementById('modalTitle').textContent = 'Edit Medicine';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('medId').value = data.id;
    document.getElementById('f_name').value = data.name;
    document.getElementById('f_generic').value = data.generic_name || '';
    document.getElementById('f_category').value = data.category;
    document.getElementById('f_batch').value = data.batch_no;
    document.getElementById('f_expiry').value = data.expiry_date;
    document.getElementById('f_qty').value = data.quantity;
    document.getElementById('f_cost').value = data.cost_price;
    document.getElementById('f_price').value = data.selling_price;
  } else {
    document.getElementById('modalTitle').textContent = 'Add New Medicine';
    document.getElementById('formAction').value = 'add';
    document.getElementById('medId').value = '';
    document.querySelector('#medModal form').reset();
  }
}
function closeModal() {
  const modal = document.getElementById('medModal'), box = document.getElementById('medModalBox');
  box.classList.remove('scale-100', 'opacity-100'); box.classList.add('scale-95', 'opacity-0');
  setTimeout(() => modal.classList.add('hidden'), 180);
}
function confirmDelete(id, name) {
  Swal.fire({ title: 'Delete ' + name + '?', text: "This action cannot be undone!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, delete it!' })
  .then((res) => { if (res.isConfirmed) { document.getElementById('deleteId').value = id; document.getElementById('deleteForm').submit(); } });
}
<?php endif; ?>
</script>

<?php include 'includes/layout_bottom.php'; ?>