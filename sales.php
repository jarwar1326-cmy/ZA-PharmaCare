<?php
require_once 'config.php';
requireAdmin();
$pharmacy = getPharmacySettings($pdo);

function deleteSaleRecord($pdo, int $saleId): void {
    $items = $pdo->prepare("SELECT medicine_id, SUM(quantity) AS quantity FROM sale_items WHERE sale_id = ? GROUP BY medicine_id");
    $items->execute([$saleId]);
    $returns = $pdo->prepare("SELECT medicine_id, SUM(quantity) AS quantity FROM sales_returns WHERE sale_id = ? AND restocked = 1 GROUP BY medicine_id");
    $returns->execute([$saleId]);
    $restockedByMedicine = [];
    foreach ($returns->fetchAll() as $return) {
        $restockedByMedicine[(int)$return['medicine_id']] = (int)$return['quantity'];
    }
    foreach ($items->fetchAll() as $it) {
        $medId = (int)$it['medicine_id'];
        if ($medId <= 0) continue;
        $restoreQuantity = max(0, (int)$it['quantity'] - ($restockedByMedicine[$medId] ?? 0));
        if ($restoreQuantity > 0) {
            $pdo->prepare("UPDATE medicines SET quantity = quantity + ? WHERE id = ?")->execute([$restoreQuantity, $medId]);
        }
    }
    $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([$saleId]);
}

if (isset($_GET['ajax_id'])) {
    header('Content-Type: application/json');
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([(int)$_GET['ajax_id']]);
    $sale = $stmt->fetch();
    $itemsStmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
    $itemsStmt->execute([(int)$_GET['ajax_id']]);
    $sale['items'] = $itemsStmt->fetchAll();
    $retStmt = $pdo->prepare("SELECT * FROM sales_returns WHERE sale_id = ?");
    $retStmt->execute([(int)$_GET['ajax_id']]);
    $sale['returns'] = $retStmt->fetchAll();
    echo json_encode($sale);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!isAdmin()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Only Admin can modify or refund invoices!'];
        header("Location: sales.php"); exit;
    }

    if ($action === 'delete_sale') {
        $saleId = (int)$_POST['sale_id'];
        try {
            $pdo->beginTransaction();
            deleteSaleRecord($pdo, $saleId);
            $pdo->commit();

            syncPosExcel($pdo);
            syncSalesExcel($pdo);
            syncInventoryExcel($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Sale record deleted & stock restored!'];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Delete failed!'];
        }
    } elseif ($action === 'delete_selected') {
        $rawIds = $_POST['sale_ids'] ?? '';
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : explode(',', (string)$rawIds)), static fn($v) => $v > 0)));
        if (empty($ids)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Select at least one sale row to delete.'];
        } else {
            try {
                $pdo->beginTransaction();
                foreach ($ids as $sid) {
                    deleteSaleRecord($pdo, $sid);
                }
                $pdo->commit();
                syncPosExcel($pdo);
                syncSalesExcel($pdo);
                syncInventoryExcel($pdo);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => count($ids) . ' sale record(s) deleted & stock restored!'];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Bulk delete failed!'];
            }
        }
    } elseif ($action === 'return_sale') {
        $saleId = (int)$_POST['sale_id'];
        $medId = (int)$_POST['medicine_id'];
        $retQty = max(1, (int)$_POST['return_qty']);
        $restock = !empty($_POST['restock']) ? 1 : 0;
        $reason = trim($_POST['reason'] ?? 'Customer Return');

        try {
            $pdo->beginTransaction();
            $saleStmt = $pdo->prepare("SELECT invoice_no FROM sales WHERE id = ?");
            $saleStmt->execute([$saleId]);
            $invoiceNo = $saleStmt->fetchColumn();
            if (!$invoiceNo) throw new Exception("Invoice not found.");

            $itStmt = $pdo->prepare("SELECT medicine_id, MAX(medicine_name) AS medicine_name, SUM(quantity) AS quantity, MAX(unit_price) AS unit_price FROM sale_items WHERE sale_id = ? AND medicine_id = ? GROUP BY medicine_id");
            $itStmt->execute([$saleId, $medId]);
            $item = $itStmt->fetch();
            if (!$item) throw new Exception("Medicine not found on this invoice.");

            $prevStmt = $pdo->prepare("SELECT COALESCE(SUM(quantity),0) FROM sales_returns WHERE sale_id = ? AND medicine_id = ?");
            $prevStmt->execute([$saleId, $medId]);
            $alreadyReturned = (int)$prevStmt->fetchColumn();
            $maxReturnable = (int)$item['quantity'] - $alreadyReturned;
            if ($retQty > $maxReturnable) {
                throw new Exception("Only $maxReturnable unit(s) remaining returnable for {$item['medicine_name']}.");
            }

            $refundAmt = round((float)$item['unit_price'] * $retQty, 2);
            $pdo->prepare("INSERT INTO sales_returns (sale_id, invoice_no, medicine_id, medicine_name, quantity, refund_amount, reason, restocked, processed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$saleId, $invoiceNo, $medId, $item['medicine_name'], $retQty, $refundAmt, $reason, $restock, $_SESSION['user_name'] ?? 'Admin']);

            if ($restock === 1 && $medId > 0) {
                $stockUpdate = $pdo->prepare("UPDATE medicines SET quantity = quantity + ? WHERE id = ?");
                $stockUpdate->execute([$retQty, $medId]);
                if ($stockUpdate->rowCount() !== 1) {
                    throw new Exception("Medicine no longer exists in inventory; the return was not saved.");
                }
            }
            $pdo->commit();

            syncInventoryExcel($pdo);
            syncSalesExcel($pdo);
            $stockMessage = ($restock === 1 && $medId > 0) ? 'Stock restored to inventory.' : 'Marked as not restocked.';
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Returned $retQty x {$item['medicine_name']} (Rs. " . number_format($refundAmt, 2) . "). $stockMessage"];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
    }
    header("Location: sales.php"); exit;
}

$dateInput = $_GET['date'] ?? '';
if (!is_string($dateInput)) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please select a valid sales date.'];
    header('Location: sales.php'); exit;
}
$filterDate = trim($dateInput);
$filterDateValue = null;
if ($filterDate !== '') {
    $filterDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $filterDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if ($filterDateValue === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $filterDateValue->format('Y-m-d') !== $filterDate) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please select a valid sales date.'];
        header('Location: sales.php'); exit;
    }
}
$dateStart = $filterDateValue ? $filterDateValue->format('Y-m-d 00:00:00') : '';
$dateEnd = $filterDateValue ? $filterDateValue->modify('+1 day')->format('Y-m-d 00:00:00') : '';

$period = is_string($_GET['period'] ?? null) ? $_GET['period'] : '30days';
if (!in_array($period, ['today', '7days', '30days', 'all'], true)) {
    $period = '30days';
}

// Paid sales only (unpaid Udhar records stay exclusively on the Udhar/Customers page until collected)
$basePaidSql = 'COALESCE(s.udhar_amount, 0) = 0';
$whereSql = "WHERE $basePaidSql";
$queryParams = [];
$dateLabel = 'All Dates';
if ($filterDateValue) {
    $whereSql = "WHERE $basePaidSql AND s.created_at >= ? AND s.created_at < ?";
    $queryParams = [$dateStart, $dateEnd];
    $dateLabel = $filterDateValue->format('d M Y');
} elseif ($period === 'today') {
    $whereSql = "WHERE $basePaidSql AND DATE(s.created_at) = CURDATE()";
    $dateLabel = 'Today (' . date('d M Y') . ')';
} elseif ($period === '7days') {
    $whereSql = "WHERE $basePaidSql AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
    $dateLabel = 'Last 7 Days';
} elseif ($period === '30days') {
    $whereSql = "WHERE $basePaidSql AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
    $dateLabel = 'Last 30 Days';
}

if (($_GET['export'] ?? '') === 'excel') {
    $exportStmt = $pdo->prepare("
        SELECT s.invoice_no, s.created_at, s.customer_name, s.customer_phone,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(si.medicine_name, ' (Rs.', si.unit_price, ' x ', si.quantity, ')') SEPARATOR ' | ')
                         FROM sale_items si WHERE si.sale_id = s.id), 'N/A') AS medicines,
               COALESCE((SELECT SUM(sr.refund_amount) FROM sales_returns sr WHERE sr.sale_id = s.id), 0) AS refunded_total,
               s.total_amount - COALESCE((SELECT SUM(sr.refund_amount) FROM sales_returns sr WHERE sr.sale_id = s.id), 0) AS net_total,
               COALESCE((SELECT GROUP_CONCAT(CONCAT(sr.medicine_name, ' (Qty: ', sr.quantity, ')') SEPARATOR ' | ')
                         FROM sales_returns sr WHERE sr.sale_id = s.id), '') AS returns_detail,
               s.subtotal, s.discount, s.tax_amount, s.total_amount, s.payment_method, s.sold_by
        FROM sales s
        $whereSql
        ORDER BY s.created_at DESC, s.id DESC
    ");
    $exportStmt->execute($queryParams);
    $safeCsvText = static function ($value): string {
        $value = (string)$value;
        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) ? "'" . $value : $value;
    };
    $filenameDate = $filterDate !== '' ? $filterDate : $period;
    $pharmacyFilename = preg_replace('/[^A-Za-z0-9_-]/', '_', $pharmacy['pharmacy_name']);
    $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);
    $exportGrossTotal = array_sum(array_map(static fn($r) => (float)$r['total_amount'], $exportRows));
    $exportRefundTotal = array_sum(array_map(static fn($r) => (float)$r['refunded_total'], $exportRows));
    $exportNetTotal = array_sum(array_map(static fn($r) => (float)$r['net_total'], $exportRows));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $pharmacyFilename . '_Sales_' . $filenameDate . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$safeCsvText($pharmacy['pharmacy_name']) . ' - Sales History']);
    fputcsv($out, ['Period', $dateLabel, 'Generated', date('Y-m-d H:i:s')]);
    fputcsv($out, ['Invoices', count($exportRows), 'Gross Sales (PKR)', number_format($exportGrossTotal, 2, '.', ''), 'Refunds (PKR)', number_format($exportRefundTotal, 2, '.', ''), 'Net Sales (PKR)', number_format($exportNetTotal, 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['Invoice No', 'Date & Time', 'Customer Name', 'Customer Phone', 'Medicines & Unit Prices', 'Refunded (PKR)', 'Net Sales (PKR)', 'Returned Medicines', 'Subtotal (PKR)', 'Discount (PKR)', 'Tax (PKR)', 'Total Paid (PKR)', 'Payment Method', 'Cashier']);
    foreach ($exportRows as $row) {
        fputcsv($out, [
            $safeCsvText($row['invoice_no']), $row['created_at'],
            $safeCsvText($row['customer_name']), $safeCsvText($row['customer_phone']),
            $safeCsvText($row['medicines']), $row['refunded_total'], $row['net_total'],
            $safeCsvText($row['returns_detail']), $row['subtotal'], $row['discount'],
            $row['tax_amount'], $row['total_amount'],
            $safeCsvText($row['payment_method']), $safeCsvText($row['sold_by'])
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Sales History & Transaction Log';
$salesStmt = $pdo->prepare("SELECT s.* FROM sales s $whereSql ORDER BY s.created_at DESC, s.id DESC");
$salesStmt->execute($queryParams);
$sales = $salesStmt->fetchAll();

$salesGrossTotal = 0.0;
foreach ($sales as $sale) {
    $salesGrossTotal += (float)$sale['total_amount'];
}

$itemsWhere = str_replace('WHERE ', 'JOIN sales s ON s.id = si.sale_id LEFT JOIN medicines m ON m.id = si.medicine_id WHERE ', $whereSql);
$itemsStmt = $pdo->prepare("SELECT si.sale_id, si.medicine_id, si.medicine_name, si.quantity, si.unit_price, si.total_price, m.strength AS medicine_strength FROM sale_items si $itemsWhere");
$itemsStmt->execute($queryParams);
$itemsBySale = [];
foreach ($itemsStmt->fetchAll() as $it) {
    $rawName = trim((string)($it['medicine_name'] ?? ''));
    $strength = trim((string)($it['medicine_strength'] ?? ''));
    $displayName = $rawName;
    if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u', $rawName, $parts)) {
        $candidateName = trim($parts[1]);
        $candidateStrength = trim($parts[2]);
        if ($candidateName !== '' && ($strength !== '' || preg_match('/\d/i', $candidateStrength))) {
            $displayName = $candidateName;
            if ($strength === '') {
                $strength = $candidateStrength;
            }
        }
    } elseif ($strength === '') {
        $details = medicineDisplayDetails(['name' => $rawName, 'strength' => '']);
        $displayName = $details['name'];
        $strength = $details['strength'];
    }
    $it['display_name'] = $displayName;
    $it['display_strength'] = $strength;
    $itemsBySale[$it['sale_id']][] = $it;
}

$returnsWhere = str_replace('WHERE ', 'JOIN sales s ON s.id = sr.sale_id WHERE ', $whereSql);
$returnsStmt = $pdo->prepare("SELECT sr.sale_id, sr.medicine_id, sr.medicine_name, sr.quantity, sr.refund_amount, sr.reason, sr.restocked, sr.processed_by, sr.created_at FROM sales_returns sr $returnsWhere");
$returnsStmt->execute($queryParams);
$returnsBySale = [];
$returnQuantitiesBySale = [];
$refundTotalsBySale = [];
foreach ($returnsStmt->fetchAll() as $r) {
    $returnsBySale[$r['sale_id']][] = $r;
    $sid = (int)$r['sale_id'];
    $mid = (int)$r['medicine_id'];
    $returnQuantitiesBySale[$sid][$mid] = ($returnQuantitiesBySale[$sid][$mid] ?? 0) + (int)$r['quantity'];
    $refundTotalsBySale[$sid] = ($refundTotalsBySale[$sid] ?? 0) + (float)$r['refund_amount'];
}
$refundsTotal = array_sum($refundTotalsBySale);
$salesTotal = $salesGrossTotal - $refundsTotal;

foreach ($itemsBySale as $saleId => &$saleItems) {
    foreach ($saleItems as &$item) {
        $returnedQuantity = $returnQuantitiesBySale[(int)$saleId][(int)$item['medicine_id']] ?? 0;
        $item['returned_quantity'] = $returnedQuantity;
        $item['returnable_quantity'] = max(0, (int)$item['quantity'] - $returnedQuantity);
    }
    unset($item);
}
unset($saleItems);

$excelUrl = 'sales.php?export=excel&period=' . urlencode($period) . ($filterDate !== '' ? '&date=' . urlencode($filterDate) : '');
include 'includes/layout_top.php';
?>

<style>
  @media print {
    @page { size: landscape; margin: 12mm; }
    #salesReport, #salesReport .overflow-x-auto { overflow: visible !important; }
    #salesReport tr { break-inside: avoid; }
  }
</style>

<!-- Top Search & Filter Bar -->
<div class="no-print animate-fade-up box-indigo bg-white p-4 rounded-2xl mb-5 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3">
  <form method="GET" class="flex flex-wrap items-center gap-2.5 flex-1">
    <div class="relative flex-1 min-w-[220px] max-w-sm">
      <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400 text-sm"></i>
      <input type="text" id="saleSearch" onkeyup="filterSales()" placeholder="Search by customer name, invoice or product..."
        class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl pl-10 pr-4 py-2 text-sm focus:outline-none focus:bg-white focus:border-[#4F46E5]">
    </div>

    <select name="period" onchange="this.form.requestSubmit()" class="bg-white border border-[#CBD5E1] rounded-xl px-3.5 py-2.5 text-xs font-bold text-[#3730A3]">
      <option value="today" <?= $period === 'today' && $filterDate === '' ? 'selected' : '' ?>>Today</option>
      <option value="7days" <?= $period === '7days' && $filterDate === '' ? 'selected' : '' ?>>Last 7 Days</option>
      <option value="30days" <?= $period === '30days' && $filterDate === '' ? 'selected' : '' ?>>Last 30 Days</option>
      <option value="all" <?= $period === 'all' && $filterDate === '' ? 'selected' : '' ?>>All Dates</option>
    </select>

    <input type="date" name="date" value="<?= e($filterDate) ?>" onchange="this.form.requestSubmit()" title="Exact Date" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-3 py-2 text-xs">
    <?php if ($filterDate !== ''): ?>
      <a href="sales.php?period=30days" class="bg-[#F1F5F9] text-slate-700 px-3.5 py-2 rounded-full text-xs font-bold">Clear Date</a>
    <?php endif; ?>
  </form>

  <div class="flex flex-wrap items-center gap-2">
    <button type="button" onclick="confirmBulkDelete()" id="bulkDeleteBtn"
      class="bg-[#FFE4E6] border border-rose-200 text-[#9F1239] hover:bg-[#E11D48] hover:text-white px-4 py-2.5 rounded-full text-xs font-bold transition">
      <i class="fa-solid fa-trash-can mr-1"></i> Delete Selected (<span id="selectedCount">0</span>)
    </button>
    <a href="<?= e($excelUrl) ?>" class="bg-[#059669] hover:bg-[#065F46] text-white px-4 py-2.5 rounded-full text-xs font-bold transition">
      <i class="fa-solid fa-file-excel mr-1"></i> Excel
    </a>
    <button type="button" onclick="window.print()" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-5 py-2.5 rounded-full text-xs font-bold transition">
      <i class="fa-solid fa-print mr-1.5"></i> Print
    </button>
  </div>
</div>

<!-- Detail Transaction Log Header -->
<div class="animate-fade-up delay-1 flex flex-wrap justify-between items-center gap-2 mb-3">
  <div class="flex items-center gap-2.5">
    <i class="fa-solid fa-list-ul text-[#4F46E5] text-lg"></i>
    <h3 class="font-bold text-slate-900 text-lg">Detail Transaction Log</h3>
    <span class="text-xs font-bold px-3 py-0.5 rounded-full bg-[#EEF2FF] border border-[#C7D2FE] text-[#3730A3]"><?= count($sales) ?> records</span>
  </div>
  <p class="text-xs text-slate-500">
    <?= e($dateLabel) ?> &bull; Gross: <b class="font-mono">Rs. <?= number_format($salesGrossTotal, 0) ?></b> &bull;
    Refunds: <b class="text-[#E11D48] font-mono">Rs. <?= number_format($refundsTotal, 0) ?></b> &bull;
    Net Paid Sales: <b class="text-[#059669] font-mono">Rs. <?= number_format($salesTotal, 0) ?></b>
  </p>
</div>

<!-- Detail Transaction Table -->
<div id="salesReport" class="animate-fade-up delay-1 bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden">
  <div class="hidden print:block text-center p-5 border-b border-slate-200">
    <h1 class="text-2xl font-bold"><?= e($pharmacy['pharmacy_name']) ?></h1>
    <p class="text-xs"><?= e($pharmacy['address']) ?> | Phone: <?= e($pharmacy['phone']) ?> | Lic: <?= e($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?></p>
    <h2 class="text-lg font-bold mt-2">Detail Transaction Log — <?= e($dateLabel) ?></h2>
    <p class="text-xs">Generated: <?= date('d M Y, h:i A') ?></p>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-left text-[11px]">
      <thead style="background: #1e1b4b;" class="text-white uppercase text-[10px] font-bold tracking-wide">
        <tr>
          <th class="p-2 w-8 no-print"><input type="checkbox" id="selectAllRows" onclick="toggleAllRows(this.checked)" class="rounded"></th>
          <th class="p-2">SR #</th>
          <th class="p-2">DATE &amp; TIME</th>
          <th class="p-2">CUSTOMER</th>
          <th class="p-2">PRODUCT</th>
          <th class="p-2 text-center">STRENGTH</th>
          <th class="p-2 text-right">AMOUNT</th>
          <th class="p-2 text-center">QTY</th>
          <th class="p-2 text-right">DISCOUNT</th>
          <th class="p-2 text-right">TOTAL AMOUNT</th>
          <th class="p-2 text-right">PAID</th>
          <th class="p-2">PAYMENT METHOD</th>
          <th class="p-2">REMARKS</th>
          <th class="p-2">STATUS</th>
          <th class="p-2 text-center no-print">ACTIONS</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200/80">
        <?php foreach ($sales as $idx => $s):
          $sItems = $itemsBySale[$s['id']] ?? [];
          $sRets = $returnsBySale[$s['id']] ?? [];
          $saleRefund = (float)($refundTotalsBySale[(int)$s['id']] ?? 0);
          $saleNet = (float)$s['total_amount'] - $saleRefund;
          $paidAmt = (float)($s['paid_amount'] ?? $s['total_amount']);
        ?>
          <tr class="sale-row hover:bg-[#EEF2FF] transition">
            <td class="p-2 no-print"><input type="checkbox" class="row-check rounded" value="<?= (int)$s['id'] ?>" onchange="updateSelectedCount()"></td>
            <td class="p-2 font-mono font-bold text-slate-500"><?= $idx + 1 ?></td>
            <td class="p-2 whitespace-nowrap text-slate-700 font-medium">
              <?= date('j M Y,', strtotime($s['created_at'])) ?><br>
              <span class="text-slate-500 font-mono"><?= date('H:i', strtotime($s['created_at'])) ?></span>
              <span class="block text-[10px] font-mono text-[#4F46E5] font-bold"><?= e($s['invoice_no']) ?></span>
            </td>
            <td class="p-2">
              <p class="italic font-semibold text-slate-700"><?= e($s['customer_name']) ?></p>
              <?php if (!empty($s['customer_phone'])): ?><p class="text-[10px] font-mono text-slate-400"><?= e($s['customer_phone']) ?></p><?php endif; ?>
            </td>
            <td class="p-2 min-w-32">
              <div class="space-y-1 max-w-[180px]">
                <?php if ($sItems): foreach ($sItems as $it): $returnedQty = (int)($it['returned_quantity'] ?? 0); ?>
                  <div class="border-b border-slate-100 pb-1 last:border-b-0 last:pb-0">
                    <span class="font-bold text-slate-800"><?= e($it['display_name'] ?? $it['medicine_name']) ?></span>
                    <?php if ($returnedQty > 0): ?><span class="block text-[9px] text-[#E11D48] font-semibold">Returned: <?= $returnedQty ?></span><?php endif; ?>
                  </div>
                <?php endforeach; else: ?>
                  <span class="text-slate-400 italic">No items</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="p-2 text-center whitespace-nowrap">
              <div class="space-y-1">
                <?php if ($sItems): foreach ($sItems as $it): $itemStrength = trim((string)($it['display_strength'] ?? '')); ?>
                  <div class="border-b border-slate-100 pb-1 last:border-b-0 last:pb-0">
                    <?php if ($itemStrength !== ''): ?>
                      <span class="inline-block px-2 py-0.5 rounded-full bg-[#CFFAFE] text-[#155E75] text-[10px] font-bold font-mono"><?= e($itemStrength) ?></span>
                    <?php else: ?>
                      <span class="text-slate-400 font-mono">-</span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; endif; ?>
              </div>
            </td>
            <td class="p-2 text-right whitespace-nowrap">
              <div class="space-y-1">
                <?php if ($sItems): foreach ($sItems as $it): ?>
                  <div class="font-mono font-bold text-[#7C3AED] border-b border-slate-100 pb-1 last:border-b-0 last:pb-0">Rs.<?= number_format((float)$it['unit_price'], 2) ?></div>
                <?php endforeach; endif; ?>
              </div>
            </td>
            <td class="p-2 text-center whitespace-nowrap">
              <div class="space-y-1">
                <?php if ($sItems): foreach ($sItems as $it): ?>
                  <div class="font-mono font-bold text-[#0E7490] border-b border-slate-100 pb-1 last:border-b-0 last:pb-0"><?= (int)$it['quantity'] ?></div>
                <?php endforeach; endif; ?>
              </div>
            </td>
            <td class="p-2 text-right font-mono font-bold text-[#E11D48] whitespace-nowrap">
              Rs.<?= number_format((float)($s['discount'] ?? 0), 2) ?>
            </td>
            <td class="p-2 font-mono font-bold text-slate-900 whitespace-nowrap text-right">
              Rs.<?= number_format($saleNet, 0) ?>
              <?php if ($saleRefund > 0): ?><span class="block text-[10px] text-[#E11D48] font-semibold">Refund: Rs.<?= number_format($saleRefund, 0) ?></span><?php endif; ?>
            </td>
            <td class="p-2 font-mono font-bold text-[#059669] whitespace-nowrap text-right">
              Rs.<?= number_format($paidAmt, 0) ?>
            </td>
            <td class="p-2">
              <span class="payment-method-badge inline-block px-2.5 py-1 rounded-full border border-[#CBD5E1] bg-[#F1F5F9] text-[10px] font-bold uppercase text-slate-700">
                <?= e(strtoupper($s['payment_method'])) ?>
              </span>
            </td>
            <td class="p-2 text-slate-500">
              <?php if (!empty($s['doctor_name'])): ?><div>Dr. <?= e($s['doctor_name']) ?></div><?php endif; ?>
              <?php if ($sRets): ?><div class="text-[#E11D48] font-semibold">Has Return(s)</div><?php endif; ?>
              <?php if (empty($s['doctor_name']) && !$sRets): ?><span class="text-slate-400">By <?= e($s['sold_by']) ?></span><?php endif; ?>
            </td>
            <td class="p-2 whitespace-nowrap">
              <?php if ($sRets && $saleNet <= 0): ?>
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#FEF3C7] text-[#92400E] border border-amber-200">REFUNDED</span>
              <?php else: ?>
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#D1FAE5] text-[#065F46] border border-emerald-200"><i class="fa-solid fa-check"></i> PAID</span>
              <?php endif; ?>
            </td>
            <td class="p-2 text-center whitespace-nowrap no-print">
              <div class="inline-flex items-center gap-1.5">
                <?php if ($sItems): ?>
                  <button type="button" onclick='openReturnModal(<?= (int)$s["id"] ?>, <?= json_encode($s["invoice_no"]) ?>, <?= json_encode($sItems, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                    class="w-7 h-7 rounded-lg bg-[#FEF3C7] border border-amber-200 text-[#92400E] hover:bg-[#B45309] hover:text-white inline-flex items-center justify-center transition" title="Sales Return / Refund">
                    <i class="fa-solid fa-rotate-left text-[11px]"></i>
                  </button>
                <?php endif; ?>
                <button type="button" onclick="viewInvoice(<?= (int)$s['id'] ?>)"
                  class="w-7 h-7 rounded-lg bg-[#CFFAFE] border border-cyan-200 text-[#155E75] hover:bg-[#0E7490] hover:text-white inline-flex items-center justify-center transition" title="Print Receipt">
                  <i class="fa-solid fa-print text-[11px]"></i>
                </button>
                <button type="button" onclick="viewInvoice(<?= (int)$s['id'] ?>)"
                  class="w-7 h-7 rounded-lg bg-[#F3E8FF] border border-violet-200 text-[#5B21B6] hover:bg-[#7C3AED] hover:text-white inline-flex items-center justify-center transition" title="View Details">
                  <i class="fa-solid fa-file-lines text-[11px]"></i>
                </button>
                <button type="button" onclick="confirmDeleteSale(<?= (int)$s['id'] ?>, '<?= e($s['invoice_no']) ?>')"
                  class="px-2.5 py-1.5 rounded-full bg-[#FFE4E6] border border-rose-200 text-[#9F1239] hover:bg-[#E11D48] hover:text-white inline-flex items-center gap-1 text-[11px] font-bold transition" title="Delete Sale">
                  <i class="fa-solid fa-trash"></i> Delete
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($sales)): ?><tr><td colspan="15" class="p-8 text-center text-slate-400">No paid sales found for <?= e($dateLabel) ?>.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="deleteSaleForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete_sale"><input type="hidden" name="sale_id" id="delSaleId"></form>
<form id="bulkDeleteForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete_selected"><input type="hidden" name="sale_ids" id="bulkSaleIds"></form>

<!-- Sales Return Modal -->
<div id="returnModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-300">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 class="font-extrabold text-base">Sales Return — <span id="retInvLabel" class="text-teal-700"></span></h3>
      <button onclick="document.getElementById('returnModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form method="POST" class="space-y-3 text-sm">
      <input type="hidden" name="action" value="return_sale">
      <input type="hidden" name="sale_id" id="retSaleId">
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Select Medicine *</label>
        <select name="medicine_id" id="retMedSelect" onchange="updateReturnQuantityLimit()" required class="w-full border border-slate-300 rounded-xl px-3 py-2"></select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Return Quantity *</label>
        <input type="number" name="return_qty" id="retQty" min="1" max="1" value="1" required class="w-full border border-slate-300 rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Reason</label>
        <input type="text" name="reason" value="Customer Return / Exchange" class="w-full border border-slate-300 rounded-xl px-3 py-2">
      </div>
      <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
        <input type="checkbox" name="restock" value="1" checked> Restock returned units back into inventory
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('returnModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 text-white hover:text-white font-bold">Process Refund</button>
      </div>
    </form>
  </div>
</div>

<div id="invoiceModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl animate-scale-in border border-slate-300">
    <button type="button" onclick="document.getElementById('invoiceModal').classList.add('hidden')" aria-label="Close invoice"
      class="absolute top-3 right-3 rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-800 no-print">
      <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
    </button>
    <div id="invoiceBody" class="text-sm space-y-2"></div>
    <div class="flex gap-2 mt-5 no-print">
      <button onclick="window.print()" class="flex-1 bg-[#4F46E5] hover:bg-[#3730A3] text-white py-2.5 rounded-full font-bold transition">Print</button>
      <button onclick="document.getElementById('invoiceModal').classList.add('hidden')" class="flex-1 bg-[#F1F5F9] hover:bg-[#E2E8F0] text-slate-700 py-2.5 rounded-full font-bold transition">Close</button>
    </div>
  </div>
</div>

<script>
const PHARMACY = {
  name: <?= json_encode($pharmacy['pharmacy_name']) ?>,
  phone: <?= json_encode($pharmacy['phone']) ?>,
  address: <?= json_encode($pharmacy['address']) ?>,
  license: <?= json_encode($pharmacy['license_no'] ?? 'DRAP-LHR-001') ?>,
  logo: <?= json_encode(!empty($pharmacy['logo_path']) && file_exists($pharmacy['logo_path']) ? $pharmacy['logo_path'] : '') ?>
};

function filterSales() {
  const q = document.getElementById('saleSearch').value.toLowerCase();
  document.querySelectorAll('.sale-row').forEach(r => { r.style.display = r.innerText.toLowerCase().includes(q) ? '' : 'none'; });
}
function toggleAllRows(checked) {
  document.querySelectorAll('.row-check').forEach(c => { c.checked = checked; });
  updateSelectedCount();
}
function updateSelectedCount() {
  const count = document.querySelectorAll('.row-check:checked').length;
  const el = document.getElementById('selectedCount');
  if (el) el.textContent = count;
}
function confirmBulkDelete() {
  const ids = Array.from(document.querySelectorAll('.row-check:checked')).map(c => c.value);
  if (!ids.length) {
    return Swal.fire('No Selection', 'Check one or more sales rows first to delete.', 'info');
  }
  Swal.fire({ title: 'Delete ' + ids.length + ' Sale(s)?', text: 'Selected records will be removed and medicine stock restored.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, Delete Selected' })
    .then(res => { if (res.isConfirmed) { document.getElementById('bulkSaleIds').value = ids.join(','); document.getElementById('bulkDeleteForm').requestSubmit(); } });
}
function confirmDeleteSale(id, inv) {
  Swal.fire({ title: 'Delete Invoice ' + inv + '?', text: "Medicines stock will be restored back to inventory!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, Delete' })
  .then(res => { if (res.isConfirmed) { document.getElementById('delSaleId').value = id; document.getElementById('deleteSaleForm').requestSubmit(); } });
}
function openReturnModal(saleId, inv, items) {
  const returnableItems = items.filter(item => Number(item.returnable_quantity) > 0);
  if (!returnableItems.length) {
    Swal.fire('Already Returned', 'All medicine quantities on this invoice have already been returned.', 'info');
    return;
  }
  document.getElementById('retSaleId').value = saleId;
  document.getElementById('retInvLabel').textContent = inv;
  const sel = document.getElementById('retMedSelect');
  sel.replaceChildren();
  returnableItems.forEach(item => {
    const option = document.createElement('option');
    option.value = item.medicine_id;
    option.dataset.returnable = item.returnable_quantity;
    option.textContent = `${item.medicine_name} (Remaining: ${item.returnable_quantity} @ Rs. ${Number(item.unit_price).toFixed(2)})`;
    sel.append(option);
  });
  updateReturnQuantityLimit();
  document.getElementById('returnModal').classList.remove('hidden');
}
function updateReturnQuantityLimit() {
  const selected = document.getElementById('retMedSelect').selectedOptions[0];
  if (!selected) return;
  const quantity = document.getElementById('retQty');
  quantity.max = selected.dataset.returnable;
  quantity.value = '1';
}
function escapeHtml(value) {
  const element = document.createElement('span');
  element.textContent = String(value ?? '');
  return element.innerHTML;
}
async function viewInvoice(id) {
  const res = await fetch('sales.php?ajax_id=' + id);
  const sale = await res.json();
  const totalQty = (sale.items || []).reduce((s, i) => s + parseInt(i.quantity), 0);
  const logoHtml = PHARMACY.logo ? `<img src="${escapeHtml(PHARMACY.logo)}" class="w-12 h-12 mx-auto rounded-xl object-cover mb-1 border">` : '';
  const rowsHtml = (sale.items && sale.items.length) ? sale.items.map(i => `
    <tr>
      <td class="py-1.5 font-semibold text-slate-800">${escapeHtml(i.medicine_name)}</td>
      <td class="py-1.5 text-center font-extrabold text-emerald-700">${i.quantity}</td>
      <td class="py-1.5 text-right text-slate-500">Rs. ${parseFloat(i.unit_price).toFixed(2)}</td>
      <td class="py-1.5 text-right font-bold">Rs. ${parseFloat(i.total_price).toFixed(2)}</td>
    </tr>`).join('') : '<tr><td colspan="4" class="py-2 text-center text-slate-400">No items</td></tr>';
  const returnRows = (sale.returns || []).map(item => `
    <div class="flex justify-between gap-3 text-xs border-t border-rose-100 pt-2">
      <span>${escapeHtml(item.medicine_name)} × ${parseInt(item.quantity)}<br><span class="text-slate-500">${escapeHtml(item.reason || 'Customer Return')} · ${escapeHtml(item.processed_by || 'Admin')}</span></span>
      <span class="text-right font-bold text-rose-700">Rs. ${parseFloat(item.refund_amount).toFixed(2)}<br><span class="text-[10px]">${parseInt(item.restocked) === 1 ? 'Restocked to inventory' : 'Not restocked'}</span></span>
    </div>`).join('');
  const hasReturns = (sale.returns || []).length > 0;
  const refundTotal = (sale.returns || []).reduce((total, item) => total + parseFloat(item.refund_amount || 0), 0);
  const returnsHtml = hasReturns ? `
    <div class="mt-3 p-3 rounded-xl bg-rose-50 border border-rose-100 space-y-2">
      <p class="font-extrabold text-rose-800">Returns &amp; Refunds</p>
      ${returnRows}
      <div class="flex justify-between border-t border-rose-200 pt-2 font-bold"><span>Refunded</span><span class="text-rose-700">- Rs. ${refundTotal.toFixed(2)}</span></div>
      <div class="flex justify-between font-extrabold"><span>Net after refunds</span><span>Rs. ${(parseFloat(sale.total_amount) - refundTotal).toFixed(2)}</span></div>
    </div>` : '';

  document.getElementById('invoiceBody').innerHTML = `
    <div class="text-center border-b border-dashed border-slate-300 pb-3 mb-2">
      ${logoHtml}
      <h2 class="text-xl font-bold text-[#4F46E5]">${escapeHtml(PHARMACY.name)}</h2>
      <p class="text-[11px] text-slate-500">${escapeHtml(PHARMACY.address)}</p>
      <p class="text-[11px] font-semibold text-slate-600"><i class="fa-solid fa-phone text-[10px]"></i> ${escapeHtml(PHARMACY.phone)} &bull; Lic: ${escapeHtml(PHARMACY.license)}</p>
      <div class="mt-2 pt-2 border-t border-slate-100 text-xs flex justify-between"><span>Inv: <b>${escapeHtml(sale.invoice_no)}</b></span><span>${escapeHtml(sale.created_at)}</span></div>
      ${sale.fbr_invoice_no ? `<p class="text-[10px] font-mono text-slate-500 text-left">FBR IRN: ${escapeHtml(sale.fbr_invoice_no)}</p>` : ''}
      <div class="text-xs flex justify-between text-slate-600 mt-0.5"><span>Customer: <b>${escapeHtml(sale.customer_name)}</b></span><span>Pay: <b>${escapeHtml(sale.payment_method)}</b></span></div>
      ${sale.doctor_name ? `<p class="text-[11px] text-left text-slate-500">Prescribed by: Dr. ${escapeHtml(sale.doctor_name)}</p>` : ''}
    </div>
    <table class="w-full text-xs border-b border-dashed border-slate-300">
      <thead><tr class="text-slate-500 border-b border-slate-200"><th class="py-1.5 text-left">Medicine</th><th class="py-1.5 text-center">Qty</th><th class="py-1.5 text-right">Rate</th><th class="py-1.5 text-right">Total</th></tr></thead>
      <tbody class="divide-y divide-slate-100">${rowsHtml}</tbody>
    </table>
    <div class="pt-2 space-y-1 text-xs">
      <div class="flex justify-between text-slate-600"><span>Total Medicine Qty</span><span class="font-bold">${totalQty} Units</span></div>
      <div class="flex justify-between text-slate-600"><span>Subtotal</span><span>Rs. ${parseFloat(sale.subtotal).toFixed(2)}</span></div>
      <div class="flex justify-between text-slate-600"><span>Discount</span><span>- Rs. ${parseFloat(sale.discount).toFixed(2)}</span></div>
      ${parseFloat(sale.tax_amount || 0) > 0 ? `<div class="flex justify-between text-slate-600"><span>Tax</span><span>+ Rs. ${parseFloat(sale.tax_amount).toFixed(2)}</span></div>` : ''}
      <div class="flex justify-between text-base font-bold text-slate-900 pt-1.5 border-t"><span>Total Paid</span><span class="text-[#4F46E5] font-mono">Rs. ${parseFloat(sale.total_amount).toFixed(2)}</span></div>
    </div>
    ${returnsHtml}`;
  document.getElementById('invoiceModal').classList.remove('hidden');
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
