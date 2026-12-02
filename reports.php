<?php
require_once 'config.php';
requireAdmin();
$pharmacy = getPharmacySettings($pdo);

$period = $_GET['period'] ?? '30days';
$whereSql = "1=1";
$periodLabel = "All Time";
if ($period === 'today') { $whereSql = "DATE(s.created_at) = CURDATE()"; $periodLabel = "Today (" . date('d M Y') . ")"; }
elseif ($period === '7days') { $whereSql = "s.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)"; $periodLabel = "Last 7 Days"; }
elseif ($period === '30days') { $whereSql = "s.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)"; $periodLabel = "Last 30 Days"; }

// Export Filtered Report to Excel (.csv)
if (isset($_GET['export']) && $_GET['export'] === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9]/', '_', $pharmacy['pharmacy_name']) . '_Report_' . $period . '_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$pharmacy['pharmacy_name'] . ' - Sales Report (' . $periodLabel . ')']);
    fputcsv($out, ['Phone: ' . $pharmacy['phone'], 'Address: ' . $pharmacy['address'], 'Generated: ' . date('d M Y h:i A')]);
    fputcsv($out, []);
    fputcsv($out, ['Invoice No', 'Date & Time', 'Customer Name', 'Medicines & Quantities', 'Subtotal (PKR)', 'Discount (PKR)', 'Total Paid (PKR)', 'Payment Method', 'Cashier']);

    $rows = $pdo->query("
        SELECT s.invoice_no, s.created_at, s.customer_name,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (Qty: ', si.quantity, ')') SEPARATOR ' | ') FROM sale_items si WHERE si.sale_id = s.id), 'N/A'),
               s.subtotal, s.discount, s.total_amount, s.payment_method, s.sold_by
        FROM sales s WHERE $whereSql ORDER BY s.id DESC
    ")->fetchAll(PDO::FETCH_NUM);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

$pageTitle = 'Sales Reports & Stock Finder';

// KPI Summaries
$todaySum = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$todayCnt = $pdo->query("SELECT COUNT(*) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn();

$weekSum = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)")->fetchColumn();
$weekCnt = $pdo->query("SELECT COUNT(*) FROM sales WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)")->fetchColumn();

$monthSum = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)")->fetchColumn();
$monthCnt = $pdo->query("SELECT COUNT(*) FROM sales WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)")->fetchColumn();

// Chart Data: 7 Days & 30 Days
$labels7 = []; $vals7 = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels7[] = date('d M', strtotime($d));
    $st = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at)=?");
    $st->execute([$d]);
    $vals7[] = (float)$st->fetchColumn();
}

$labels30 = []; $vals30 = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels30[] = date('d M', strtotime($d));
    $st = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at)=?");
    $st->execute([$d]);
    $vals30[] = (float)$st->fetchColumn();
}

$reportSales = $pdo->query("
    SELECT s.*, COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (', si.quantity, ')') SEPARATOR ', ') FROM sale_items si WHERE si.sale_id = s.id), 'N/A') as med_list
    FROM sales s WHERE $whereSql ORDER BY s.id DESC
")->fetchAll();
$periodTotal = array_sum(array_column($reportSales, 'total_amount'));

$allMedicines = $pdo->query("SELECT * FROM medicines ORDER BY name ASC")->fetchAll();
include 'includes/layout_top.php';
?>

<!-- Formal Print Header (Sirf Print karne par dikhega) -->
<div class="hidden print:block text-center border-b-2 border-slate-800 pb-4 mb-6">
  <h1 class="text-2xl font-extrabold"><?= e($pharmacy['pharmacy_name']) ?></h1>
  <p class="text-xs"><?= e($pharmacy['address']) ?> | Phone: <?= e($pharmacy['phone']) ?></p>
  <p class="text-sm font-bold mt-2">Sales Report: <?= e($periodLabel) ?> &bull; Printed: <?= date('d M Y, h:i A') ?></p>
</div>

<!-- Period Filter + Action Buttons -->
<div class="no-print animate-fade-up flex flex-wrap justify-between items-center gap-3 mb-6">
  <div class="flex flex-wrap gap-2">
    <a href="reports.php?period=today" class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $period==='today' ? 'bg-emerald-600 text-white shadow' : 'bg-white border text-slate-600 hover:bg-slate-50' ?>">Today</a>
    <a href="reports.php?period=7days" class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $period==='7days' ? 'bg-emerald-600 text-white shadow' : 'bg-white border text-slate-600 hover:bg-slate-50' ?>">Last 7 Days</a>
    <a href="reports.php?period=30days" class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $period==='30days' ? 'bg-emerald-600 text-white shadow' : 'bg-white border text-slate-600 hover:bg-slate-50' ?>">Last 30 Days</a>
    <a href="reports.php?period=all" class="px-4 py-2 rounded-xl text-xs font-bold transition <?= $period==='all' ? 'bg-emerald-600 text-white shadow' : 'bg-white border text-slate-600 hover:bg-slate-50' ?>">All Time</a>
  </div>
  <div class="flex gap-2">
    <button onclick="window.print()" class="bg-slate-800 hover:bg-slate-900 text-white px-4 py-2 rounded-xl text-xs font-bold shadow transition">
      <i class="fa-solid fa-print mr-1"></i> Print Report
    </button>
    <a href="reports.php?export=1&period=<?= e($period) ?>" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-bold shadow transition">
      <i class="fa-solid fa-file-excel mr-1"></i> Save as Excel
    </a>
  </div>
</div>

<!-- Today / 7 Days / 30 Days KPI Cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-6">
  <div class="animate-fade-up bg-white p-5 rounded-2xl shadow-sm border border-slate-100">
    <p class="text-xs font-bold uppercase text-slate-400">Today's Sale</p>
    <h3 class="text-2xl font-extrabold text-emerald-600 mt-1">Rs. <?= number_format($todaySum, 2) ?></h3>
    <p class="text-xs text-slate-500 mt-1"><?= (int)$todayCnt ?> invoices today</p>
  </div>
  <div class="animate-fade-up delay-1 bg-white p-5 rounded-2xl shadow-sm border border-slate-100">
    <p class="text-xs font-bold uppercase text-slate-400">Last 7 Days Sale</p>
    <h3 class="text-2xl font-extrabold text-blue-600 mt-1">Rs. <?= number_format($weekSum, 2) ?></h3>
    <p class="text-xs text-slate-500 mt-1"><?= (int)$weekCnt ?> invoices in 7 days</p>
  </div>
  <div class="animate-fade-up delay-2 bg-white p-5 rounded-2xl shadow-sm border border-slate-100">
    <p class="text-xs font-bold uppercase text-slate-400">Last 30 Days Sale</p>
    <h3 class="text-2xl font-extrabold text-purple-600 mt-1">Rs. <?= number_format($monthSum, 2) ?></h3>
    <p class="text-xs text-slate-500 mt-1"><?= (int)$monthCnt ?> invoices in 30 days</p>
  </div>
</div>

<!-- Graphs -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <div class="animate-fade-up delay-2 bg-white p-5 rounded-2xl shadow-sm border border-slate-100">
    <h3 class="font-bold text-slate-800 mb-3">Last 7 Days Sales (Bar Chart)</h3>
    <canvas id="chart7" height="140"></canvas>
  </div>
  <div class="animate-fade-up delay-3 bg-white p-5 rounded-2xl shadow-sm border border-slate-100">
    <h3 class="font-bold text-slate-800 mb-3">Last 30 Days Sales Trend</h3>
    <canvas id="chart30" height="140"></canvas>
  </div>
</div>

<!-- Live Medicine Stock & Detail Finder -->
<div class="no-print animate-fade-up delay-3 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 mb-6">
  <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">
    <div>
      <h3 class="font-extrabold text-slate-800 text-lg"><i class="fa-solid fa-magnifying-glass-plus text-emerald-600 mr-1.5"></i> Quick Medicine Stock &amp; Expiry Checker</h3>
      <p class="text-xs text-slate-400">Search any medicine to check available quantity, batch &amp; expiry date</p>
    </div>
    <input type="text" id="medFinder" onkeyup="findMedicine()" placeholder="Type medicine name, formula or batch..."
      class="w-full sm:w-80 bg-emerald-50/50 border border-emerald-200 rounded-xl px-4 py-2.5 text-sm focus:outline-emerald-500">
  </div>
  <div class="overflow-x-auto max-h-64 overflow-y-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-500 uppercase sticky top-0">
        <tr><th class="p-3">Medicine</th><th class="p-3">Formula</th><th class="p-3">Category</th><th class="p-3">Batch</th><th class="p-3">Expiry Date</th><th class="p-3">Available Qty</th><th class="p-3">Price</th></tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($allMedicines as $m): $exp = strtotime($m['expiry_date']) < time(); ?>
          <tr class="finder-row hover:bg-slate-50">
            <td class="p-3 font-bold text-slate-800"><?= e($m['name']) ?></td>
            <td class="p-3 text-slate-500"><?= e($m['generic_name']) ?></td>
            <td class="p-3"><?= e($m['category']) ?></td>
            <td class="p-3 font-mono"><?= e($m['batch_no']) ?></td>
            <td class="p-3 font-bold <?= $exp ? 'text-rose-600' : 'text-slate-600' ?>"><?= e($m['expiry_date']) ?></td>
            <td class="p-3"><span class="px-2 py-0.5 rounded-full font-bold <?= $m['quantity'] == 0 ? 'bg-rose-100 text-rose-700' : ($m['quantity'] < 15 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') ?>"><?= (int)$m['quantity'] ?> units</span></td>
            <td class="p-3 font-extrabold">Rs. <?= number_format($m['selling_price'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Detailed Report Table -->
<div class="animate-fade-up delay-4 bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
  <div class="p-5 border-b border-slate-100 flex justify-between items-center">
    <h3 class="font-extrabold text-slate-800">Detailed Report: <?= e($periodLabel) ?></h3>
    <span class="text-sm font-extrabold text-emerald-700">Period Total: Rs. <?= number_format($periodTotal, 2) ?></span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-500 uppercase">
        <tr><th class="p-3">Invoice</th><th class="p-3">Date</th><th class="p-3">Customer</th><th class="p-3">Medicines (Qty)</th><th class="p-3">Method</th><th class="p-3 text-right">Amount</th></tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($reportSales as $r): ?>
          <tr>
            <td class="p-3 font-bold text-emerald-700"><?= e($r['invoice_no']) ?></td>
            <td class="p-3 text-slate-500"><?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></td>
            <td class="p-3 font-semibold"><?= e($r['customer_name']) ?></td>
            <td class="p-3 text-slate-600"><?= e($r['med_list']) ?></td>
            <td class="p-3"><?= e($r['payment_method']) ?></td>
            <td class="p-3 text-right font-extrabold">Rs. <?= number_format($r['total_amount'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($reportSales)): ?><tr><td colspan="6" class="p-6 text-center text-slate-400">No sales in this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function findMedicine() {
  const q = document.getElementById('medFinder').value.toLowerCase();
  document.querySelectorAll('.finder-row').forEach(r => { r.style.display = r.innerText.toLowerCase().includes(q) ? '' : 'none'; });
}

new Chart(document.getElementById('chart7'), {
  type: 'bar',
  data: { labels: <?= json_encode($labels7) ?>, datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($vals7) ?>, backgroundColor: '#10b981', borderRadius: 8 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('chart30'), {
  type: 'line',
  data: { labels: <?= json_encode($labels30) ?>, datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($vals30) ?>, borderColor: '#6366f1', backgroundColor: 'rgba(99,102,241,0.15)', fill: true, tension: 0.35, pointRadius: 2 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>