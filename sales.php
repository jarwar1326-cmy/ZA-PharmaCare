<?php
require_once 'config.php';
requireLogin();
$pharmacy = getPharmacySettings($pdo);

if (isset($_GET['ajax_id'])) {
    header('Content-Type: application/json');
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([(int)$_GET['ajax_id']]);
    $sale = $stmt->fetch();
    $itemsStmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
    $itemsStmt->execute([(int)$_GET['ajax_id']]);
    $sale['items'] = $itemsStmt->fetchAll();
    echo json_encode($sale);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_sale') {
    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Only Admin can delete invoices!'];
        header("Location: sales.php"); exit;
    }
    $saleId = (int)$_POST['sale_id'];
    try {
        $pdo->beginTransaction();
        $items = $pdo->prepare("SELECT medicine_id, quantity FROM sale_items WHERE sale_id = ?");
        $items->execute([$saleId]);
        foreach ($items->fetchAll() as $it) {
            $pdo->prepare("UPDATE medicines SET quantity = quantity + ? WHERE id = ?")->execute([$it['quantity'], $it['medicine_id']]);
        }
        $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([$saleId]);
        $pdo->commit();

        syncPosExcel($pdo);
        syncSalesExcel($pdo);
        syncInventoryExcel($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Invoice deleted, stock restored & Excel updated!'];
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Delete failed!'];
    }
    header("Location: sales.php"); exit;
}

$pageTitle = 'Sales History';
$sales = $pdo->query("SELECT * FROM sales ORDER BY id DESC")->fetchAll();

// Map sold items per sale_id so customer medicines + qty show right in the table
$allItems = $pdo->query("SELECT sale_id, medicine_name, quantity FROM sale_items")->fetchAll();
$itemsBySale = [];
foreach ($allItems as $it) {
    $itemsBySale[$it['sale_id']][] = $it;
}

include 'includes/layout_top.php';
?>

<div class="animate-fade-up bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden no-print">
  <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3">
    <div><h3 class="font-extrabold text-slate-800 text-lg">Customer Sales History (<?= count($sales) ?>)</h3><p class="text-xs text-slate-400">Customer details, purchased medicines &amp; quantities</p></div>
    <input type="text" id="saleSearch" onkeyup="filterSales()" placeholder="Search invoice, customer or medicine..." class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm focus:outline-emerald-500">
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
      <thead class="bg-slate-50 text-slate-500 uppercase text-xs">
        <tr>
          <th class="p-4">Invoice #</th>
          <th class="p-4">Customer</th>
          <th class="p-4">Medicines &amp; Quantity</th>
          <th class="p-4">Method</th>
          <th class="p-4">Date</th>
          <th class="p-4">Total (PKR)</th>
          <th class="p-4 text-center">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($sales as $s): $sItems = $itemsBySale[$s['id']] ?? []; ?>
          <tr class="sale-row hover:bg-emerald-50/30 transition">
            <td class="p-4 font-bold text-emerald-700 whitespace-nowrap"><?= e($s['invoice_no']) ?></td>
            <td class="p-4">
              <p class="font-bold text-slate-700"><?= e($s['customer_name']) ?></p>
              <p class="text-[11px] text-slate-400">By: <?= e($s['sold_by']) ?></p>
            </td>
            <td class="p-4">
              <div class="flex flex-wrap gap-1.5 max-w-xs">
                <?php if ($sItems): foreach ($sItems as $it): ?>
                  <span class="inline-flex items-center gap-1 bg-emerald-50 border border-emerald-200/70 text-emerald-800 px-2 py-0.5 rounded-lg text-xs font-semibold">
                    <?= e($it['medicine_name']) ?> <b class="bg-emerald-600 text-white px-1.5 rounded text-[10px]">Qty: <?= (int)$it['quantity'] ?></b>
                  </span>
                <?php endforeach; else: ?>
                  <span class="text-xs text-slate-400 italic">No item details</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="p-4"><span class="px-2.5 py-1 rounded-full text-xs bg-slate-100 font-semibold"><?= e($s['payment_method']) ?></span></td>
            <td class="p-4 text-slate-400 text-xs whitespace-nowrap"><?= date('d M Y, h:i A', strtotime($s['created_at'])) ?></td>
            <td class="p-4 font-extrabold text-slate-800 whitespace-nowrap">Rs. <?= number_format($s['total_amount'], 2) ?></td>
            <td class="p-4 text-center whitespace-nowrap space-x-1">
              <button onclick="viewInvoice(<?= (int)$s['id'] ?>)" class="bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white px-3 py-1.5 rounded-xl text-xs font-bold transition"><i class="fa-solid fa-print mr-1"></i> View / Print</button>
              <?php if (isAdmin()): ?>
                <button onclick="confirmDeleteSale(<?= (int)$s['id'] ?>, '<?= e($s['invoice_no']) ?>')" class="bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white px-2.5 py-1.5 rounded-xl text-xs font-bold transition"><i class="fa-solid fa-trash"></i></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="deleteSaleForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete_sale"><input type="hidden" name="sale_id" id="delSaleId"></form>

<div id="invoiceModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl animate-scale-in">
    <div id="invoiceBody" class="text-sm space-y-2"></div>
    <div class="flex gap-2 mt-5 no-print">
      <button onclick="window.print()" class="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 rounded-xl font-bold">Print</button>
      <button onclick="document.getElementById('invoiceModal').classList.add('hidden')" class="flex-1 bg-slate-200 hover:bg-slate-300 py-2.5 rounded-xl font-bold">Close</button>
    </div>
  </div>
</div>

<script>
const PHARMACY = {
  name: <?= json_encode($pharmacy['pharmacy_name']) ?>,
  phone: <?= json_encode($pharmacy['phone']) ?>,
  address: <?= json_encode($pharmacy['address']) ?>,
  logo: <?= json_encode(!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path']) ? $pharmacy['logo_path'] : '') ?>
};

function filterSales() {
  const q = document.getElementById('saleSearch').value.toLowerCase();
  document.querySelectorAll('.sale-row').forEach(r => { r.style.display = r.innerText.toLowerCase().includes(q) ? '' : 'none'; });
}
function confirmDeleteSale(id, inv) {
  Swal.fire({ title: 'Delete Invoice ' + inv + '?', text: "Medicines stock will be restored back to inventory!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, Delete' })
  .then(res => { if (res.isConfirmed) { document.getElementById('delSaleId').value = id; document.getElementById('deleteSaleForm').submit(); } });
}
async function viewInvoice(id) {
  const res = await fetch('sales.php?ajax_id=' + id);
  const sale = await res.json();
  const totalQty = (sale.items || []).reduce((s, i) => s + parseInt(i.quantity), 0);
  const logoHtml = PHARMACY.logo ? `<img src="${PHARMACY.logo}" class="w-12 h-12 mx-auto rounded-xl object-cover mb-1 border">` : '';
  const rowsHtml = (sale.items && sale.items.length) ? sale.items.map(i => `
    <tr>
      <td class="py-1.5 font-semibold text-slate-800">${i.medicine_name}</td>
      <td class="py-1.5 text-center font-extrabold text-emerald-700">${i.quantity}</td>
      <td class="py-1.5 text-right text-slate-500">${parseFloat(i.unit_price).toFixed(0)}</td>
      <td class="py-1.5 text-right font-bold">Rs. ${parseFloat(i.total_price).toFixed(2)}</td>
    </tr>`).join('') : '<tr><td colspan="4" class="py-2 text-center text-slate-400">No items</td></tr>';

  document.getElementById('invoiceBody').innerHTML = `
    <div class="text-center border-b border-dashed border-slate-300 pb-3 mb-2">
      ${logoHtml}
      <h2 class="text-xl font-extrabold text-emerald-700">${PHARMACY.name}</h2>
      <p class="text-[11px] text-slate-500">${PHARMACY.address}</p>
      <p class="text-[11px] font-semibold text-slate-600"><i class="fa-solid fa-phone text-[10px]"></i> ${PHARMACY.phone}</p>
      <div class="mt-2 pt-2 border-t border-slate-100 text-xs flex justify-between"><span>Inv: <b>${sale.invoice_no}</b></span><span>${sale.created_at}</span></div>
      <div class="text-xs flex justify-between text-slate-600 mt-0.5"><span>Customer: <b>${sale.customer_name}</b></span><span>Pay: <b>${sale.payment_method}</b></span></div>
    </div>
    <table class="w-full text-xs border-b border-dashed border-slate-300">
      <thead><tr class="text-slate-500 border-b border-slate-200"><th class="py-1.5 text-left">Medicine</th><th class="py-1.5 text-center">Qty</th><th class="py-1.5 text-right">Rate</th><th class="py-1.5 text-right">Total</th></tr></thead>
      <tbody class="divide-y divide-slate-100">${rowsHtml}</tbody>
    </table>
    <div class="pt-2 space-y-1 text-xs">
      <div class="flex justify-between text-slate-600"><span>Total Medicine Qty</span><span class="font-bold">${totalQty} Units</span></div>
      <div class="flex justify-between text-slate-600"><span>Subtotal</span><span>Rs. ${parseFloat(sale.subtotal).toFixed(2)}</span></div>
      <div class="flex justify-between text-slate-600"><span>Discount</span><span>- Rs. ${parseFloat(sale.discount).toFixed(2)}</span></div>
      <div class="flex justify-between text-base font-extrabold text-slate-900 pt-1.5 border-t"><span>Total Paid</span><span class="text-emerald-700">Rs. ${parseFloat(sale.total_amount).toFixed(2)}</span></div>
    </div>`;
  document.getElementById('invoiceModal').classList.remove('hidden');
}
</script>

<?php include 'includes/layout_bottom.php'; ?>