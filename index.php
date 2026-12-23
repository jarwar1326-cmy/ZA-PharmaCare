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
  .dashboard-hero {
    background: linear-gradient(135deg, #1e1b4b 0%, #3730a3 55%, #4f46e5 100%);
    border: 1px solid #3730a3;
    border-radius: 16px;
  }
  .dashboard-stat-card {
    position: relative;
    display: flex;
    min-height: 152px;
    flex-direction: column;
    overflow: hidden;
    padding: 18px 20px;
    border: 1px solid var(--theme-outline);
    border-top-width: 3px;
    border-radius: 16px;
    background: var(--theme-surface);
    color: var(--theme-on-surface);
    transition: transform 180ms ease-out, background-color 180ms ease-out, border-color 180ms ease-out, box-shadow 180ms ease-out;
  }
  .dashboard-stat-card:hover,
  .dashboard-stat-card:focus-within {
    transform: translateY(-3px);
    background-color: var(--dashboard-stat-hover-bg);
    border-color: var(--dashboard-stat-hover-border);
    box-shadow: 0 8px 18px rgba(15, 23, 42, .08);
  }
  .dashboard-stat-sales {
    --dashboard-stat-hover-bg: #eef2ff;
    --dashboard-stat-hover-border: #818cf8;
    border-top-color: #4f46e5;
  }
  .dashboard-stat-udhar {
    --dashboard-stat-hover-bg: #fff1f2;
    --dashboard-stat-hover-border: #fb7185;
    border-top-color: #e11d48;
  }
  .dashboard-stat-stock {
    --dashboard-stat-hover-bg: #fffbeb;
    --dashboard-stat-hover-border: #f59e0b;
    border-top-color: #b45309;
  }
  .dashboard-stat-catalog {
    --dashboard-stat-hover-bg: #ecfeff;
    --dashboard-stat-hover-border: #22d3ee;
    border-top-color: #0e7490;
  }
  .dashboard-stat-expiry {
    --dashboard-stat-hover-bg: #faf5ff;
    --dashboard-stat-hover-border: #a78bfa;
    border-top-color: #7c3aed;
  }

  html.dark-theme .dashboard-stat-card:hover,
  html.dark-theme .dashboard-stat-card:focus-within {
    box-shadow: 0 8px 18px rgba(0, 0, 0, .2);
  }
  html.dark-theme .dashboard-stat-sales { --dashboard-stat-hover-bg: rgba(79, 70, 229, .18); }
  html.dark-theme .dashboard-stat-udhar { --dashboard-stat-hover-bg: rgba(225, 29, 72, .18); }
  html.dark-theme .dashboard-stat-stock { --dashboard-stat-hover-bg: rgba(180, 83, 9, .2); }
  html.dark-theme .dashboard-stat-catalog { --dashboard-stat-hover-bg: rgba(14, 116, 144, .2); }
  html.dark-theme .dashboard-stat-expiry { --dashboard-stat-hover-bg: rgba(124, 58, 237, .18); }

  .dashboard-stat-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
  }
  .dashboard-stat-title {
    color: var(--theme-muted);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .08em;
    line-height: 1.3;
    text-transform: uppercase;
  }
  .dashboard-stat-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 12px;
    font-size: 16px;
    flex-shrink: 0;
  }
  .dashboard-stat-sales .dashboard-stat-icon { background: #eef2ff; color: #3730a3; }
  .dashboard-stat-udhar .dashboard-stat-icon { background: #ffe4e6; color: #9f1239; }
  .dashboard-stat-stock .dashboard-stat-icon { background: #fef3c7; color: #92400e; }
  .dashboard-stat-catalog .dashboard-stat-icon { background: #cffafe; color: #155e75; }
  .dashboard-stat-expiry .dashboard-stat-icon { background: #f3e8ff; color: #5b21b6; }

  html.dark-theme .dashboard-stat-sales .dashboard-stat-icon { background: rgba(79,70,229,.22); color: #a5b4fc; }
  html.dark-theme .dashboard-stat-udhar .dashboard-stat-icon { background: rgba(225,29,72,.22); color: #fda4af; }
  html.dark-theme .dashboard-stat-stock .dashboard-stat-icon { background: rgba(180,83,9,.24); color: #fcd34d; }
  html.dark-theme .dashboard-stat-catalog .dashboard-stat-icon { background: rgba(14,116,144,.24); color: #67e8f9; }
  html.dark-theme .dashboard-stat-expiry .dashboard-stat-icon { background: rgba(124,58,237,.22); color: #ddd6fe; }

  .dashboard-stat-value {
    margin-top: 10px;
    font-family: 'Outfit', 'Segoe UI Variable Display', 'Segoe UI', sans-serif;
    font-size: clamp(24px, 2vw, 28px);
    font-weight: 700;
    letter-spacing: -.02em;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
  }
  .dashboard-stat-sales .dashboard-stat-value { color: #3730a3; }
  .dashboard-stat-udhar .dashboard-stat-value { color: #9f1239; }
  .dashboard-stat-stock .dashboard-stat-value { color: #92400e; }
  .dashboard-stat-catalog .dashboard-stat-value { color: #155e75; }
  .dashboard-stat-expiry .dashboard-stat-value { color: #5b21b6; }

  html.dark-theme .dashboard-stat-sales .dashboard-stat-value { color: #a5b4fc; }
  html.dark-theme .dashboard-stat-udhar .dashboard-stat-value { color: #fda4af; }
  html.dark-theme .dashboard-stat-stock .dashboard-stat-value { color: #fcd34d; }
  html.dark-theme .dashboard-stat-catalog .dashboard-stat-value { color: #67e8f9; }
  html.dark-theme .dashboard-stat-expiry .dashboard-stat-value { color: #ddd6fe; }

  .dashboard-stat-footer {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: auto;
    padding-top: 12px;
    color: var(--theme-muted);
    font-size: 11px;
    font-weight: 600;
    line-height: 1.4;
  }
  .dashboard-stat-footer a {
    color: var(--theme-primary);
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
  }
  .dashboard-quick-action {
    display: inline-flex;
    align-items: center;
    min-height: 42px;
    border-radius: 9999px;
    padding: 0 20px;
    font-size: 13px;
    font-weight: 700;
    transition: transform 120ms ease-out, background-color 120ms ease-out;
  }
  .dashboard-quick-action-primary {
    background: #ffffff;
    color: #1e1b4b !important;
    border: 1px solid #e0e7ff;
  }
  .dashboard-quick-action-primary:hover {
    background: #eef2ff;
    transform: translateY(-1px);
  }
  .dashboard-quick-action-secondary {
    background: rgba(255, 255, 255, 0.14);
    color: #ffffff !important;
    border: 1px solid rgba(224, 231, 255, 0.35);
  }
  .dashboard-quick-action-secondary:hover {
    background: rgba(255, 255, 255, 0.24);
    transform: translateY(-1px);
  }
</style>

<div class="animate-fade-up dashboard-hero p-6 md:p-7 text-white mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
  <div>
    <span class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-widest text-[#C7D2FE]">
      <span class="w-2 h-2 rounded-full bg-[#34D399]"></span>
      Welcome back, <?= e($_SESSION['user_name']) ?>
    </span>
    <h3 class="text-2xl font-bold mt-1.5 text-white"><?= e($pharmacy['pharmacy_name']) ?> Control Center</h3>
    <p class="text-[#E0E7FF] text-sm mt-1">Track live sales, gross profit, customer credit, chronic refills &amp; expiry warnings.</p>
  </div>
  <div class="flex flex-wrap gap-2.5">
    <?php if (isAdmin() || isPosManager()): ?>
    <a href="pos.php" class="dashboard-quick-action dashboard-quick-action-primary">
      <i class="fa-solid fa-cash-register mr-2"></i> Open POS
    </a>
    <?php endif; ?>
    <?php if (isAdmin() || isInventoryManager()): ?>
    <a href="inventory.php" class="dashboard-quick-action dashboard-quick-action-secondary">
      <i class="fa-solid fa-pills mr-2"></i> Manage Inventory
    </a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($dashboardUpdateStatus['ok']) && !empty($dashboardUpdateStatus['available'])): ?>
<div class="mb-6 flex flex-col gap-3 rounded-2xl border border-[#C7D2FE] bg-[#EEF2FF] p-4 text-[#1E1B4B] sm:flex-row sm:items-center sm:justify-between">
  <div>
    <p class="font-bold"><i class="fa-solid fa-cloud-arrow-down mr-2 text-[#4F46E5]" aria-hidden="true"></i>Software update available: version <?= e($dashboardUpdateStatus['latest_version']) ?></p>
    <p class="mt-1 text-sm text-[#3730A3]"><?= e($dashboardUpdateStatus['release_name']) ?> is ready to install from System Updates.</p>
  </div>
  <a href="settings.php?tab=updates" class="inline-flex min-h-10 items-center justify-center rounded-full bg-[#4F46E5] px-5 py-2 text-xs font-bold text-white transition hover:bg-[#3730A3]">Review Update</a>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 mb-6">
  <div class="animate-fade-up dashboard-stat-card dashboard-stat-sales">
    <div class="dashboard-stat-head">
      <p class="dashboard-stat-title">Today's Sales</p>
      <span class="dashboard-stat-icon" aria-hidden="true"><i class="fa-solid fa-sack-dollar"></i></span>
    </div>
    <h3 class="dashboard-stat-value">Rs. <span class="counter" data-target="<?= (int)$todaySales ?>">0</span></h3>
    <p class="dashboard-stat-footer">
      <span class="inline-flex items-center gap-1 rounded-full bg-[#D1FAE5] text-[#065F46] px-2 py-0.5 text-[10px] font-bold">Profit: Rs. <?= number_format($todayProfit, 0) ?></span>
      <span class="truncate">Total: Rs. <?= number_format($totalRevenue, 0) ?></span>
    </p>
  </div>

  <?php if (isAdmin()): ?>
  <a href="customers.php?filter=udhar" class="animate-fade-up delay-1 dashboard-stat-card dashboard-stat-udhar">
    <div class="dashboard-stat-head">
      <p class="dashboard-stat-title">Customer Udhar</p>
      <span class="dashboard-stat-icon" aria-hidden="true"><i class="fa-solid fa-hand-holding-dollar"></i></span>
    </div>
    <h3 class="dashboard-stat-value">Rs. <span class="counter" data-target="<?= (int)round($totalUdhar) ?>">0</span></h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-arrow-right text-[#E11D48]" aria-hidden="true"></i><span><?= $udharCustomersCount ?> customer(s) &bull; Open Khata</span></p>
  </a>
  <?php endif; ?>

  <div class="animate-fade-up delay-2 dashboard-stat-card dashboard-stat-stock">
    <div class="dashboard-stat-head">
      <p class="dashboard-stat-title">Low Stock (&lt;Min)</p>
      <span class="dashboard-stat-icon" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
    </div>
    <h3 class="dashboard-stat-value counter" data-target="<?= count($lowStockList) ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-boxes-stacked text-[#B45309]" aria-hidden="true"></i><span><?= (int)$totalMeds ?> items
      <?php if (isAdmin()): ?>&bull; <a href="purchases.php">Restock PO</a>
      <?php elseif (isInventoryManager()): ?>&bull; <a href="inventory.php">Inventory</a><?php endif; ?>
    </span></p>
  </div>

  <div class="animate-fade-up delay-3 dashboard-stat-card dashboard-stat-catalog">
    <div class="dashboard-stat-head">
      <p class="dashboard-stat-title">Medicine Catalog</p>
      <span class="dashboard-stat-icon" aria-hidden="true"><i class="fa-solid fa-capsules"></i></span>
    </div>
    <h3 class="dashboard-stat-value counter" data-target="<?= (int)$totalMeds ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-prescription-bottle-medical text-[#0E7490]" aria-hidden="true"></i><span>Medicine records</span></p>
  </div>

  <div class="animate-fade-up delay-3 dashboard-stat-card dashboard-stat-expiry">
    <div class="dashboard-stat-head">
      <p class="dashboard-stat-title">Expiry &amp; Refills</p>
      <span class="dashboard-stat-icon" aria-hidden="true"><i class="fa-solid fa-calendar-xmark"></i></span>
    </div>
    <h3 class="dashboard-stat-value counter" data-target="<?= count($expList) ?>">0</h3>
    <p class="dashboard-stat-footer"><i class="fa-solid fa-clock text-[#7C3AED]" aria-hidden="true"></i><span><?= $refillsDue ?> refills due (&le;7d)</span></p>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <div class="animate-fade-up delay-2 lg:col-span-2 box-indigo box-hover bg-white p-6 rounded-2xl">
    <h3 class="font-semibold text-slate-900 text-lg">7-Day Revenue Analytics</h3>
    <p class="text-xs text-slate-500 mb-4">Daily sales trend in PKR</p>
    <canvas id="salesChart" height="115"></canvas>
  </div>
  <div class="animate-fade-up delay-3 box-emerald box-hover bg-white p-6 rounded-2xl flex flex-col justify-between">
    <div><h3 class="font-semibold text-slate-900 text-lg">Stock by Category</h3><p class="text-xs text-slate-500 mb-4">Units distribution</p></div>
    <div class="max-w-[230px] mx-auto w-full"><canvas id="catChart"></canvas></div>
  </div>
  <div class="animate-fade-up delay-3 lg:col-span-3 box-cyan box-hover bg-white p-6 rounded-2xl">
    <div><h3 class="font-semibold text-slate-900 text-lg">Stock by Medicine</h3><p class="text-xs text-slate-500 mb-4">Hover over a medicine to see its total units</p></div>
    <div class="max-h-[420px] overflow-y-auto pr-1">
      <div style="height: <?= max(260, count($medicineStockData) * 30) ?>px"><canvas id="medicineStockChart"></canvas></div>
    </div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="animate-fade-up delay-3 box-amber box-hover bg-white p-6 rounded-2xl">
    <h3 class="font-semibold text-slate-900 text-lg mb-4">Critical Alerts</h3>
    <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
      <?php foreach ($expList as $m): $expired = strtotime($m['expiry_date']) < time(); ?>
        <div class="p-3 rounded-xl <?= $expired ? 'bg-[#FFE4E6] border border-rose-200' : 'bg-[#FEF3C7] border border-amber-200' ?> flex justify-between items-center gap-2">
          <div><p class="text-sm font-bold <?= $expired ? 'text-[#9F1239]' : 'text-[#92400E]' ?>"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></p><p class="text-xs text-slate-600">Batch: <span class="font-mono"><?= e($m['batch_no']) ?></span> &bull; Exp: <span class="font-mono"><?= e($m['expiry_date']) ?></span></p></div>
          <span class="text-[10px] font-bold px-2.5 py-1 rounded-full shrink-0 <?= $expired ? 'bg-[#E11D48] text-white' : 'bg-[#B45309] text-white' ?>"><?= $expired ? 'EXPIRED' : 'SOON' ?></span>
        </div>
      <?php endforeach; ?>
      <?php foreach ($lowStockList as $m): ?>
        <div class="p-3 rounded-xl bg-[#FEF3C7] border border-amber-200 flex justify-between items-center gap-2">
          <div><p class="text-sm font-bold text-[#92400E]"><?= e($m['name']) ?><?= !empty($m['strength']) ? ' (' . e($m['strength']) . ')' : '' ?></p><p class="text-xs text-[#92400E]">Only <b class="tabular-nums"><?= (int)$m['quantity'] ?></b> units left</p></div>
          <span class="text-[10px] font-bold px-2.5 py-1 rounded-full shrink-0 bg-[#B45309] text-white">LOW</span>
        </div>
      <?php endforeach; ?>
      <?php if (empty($expList) && empty($lowStockList)): ?><p class="text-slate-400 text-sm text-center py-8">All stock and expiry dates look healthy!</p><?php endif; ?>
    </div>
  </div>

  <div class="animate-fade-up delay-4 lg:col-span-2 box-violet box-hover bg-white p-6 rounded-2xl">
    <div class="flex justify-between items-center mb-4">
      <h3 class="font-semibold text-slate-900 text-lg">Recent Invoices</h3>
      <?php if (isAdmin()): ?><a href="sales.php" class="text-xs bg-[#EEF2FF] hover:bg-[#4F46E5] text-[#3730A3] hover:text-white px-3.5 py-1.5 rounded-full font-bold transition">View All <i class="fa-solid fa-arrow-right ml-1"></i></a><?php endif; ?>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-[#F1F5F9] text-slate-600 uppercase text-[11px] font-bold">
          <tr><th class="p-3">Invoice #</th><th class="p-3">Customer</th><th class="p-3">Method</th><th class="p-3">Date</th><th class="p-3 text-right">Amount</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($recentSales as $s): ?>
            <tr class="hover:bg-[#EEF2FF]/60 transition">
              <td class="p-3 font-mono font-bold text-[#4F46E5]"><?= e($s['invoice_no']) ?></td>
              <td class="p-3 font-medium text-slate-800"><?= e($s['customer_name']) ?></td>
              <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs bg-[#F1F5F9] text-slate-700 font-semibold"><?= e($s['payment_method']) ?></span></td>
              <td class="p-3 text-slate-500 text-xs font-mono"><?= date('d M, h:i A', strtotime($s['created_at'])) ?></td>
              <td class="p-3 text-right font-mono font-bold text-slate-900 tabular-nums">Rs. <?= number_format((float)$s['total_amount'], 2) ?></td>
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
grad.addColorStop(0, 'rgba(79, 70, 229, 0.22)'); grad.addColorStop(1, 'rgba(79, 70, 229, 0.0)');

new Chart(ctx, {
  type: 'line',
  data: {
    labels: <?= json_encode($chartLabels) ?>,
    datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($chartValues) ?>, borderColor: '#4f46e5', backgroundColor: grad, borderWidth: 3, pointBackgroundColor: '#fff', pointBorderColor: '#4f46e5', pointBorderWidth: 2.5, pointRadius: 5, fill: true, tension: 0.4 }]
  },
  options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' } }, x: { grid: { display: false } } } }
});

new Chart(document.getElementById('catChart'), {
  type: 'doughnut',
  data: { labels: <?= json_encode($categoryLabels) ?>, datasets: [{ data: <?= json_encode($categoryQuantities) ?>, backgroundColor: ['#4f46e5', '#0e7490', '#b45309', '#7c3aed', '#e11d48', '#059669'], borderWidth: 0, hoverOffset: 8 }] },
  options: { cutout: '68%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
});

new Chart(document.getElementById('medicineStockChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode($medicineLabels) ?>,
    datasets: [{ label: 'Stock', data: <?= json_encode($medicineQuantities) ?>, backgroundColor: '#0e7490', borderRadius: 6, barThickness: 16 }]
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
      x: { beginAtZero: true, title: { display: true, text: 'Units in stock' }, ticks: { precision: 0 }, grid: { color: '#e2e8f0' } },
      y: { grid: { display: false } }
    }
  }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>
