<?php
require_once 'config.php';
requireRole(['Admin', 'POS Manager', 'Inventory Manager']);
$pageTitle = 'Dashboard';

$totalMeds = $pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn();
$lowStockList = $pdo->query("SELECT * FROM medicines WHERE quantity < min_stock ORDER BY quantity ASC")->fetchAll();
$expList = $pdo->query("SELECT * FROM medicines WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY expiry_date ASC")->fetchAll();
$todaySales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$todayCogs = (float)$pdo->query("SELECT COALESCE(SUM(si.quantity * CASE WHEN si.unit_cost > 0 THEN si.unit_cost ELSE COALESCE(m.cost_price, 0) END), 0) FROM sale_items si JOIN sales s ON s.id = si.sale_id LEFT JOIN medicines m ON m.id = si.medicine_id WHERE DATE(s.created_at) = CURDATE()")->fetchColumn();
$todayProfit = $todaySales - $todayCogs;
$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales")->fetchColumn();
$recentSales = $pdo->query("SELECT * FROM sales ORDER BY id DESC LIMIT 5")->fetchAll();
$pendingOrders = (int)$pdo->query("SELECT COUNT(*) FROM online_orders WHERE status IN ('Pending', 'Rx Verification', 'Approved')")->fetchColumn();
$refillsDue = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE next_refill_date IS NOT NULL AND next_refill_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$totalUdhar = (float)$pdo->query("SELECT COALESCE(SUM(udhar_balance), 0) FROM customers WHERE udhar_balance > 0")->fetchColumn();
$udharCustomersCount = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE udhar_balance > 0")->fetchColumn();

$chartLabels = []; $chartValues = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('d M', strtotime($date));
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = ?");
    $stmt->execute([$date]);
    $chartValues[] = (float)$stmt->fetchColumn();
}

$categoryStock = $pdo->query("SELECT category, SUM(quantity) AS qty FROM medicines GROUP BY category")->fetchAll();
$categoryLabels = array_column($categoryStock, 'category');
$categoryQuantities = array_map('intval', array_column($categoryStock, 'qty'));
$medicineStockData = $pdo->query("SELECT name, SUM(quantity) AS qty FROM medicines GROUP BY name ORDER BY qty DESC, name ASC")->fetchAll();
$medicineLabels = array_column($medicineStockData, 'name');
$medicineQuantities = array_map('intval', array_column($medicineStockData, 'qty'));

include 'includes/layout_top.php';
?>

<div class="animate-fade-up bg-gradient-to-r from-emerald-900 via-teal-800 to-emerald-900 rounded-3xl p-6 md:p-7 text-white mb-7 shadow-xl flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
  <div>
    <span class="text-xs font-bold uppercase tracking-widest text-emerald-300">Welcome back, <?= e($_SESSION['user_name']) ?></span>
    <h3 class="text-2xl font-extrabold mt-1">ZA-PharmaCare Control Center</h3>
    <p class="text-emerald-100/80 text-sm mt-1">Track live sales, gross profit, online Rx orders, chronic refills &amp; expiry warnings.</p>
  </div>
  <div class="flex flex-wrap gap-2.5">
    <?php if (isAdmin() || isPosManager()): ?>
    <a href="pos.php" class="bg-white text-[#420093] hover:bg-emerald-50 px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transition transform hover:-translate-y-0.5">
      <i class="fa-solid fa-cash-register mr-1.5"></i> Open POS
    </a>
    <?php elseif (isInventoryManager()): ?>
    <a href="inventory.php" class="bg-white text-[#420093] hover:bg-emerald-50 px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transition transform hover:-translate-y-0.5">
      <i class="fa-solid fa-pills mr-1.5"></i> Manage Inventory
    </a>
    <?php endif; ?>
    <?php if (isAdmin()): ?>
    <a href="orders.php" class="bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-300/30 text-white px-4 py-2.5 rounded-xl font-semibold text-sm transition">
      <i class="fa-solid fa-truck-fast mr-1"></i> Orders (<?= $pendingOrders ?>)
    </a>
    <a href="store.php" target="_blank" class="bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-300/30 text-white px-4 py-2.5 rounded-xl font-semibold text-sm transition">
      <i class="fa-solid fa-store mr-1"></i> Online Store
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
  <div class="animate-fade-up box-blue box-hover bg-white p-4 rounded-2xl transition-all group">
    <div class="flex justify-between items-start gap-2">
      <div><p class="text-[11px] font-bold uppercase text-blue-700">Today's Sales</p><h3 class="text-xl font-extrabold text-blue-700 mt-1.5">Rs. <span class="counter" data-target="<?= (int)$todaySales ?>">0</span></h3></div>
      <div class="w-10 h-10 rounded-xl bg-blue-100 border border-blue-300 text-blue-700 flex items-center justify-center text-base shrink-0"><i class="fa-solid fa-sack-dollar"></i></div>
    </div>
    <p class="text-[11px] text-slate-600 mt-2.5">Profit: <b class="text-emerald-700">Rs. <?= number_format($todayProfit, 0) ?></b> &bull; Total: Rs. <?= number_format($totalRevenue, 0) ?></p>
  </div>

  <?php if (isAdmin()): ?>
  <a href="customers.php?filter=udhar" class="animate-fade-up delay-1 box-rose box-hover bg-white p-4 rounded-2xl transition-all group block">
    <div class="flex justify-between items-start gap-2">
      <div><p class="text-[11px] font-bold uppercase text-rose-700">Customer Udhar</p><h3 class="text-xl font-extrabold text-rose-700 mt-1.5">Rs. <span class="counter" data-target="<?= (int)round($totalUdhar) ?>">0</span></h3></div>
      <div class="w-10 h-10 rounded-xl bg-rose-100 border border-rose-300 text-rose-700 flex items-center justify-center text-base shrink-0"><i class="fa-solid fa-hand-holding-dollar"></i></div>
    </div>
    <p class="text-[11px] text-rose-700 font-bold mt-2.5"><?= $udharCustomersCount ?> customer(s) &bull; Open Khata &rarr;</p>
  </a>

  <div class="animate-fade-up delay-1 box-purple box-hover bg-white p-4 rounded-2xl transition-all group">
    <div class="flex justify-between items-start gap-2">
      <div><p class="text-[11px] font-bold uppercase text-purple-700">Online / Rx Orders</p><h3 class="text-xl font-extrabold text-purple-700 mt-1.5 counter" data-target="<?= $pendingOrders ?>">0</h3></div>
      <div class="w-10 h-10 rounded-xl bg-purple-100 border border-purple-300 text-purple-700 flex items-center justify-center text-base shrink-0"><i class="fa-solid fa-file-prescription"></i></div>
    </div>
    <p class="text-[11px] text-purple-700 font-semibold mt-2.5"><a href="orders.php" class="hover:underline">Review &amp; dispatch &rarr;</a></p>
  </div>
  <?php endif; ?>

  <div class="animate-fade-up delay-2 box-amber box-hover bg-white p-4 rounded-2xl transition-all group">
    <div class="flex justify-between items-start gap-2">
      <div><p class="text-[11px] font-bold uppercase text-amber-700">Low Stock (&lt;Min)</p><h3 class="text-xl font-extrabold text-amber-700 mt-1.5 counter" data-target="<?= count($lowStockList) ?>">0</h3></div>
      <div class="w-10 h-10 rounded-xl bg-amber-100 border border-amber-300 text-amber-700 flex items-center justify-center text-base shrink-0"><i class="fa-solid fa-triangle-exclamation"></i></div>
    </div>
    <p class="text-[11px] text-slate-600 mt-2.5"><?= (int)$totalMeds ?> items
      <?php if (isAdmin()): ?>&bull; <a href="purchases.php" class="text-amber-700 font-bold hover:underline">Restock PO</a>
      <?php elseif (isInventoryManager()): ?>&bull; <a href="inventory.php" class="text-amber-700 font-bold hover:underline">Inventory</a><?php endif; ?>
    </p>
  </div>

  <div class="animate-fade-up delay-3 box-cyan box-hover bg-white p-4 rounded-2xl transition-all group">
    <div class="flex justify-between items-start gap-2">
      <div><p class="text-[11px] font-bold uppercase text-cyan-700">Expiry &amp; Refills</p><h3 class="text-xl font-extrabold text-cyan-700 mt-1.5 counter" data-target="<?= count($expList) ?>">0</h3></div>
      <div class="w-10 h-10 rounded-xl bg-cyan-100 border border-cyan-300 text-cyan-700 flex items-center justify-center text-base shrink-0 animate-pulse"><i class="fa-solid fa-calendar-xmark"></i></div>
    </div>
    <p class="text-[11px] text-cyan-800 font-semibold mt-2.5"><?= $refillsDue ?> refills due (&le;7d)</p>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-7">
  <div class="animate-fade-up delay-2 lg:col-span-2 box-indigo box-hover bg-white p-6 rounded-2xl">
    <h3 class="font-bold text-slate-800 text-lg">7-Day Revenue Analytics</h3>
    <p class="text-xs text-slate-500 mb-4">Daily sales trend in PKR</p>
    <canvas id="salesChart" height="115"></canvas>
  </div>
  <div class="animate-fade-up delay-3 box-emerald box-hover bg-white p-6 rounded-2xl flex flex-col justify-between">
    <div><h3 class="font-bold text-slate-800 text-lg">Stock by Category</h3><p class="text-xs text-slate-500 mb-4">Units distribution</p></div>
    <div class="max-w-[230px] mx-auto w-full"><canvas id="catChart"></canvas></div>
  </div>
  <div class="animate-fade-up delay-3 lg:col-span-3 box-purple box-hover bg-white p-6 rounded-2xl">
    <div><h3 class="font-bold text-slate-800 text-lg">Stock by Medicine</h3><p class="text-xs text-slate-500 mb-4">Hover over a medicine to see its total units</p></div>
    <div class="max-h-[420px] overflow-y-auto pr-1">
      <div style="height: <?= max(260, count($medicineStockData) * 30) ?>px"><canvas id="medicineStockChart"></canvas></div>
    </div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="animate-fade-up delay-3 box-amber box-hover bg-white p-6 rounded-2xl">
    <h3 class="font-bold text-slate-800 text-lg mb-4">Critical Alerts</h3>
    <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
      <?php foreach ($expList as $m): $expired = strtotime($m['expiry_date']) < time(); ?>
        <div class="p-3 rounded-xl <?= $expired ? 'bg-rose-50 border border-rose-200' : 'bg-orange-50 border border-orange-200' ?> flex justify-between items-center">
          <div><p class="text-sm font-bold <?= $expired ? 'text-rose-800' : 'text-orange-800' ?>"><?= e($m['name']) ?></p><p class="text-xs text-slate-500">Batch: <?= e($m['batch_no']) ?> &bull; Exp: <?= e($m['expiry_date']) ?></p></div>
          <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full <?= $expired ? 'bg-rose-600 text-white' : 'bg-orange-500 text-white' ?>"><?= $expired ? 'EXPIRED' : 'SOON' ?></span>
        </div>
      <?php endforeach; ?>
      <?php foreach ($lowStockList as $m): ?>
        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 flex justify-between items-center">
          <div><p class="text-sm font-bold text-amber-900"><?= e($m['name']) ?></p><p class="text-xs text-amber-700">Only <b><?= (int)$m['quantity'] ?></b> units left</p></div>
          <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full bg-amber-500 text-white">LOW</span>
        </div>
      <?php endforeach; ?>
      <?php if (empty($expList) && empty($lowStockList)): ?><p class="text-slate-400 text-sm text-center py-8">All stock and expiry dates look healthy!</p><?php endif; ?>
    </div>
  </div>

  <div class="animate-fade-up delay-4 lg:col-span-2 box-blue box-hover bg-white p-6 rounded-2xl">
    <div class="flex justify-between items-center mb-4">
      <h3 class="font-bold text-slate-800 text-lg">Recent Invoices</h3>
      <?php if (isAdmin()): ?><a href="sales.php" class="text-xs bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 px-3 py-1.5 rounded-lg font-bold transition">View All <i class="fa-solid fa-arrow-right ml-1"></i></a><?php endif; ?>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-slate-500 uppercase text-xs">
          <tr><th class="p-3">Invoice #</th><th class="p-3">Customer</th><th class="p-3">Method</th><th class="p-3">Date</th><th class="p-3 text-right">Amount</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($recentSales as $s): ?>
            <tr class="hover:bg-slate-50 transition">
              <td class="p-3 font-bold text-emerald-700"><?= e($s['invoice_no']) ?></td>
              <td class="p-3 font-medium"><?= e($s['customer_name']) ?></td>
              <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs bg-slate-100 font-semibold"><?= e($s['payment_method']) ?></span></td>
              <td class="p-3 text-slate-400 text-xs"><?= date('d M, h:i A', strtotime($s['created_at'])) ?></td>
              <td class="p-3 text-right font-extrabold text-slate-800">Rs. <?= number_format((float)$s['total_amount'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.counter').forEach(el => {
  const target = +el.dataset.target; const inc = target / 40; let curr = 0;
  const t = setInterval(() => {
    curr += inc;
    if (curr >= target) { el.textContent = target.toLocaleString(); clearInterval(t); }
    else el.textContent = Math.floor(curr).toLocaleString();
  }, 20);
});

const ctx = document.getElementById('salesChart').getContext('2d');
const grad = ctx.createLinearGradient(0, 0, 0, 260);
grad.addColorStop(0, 'rgba(66, 0, 147, 0.22)'); grad.addColorStop(1, 'rgba(66, 0, 147, 0.0)');

new Chart(ctx, {
  type: 'line',
  data: {
    labels: <?= json_encode($chartLabels) ?>,
    datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($chartValues) ?>, borderColor: '#420093', backgroundColor: grad, borderWidth: 3, pointBackgroundColor: '#fff', pointBorderColor: '#420093', pointBorderWidth: 2.5, pointRadius: 5, fill: true, tension: 0.4 }]
  },
  options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
});

new Chart(document.getElementById('catChart'), {
  type: 'doughnut',
  data: { labels: <?= json_encode($categoryLabels) ?>, datasets: [{ data: <?= json_encode($categoryQuantities) ?>, backgroundColor: ['#10b981', '#0ea5e9', '#f59e0b', '#8b5cf6', '#f43f5e', '#14b8a6'], borderWidth: 0, hoverOffset: 8 }] },
  options: { cutout: '68%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});

new Chart(document.getElementById('medicineStockChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode($medicineLabels) ?>,
    datasets: [{ label: 'Stock', data: <?= json_encode($medicineQuantities) ?>, backgroundColor: '#5b21b6', borderRadius: 6, barThickness: 16 }]
  },
  options: {
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: { callbacks: { label: context => `${context.parsed.x.toLocaleString()} units` } }
    },
    scales: {
      x: { beginAtZero: true, title: { display: true, text: 'Units in stock' }, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } },
      y: { grid: { display: false } }
    }
  }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>
