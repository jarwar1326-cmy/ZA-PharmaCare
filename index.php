<?php
require_once 'config.php';
requireRole(['Admin', 'POS Manager', 'Inventory Manager']);
require_once __DIR__ . '/includes/updater.php';
$pageTitle = 'Dashboard';
$dashboardUpdateStatus = isAdmin() ? getLatestRelease(false) : null;

$totalMeds = $pdo->query("SELECT COUNT(*) FROM medicines")->fetchColumn();
$lowStockList = $pdo->query("SELECT * FROM medicines WHERE quantity < min_stock ORDER BY quantity ASC")->fetchAll();
$expList = $pdo->query("SELECT * FROM medicines WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY expiry_date ASC")->fetchAll();
$todaySales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$todayCogs = (float)$pdo->query("SELECT COALESCE(SUM(si.quantity * CASE WHEN si.unit_cost > 0 THEN si.unit_cost ELSE COALESCE(m.cost_price, 0) END), 0) FROM sale_items si JOIN sales s ON s.id = si.sale_id LEFT JOIN medicines m ON m.id = si.medicine_id WHERE DATE(s.created_at) = CURDATE()")->fetchColumn();
$todayProfit = $todaySales - $todayCogs;
$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM sales")->fetchColumn();
$recentSales = $pdo->query("SELECT * FROM sales ORDER BY id DESC LIMIT 5")->fetchAll();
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

<style>
  .dashboard-stat-card {
    position: relative;
    display: flex;
    min-height: 154px;
    flex-direction: column;
    overflow: hidden;
    padding: 18px 20px;
    border: 1px solid rgba(255, 255, 255, .18);
    border-radius: 28px;
    color: #fff;
    box-shadow: 0 10px 20px rgba(30, 41, 59, .18);
    transition: transform 160ms ease-out, box-shadow 160ms ease-out;
  }
  .dashboard-stat-sales { background: linear-gradient(145deg, #4f46e5 0%, #312e81 100%); }
  .dashboard-stat-udhar { background: linear-gradient(145deg, #e11d48 0%, #881337 100%); }
  .dashboard-stat-stock { background: linear-gradient(145deg, #b45309 0%, #78350f 100%); }
  .dashboard-stat-catalog { background: linear-gradient(145deg, #0369a1 0%, #075985 100%); }
  .dashboard-stat-expiry { background: linear-gradient(145deg, #7c3aed 0%, #4c1d95 100%); }
  .dashboard-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 26px rgba(30, 41, 59, .24);
  }
  .dashboard-stat-card:focus-visible {
    outline: 3px solid #8ce0d4;
    outline-offset: 3px;
  }
  .dashboard-stat-card::after {
    position: absolute;
    top: -34px;
    right: -34px;
    width: 126px;
    height: 126px;
    border: 1px solid rgba(255, 255, 255, .08);
    border-radius: 50%;
    content: "";
    pointer-events: none;
  }
  .dashboard-stat-watermark {
    position: absolute;
    top: 20px;
    right: 24px;
    color: #fff;
    font-size: 46px;
    opacity: .1;
    pointer-events: none;
  }
  .dashboard-stat-title {
    position: relative;
    z-index: 1;
    max-width: 82%;
    color: rgba(255, 255, 255, .96);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .14em;
    line-height: 1.4;
    text-transform: uppercase;
  }
  .dashboard-stat-value {
    position: relative;
    z-index: 1;
    margin-top: 8px;
    color: #fff;
    font-size: clamp(24px, 2vw, 30px);
    font-weight: 800;
    letter-spacing: -.04em;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
  }
  .dashboard-stat-footer {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: auto;
    padding-top: 12px;
    color: rgba(255, 255, 255, .92);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.5;
  }
  .dashboard-stat-footer > i {
    flex: 0 0 auto;
    margin-top: 1px;
  }
  .dashboard-stat-footer a {
    color: #fff;
    text-decoration: underline;
    text-decoration-color: rgba(255, 255, 255, .55);
    text-underline-offset: 2px;
  }
  .dashboard-stat-footer a:hover {
    text-decoration-color: #fff;
  }
  .dashboard-quick-action,
  .dashboard-quick-action:hover,
  .dashboard-quick-action:focus-visible {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border: 1px solid #b5dcd5;
    background: #fff;
    color: #09675f !important;
    transition: color 180ms ease, background-color 180ms ease, border-color 180ms ease, transform 180ms ease, box-shadow 180ms ease;
  }
  .dashboard-quick-action:hover,
  .dashboard-quick-action:focus-visible {
    background: #e3f3f0 !important;
    border-color: #80bdb2 !important;
    color: #075e57 !important;
  }
  html.dark-theme .dashboard-quick-action,
  html.dark-theme .dashboard-quick-action:focus-visible {
    background: #09675f !important;
    border-color: #80dfd2 !important;
    color: #ffffff !important;
  }
  html.dark-theme .dashboard-quick-action:hover {
    background: #075e57 !important;
    border-color: #80dfd2 !important;
    color: #ffffff !important;
  }
  .dashboard-quick-action:focus-visible { outline: 3px solid #8ce0d4; outline-offset: 3px; }
  @media (max-width: 640px) {
    .dashboard-stat-card { min-height: 148px; }
  }
</style>

<div class="animate-fade-up bg-gradient-to-r from-emerald-900 via-teal-800 to-emerald-900 rounded-3xl p-6 md:p-7 text-white mb-7 shadow-xl flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
  <div>
    <span class="text-xs font-bold uppercase tracking-widest text-white">Welcome back, <?= e($_SESSION['user_name']) ?></span>
    <h3 class="text-2xl font-extrabold mt-1"><?= e($pharmacy['pharmacy_name']) ?> Control Center</h3>
    <p class="text-white text-sm mt-1">Track live sales, gross profit, customer credit, chronic refills &amp; expiry warnings.</p>
  </div>
  <div class="flex flex-wrap gap-2.5">
    <?php if (isAdmin() || isPosManager()): ?>
    <a href="pos.php" class="dashboard-quick-action px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transition transform hover:-translate-y-0.5">
      <i class="fa-solid fa-cash-register mr-1.5"></i> Open POS
    </a>
    <?php endif; ?>
    <?php if (isAdmin() || isInventoryManager()): ?>
    <a href="inventory.php" class="dashboard-quick-action px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transition transform hover:-translate-y-0.5">
      <i class="fa-solid fa-pills mr-1.5"></i> Manage Inventory
    </a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($dashboardUpdateStatus['ok']) && !empty($dashboardUpdateStatus['available'])): ?>
<div class="mb-6 flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950 sm:flex-row sm:items-center sm:justify-between">
  <div>
    <p class="font-extrabold"><i class="fa-solid fa-cloud-arrow-down mr-2" aria-hidden="true"></i>Software update available: version <?= e($dashboardUpdateStatus['latest_version']) ?></p>
    <p class="mt-1 text-sm text-emerald-800"><?= e($dashboardUpdateStatus['release_name']) ?> is ready to install from System Updates.</p>
  </div>
  <a href="settings.php?tab=updates" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-emerald-700 px-5 py-2.5 font-bold text-white transition hover:bg-emerald-800">Review Update</a>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 mb-6">
  <div class="animate-fade-up dashboard-stat-card dashboard-stat-sales">
    <i class="dashboard-stat-watermark fa-solid fa-sack-dollar" aria-hidden="true"></i>
    <p class="dashboard-stat-title">Today's Sales</p>
    <h3 class="dashboard-stat-value">Rs. <span class="counter" data-target="<?= (int)$todaySales ?>">0</span></h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-chart-line" aria-hidden="true"></i><span>Profit: Rs. <?= number_format($todayProfit, 0) ?> &bull; Total: Rs. <?= number_format($totalRevenue, 0) ?></span></p>
  </div>

  <?php if (isAdmin()): ?>
  <a href="customers.php?filter=udhar" class="animate-fade-up delay-1 dashboard-stat-card dashboard-stat-udhar">
    <i class="dashboard-stat-watermark fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>
    <p class="dashboard-stat-title">Customer Udhar</p>
    <h3 class="dashboard-stat-value">Rs. <span class="counter" data-target="<?= (int)round($totalUdhar) ?>">0</span></h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><span><?= $udharCustomersCount ?> customer(s) &bull; Open Khata</span></p>
  </a>

  <?php endif; ?>

  <div class="animate-fade-up delay-2 dashboard-stat-card dashboard-stat-stock">
    <i class="dashboard-stat-watermark fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
    <p class="dashboard-stat-title">Low Stock (&lt;Min)</p>
    <h3 class="dashboard-stat-value counter" data-target="<?= count($lowStockList) ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><span><?= (int)$totalMeds ?> items
      <?php if (isAdmin()): ?>&bull; <a href="purchases.php">Restock PO</a>
      <?php elseif (isInventoryManager()): ?>&bull; <a href="inventory.php">Inventory</a><?php endif; ?>
    </span></p>
  </div>

  <div class="animate-fade-up delay-3 dashboard-stat-card dashboard-stat-catalog">
    <i class="dashboard-stat-watermark fa-solid fa-capsules" aria-hidden="true"></i>
    <p class="dashboard-stat-title">Medicine Catalog</p>
    <h3 class="dashboard-stat-value counter" data-target="<?= (int)$totalMeds ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-prescription-bottle-medical" aria-hidden="true"></i><span>Medicine records</span></p>
  </div>

  <div class="animate-fade-up delay-3 dashboard-stat-card dashboard-stat-expiry">
    <i class="dashboard-stat-watermark fa-solid fa-calendar-xmark" aria-hidden="true"></i>
    <p class="dashboard-stat-title">Expiry &amp; Refills</p>
    <h3 class="dashboard-stat-value counter" data-target="<?= count($expList) ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-clock" aria-hidden="true"></i><span><?= $refillsDue ?> refills due (&le;7d)</span></p>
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
          <div><p class="text-sm font-bold <?= $expired ? 'text-rose-800' : 'text-orange-800' ?>"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></p><p class="text-xs text-slate-500">Batch: <?= e($m['batch_no']) ?> &bull; Exp: <?= e($m['expiry_date']) ?></p></div>
          <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full <?= $expired ? 'bg-rose-700 text-white' : 'bg-orange-800 text-white' ?>"><?= $expired ? 'EXPIRED' : 'SOON' ?></span>
        </div>
      <?php endforeach; ?>
      <?php foreach ($lowStockList as $m): ?>
        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 flex justify-between items-center">
          <div><p class="text-sm font-bold text-amber-900"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></p><p class="text-xs text-amber-700">Only <b><?= (int)$m['quantity'] ?></b> units left</p></div>
          <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full bg-amber-800 text-white">LOW</span>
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
grad.addColorStop(0, 'rgba(14, 126, 117, 0.22)'); grad.addColorStop(1, 'rgba(14, 126, 117, 0.0)');

new Chart(ctx, {
  type: 'line',
  data: {
    labels: <?= json_encode($chartLabels) ?>,
    datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($chartValues) ?>, borderColor: '#0e7e75', backgroundColor: grad, borderWidth: 3, pointBackgroundColor: '#fff', pointBorderColor: '#0e7e75', pointBorderWidth: 2.5, pointRadius: 5, fill: true, tension: 0.4 }]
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
    datasets: [{ label: 'Stock', data: <?= json_encode($medicineQuantities) ?>, backgroundColor: '#0e7e75', borderRadius: 6, barThickness: 16 }]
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
