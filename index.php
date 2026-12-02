<?php
require_once 'config.php';
requireAdmin();
$pageTitle = 'Dashboard';

$totalMeds = $pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn();
$lowStockList = $pdo->query("SELECT * FROM medicines WHERE quantity < 15 ORDER BY quantity ASC")->fetchAll();
$expList = $pdo->query("SELECT * FROM medicines WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY expiry_date ASC")->fetchAll();
$todaySales = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$totalRevenue = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales")->fetchColumn();
$recentSales = $pdo->query("SELECT * FROM sales ORDER BY id DESC LIMIT 5")->fetchAll();

$chartLabels = []; $chartValues = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('d M', strtotime($date));
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = ?");
    $stmt->execute([$date]);
    $chartValues[] = (float)$stmt->fetchColumn();
}

$catData = $pdo->query("SELECT category, SUM(quantity) as qty FROM medicines GROUP BY category")->fetchAll();
$catLabels = array_column($catData, 'category');
$catValues = array_map('intval', array_column($catData, 'qty'));

include 'includes/layout_top.php';
?>

<div class="animate-fade-up bg-gradient-to-r from-emerald-900 via-teal-800 to-emerald-900 rounded-3xl p-6 md:p-7 text-white mb-7 shadow-xl flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
  <div>
    <span class="text-xs font-bold uppercase tracking-widest text-emerald-300">Welcome back, <?= e($_SESSION['user_name']) ?></span>
    <h3 class="text-2xl font-extrabold mt-1">ZA-PharmaCare Control Center</h3>
    <p class="text-emerald-100/80 text-sm mt-1">Track live sales, stock health, and expiry warnings at a glance.</p>
  </div>
  <div class="flex gap-2.5">
    <a href="pos.php" class="bg-white text-emerald-950 hover:bg-emerald-50 px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transition transform hover:-translate-y-0.5">
      <i class="fa-solid fa-cash-register mr-1.5"></i> Open POS
    </a>
    <a href="inventory.php" class="bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-300/30 text-white px-4 py-2.5 rounded-xl font-semibold text-sm transition">
      <i class="fa-solid fa-pills mr-1"></i> Stock
    </a>
  </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-7">
  <div class="animate-fade-up bg-white p-6 rounded-2xl shadow-sm border border-slate-100 hover:-translate-y-1.5 hover:shadow-xl transition-all group">
    <div class="flex justify-between items-start">
      <div><p class="text-xs font-bold uppercase text-slate-400">Total Medicines</p><h3 class="text-3xl font-extrabold text-slate-800 mt-2 counter" data-target="<?= (int)$totalMeds ?>">0</h3></div>
      <div class="w-12 h-12 rounded-2xl bg-emerald-50 group-hover:bg-emerald-500 group-hover:text-white text-emerald-600 flex items-center justify-center text-xl transition-colors"><i class="fa-solid fa-capsules"></i></div>
    </div>
    <p class="text-xs text-emerald-600 font-semibold mt-3"><i class="fa-solid fa-check-circle"></i> Active catalog items</p>
  </div>

  <div class="animate-fade-up delay-1 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 hover:-translate-y-1.5 hover:shadow-xl transition-all group">
    <div class="flex justify-between items-start">
      <div><p class="text-xs font-bold uppercase text-slate-400">Today's Sales</p><h3 class="text-3xl font-extrabold text-blue-600 mt-2">Rs. <span class="counter" data-target="<?= (int)$todaySales ?>">0</span></h3></div>
      <div class="w-12 h-12 rounded-2xl bg-blue-50 group-hover:bg-blue-600 group-hover:text-white text-blue-600 flex items-center justify-center text-xl transition-colors"><i class="fa-solid fa-sack-dollar"></i></div>
    </div>
    <p class="text-xs text-slate-500 mt-3">Lifetime: <b class="text-slate-700">Rs. <?= number_format($totalRevenue) ?></b></p>
  </div>

  <div class="animate-fade-up delay-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 hover:-translate-y-1.5 hover:shadow-xl transition-all group">
    <div class="flex justify-between items-start">
      <div><p class="text-xs font-bold uppercase text-slate-400">Low Stock (&lt;15)</p><h3 class="text-3xl font-extrabold text-amber-600 mt-2 counter" data-target="<?= count($lowStockList) ?>">0</h3></div>
      <div class="w-12 h-12 rounded-2xl bg-amber-50 group-hover:bg-amber-500 group-hover:text-white text-amber-600 flex items-center justify-center text-xl transition-colors"><i class="fa-solid fa-triangle-exclamation"></i></div>
    </div>
    <p class="text-xs text-amber-600 font-semibold mt-3">Needs restocking soon</p>
  </div>

  <div class="animate-fade-up delay-3 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 hover:-translate-y-1.5 hover:shadow-xl transition-all group">
    <div class="flex justify-between items-start">
      <div><p class="text-xs font-bold uppercase text-slate-400">Expiry Alerts</p><h3 class="text-3xl font-extrabold text-rose-600 mt-2 counter" data-target="<?= count($expList) ?>">0</h3></div>
      <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center text-xl animate-pulse"><i class="fa-solid fa-calendar-xmark"></i></div>
    </div>
    <p class="text-xs text-rose-600 font-semibold mt-3">Expired or within 30 days</p>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-7">
  <div class="animate-fade-up delay-2 lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
    <h3 class="font-bold text-slate-800 text-lg">7-Day Revenue Analytics</h3>
    <p class="text-xs text-slate-400 mb-4">Daily sales trend in PKR</p>
    <canvas id="salesChart" height="115"></canvas>
  </div>
  <div class="animate-fade-up delay-3 bg-white p-6 rounded-2xl shadow-sm border border-slate-100 flex flex-col justify-between">
    <div><h3 class="font-bold text-slate-800 text-lg">Stock by Category</h3><p class="text-xs text-slate-400 mb-4">Units distribution</p></div>
    <div class="max-w-[230px] mx-auto w-full"><canvas id="catChart"></canvas></div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="animate-fade-up delay-3 bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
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

  <div class="animate-fade-up delay-4 lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
    <div class="flex justify-between items-center mb-4">
      <h3 class="font-bold text-slate-800 text-lg">Recent Invoices</h3>
      <a href="sales.php" class="text-xs bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 px-3 py-1.5 rounded-lg font-bold transition">View All <i class="fa-solid fa-arrow-right ml-1"></i></a>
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
              <td class="p-3 text-right font-extrabold text-slate-800">Rs. <?= number_format($s['total_amount'], 2) ?></td>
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
grad.addColorStop(0, 'rgba(16, 185, 129, 0.35)'); grad.addColorStop(1, 'rgba(16, 185, 129, 0.0)');

new Chart(ctx, {
  type: 'line',
  data: {
    labels: <?= json_encode($chartLabels) ?>,
    datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($chartValues) ?>, borderColor: '#10b981', backgroundColor: grad, borderWidth: 3, pointBackgroundColor: '#fff', pointBorderColor: '#10b981', pointBorderWidth: 2.5, pointRadius: 5, fill: true, tension: 0.4 }]
  },
  options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
});

new Chart(document.getElementById('catChart'), {
  type: 'doughnut',
  data: { labels: <?= json_encode($catLabels) ?>, datasets: [{ data: <?= json_encode($catValues) ?>, backgroundColor: ['#10b981', '#0ea5e9', '#f59e0b', '#8b5cf6', '#f43f5e', '#14b8a6'], borderWidth: 0, hoverOffset: 8 }] },
  options: { cutout: '68%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>