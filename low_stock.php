<?php
require_once 'config.php';
requireRole(['Admin', 'Inventory Manager']);
$pageTitle = 'Low / New Stock';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!canManageInventory()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Inventory Manager access is required.'];
        header('Location: low_stock.php'); exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'dismiss_expiry') {
        $medicineId = (int)($_POST['medicine_id'] ?? 0);
        $expiryDate = trim($_POST['expiry_date'] ?? '');
        if ($medicineId > 0 && $expiryDate !== '') {
            $stmt = $pdo->prepare("INSERT IGNORE INTO stock_alert_dismissals (medicine_id, expiry_date, dismissed_by) VALUES (?, ?, ?)");
            $stmt->execute([$medicineId, $expiryDate, $_SESSION['user_name'] ?? 'User']);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Expiry record removed from this alert page.'];
        }
    } elseif ($action === 'add_order') {
        $name = trim($_POST['medicine_name'] ?? '');
        $quantity = max(0, (int)($_POST['quantity'] ?? 0));
        if ($name === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Enter the medicine name.'];
        } else {
            $pdo->prepare("INSERT INTO medicine_order_requests (medicine_name, generic_name, manufacturer, category, quantity, supplier_name, notes, status, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?)")
                ->execute([
                    $name, trim($_POST['generic_name'] ?? ''), trim($_POST['manufacturer'] ?? ''),
                    trim($_POST['category'] ?? 'Tablet'), $quantity, trim($_POST['supplier_name'] ?? ''),
                    trim($_POST['notes'] ?? ''), $_SESSION['user_name'] ?? 'User'
                ]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'New medicine order request saved.'];
        }
    } elseif ($action === 'mark_received') {
        $pdo->prepare("UPDATE medicine_order_requests SET status = 'Received' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine marked as received from supplier.'];
    } elseif ($action === 'delete_order') {
        $pdo->prepare("DELETE FROM medicine_order_requests WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Order record removed.'];
    }
    header('Location: low_stock.php'); exit;
}

$lowStock = $pdo->query("SELECT * FROM medicines WHERE quantity < min_stock ORDER BY quantity ASC, name ASC")->fetchAll();
$expiryStock = [];
$threshold = date('Y-m-d', strtotime('+30 days'));
$expiryStmt = $pdo->prepare("SELECT * FROM medicines WHERE expiry_date <= ? ORDER BY expiry_date ASC, name ASC");
$expiryStmt->execute([$threshold]);
foreach ($expiryStmt->fetchAll() as $medicine) {
    $dismissed = $pdo->prepare("SELECT COUNT(*) FROM stock_alert_dismissals WHERE medicine_id = ? AND expiry_date = ?");
    $dismissed->execute([(int)$medicine['id'], (string)$medicine['expiry_date']]);
    if ((int)$dismissed->fetchColumn() === 0) $expiryStock[] = $medicine;
}
$orderRequests = $pdo->query("SELECT * FROM medicine_order_requests ORDER BY CASE WHEN status = 'Pending' THEN 0 ELSE 1 END, id DESC")->fetchAll();

include 'includes/layout_top.php';
?>

<style>
@media print {
  body * { visibility: hidden !important; }
  #stockReport, #stockReport * { visibility: visible !important; }
  #stockReport { position: absolute; left: 0; top: 0; width: 100%; }
  .no-print { display: none !important; }
}
</style>

<div class="animate-fade-up mb-5 flex flex-wrap items-center justify-between gap-3 no-print">
  <div class="flex flex-wrap gap-2">
    <select id="recordFilter" onchange="filterRecords()" class="border border-[#CBD5E1] rounded-xl px-3.5 py-2.5 text-sm bg-white">
      <option value="all">All Records</option>
      <option value="low">Low Stock</option>
      <option value="expiry">Expiry / Near Expiry</option>
      <option value="order">New Medicine Orders</option>
    </select>
  </div>
  <div class="flex flex-wrap gap-2">
    <button type="button" onclick="window.print()" class="bg-[#1E1B4B] hover:bg-[#2E296B] text-white px-4 py-2.5 rounded-full text-xs font-bold transition"><i class="fa-solid fa-print mr-1"></i> Print</button>
    <button type="button" onclick="exportVisibleCsv()" class="bg-[#059669] hover:bg-[#065F46] text-white px-4 py-2.5 rounded-full text-xs font-bold transition"><i class="fa-solid fa-file-excel mr-1"></i> Save Excel</button>
    <button type="button" onclick="window.print()" class="bg-[#E11D48] hover:bg-[#9F1239] text-white px-4 py-2.5 rounded-full text-xs font-bold transition"><i class="fa-solid fa-file-pdf mr-1"></i> Save PDF</button>
    <?php if (canManageInventory()): ?>
    <button type="button" onclick="openOrderModal()" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-4 py-2.5 rounded-full text-xs font-bold transition"><i class="fa-solid fa-plus mr-1"></i> New Medicine</button>
    <?php endif; ?>
  </div>
</div>

<div id="stockReport" class="space-y-5">
  <section class="box-amber bg-white rounded-2xl overflow-hidden report-section" data-type="low">
    <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center">
      <h3 class="font-bold text-slate-900"><i class="fa-solid fa-arrow-trend-down text-[#B45309] mr-2"></i>Low Stock Medicines</h3>
      <span class="text-xs font-bold px-3 py-1 rounded-full bg-[#FEF3C7] text-[#92400E]"><?= count($lowStock) ?> records</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left report-table">
        <thead class="bg-[#F1F5F9] text-xs uppercase text-slate-600"><tr><th class="p-3">Medicine</th><th class="p-3">Batch</th><th class="p-3">Current</th><th class="p-3">Minimum</th><th class="p-3 no-print">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($lowStock as $m): ?>
          <tr data-record="low"><td class="p-3 font-bold"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></td><td class="p-3 font-mono"><?= e($m['batch_no']) ?></td><td class="p-3 text-[#B45309] font-mono font-bold"><?= (int)$m['quantity'] ?></td><td class="p-3 font-mono"><?= (int)$m['min_stock'] ?></td><td class="p-3 no-print"><a href="restock.php" class="text-[#4F46E5] font-bold hover:underline">Restock</a></td></tr>
        <?php endforeach; if (!$lowStock): ?>
          <tr data-record="low"><td colspan="5" class="p-6 text-center text-slate-400">No low-stock medicines.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="box-rose bg-white rounded-2xl overflow-hidden report-section" data-type="expiry">
    <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center">
      <h3 class="font-bold text-slate-900"><i class="fa-solid fa-calendar-xmark text-[#E11D48] mr-2"></i>Expiry / Near Expiry</h3>
      <span class="text-xs font-bold px-3 py-1 rounded-full bg-[#FFE4E6] text-[#9F1239]"><?= count($expiryStock) ?> records</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left report-table">
        <thead class="bg-[#F1F5F9] text-xs uppercase text-slate-600"><tr><th class="p-3">Medicine</th><th class="p-3">Batch</th><th class="p-3">Expiry</th><th class="p-3">Status</th><th class="p-3 no-print">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($expiryStock as $m): $expired = $m['expiry_date'] < date('Y-m-d'); ?>
          <tr data-record="expiry"><td class="p-3 font-bold"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></td><td class="p-3 font-mono"><?= e($m['batch_no']) ?></td><td class="p-3 font-mono"><?= e($m['expiry_date']) ?></td><td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $expired ? 'bg-[#E11D48] text-white' : 'bg-[#FEF3C7] text-[#92400E]' ?>"><?= $expired ? 'Expired' : 'Near Expiry' ?></span></td><td class="p-3 no-print"><form method="POST"><input type="hidden" name="action" value="dismiss_expiry"><input type="hidden" name="medicine_id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="expiry_date" value="<?= e($m['expiry_date']) ?>"><button class="text-[#9F1239] font-bold hover:underline" onclick="return confirm('Discard this medicine and remove the expiry record?')">Discard</button></form></td></tr>
        <?php endforeach; if (!$expiryStock): ?>
          <tr data-record="expiry"><td colspan="5" class="p-6 text-center text-slate-400">No active expiry alerts.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="box-indigo bg-white rounded-2xl overflow-hidden report-section" data-type="order">
    <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center">
      <h3 class="font-bold text-slate-900"><i class="fa-solid fa-truck-fast text-[#4F46E5] mr-2"></i>New Medicine Order Requests</h3>
      <span class="text-xs font-bold px-3 py-1 rounded-full bg-[#EEF2FF] text-[#3730A3]"><?= count($orderRequests) ?> records</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left report-table">
        <thead class="bg-[#F1F5F9] text-xs uppercase text-slate-600"><tr><th class="p-3">Medicine</th><th class="p-3">Manufacturer / Supplier</th><th class="p-3">Quantity</th><th class="p-3">Status</th><th class="p-3 no-print">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($orderRequests as $order): ?>
          <tr data-record="order"><td class="p-3 font-bold"><?= e($order['medicine_name']) ?><div class="text-xs text-slate-400 font-normal"><?= e($order['generic_name']) ?></div></td><td class="p-3"><?= e($order['manufacturer']) ?><?= $order['supplier_name'] ? ' / ' . e($order['supplier_name']) : '' ?></td><td class="p-3 font-mono"><?= (int)$order['quantity'] ?></td><td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $order['status'] === 'Received' ? 'bg-[#D1FAE5] text-[#065F46]' : 'bg-[#FEF3C7] text-[#92400E]' ?>"><?= e($order['status']) ?></span></td><td class="p-3 no-print space-x-2"><?php if ($order['status'] !== 'Received'): ?><form method="POST" class="inline"><input type="hidden" name="action" value="mark_received"><input type="hidden" name="id" value="<?= (int)$order['id'] ?>"><button class="text-[#059669] font-bold hover:underline">Supplier Arrived</button></form><?php endif; ?><form method="POST" class="inline"><input type="hidden" name="action" value="delete_order"><input type="hidden" name="id" value="<?= (int)$order['id'] ?>"><button class="text-[#9F1239] font-bold hover:underline" onclick="return confirm('Remove this order record?')">Remove</button></form></td></tr>
        <?php endforeach; if (!$orderRequests): ?>
          <tr data-record="order"><td colspan="5" class="p-6 text-center text-slate-400">No new medicine orders.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<div id="orderModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl border border-[#CBD5E1] w-full max-w-xl p-5 max-h-[92vh] overflow-y-auto">
    <div class="flex justify-between items-center border-b border-slate-200 pb-3 mb-4"><h3 class="font-bold">Add New Medicine Order</h3><button type="button" onclick="closeOrderModal()" class="text-slate-400"><i class="fa-solid fa-xmark"></i></button></div>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
      <input type="hidden" name="action" value="add_order">
      <div class="sm:col-span-2"><label class="block text-xs font-bold mb-1">Medicine Name *</label><input name="medicine_name" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold mb-1">Generic / Salt</label><input name="generic_name" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold mb-1">Manufacturer</label><input name="manufacturer" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold mb-1">Category</label><select name="category" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Antibiotic</option><option>Injection</option><option>Drops</option><option>Cream/Gel</option></select></div>
      <div><label class="block text-xs font-bold mb-1">Order Quantity</label><input type="number" name="quantity" min="0" value="0" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-bold mb-1">Supplier Name</label><input name="supplier_name" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-bold mb-1">Notes</label><textarea name="notes" rows="3" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></textarea></div>
      <div class="sm:col-span-2 flex justify-end gap-2"><button type="button" onclick="closeOrderModal()" class="px-4 py-2 rounded-full bg-[#F1F5F9] text-slate-700 font-semibold">Cancel</button><button type="submit" class="px-5 py-2 rounded-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold">Save Request</button></div>
    </form>
  </div>
</div>

<script>
function openOrderModal(){ document.getElementById('orderModal').classList.remove('hidden'); }
function closeOrderModal(){ document.getElementById('orderModal').classList.add('hidden'); }
function filterRecords(){
  const value=document.getElementById('recordFilter').value;
  document.querySelectorAll('.report-section').forEach(section=>{
    section.style.display=(value==='all'||section.dataset.type===value)?'':'none';
  });
}
function exportVisibleCsv(){
  const filter=document.getElementById('recordFilter').value;
  const sections=[...document.querySelectorAll('.report-section')].filter(s=>filter==='all'||s.dataset.type===filter);
  const rows=[['Section','Medicine','Details','Quantity / Stock','Status / Minimum','Expiry / Batch']];
  sections.forEach(section=>{
    const type=section.dataset.type;
    section.querySelectorAll('tbody tr').forEach(tr=>{
      if(tr.cells.length>1){
        const cells=[...tr.cells].map(td=>td.innerText.replace(/\s+/g,' ').trim());
        rows.push([type,...cells.slice(0,6)]);
      }
    });
  });
  const csv='\\uFEFF'+rows.map(row=>row.map(v=>'"'+String(v).replace(/"/g,'""')+'"').join(',')).join('\\r\\n');
  const blob=new Blob([csv],{type:'text/csv;charset=utf-8'});
  const link=document.createElement('a'); link.href=URL.createObjectURL(blob); link.download='low-new-stock-'+new Date().toISOString().slice(0,10)+'.csv'; link.click(); URL.revokeObjectURL(link.href);
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
