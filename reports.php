<?php
require_once 'config.php';
requireAdmin();
$pharmacy = getPharmacySettings($pdo);

$dateInput = $_GET['date'] ?? '';
if (!is_string($dateInput)) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please select a valid report date.'];
    header('Location: reports.php'); exit;
}
$reportDate = trim($dateInput);
$reportDateValue = null;
if ($reportDate !== '') {
    $reportDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $reportDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if ($reportDateValue === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $reportDateValue->format('Y-m-d') !== $reportDate) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please select a valid report date.'];
        header('Location: reports.php'); exit;
    }
}
$dateStart = $reportDateValue ? $reportDateValue->format('Y-m-d 00:00:00') : '';
$dateEnd = $reportDateValue ? $reportDateValue->modify('+1 day')->format('Y-m-d 00:00:00') : '';

$periodInput = $_GET['period'] ?? 'today';
$period = is_string($periodInput) ? $periodInput : 'today';
$periodSelection = $period;

$whereSql = "1=1";
$retWhereSql = "1=1";
$txnWhereSql = "1=1";
$purWhereSql = "1=1";
$whereParams = [];
$retWhereParams = [];
$periodLabel = "All Time";
$periodShort = "ALL TIME";

if ($period === 'today') {
    $whereSql = "DATE(s.created_at) = CURDATE()";
    $retWhereSql = "DATE(created_at) = CURDATE()";
    $txnWhereSql = "DATE(created_at) = CURDATE()";
    $purWhereSql = "DATE(created_at) = CURDATE()";
    $periodLabel = "Today (" . date('d M Y') . ")";
    $periodShort = "TODAY";
} elseif ($period === '7days') {
    $whereSql = "s.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
    $retWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
    $txnWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
    $purWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
    $periodLabel = "Last 7 Days";
    $periodShort = "7 DAYS";
} elseif ($period === '30days') {
    $whereSql = "s.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
    $retWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
    $txnWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
    $purWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
    $periodLabel = "Last 30 Days";
    $periodShort = "30 DAYS";
} elseif ($period === 'month') {
    $monthStart = date('Y-m-01 00:00:00');
    $whereSql = "s.created_at >= '$monthStart'";
    $retWhereSql = "created_at >= '$monthStart'";
    $txnWhereSql = "created_at >= '$monthStart'";
    $purWhereSql = "created_at >= '$monthStart'";
    $periodLabel = "This Month (" . date('M Y') . ")";
    $periodShort = "THIS MONTH";
} elseif ($period === 'year') {
    $whereSql = "s.created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
    $retWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
    $txnWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
    $purWhereSql = "created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
    $periodLabel = "Last 1 Year";
    $periodShort = "1 YEAR";
}

if ($reportDateValue) {
    $period = 'custom';
    $periodSelection = 'custom';
    $whereSql = 's.created_at >= ? AND s.created_at < ?';
    $retWhereSql = 'sale_id IN (SELECT id FROM sales WHERE created_at >= ? AND created_at < ?)';
    $txnWhereSql = 'created_at >= ? AND created_at < ?';
    $purWhereSql = 'created_at >= ? AND created_at < ?';
    $whereParams = [$dateStart, $dateEnd];
    $retWhereParams = $whereParams;
    $periodLabel = 'Sales on ' . $reportDateValue->format('d M Y');
    $periodShort = strtoupper($reportDateValue->format('d M Y'));
}

$runReportQuery = static function (string $sql, array $params = []) use ($pdo) {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
};

// Export Filtered Report to Excel (.csv)
if (isset($_GET['export']) && $_GET['export'] === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    $filenamePeriod = $reportDate !== '' ? $reportDate : preg_replace('/[^A-Za-z0-9_-]/', '_', $period);
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '_', $pharmacy['pharmacy_name']) . '_Report_' . $filenamePeriod . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $safeCsvText = static function ($value): string {
        $value = (string)$value;
        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) ? "'" . $value : $value;
    };
    fputcsv($out, [$safeCsvText($pharmacy['pharmacy_name']) . ' - Financial Report (' . $periodLabel . ')']);
    fputcsv($out, ['Phone: ' . $safeCsvText($pharmacy['phone']), 'Address: ' . $safeCsvText($pharmacy['address']), 'Generated: ' . date('d M Y h:i A')]);
    fputcsv($out, []);

    $rows = $runReportQuery("
        SELECT s.invoice_no, s.created_at, s.customer_name,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (Qty: ', si.quantity, ')') SEPARATOR ' | ') FROM sale_items si WHERE si.sale_id = s.id), 'N/A'),
               s.subtotal, s.discount, s.tax_amount, s.total_amount, s.paid_amount, s.udhar_amount, s.payment_method, s.sold_by
        FROM sales s WHERE $whereSql ORDER BY s.id DESC
    ", $whereParams)->fetchAll(PDO::FETCH_NUM);
    $exportTotal = array_sum(array_map(static fn(array $row): float => (float)$row[7], $rows));
    fputcsv($out, ['Invoices', count($rows), 'Total Sales (PKR)', number_format($exportTotal, 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['Invoice No', 'Date & Time', 'Customer Name', 'Medicines & Quantities', 'Subtotal (PKR)', 'Discount (PKR)', 'Tax (PKR)', 'Total Bill (PKR)', 'Paid (PKR)', 'Udhar (PKR)', 'Payment Method', 'Cashier']);
    foreach ($rows as $r) {
        foreach ([0, 2, 3, 10, 11] as $textColumn) {
            $r[$textColumn] = $safeCsvText($r[$textColumn]);
        }
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Financial Reports';

// Period Metrics matching Reference Image 1
$reportSales = $runReportQuery("
    SELECT s.*, COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (', si.quantity, ')') SEPARATOR ', ') FROM sale_items si WHERE si.sale_id = s.id), 'N/A') as med_list
    FROM sales s WHERE $whereSql ORDER BY s.id DESC
", $whereParams)->fetchAll();

$periodTotal = (float)array_sum(array_column($reportSales, 'total_amount'));
$periodPaid = (float)array_sum(array_map(static fn($r) => (float)($r['paid_amount'] ?? $r['total_amount']), $reportSales));
$periodDiscounts = (float)array_sum(array_column($reportSales, 'discount'));

$periodCogs = (float)$runReportQuery("
    SELECT COALESCE(SUM(si.quantity * CASE WHEN si.unit_cost > 0 THEN si.unit_cost ELSE COALESCE(m.cost_price, 0) END), 0)
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    LEFT JOIN medicines m ON m.id = si.medicine_id
    WHERE $whereSql
", $whereParams)->fetchColumn();

$retRow = $runReportQuery("SELECT COALESCE(SUM(refund_amount), 0) AS amt, COALESCE(SUM(quantity), 0) AS qty FROM sales_returns WHERE $retWhereSql", $retWhereParams)->fetch();
$periodReturns = (float)($retRow['amt'] ?? 0);
$periodReturnUnits = (int)($retRow['qty'] ?? 0);

$periodVasooli = (float)$runReportQuery("SELECT COALESCE(SUM(amount), 0) FROM udhar_transactions WHERE txn_type = 'Payment' AND $txnWhereSql", $whereParams)->fetchColumn();
$periodSupplierPaid = (float)$runReportQuery("SELECT COALESCE(SUM(paid_amount), 0) FROM purchases WHERE entry_type = 'Purchase' AND $purWhereSql", $whereParams)->fetchColumn();
$netSales = max(0, $periodTotal - $periodReturns);
$grossProfitBeforeRet = $periodTotal - $periodCogs;
$netProfit = $netSales - $periodCogs;
$marginPct = $netSales > 0 ? round(($netProfit / $netSales) * 100, 1) : 0;

$totalCustomerUdhar = (float)$pdo->query("SELECT COALESCE(SUM(udhar_balance), 0) FROM customers WHERE udhar_balance > 0")->fetchColumn();
$totalSupplierPayables = (float)$pdo->query("SELECT COALESCE(SUM(balance), 0) FROM suppliers WHERE balance > 0")->fetchColumn();

$payBreakdown = $runReportQuery("SELECT payment_method, COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as total FROM sales s WHERE $whereSql GROUP BY payment_method", $whereParams)->fetchAll();
$topMedicines = $runReportQuery("
    SELECT si.medicine_name, SUM(si.quantity) as qty_sold, SUM(si.total_price) as rev
    FROM sale_items si JOIN sales s ON s.id = si.sale_id
    WHERE $whereSql GROUP BY si.medicine_name ORDER BY qty_sold DESC LIMIT 6
", $whereParams)->fetchAll();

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

$allMedicines = $pdo->query("SELECT * FROM medicines ORDER BY name ASC")->fetchAll();
include 'includes/layout_top.php';
?>

<!-- Formal Print Header -->
<div class="hidden print:block text-center border-b-2 border-slate-800 pb-4 mb-6">
  <h1 class="text-2xl font-extrabold"><?= e($pharmacy['pharmacy_name']) ?></h1>
  <p class="text-xs"><?= e($pharmacy['address']) ?> | Phone: <?= e($pharmacy['phone']) ?> | Lic: <?= e($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?></p>
  <p class="text-sm font-bold mt-2">Financial Report: <?= e($periodLabel) ?> &bull; Printed: <?= date('d M Y, h:i A') ?></p>
</div>

<!-- Top Financial Reports Bar + Period Pills -->
<div class="no-print animate-fade-up flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4 mb-6">
  <div>
    <h1 class="text-2xl font-bold text-slate-900">Financial Reports</h1>
    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500 mt-0.5"><?= e($periodShort) ?> OVERVIEW</p>
  </div>

  <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto justify-start xl:justify-end">
    <div class="inline-flex flex-wrap items-center gap-1 bg-white border border-[#CBD5E1] rounded-full p-1">
      <?php
      $pillPeriods = [
          'today' => 'TODAY', '7days' => '7 DAYS', '30days' => '30 DAYS',
          'month' => 'THIS MONTH', 'year' => '1 YEAR', 'all' => 'ALL TIME'
      ];
      foreach ($pillPeriods as $key => $label):
          $isActive = ($period === $key);
      ?>
        <a href="reports.php?period=<?= $key ?>" class="px-3.5 py-1.5 rounded-full text-[11px] font-bold transition <?= $isActive ? 'bg-[#4F46E5] text-white' : 'text-slate-600 hover:bg-[#EEF2FF] hover:text-[#3730A3]' ?>"><?= $label ?></a>
      <?php endforeach; ?>
      <button type="button" onclick="document.getElementById('customDateBox').classList.toggle('hidden')" class="px-3.5 py-1.5 rounded-full text-[11px] font-bold transition <?= $period === 'custom' ? 'bg-[#4F46E5] text-white' : 'text-slate-600 hover:bg-[#EEF2FF] hover:text-[#3730A3]' ?>">CUSTOM</button>
    </div>

    <button type="button" onclick="window.print()" class="bg-[#0E7490] hover:bg-[#155E75] text-white px-4 py-2.5 rounded-full text-xs font-bold transition">
      <i class="fa-solid fa-print mr-1.5"></i> Print / Save PDF
    </button>
    <a href="reports.php?export=1&amp;period=<?= e($periodSelection) ?><?= $reportDate !== '' ? '&amp;date=' . urlencode($reportDate) : '' ?>" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-4 py-2.5 rounded-full text-xs font-bold transition">
      <i class="fa-solid fa-file-excel mr-1.5"></i> Excel
    </a>
  </div>
</div>

<!-- Custom Date Picker Drawer -->
<form method="GET" id="customDateBox" class="no-print <?= $reportDate !== '' ? '' : 'hidden' ?> bg-white p-4 rounded-2xl border border-[#CBD5E1] mb-5 flex flex-wrap items-end gap-3">
  <div>
    <label for="reportDate" class="block text-xs font-bold text-slate-500 mb-1">Select Exact Date</label>
    <input type="date" name="date" id="reportDate" value="<?= e($reportDate) ?>" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-xs">
  </div>
  <button type="submit" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-4 py-2 rounded-full text-xs font-bold">Apply Date</button>
  <?php if ($reportDate !== ''): ?><a href="reports.php?period=today" class="bg-[#F1F5F9] text-slate-700 px-4 py-2 rounded-full text-xs font-bold">Reset</a><?php endif; ?>
</form>

<!-- Financial metric cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
  <div class="animate-fade-up box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4" style="border-top-color: #4f46e5;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#3730A3]">SALES (<?= e($periodShort) ?>)</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodTotal, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2"><?= count($reportSales) ?> INVOICES BILLED</p>
  </div>

  <div class="animate-fade-up delay-1 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4" style="border-top-color: #059669;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#065F46]">CASH / PAID RECEIVED</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodPaid, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2">COLLECTED AT COUNTER</p>
  </div>

  <div class="animate-fade-up delay-1 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4" style="border-top-color: #e11d48;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#9F1239]">COST OF GOODS (COGS)</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodCogs, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2">PURCHASE LANDED COST</p>
  </div>

  <a href="#closingBreakdown" class="animate-fade-up delay-2 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4 block" style="border-top-color: #0e7490;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#155E75]">RECOVERED (VASOOLI)</p>
    <h3 class="text-2xl font-bold text-[#0E7490] font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodVasooli, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2">CLICK TO VIEW BREAKDOWN</p>
  </a>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
  <a href="sales.php" class="animate-fade-up delay-1 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4 block" style="border-top-color: #b45309;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#92400E]">RETURNED PRODUCTS</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums"><?= $periodReturnUnits ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2">Rs. <?= number_format($periodReturns, 0) ?> REFUNDED (VIEW)</p>
  </a>

  <a href="sales.php" class="animate-fade-up delay-2 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4 block" style="border-top-color: #7c3aed;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#5B21B6]">DISCOUNTS GIVEN</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodDiscounts, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2"><?= e($periodShort) ?> BILLING DISCOUNTS</p>
  </a>

  <a href="purchases.php" class="animate-fade-up delay-2 box-hover bg-white p-5 rounded-2xl border border-[#CBD5E1] border-t-4 block" style="border-top-color: #b45309;">
    <p class="text-[11px] font-bold uppercase tracking-wider text-[#92400E]">PAID TO SUPPLIERS</p>
    <h3 class="text-2xl font-bold text-slate-900 font-mono mt-1.5 counter tabular-nums">Rs. <?= number_format($periodSupplierPaid, 0) ?></h3>
    <p class="text-[10px] font-bold uppercase text-slate-400 mt-2">TOTAL PAYMENTS TO DEALERS</p>
  </a>

</div>

<!-- 3-Column Hero Section: Net Profit Card + Period Performance + Receivables/Payables -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">
  <!-- Solid Emerald Net Profit Hero Card -->
  <div class="animate-fade-up profit-hero-card rounded-2xl p-6 text-white flex flex-col justify-between border border-emerald-700" style="background: linear-gradient(145deg, #065f46 0%, #059669 100%);">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-[#D1FAE5]">NET PROFIT (<?= e($periodShort) ?>)</p>
      <h2 class="text-4xl font-bold mt-2 font-mono counter tabular-nums">Rs. <?= number_format($netProfit, 0) ?></h2>
      <p class="text-[11px] text-[#D1FAE5] mt-1 uppercase tracking-wide">AFTER DEDUCTING COGS &amp; RETURNS (MARGIN: <?= $marginPct ?>%)</p>
    </div>
    <div class="mt-6 pt-4 border-t border-white/20 space-y-2 text-xs">
      <div class="flex justify-between"><span>Gross Profit (Before Returns)</span><b class="font-mono tabular-nums">Rs. <?= number_format($grossProfitBeforeRet, 0) ?></b></div>
      <div class="flex justify-between"><span>Sales Returns</span>      <b class="text-rose-100 font-mono tabular-nums">- Rs. <?= number_format($periodReturns, 0) ?></b></div>
      <div class="flex justify-between"><span>Discounts Given</span>      <b class="text-rose-100 font-mono tabular-nums">- Rs. <?= number_format($periodDiscounts, 0) ?></b></div>
    </div>
  </div>

  <!-- Middle Performance Breakdown Card -->
  <div class="animate-fade-up delay-1 box-indigo box-hover bg-white rounded-2xl p-6 flex flex-col justify-between">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-4"><?= e($periodShort) ?> PERFORMANCE</p>
      <div class="space-y-3 text-sm">
        <div class="flex justify-between items-center border-b border-slate-100 pb-2">
          <span class="text-slate-600">Gross Sales</span>
          <b class="text-slate-900 font-mono tabular-nums">Rs. <?= number_format($periodTotal, 0) ?></b>
        </div>
        <div class="flex justify-between items-center border-b border-slate-100 pb-2">
          <span class="text-slate-600">Cost of Goods (COGS)</span>
          <b class="text-[#E11D48] font-mono tabular-nums">- Rs. <?= number_format($periodCogs, 0) ?></b>
        </div>
        <div class="flex justify-between items-center border-b border-slate-100 pb-2">
          <span class="text-slate-600">Returns / Refunds</span>
          <b class="text-[#E11D48] font-mono tabular-nums">- Rs. <?= number_format($periodReturns, 0) ?></b>
        </div>
        <div class="flex justify-between items-center pt-1 text-base font-bold">
          <span class="text-slate-900">Net Profit</span>
          <span class="font-mono tabular-nums <?= $netProfit >= 0 ? 'text-[#059669]' : 'text-[#E11D48]' ?>">Rs. <?= number_format($netProfit, 0) ?></span>
        </div>
      </div>
    </div>
    <a href="sales.php" class="mt-4 inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-[#4F46E5] hover:underline">
      VIEW TRANSACTIONS <i class="fa-solid fa-arrow-right"></i>
    </a>
  </div>

  <!-- Right Stacked Receivables & Payables Cards -->
  <div class="flex flex-col gap-4 justify-between">
    <a href="customers.php?filter=udhar" class="animate-fade-up delay-2 box-rose box-hover bg-white rounded-2xl p-5 flex-1 flex flex-col justify-center">
      <div class="flex items-center gap-3 mb-2">
        <span class="w-9 h-9 rounded-xl bg-[#FFE4E6] text-[#9F1239] flex items-center justify-center"><i class="fa-solid fa-user-minus"></i></span>
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">CUSTOMER RECEIVABLES (UDHAR)</span>
      </div>
      <h3 class="text-3xl font-bold text-[#E11D48] font-mono counter tabular-nums">Rs. <?= number_format($totalCustomerUdhar, 0) ?></h3>
    </a>

    <a href="purchases.php" class="animate-fade-up delay-3 box-amber box-hover bg-white rounded-2xl p-5 flex-1 flex flex-col justify-center">
      <div class="flex items-center gap-3 mb-2">
        <span class="w-9 h-9 rounded-xl bg-[#FEF3C7] text-[#92400E] flex items-center justify-center"><i class="fa-solid fa-truck"></i></span>
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">DEALER / SUPPLIER PAYABLES</span>
      </div>
      <h3 class="text-3xl font-bold text-[#B45309] font-mono counter tabular-nums">Rs. <?= number_format($totalSupplierPayables, 0) ?></h3>
    </a>
  </div>
</div>

<!-- Closing Register & Top Medicines -->
<div id="closingBreakdown" class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <div class="box-indigo box-hover bg-white p-5 rounded-2xl">
    <h3 class="font-bold text-slate-900 mb-3"><i class="fa-solid fa-cash-register text-[#4F46E5] mr-1.5"></i> Closing Register by Payment Method (<?= e($periodLabel) ?>)</h3>
    <div class="space-y-2 text-sm">
      <?php foreach ($payBreakdown as $pb): ?>
        <div class="flex justify-between items-center p-3 rounded-xl bg-[#EEF2FF]/60 border border-[#C7D2FE]">
          <div><span class="font-bold text-slate-900"><?= e($pb['payment_method']) ?></span> <span class="text-xs text-slate-500">(<?= (int)$pb['cnt'] ?> bills)</span></div>
          <span class="font-mono font-bold text-[#3730A3] tabular-nums">Rs. <?= number_format((float)$pb['total'], 2) ?></span>
        </div>
      <?php endforeach; ?>
      <?php if (empty($payBreakdown)): ?><p class="text-xs text-slate-400">No transactions in this period.</p><?php endif; ?>
    </div>
  </div>
  <div class="box-amber box-hover bg-white p-5 rounded-2xl">
    <h3 class="font-bold text-slate-900 mb-3"><i class="fa-solid fa-fire text-[#B45309] mr-1.5"></i> Top Selling Medicines (<?= e($periodLabel) ?>)</h3>
    <div class="space-y-2 text-xs">
      <?php foreach ($topMedicines as $tm): ?>
        <div class="flex justify-between items-center p-2.5 rounded-xl bg-[#F8FAFC] border border-[#CBD5E1]">
          <span class="font-bold text-slate-900"><?= e($tm['medicine_name']) ?></span>
          <span><b class="font-mono"><?= (int)$tm['qty_sold'] ?></b> units &bull; <b class="text-[#059669] font-mono tabular-nums">Rs. <?= number_format((float)$tm['rev'], 0) ?></b></span>
        </div>
      <?php endforeach; ?>
      <?php if (empty($topMedicines)): ?><p class="text-xs text-slate-400">No medicine sales in this period.</p><?php endif; ?>
    </div>
  </div>
</div>

<!-- Graphs -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <div class="animate-fade-up delay-2 box-cyan bg-white p-5 rounded-2xl">
    <h3 class="font-bold text-slate-900 mb-3">Last 7 Days Sales (Bar Chart)</h3>
    <canvas id="chart7" height="140"></canvas>
  </div>
  <div class="animate-fade-up delay-3 box-violet bg-white p-5 rounded-2xl">
    <h3 class="font-bold text-slate-900 mb-3">Last 30 Days Sales Trend</h3>
    <canvas id="chart30" height="140"></canvas>
  </div>
</div>

<!-- Live Medicine Stock & Detail Finder -->
<div class="no-print animate-fade-up delay-3 bg-white p-6 rounded-2xl border border-[#CBD5E1] mb-6">
  <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">
    <div>
      <h3 class="font-bold text-slate-900 text-lg"><i class="fa-solid fa-magnifying-glass-plus text-[#0E7490] mr-1.5"></i> Quick Medicine Stock &amp; Expiry Checker</h3>
      <p class="text-xs text-slate-500">Search any medicine to check available quantity, manufacturer, batch &amp; expiry date</p>
    </div>
    <input type="text" id="medFinder" onkeyup="findMedicine()" placeholder="Type medicine name, formula, manufacturer or batch..."
      class="w-full sm:w-80 bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:bg-white focus:border-[#4F46E5]">
  </div>
  <div class="overflow-x-auto max-h-64 overflow-y-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-[#F1F5F9] text-slate-600 uppercase sticky top-0">
        <tr><th class="p-3">Medicine</th><th class="p-3">Formula / Co.</th><th class="p-3">Batch</th><th class="p-3">Expiry Date</th><th class="p-3">Available Qty</th><th class="p-3">Price</th></tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($allMedicines as $m): $exp = strtotime($m['expiry_date']) < time(); ?>
          <tr class="finder-row hover:bg-[#EEF2FF]/60">
            <td class="p-3 font-bold text-slate-900"><?= e($m['name']) ?></td>
            <td class="p-3 text-slate-500"><?= e($m['generic_name']) ?> <?= $m['manufacturer'] ? '(' . e($m['manufacturer']) . ')' : '' ?></td>
            <td class="p-3 font-mono"><?= e($m['batch_no']) ?></td>
            <td class="p-3 font-mono font-bold <?= $exp ? 'text-[#E11D48]' : 'text-slate-600' ?>"><?= e($m['expiry_date']) ?></td>
            <td class="p-3"><span class="px-2.5 py-0.5 rounded-full font-mono font-bold <?= $m['quantity'] == 0 ? 'bg-[#FFE4E6] text-[#9F1239]' : ($m['quantity'] < 15 ? 'bg-[#FEF3C7] text-[#92400E]' : 'bg-[#D1FAE5] text-[#065F46]') ?>"><?= (int)$m['quantity'] ?> units</span></td>
            <td class="p-3 font-mono font-bold tabular-nums">Rs. <?= number_format((float)$m['selling_price'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Detailed Report Table -->
<div class="animate-fade-up delay-4 bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden">
  <div class="p-5 border-b border-slate-200 flex justify-between items-center">
    <h3 class="font-bold text-slate-900">Detailed Report: <?= e($periodLabel) ?></h3>
    <span class="text-sm font-mono font-bold text-[#4F46E5] tabular-nums">Period Total: Rs. <?= number_format($periodTotal, 2) ?></span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-[#F1F5F9] text-slate-600 uppercase">
        <tr><th class="p-3">Invoice</th><th class="p-3">Date</th><th class="p-3">Customer</th><th class="p-3">Medicines (Qty)</th><th class="p-3">Method</th><th class="p-3 text-right">Amount</th></tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($reportSales as $r): ?>
          <tr>
            <td class="p-3 font-mono font-bold text-[#4F46E5]"><?= e($r['invoice_no']) ?></td>
            <td class="p-3 text-slate-500 font-mono"><?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></td>
            <td class="p-3 font-semibold"><?= e($r['customer_name']) ?></td>
            <td class="p-3 text-slate-600"><?= e($r['med_list']) ?></td>
            <td class="p-3"><?= e($r['payment_method']) ?></td>
            <td class="p-3 text-right font-mono font-bold tabular-nums">Rs. <?= number_format((float)$r['total_amount'], 2) ?></td>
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
  data: { labels: <?= json_encode($labels7) ?>, datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($vals7) ?>, backgroundColor: '#0e7490', borderRadius: 8 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('chart30'), {
  type: 'line',
  data: { labels: <?= json_encode($labels30) ?>, datasets: [{ label: 'Sales (PKR)', data: <?= json_encode($vals30) ?>, borderColor: '#4f46e5', backgroundColor: 'rgba(79,70,229,0.15)', fill: true, tension: 0.35, pointRadius: 2 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
</script>

<?php include 'includes/layout_bottom.php'; ?>
