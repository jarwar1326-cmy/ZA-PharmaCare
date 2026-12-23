<?php
require_once 'config.php';
requireAdmin();
$pageTitle = 'Customer Management';

// AJAX Khata Ledger Loader
if (isset($_GET['ajax_udhar_details'])) {
    header('Content-Type: application/json');
    $cid = (int)$_GET['ajax_udhar_details'];
    if ($cid <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid customer.']);
        exit;
    }

    $cStmt = $pdo->prepare("SELECT id, name, udhar_balance FROM customers WHERE id = ?");
    $cStmt->execute([$cid]);
    $cust = $cStmt->fetch();
    if (!$cust) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Customer not found.']);
        exit;
    }

    $invoiceStmt = $pdo->prepare("SELECT id, invoice_no, created_at, total_amount, paid_amount, udhar_amount FROM sales WHERE customer_id = ? AND udhar_amount > 0 ORDER BY id ASC");
    $invoiceStmt->execute([$cid]);
    $invoices = $invoiceStmt->fetchAll();
    $invoiceIds = array_map(static fn(array $invoice): int => (int)$invoice['id'], $invoices);
    $invoiceDebt = 0.0;
    foreach ($invoices as &$invoice) {
        $invoice['items'] = [];
        $invoiceDebt += (float)$invoice['udhar_amount'];
    }
    unset($invoice);

    if ($invoiceIds) {
        $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
        $itemStmt = $pdo->prepare("SELECT sale_id, medicine_name, quantity, unit_price, total_price FROM sale_items WHERE sale_id IN ($placeholders) ORDER BY sale_id ASC, id ASC");
        $itemStmt->execute($invoiceIds);
        $invoiceIndexes = [];
        foreach ($invoices as $index => $invoice) {
            $invoiceIndexes[(int)$invoice['id']] = $index;
        }
        foreach ($itemStmt->fetchAll() as $item) {
            $saleId = (int)$item['sale_id'];
            $invoices[$invoiceIndexes[$saleId]]['items'][] = $item;
        }
    }

    $manualStmt = $pdo->prepare("SELECT id, amount, note, recorded_by, created_at FROM udhar_transactions WHERE customer_id = ? AND txn_type = 'Udhar' AND sale_id IS NULL ORDER BY id DESC");
    $manualStmt->execute([$cid]);
    echo json_encode([
        'success' => true,
        'customer' => $cust,
        'invoice_debt' => round($invoiceDebt, 2),
        'manual_balance' => round(max(0, (float)$cust['udhar_balance'] - $invoiceDebt), 2),
        'invoices' => $invoices,
        'manual_entries' => $manualStmt->fetchAll()
    ]);
    exit;
}

if (isset($_GET['ajax_ledger'])) {
    header('Content-Type: application/json');
    $cid = (int)$_GET['ajax_ledger'];
    $cStmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $cStmt->execute([$cid]);
    $cust = $cStmt->fetch();
    if (!$cust) {
        echo json_encode(['success' => false, 'message' => 'Customer not found']);
        exit;
    }
    $tStmt = $pdo->prepare("SELECT * FROM udhar_transactions WHERE customer_id = ? ORDER BY id DESC LIMIT 100");
    $tStmt->execute([$cid]);
    echo json_encode(['success' => true, 'customer' => $cust, 'transactions' => $tStmt->fetchAll()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? 'Lahore');
        $address = trim($_POST['address'] ?? '');
        $allergies = trim($_POST['allergies'] ?? '');
        $chronic = trim($_POST['chronic_condition'] ?? '');
        $refill = trim($_POST['next_refill_date'] ?? '') ?: null;
        $notes = trim($_POST['notes'] ?? '');

        if ($name === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Customer name is required!'];
        } elseif ($action === 'add') {
            $openingUdhar = max(0, (float)($_POST['opening_udhar'] ?? 0));
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO customers (name, phone, city, address, allergies, chronic_condition, next_refill_date, notes, udhar_balance) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$name, $phone ?: null, $city, $address ?: null, $allergies ?: null, $chronic ?: null, $refill, $notes ?: null, $openingUdhar]);
            $newCid = (int)$pdo->lastInsertId();
            if ($openingUdhar > 0) {
                $pdo->prepare("INSERT INTO udhar_transactions (customer_id, txn_type, amount, payment_method, note, recorded_by) VALUES (?, 'Udhar', ?, 'Udhar', 'Opening Udhar Balance', ?)")
                    ->execute([$newCid, $openingUdhar, $_SESSION['user_name'] ?? 'Admin']);
            }
            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Customer profile added!'];
        } else {
            $pdo->prepare("UPDATE customers SET name=?, phone=?, city=?, address=?, allergies=?, chronic_condition=?, next_refill_date=?, notes=? WHERE id=?")
                ->execute([$name, $phone ?: null, $city, $address ?: null, $allergies ?: null, $chronic ?: null, $refill, $notes ?: null, (int)$_POST['id']]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Customer profile updated!'];
        }
        syncCustomersExcel($pdo);
        syncUdharExcel($pdo);
    } elseif ($action === 'udhar_entry') {
        $cid = (int)($_POST['customer_id'] ?? 0);
        $txnType = ($_POST['txn_type'] ?? 'Payment') === 'Udhar' ? 'Udhar' : 'Payment';
        $amount = round(max(0, (float)($_POST['amount'] ?? 0)), 2);
        $method = trim($_POST['payment_method'] ?? 'Cash') ?: 'Cash';
        $note = trim($_POST['note'] ?? '');
        $medicineDetails = trim($_POST['medicine_details'] ?? '');
        if ($txnType === 'Udhar' && $medicineDetails !== '') {
            $note = 'Medicine/Syrup: ' . $medicineDetails . ($note !== '' ? ' | ' . $note : '');
        }
        $recordedBy = $_SESSION['user_name'] ?? 'Admin';

        if ($cid <= 0 || $amount <= 0) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a customer and enter a valid amount!'];
        } else {
            try {
                $pdo->beginTransaction();
                $cStmt = $pdo->prepare("SELECT id, name, phone, udhar_balance FROM customers WHERE id = ?");
                $cStmt->execute([$cid]);
                $cust = $cStmt->fetch();
                if (!$cust) throw new Exception('Customer not found.');

                $linkedSaleId = null;

                if ($txnType === 'Payment') {
                    if ($amount > (float)$cust['udhar_balance']) {
                        $amount = (float)$cust['udhar_balance'];
                    }
                    if ($amount <= 0) throw new Exception('This customer has zero outstanding debt.');
                    $pdo->prepare("UPDATE customers SET udhar_balance = GREATEST(0, udhar_balance - ?) WHERE id = ?")->execute([$amount, $cid]);

                    // Automatically settle pending Udhar sales OR create paid sales record so it appears in Sales History
                    $remaining = $amount;
                    $pendingSalesStmt = $pdo->prepare("SELECT * FROM sales WHERE customer_id = ? AND udhar_amount > 0 ORDER BY id ASC");
                    $pendingSalesStmt->execute([$cid]);
                    foreach ($pendingSalesStmt->fetchAll() as $pSale) {
                        if ($remaining <= 0) break;
                        $pUdhar = (float)$pSale['udhar_amount'];
                        if ($remaining >= $pUdhar - 0.009) {
                            // Full settlement of pending POS Udhar invoice: promote it to paid Sales History
                            $pdo->prepare("UPDATE sales SET paid_amount = total_amount, udhar_amount = 0, payment_method = ?, created_at = NOW() WHERE id = ?")
                                ->execute([$method, $pSale['id']]);
                            $linkedSaleId = (int)$pSale['id'];
                            $remaining = round($remaining - $pUdhar, 2);
                        } else {
                            // Partial Vasooli: reduce pending Udhar invoice total/udhar and log received portion in Sales History
                            $pdo->prepare("UPDATE sales SET total_amount = GREATEST(0, total_amount - ?), udhar_amount = GREATEST(0, udhar_amount - ?) WHERE id = ?")
                                ->execute([$remaining, $remaining, $pSale['id']]);
                            $vasInv = 'ZA-VAS-' . date('ymd') . '-' . random_int(100, 999);
                            $pdo->prepare("INSERT INTO sales (invoice_no, customer_id, customer_name, customer_phone, subtotal, discount, tax_amount, total_amount, paid_amount, udhar_amount, payment_method, sold_by) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, 0, ?, ?)")
                                ->execute([$vasInv, $cid, $cust['name'], $cust['phone'] ?: null, $remaining, $remaining, $remaining, $method, $recordedBy]);
                            $linkedSaleId = (int)$pdo->lastInsertId();
                            $desc = 'Udhar Vasooli (' . ($note ?: $pSale['invoice_no']) . ')';
                            $pdo->prepare("INSERT INTO sale_items (sale_id, medicine_id, medicine_name, quantity, unit_price, unit_cost, total_price) VALUES (?, 0, ?, 1, ?, 0, ?)")
                                ->execute([$linkedSaleId, $desc, $remaining, $remaining]);
                            $remaining = 0;
                        }
                    }

                    // Any remaining Vasooli from manual/opening Udhar creates a paid invoice in Sales History
                    if ($remaining > 0) {
                        $vasInv = 'ZA-VAS-' . date('ymd') . '-' . random_int(100, 999);
                        $pdo->prepare("INSERT INTO sales (invoice_no, customer_id, customer_name, customer_phone, subtotal, discount, tax_amount, total_amount, paid_amount, udhar_amount, payment_method, sold_by) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, 0, ?, ?)")
                            ->execute([$vasInv, $cid, $cust['name'], $cust['phone'] ?: null, $remaining, $remaining, $remaining, $method, $recordedBy]);
                        $linkedSaleId = (int)$pdo->lastInsertId();
                        $desc = 'Udhar Vasooli' . ($note ? " ($note)" : '');
                        $pdo->prepare("INSERT INTO sale_items (sale_id, medicine_id, medicine_name, quantity, unit_price, unit_cost, total_price) VALUES (?, 0, ?, 1, ?, 0, ?)")
                            ->execute([$linkedSaleId, $desc, $remaining, $remaining]);
                    }
                } else {
                    $pdo->prepare("UPDATE customers SET udhar_balance = udhar_balance + ? WHERE id = ?")->execute([$amount, $cid]);
                }

                $pdo->prepare("INSERT INTO udhar_transactions (customer_id, sale_id, txn_type, amount, payment_method, note, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$cid, $linkedSaleId, $txnType, $amount, $txnType === 'Udhar' ? 'Udhar' : $method, $note ?: ($txnType === 'Payment' ? 'Udhar Vasooli' : 'Manual Udhar'), $recordedBy]);
                $pdo->commit();

                syncCustomersExcel($pdo);
                syncUdharExcel($pdo);
                if ($txnType === 'Payment') {
                    syncSalesExcel($pdo);
                    syncPosExcel($pdo);
                }
                $label = $txnType === 'Payment' ? 'Vasooli received & added to Sales History' : 'Udhar added';
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "$label: Rs. " . number_format($amount, 2) . " for {$cust['name']}!"];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
            }
        }
    } elseif ($action === 'delete_udhar_txn') {
        $txnId = (int)($_POST['txn_id'] ?? 0);
        if ($txnId > 0) {
            try {
                $pdo->beginTransaction();
                $tStmt = $pdo->prepare("SELECT * FROM udhar_transactions WHERE id = ?");
                $tStmt->execute([$txnId]);
                $txn = $tStmt->fetch();
                if (!$txn) throw new Exception('Udhar entry not found.');

                $cid = (int)$txn['customer_id'];
                $amt = (float)$txn['amount'];

                if ($txn['txn_type'] === 'Udhar') {
                    $pdo->prepare("UPDATE customers SET udhar_balance = GREATEST(0, udhar_balance - ?) WHERE id = ?")->execute([$amt, $cid]);
                    if (!empty($txn['sale_id'])) {
                        $sStmt = $pdo->prepare("SELECT id, udhar_amount FROM sales WHERE id = ?");
                        $sStmt->execute([(int)$txn['sale_id']]);
                        $linkedSale = $sStmt->fetch();
                        if ($linkedSale && (float)$linkedSale['udhar_amount'] > 0) {
                            $siStmt = $pdo->prepare("SELECT medicine_id, quantity FROM sale_items WHERE sale_id = ?");
                            $siStmt->execute([(int)$linkedSale['id']]);
                            foreach ($siStmt->fetchAll() as $it) {
                                if ((int)$it['medicine_id'] > 0) {
                                    $pdo->prepare("UPDATE medicines SET quantity = quantity + ? WHERE id = ?")->execute([(int)$it['quantity'], (int)$it['medicine_id']]);
                                }
                            }
                            $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([(int)$linkedSale['id']]);
                        }
                    }
                } else {
                    $pdo->prepare("UPDATE customers SET udhar_balance = udhar_balance + ? WHERE id = ?")->execute([$amt, $cid]);
                }

                $pdo->prepare("DELETE FROM udhar_transactions WHERE id = ?")->execute([$txnId]);
                $pdo->commit();
                syncCustomersExcel($pdo);
                syncUdharExcel($pdo);
                syncInventoryExcel($pdo);
                syncSalesExcel($pdo);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Udhar Khata entry deleted!'];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
            }
        }
    } elseif ($action === 'clear_udhar') {
        $cid = (int)($_POST['customer_id'] ?? 0);
        if ($cid > 0) {
            try {
                $pdo->beginTransaction();
                $pendingSalesStmt = $pdo->prepare("SELECT id FROM sales WHERE customer_id = ? AND udhar_amount > 0");
                $pendingSalesStmt->execute([$cid]);
                foreach ($pendingSalesStmt->fetchAll() as $ps) {
                    $siStmt = $pdo->prepare("SELECT medicine_id, quantity FROM sale_items WHERE sale_id = ?");
                    $siStmt->execute([(int)$ps['id']]);
                    foreach ($siStmt->fetchAll() as $it) {
                        if ((int)$it['medicine_id'] > 0) {
                            $pdo->prepare("UPDATE medicines SET quantity = quantity + ? WHERE id = ?")->execute([(int)$it['quantity'], (int)$it['medicine_id']]);
                        }
                    }
                    $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([(int)$ps['id']]);
                }
                $pdo->prepare("DELETE FROM udhar_transactions WHERE customer_id = ?")->execute([$cid]);
                $pdo->prepare("UPDATE customers SET udhar_balance = 0 WHERE id = ?")->execute([$cid]);
                $pdo->commit();

                syncCustomersExcel($pdo);
                syncUdharExcel($pdo);
                syncInventoryExcel($pdo);
                syncSalesExcel($pdo);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Customer Udhar deleted & cleared!'];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
            }
        }
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM customers WHERE id = ?")->execute([(int)$_POST['id']]);
        syncCustomersExcel($pdo);
        syncUdharExcel($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Customer deleted!'];
    }
    header("Location: customers.php"); exit;
}

$initialFilter = $_GET['filter'] ?? 'all';
$customers = $pdo->query("SELECT * FROM customers ORDER BY LOWER(name) ASC, id DESC")->fetchAll();
$totalUdhar = (float)$pdo->query("SELECT COALESCE(SUM(udhar_balance), 0) FROM customers WHERE udhar_balance > 0")->fetchColumn();
$udharCount = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE udhar_balance > 0")->fetchColumn();
$refillDueCount = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE next_refill_date IS NOT NULL AND next_refill_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$recentUdharTxns = $pdo->query("SELECT u.*, c.name AS customer_name, c.phone AS customer_phone FROM udhar_transactions u JOIN customers c ON c.id = u.customer_id ORDER BY u.id DESC LIMIT 15")->fetchAll();
$pharmacy = getPharmacySettings($pdo);

include 'includes/layout_top.php';
?>

<!-- Formal Print Header -->
<div class="hidden print:block text-center border-b-2 border-slate-800 pb-4 mb-6">
  <h1 class="text-2xl font-extrabold"><?= e($pharmacy['pharmacy_name']) ?></h1>
  <p class="text-xs"><?= e($pharmacy['address']) ?> | Phone: <?= e($pharmacy['phone']) ?></p>
  <p class="text-sm font-bold mt-2">Customer Management &amp; Outstanding Udhar Report &bull; <?= date('l, d M Y') ?></p>
</div>

<!-- Top Banner Card -->
<div class="no-print animate-fade-up bg-white rounded-2xl border border-[#CBD5E1] px-6 py-5 mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
  <div>
    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Customer Management</h1>
    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500 mt-1 flex items-center gap-2">
      <span class="w-2 h-2 rounded-full bg-[#B45309] inline-block"></span>
      <?= strtoupper(date('M Y')) ?> OVERVIEW
    </p>
  </div>
  <div class="inline-flex items-center gap-2 bg-[#EEF2FF] border border-[#C7D2FE] text-[#3730A3] px-4 py-2 rounded-full text-xs font-bold">
    <i class="fa-regular fa-calendar"></i>
    <span><?= date('l, d M Y') ?></span>
  </div>
</div>

<!-- 2 Side-by-Side KPI Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-6">
  <div class="animate-fade-up box-amber box-hover bg-white rounded-2xl p-6 flex justify-between items-center">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">TOTAL CUSTOMERS</p>
      <h3 class="text-3xl font-bold text-slate-900 font-mono mt-1 counter"><?= count($customers) ?></h3>
      <p class="text-[11px] font-bold uppercase tracking-wider text-[#92400E] mt-2">ACTIVE PORTFOLIO</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-[#FEF3C7] text-[#92400E] flex items-center justify-center text-xl">
      <i class="fa-solid fa-users"></i>
    </div>
  </div>

  <div class="animate-fade-up delay-1 box-rose box-hover bg-white rounded-2xl p-6 flex justify-between items-center">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">TOTAL OUTSTANDING DEBT</p>
      <h3 class="text-3xl font-bold text-[#9F1239] font-mono mt-1 counter tabular-nums">Rs. <?= number_format($totalUdhar, 0) ?></h3>
      <p class="text-[11px] font-bold uppercase tracking-wider text-[#E11D48] mt-2">TOTAL COLLECTION PENDING (<?= $udharCount ?> ACCOUNTS)</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-[#FFE4E6] text-[#9F1239] flex items-center justify-center text-xl">
      <i class="fa-solid fa-file-invoice-dollar"></i>
    </div>
  </div>
</div>

<!-- Search, Sort & Action Buttons Row -->
<div class="no-print animate-fade-up delay-1 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3 mb-5">
  <div class="relative flex-1 max-w-md">
    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400 text-sm"></i>
    <input type="text" id="custSearch" onkeyup="applyCustomerView()" placeholder="Search by name or phone..."
      class="w-full bg-white border border-[#CBD5E1] rounded-xl pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:border-[#4F46E5]">
  </div>

  <div class="flex flex-wrap items-center gap-2.5">
    <label for="custSort" class="text-[11px] font-bold uppercase tracking-wider text-slate-500">SORT BY:</label>
    <select id="custSort" onchange="applyCustomerView()" class="bg-white border border-[#CBD5E1] rounded-xl px-3.5 py-2 text-xs font-bold text-slate-700">
      <option value="name_asc" <?= $initialFilter === 'all' ? 'selected' : '' ?>>Name (A-Z)</option>
      <option value="debt_desc">Highest Debt First</option>
      <option value="udhar_only" <?= $initialFilter === 'udhar' ? 'selected' : '' ?>>Udhar Pending Only</option>
      <option value="refill_due">Refill Due (&le;7 Days)</option>
      <option value="newest">Newest First</option>
    </select>

    <button type="button" onclick="window.print()" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-4 py-2.5 rounded-full font-bold text-xs transition">
      <i class="fa-solid fa-print mr-1.5"></i> Print / Save PDF
    </button>
    <button type="button" onclick="openUdharModal(null, 'Udhar')" class="bg-[#E11D48] hover:bg-[#9F1239] text-white px-4 py-2.5 rounded-full font-bold text-xs transition">
      <i class="fa-solid fa-hand-holding-dollar mr-1"></i> Add Udhar
    </button>
    <button type="button" onclick="openCustModal('add')" class="bg-[#B45309] hover:bg-[#92400E] text-white px-4 py-2.5 rounded-full font-bold text-xs transition">
      <i class="fa-solid fa-user-plus mr-1.5"></i> Add Customer
    </button>
  </div>
</div>

<!-- Customer Table -->
<div class="animate-fade-up delay-2 bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden mb-6">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-sm" id="customerTable">
      <thead style="background: #1e1b4b;" class="text-white uppercase text-[11px] font-bold tracking-wider">
        <tr>
          <th class="px-4 py-3.5 w-16">SR #</th>
          <th class="px-4 py-3.5">CUSTOMER NAME</th>
          <th class="px-4 py-3.5">CONTACT INFO</th>
          <th class="px-4 py-3.5">ADDRESS</th>
          <th class="px-4 py-3.5">OUTSTANDING DEBT</th>
          <th class="px-4 py-3.5 text-center no-print">ACTIONS</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200/80" id="customerTbody">
        <?php foreach ($customers as $idx => $c):
          $due = !empty($c['next_refill_date']) && strtotime($c['next_refill_date']) <= strtotime('+7 days');
          $udhar = (float)($c['udhar_balance'] ?? 0);
        ?>
        <tr class="cust-row hover:bg-[#EEF2FF]/60 transition"
            data-id="<?= (int)$c['id'] ?>"
            data-name="<?= e(strtolower($c['name'])) ?>"
            data-debt="<?= $udhar ?>"
            data-due="<?= $due ? '1' : '0' ?>"
            data-udhar="<?= $udhar > 0 ? '1' : '0' ?>">
          <td class="px-4 py-3.5 font-mono text-xs font-bold text-slate-500 sr-cell"><?= $idx + 1 ?></td>
          <td class="px-4 py-3.5">
            <p class="font-bold text-slate-900"><?= e($c['name']) ?></p>
            <div class="flex flex-wrap gap-1 mt-1">
              <?php if (!empty($c['chronic_condition'])): ?>
                <span class="text-[10px] px-2 py-0.5 rounded-full bg-[#F3E8FF] text-[#5B21B6] font-bold"><?= e($c['chronic_condition']) ?></span>
              <?php endif; ?>
              <?php if (!empty($c['next_refill_date'])): ?>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold <?= $due ? 'bg-[#FEF3C7] text-[#92400E]' : 'bg-[#F1F5F9] text-slate-600' ?>">Refill: <?= e($c['next_refill_date']) ?></span>
              <?php endif; ?>
              <?php if (!empty($c['allergies'])): ?>
                <span class="text-[10px] px-2 py-0.5 rounded-full bg-[#FFE4E6] text-[#9F1239] font-bold">Allergy: <?= e($c['allergies']) ?></span>
              <?php endif; ?>
            </div>
          </td>
          <td class="px-4 py-3.5 text-xs">
            <p class="font-mono font-bold text-slate-700"><?= e($c['phone'] ?: '-') ?></p>
            <p class="text-slate-400">Spent: Rs. <?= number_format((float)$c['total_spent'], 0) ?> (<?= (int)$c['visits'] ?> visits)</p>
          </td>
          <td class="px-4 py-3.5 text-xs text-slate-600">
            <?= e($c['address'] ?: 'N/A') ?><?= !empty($c['city']) ? ', ' . e($c['city']) : '' ?>
          </td>
          <td class="px-4 py-3.5">
            <?php if ($udhar > 0): ?>
              <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold font-mono bg-[#FFE4E6] text-[#9F1239] border border-rose-200 tabular-nums">
                Rs. <?= number_format($udhar, 2) ?>
              </span>
            <?php else: ?>
              <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold font-mono bg-[#D1FAE5] text-[#065F46] border border-emerald-200 tabular-nums">
                Rs. 0 (Clear)
              </span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3.5 text-center whitespace-nowrap space-x-1 no-print">
            <?php if ($udhar > 0): ?>
              <button type="button" onclick='viewUdharDetails(<?= (int)$c["id"] ?>)' class="bg-[#E0F2FE] border border-sky-200 text-[#075985] hover:bg-[#0284C7] hover:text-white px-3 py-1.5 rounded-full text-xs font-bold transition" title="View medicines and outstanding Udhar details">
                <i class="fa-solid fa-file-lines mr-1"></i> Details
              </button>
              <button onclick='openUdharModal(<?= (int)$c["id"] ?>, "Payment", <?= json_encode($c["name"]) ?>, <?= $udhar ?>)'
                class="bg-[#059669] hover:bg-[#065F46] text-white px-3 py-1.5 rounded-full text-xs font-bold transition" title="Receive Vasooli (Moves to Sales History)">
                <i class="fa-solid fa-money-bill-wave mr-1"></i> Vasooli
              </button>
              <form method="POST" class="inline" onsubmit="return confirm('Delete all Udhar balance and pending Udhar bills for <?= e($c['name']) ?>?')">
                <input type="hidden" name="action" value="clear_udhar">
                <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                <button type="submit" class="bg-[#FFE4E6] border border-rose-200 text-[#9F1239] hover:bg-[#E11D48] hover:text-white px-3 py-1.5 rounded-full text-xs font-bold transition" title="Delete Udhar">
                  <i class="fa-solid fa-eraser mr-1"></i> Del Udhar
                </button>
              </form>
            <?php endif; ?>
            <button onclick='viewKhata(<?= (int)$c["id"] ?>)' class="bg-[#EEF2FF] text-[#3730A3] border border-[#C7D2FE] hover:bg-[#4F46E5] hover:text-white px-3 py-1.5 rounded-full text-xs font-bold transition" title="View Khata Ledger">
              <i class="fa-solid fa-book mr-1"></i> Khata
            </button>
            <button onclick='openCustModal("edit", <?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-[#0E7490] bg-[#CFFAFE] border border-cyan-200 hover:bg-[#0E7490] hover:text-white p-2 rounded-xl transition" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this customer and all their Khata history?')">
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button type="submit" class="text-[#9F1239] bg-[#FFE4E6] border border-rose-200 hover:bg-[#E11D48] hover:text-white p-2 rounded-xl transition" title="Delete Customer"><i class="fa-solid fa-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($customers)): ?>
          <tr id="emptyCustRow"><td colspan="6" class="p-10 text-center text-slate-400">No customers found. Click <b>+ Add Customer</b> to get started.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Recent Udhar & Vasooli Activity (With Delete Button) -->
<div class="no-print animate-fade-up delay-3 box-violet bg-white rounded-2xl overflow-hidden">
  <div class="p-4 border-b border-slate-200 flex justify-between items-center">
    <h3 class="font-bold text-slate-900 text-base"><i class="fa-solid fa-clock-rotate-left text-[#B45309] mr-1.5"></i> Recent Udhar &amp; Vasooli Activity</h3>
    <span class="text-xs text-slate-500">Last 15 Khata entries (<?= $refillDueCount ?> refills due)</span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-[#F1F5F9] text-slate-600 uppercase"><tr><th class="p-3">Customer</th><th class="p-3">Type</th><th class="p-3">Amount</th><th class="p-3">Method</th><th class="p-3">Note</th><th class="p-3">Date</th><th class="p-3 text-center">Delete</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($recentUdharTxns as $t): ?>
          <tr>
            <td class="p-3 font-bold text-slate-800"><?= e($t['customer_name']) ?> <span class="font-mono text-slate-400"><?= e($t['customer_phone'] ?? '') ?></span></td>
            <td class="p-3"><span class="px-2.5 py-0.5 rounded-full font-bold <?= $t['txn_type'] === 'Payment' ? 'bg-[#D1FAE5] text-[#065F46]' : 'bg-[#FFE4E6] text-[#9F1239]' ?>"><?= e($t['txn_type'] === 'Payment' ? 'Vasooli' : 'Udhar') ?></span></td>
            <td class="p-3 font-mono font-bold tabular-nums <?= $t['txn_type'] === 'Payment' ? 'text-[#059669]' : 'text-[#E11D48]' ?>">Rs. <?= number_format((float)$t['amount'], 2) ?></td>
            <td class="p-3"><?= e($t['payment_method']) ?></td>
            <td class="p-3 text-slate-500"><?= e($t['note'] ?: '-') ?></td>
            <td class="p-3 text-slate-400 font-mono"><?= date('d M Y, h:i A', strtotime($t['created_at'])) ?></td>
            <td class="p-3 text-center">
              <form method="POST" class="inline" onsubmit="return confirm('Delete this Udhar transaction entry?')">
                <input type="hidden" name="action" value="delete_udhar_txn">
                <input type="hidden" name="txn_id" value="<?= (int)$t['id'] ?>">
                <button type="submit" class="text-[#9F1239] bg-[#FFE4E6] border border-rose-200 hover:bg-[#E11D48] hover:text-white px-2.5 py-1 rounded-lg font-bold transition" title="Delete Entry">
                  <i class="fa-solid fa-trash"></i>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($recentUdharTxns)): ?><tr><td colspan="7" class="p-5 text-center text-slate-400">No Udhar or Vasooli entries recorded yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="deleteTxnForm" method="POST" class="hidden">
  <input type="hidden" name="action" value="delete_udhar_txn">
  <input type="hidden" name="txn_id" id="delTxnId">
</form>

<!-- Add/Edit Customer Modal -->
<div id="custModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 border border-slate-300 shadow-2xl">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 id="cModalTitle" class="font-extrabold text-lg">Add Customer</h3>
      <button onclick="document.getElementById('custModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
      <input type="hidden" name="action" id="c_action" value="add">
      <input type="hidden" name="id" id="c_id">
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Full Name *</label><input type="text" name="name" id="c_name" required class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Phone</label><input type="text" name="phone" id="c_phone" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">City</label><input type="text" name="city" id="c_city" value="Lahore" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Next Refill Date</label><input type="date" name="next_refill_date" id="c_refill" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Chronic Condition</label><input type="text" name="chronic_condition" id="c_chronic" placeholder="e.g. Diabetes" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Allergies</label><input type="text" name="allergies" id="c_allergies" placeholder="e.g. Penicillin" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div id="openingUdharWrap" class="sm:col-span-2"><label class="block text-xs font-bold text-rose-700 mb-1">Opening Udhar / Debt (PKR, Optional)</label><input type="number" step="0.01" min="0" name="opening_udhar" id="c_opening_udhar" value="0" class="w-full border border-rose-300 rounded-xl px-3 py-2"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Address</label><input type="text" name="address" id="c_addr" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Clinical Notes</label><input type="text" name="notes" id="c_notes" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('custModal').classList.add('hidden')" class="px-4 py-2 rounded-full bg-[#F1F5F9] font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-full bg-[#B45309] hover:bg-[#92400E] text-white font-bold">Save Customer</button>
      </div>
    </form>
  </div>
</div>

<!-- Record Udhar / Vasooli Modal -->
<div id="udharModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 border border-slate-300 shadow-2xl">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 id="uModalTitle" class="font-extrabold text-lg">Record Udhar / Vasooli</h3>
      <button onclick="document.getElementById('udharModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form method="POST" class="space-y-3 text-sm">
      <input type="hidden" name="action" value="udhar_entry">
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Transaction Type *</label>
        <select name="txn_type" id="u_type" onchange="toggleUdharMethod()" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
          <option value="Payment">Receive Payment (Vasooli -)</option>
          <option value="Udhar">Give Udhar (Debt +)</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Customer *</label>
        <select name="customer_id" id="u_customer" required class="w-full border border-slate-300 rounded-xl px-3 py-2">
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (Debt: Rs. <?= number_format((float)($c['udhar_balance'] ?? 0), 0) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Amount (PKR) *</label>
        <input type="number" step="0.01" min="1" name="amount" id="u_amount" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-extrabold">
      </div>
      <div id="uMethodWrap">
        <label class="block text-xs font-bold text-slate-500 mb-1">Payment Method</label>
        <select name="payment_method" class="w-full border border-slate-300 rounded-xl px-3 py-2">
          <option value="Cash">Cash</option><option value="EasyPaisa/JazzCash">EasyPaisa / JazzCash</option><option value="Card">Bank / Card</option>
        </select>
      </div>
      <div id="uMedicineWrap">
        <label class="block text-xs font-bold text-slate-500 mb-1">Medicine / Syrup Details (Optional)</label>
        <input type="text" name="medicine_details" id="u_medicine_details" maxlength="500" placeholder="e.g. Paracetamol 500mg x 2, cough syrup x 1" class="w-full border border-slate-300 rounded-xl px-3 py-2">
      </div>
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Note / Reference</label>
        <input type="text" name="note" placeholder="e.g. Partial payment, slip #..." class="w-full border border-slate-300 rounded-xl px-3 py-2">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('udharModal').classList.add('hidden')" class="px-4 py-2 rounded-full bg-[#F1F5F9] font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold">Save Khata Entry</button>
      </div>
    </form>
  </div>
</div>

<!-- Customer Outstanding Udhar Details Modal -->
<div id="udharDetailsModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl max-w-3xl w-full p-6 border border-slate-300 shadow-2xl max-h-[88vh] flex flex-col">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <div>
        <h3 id="udharDetailsTitle" class="font-extrabold text-lg text-slate-800">Outstanding Udhar Details</h3>
        <p class="text-xs text-slate-500">Medicines and syrups on pending credit invoices</p>
      </div>
      <button type="button" onclick="document.getElementById('udharDetailsModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <div id="udharDetailsSummary" class="p-3 rounded-xl bg-rose-50 border border-rose-200 mb-3 text-sm"></div>
    <div id="udharDetailsContent" class="space-y-3 overflow-y-auto flex-1 pr-1 text-xs"></div>
  </div>
</div>

<!-- Customer Khata Ledger Modal -->
<div id="khataModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4 no-print">
  <div class="bg-white rounded-2xl max-w-xl w-full p-6 border border-slate-300 shadow-2xl max-h-[88vh] flex flex-col">
    <div class="flex justify-between items-center border-b pb-3 mb-3">
      <div>
        <h3 id="kName" class="font-extrabold text-lg text-slate-800">Customer Khata</h3>
        <p id="kMeta" class="text-xs text-slate-500"></p>
      </div>
      <button onclick="document.getElementById('khataModal').classList.add('hidden')" class="text-slate-400"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <div id="kSummary" class="p-3 rounded-xl bg-rose-50 border border-rose-200 flex justify-between items-center mb-3 text-sm"></div>
    <div id="kList" class="space-y-2 overflow-y-auto flex-1 pr-1 text-xs"></div>
  </div>
</div>

<script>
const PHARMACY_NAME = <?= json_encode($pharmacy['pharmacy_name']) ?>;

function applyCustomerView() {
  const q = document.getElementById('custSearch').value.toLowerCase();
  const mode = document.getElementById('custSort').value;
  const tbody = document.getElementById('customerTbody');
  const rows = Array.from(tbody.querySelectorAll('.cust-row'));

  rows.sort((a, b) => {
    if (mode === 'debt_desc' || mode === 'udhar_only') return parseFloat(b.dataset.debt) - parseFloat(a.dataset.debt);
    if (mode === 'newest') return parseInt(b.dataset.id) - parseInt(a.dataset.id);
    return a.dataset.name.localeCompare(b.dataset.name);
  });

  let sr = 1;
  rows.forEach(r => {
    tbody.appendChild(r);
    const okText = r.innerText.toLowerCase().includes(q);
    let okFilter = true;
    if (mode === 'udhar_only') okFilter = r.dataset.udhar === '1';
    else if (mode === 'refill_due') okFilter = r.dataset.due === '1';
    const visible = okText && okFilter;
    r.style.display = visible ? '' : 'none';
    if (visible) {
      const cell = r.querySelector('.sr-cell');
      if (cell) cell.textContent = sr++;
    }
  });
}
applyCustomerView();

function openCustModal(mode, d = null) {
  document.getElementById('custModal').classList.remove('hidden');
  document.getElementById('openingUdharWrap').classList.toggle('hidden', mode === 'edit');
  if (mode === 'edit' && d) {
    document.getElementById('cModalTitle').textContent = 'Edit Customer';
    document.getElementById('c_action').value = 'edit';
    document.getElementById('c_id').value = d.id;
    document.getElementById('c_name').value = d.name || '';
    document.getElementById('c_phone').value = d.phone || '';
    document.getElementById('c_city').value = d.city || 'Lahore';
    document.getElementById('c_refill').value = d.next_refill_date || '';
    document.getElementById('c_chronic').value = d.chronic_condition || '';
    document.getElementById('c_allergies').value = d.allergies || '';
    document.getElementById('c_addr').value = d.address || '';
    document.getElementById('c_notes').value = d.notes || '';
  } else {
    document.getElementById('cModalTitle').textContent = 'Add Customer';
    document.getElementById('c_action').value = 'add';
    document.getElementById('c_id').value = '';
    document.querySelector('#custModal form').reset();
  }
}

function toggleUdharMethod() {
  const isUdhar = document.getElementById('u_type').value === 'Udhar';
  document.getElementById('uMethodWrap').classList.toggle('hidden', isUdhar);
  document.getElementById('uMedicineWrap').classList.toggle('hidden', !isUdhar);
}
function openUdharModal(custId, type, name = '', due = '') {
  document.getElementById('u_type').value = type;
  if (custId) document.getElementById('u_customer').value = String(custId);
  document.getElementById('u_amount').value = due !== '' ? due : '';
  document.getElementById('u_medicine_details').value = '';
  document.getElementById('uModalTitle').textContent = type === 'Payment' ? ('Receive Vasooli' + (name ? ' — ' + name : '')) : 'Add Manual Udhar Entry';
  toggleUdharMethod();
  document.getElementById('udharModal').classList.remove('hidden');
}

function escapeUdharDetailsHtml(value) {
  const replacements = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};
  return String(value ?? '').replace(/[&<>"']/g, character => replacements[character]);
}

function formatUdharAmount(value) {
  const amount = Number.parseFloat(value);
  return Number.isFinite(amount) ? amount.toFixed(2) : '0.00';
}

async function viewUdharDetails(customerId) {
  const modal = document.getElementById('udharDetailsModal');
  const summary = document.getElementById('udharDetailsSummary');
  const content = document.getElementById('udharDetailsContent');
  document.getElementById('udharDetailsTitle').textContent = 'Outstanding Udhar Details';
  summary.textContent = 'Loading outstanding balance...';
  content.innerHTML = '';
  modal.classList.remove('hidden');

  try {
    const response = await fetch('customers.php?ajax_udhar_details=' + encodeURIComponent(customerId));
    const data = await response.json();
    if (!response.ok || !data.success) {
      throw new Error(data.message || 'Could not load Udhar details.');
    }

    document.getElementById('udharDetailsTitle').textContent = data.customer.name + ' — Udhar Details';
    summary.innerHTML = `
      <div class="flex flex-wrap justify-between gap-2">
        <span class="font-semibold text-slate-700">Total Outstanding: <b class="text-rose-700">Rs. ${formatUdharAmount(data.customer.udhar_balance)}</b></span>
        <span class="text-slate-600">Pending invoice Udhar: Rs. ${formatUdharAmount(data.invoice_debt)}</span>
        <span class="text-slate-600">Manual / opening Udhar: Rs. ${formatUdharAmount(data.manual_balance)}</span>
      </div>`;

    const invoiceCards = data.invoices.map(invoice => {
      const itemRows = invoice.items.length
        ? invoice.items.map(item => `
          <tr class="border-t border-slate-100">
            <td class="px-3 py-2 font-semibold text-slate-800">${escapeUdharDetailsHtml(item.medicine_name)}</td>
            <td class="px-3 py-2 text-right">${escapeUdharDetailsHtml(item.quantity)}</td>
            <td class="px-3 py-2 text-right">Rs. ${formatUdharAmount(item.unit_price)}</td>
            <td class="px-3 py-2 text-right font-bold">Rs. ${formatUdharAmount(item.total_price)}</td>
          </tr>`).join('')
        : '<tr><td colspan="4" class="px-3 py-3 text-center text-slate-500">No medicine line-items saved for this invoice.</td></tr>';

      return `
        <section class="rounded-xl border border-slate-200 overflow-hidden">
          <div class="flex flex-wrap justify-between items-center gap-2 p-3 bg-slate-50">
            <div>
              <p class="font-extrabold text-slate-800">Invoice ${escapeUdharDetailsHtml(invoice.invoice_no)}</p>
              <p class="text-slate-500">${escapeUdharDetailsHtml(invoice.created_at)}</p>
            </div>
            <p class="font-extrabold text-rose-700">Udhar Due: Rs. ${formatUdharAmount(invoice.udhar_amount)}</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left">
              <thead class="text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2">Medicine / Syrup</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Unit Price</th><th class="px-3 py-2 text-right">Total</th></tr></thead>
              <tbody>${itemRows}</tbody>
            </table>
          </div>
        </section>`;
    }).join('');

    const manualEntries = data.manual_entries.length
      ? `<section class="rounded-xl border border-amber-200 overflow-hidden">
          <div class="p-3 bg-amber-50 font-extrabold text-amber-900">Manual / Opening Udhar Entries</div>
          <div class="divide-y divide-slate-100">${data.manual_entries.map(entry => `
            <div class="p-3 flex flex-wrap justify-between gap-2">
              <div>
                <p class="font-semibold text-slate-800">${escapeUdharDetailsHtml(entry.note || 'No medicine details were recorded.')}</p>
                <p class="text-slate-500">${escapeUdharDetailsHtml(entry.created_at)} &bull; By ${escapeUdharDetailsHtml(entry.recorded_by)}</p>
              </div>
              <p class="font-bold text-amber-800">Recorded: Rs. ${formatUdharAmount(entry.amount)}</p>
            </div>`).join('')}</div>
        </section>`
      : (Number.parseFloat(data.manual_balance) > 0
        ? '<p class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900">Manual/opening balance has no linked medicine details.</p>'
        : '');

    content.innerHTML = (invoiceCards || '<p class="p-4 rounded-xl bg-slate-50 text-center text-slate-500">No unpaid POS invoices for this customer.</p>') + manualEntries;
  } catch (error) {
    content.innerHTML = `<p class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">${escapeUdharDetailsHtml(error.message || 'Could not load Udhar details.')}</p>`;
  }
}

function deleteTxn(txnId) {
  Swal.fire({ title: 'Delete Udhar Entry?', text: 'Customer Udhar balance will be updated accordingly.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, Delete' })
    .then(res => { if (res.isConfirmed) { document.getElementById('delTxnId').value = txnId; document.getElementById('deleteTxnForm').requestSubmit(); } });
}

async function viewKhata(cid) {
  const res = await fetch('customers.php?ajax_ledger=' + cid);
  const data = await res.json();
  if (!data.success) return;
  const c = data.customer;
  const bal = parseFloat(c.udhar_balance || 0);
  document.getElementById('kName').textContent = c.name + ' — Udhar Khata';
  document.getElementById('kMeta').textContent = (c.phone || 'No Phone') + ' • ' + (c.city || '');
  const phoneDigits = String(c.phone || '').replace(/[^0-9]/g, '');
  const waBtn = (bal > 0 && phoneDigits)
    ? `<a href="https://wa.me/${phoneDigits}?text=${encodeURIComponent('Assalam-o-Alaikum ' + c.name + ', reminder from ' + PHARMACY_NAME + ': Your pending Udhar balance is Rs. ' + bal.toFixed(2) + '.')}" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold"><i class="fa-brands fa-whatsapp mr-1"></i> Send Reminder</a>`
    : '';
  document.getElementById('kSummary').innerHTML = `<div><span class="text-slate-600 font-semibold">Pending Debt:</span> <b class="text-rose-700 text-base">Rs. ${bal.toFixed(2)}</b></div>${waBtn}`;
  document.getElementById('kList').innerHTML = data.transactions.length
    ? data.transactions.map(t => {
      const isPayment = t.txn_type === 'Payment';
      const transactionId = Number.parseInt(t.id, 10);
      return `
      <div class="p-3 rounded-xl border ${isPayment ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200'} flex justify-between items-center gap-2">
        <div class="min-w-0 flex-1">
          <p class="font-bold">${isPayment ? 'Vasooli Received' : 'Udhar Added'} (${escapeUdharDetailsHtml(t.payment_method)})</p>
          <p class="text-slate-500">${escapeUdharDetailsHtml(t.note || '-')} &bull; By ${escapeUdharDetailsHtml(t.recorded_by)}</p>
        </div>
        <div class="text-right shrink-0">
          <p class="font-extrabold ${isPayment ? 'text-emerald-700' : 'text-rose-700'}">${isPayment ? '-' : '+'} Rs. ${formatUdharAmount(t.amount)}</p>
          <p class="text-[10px] text-slate-400">${escapeUdharDetailsHtml(t.created_at)}</p>
        </div>
        ${Number.isSafeInteger(transactionId) && transactionId > 0 ? `<button type="button" onclick="deleteTxn(${transactionId})" class="px-2 py-1.5 rounded-lg bg-white border border-rose-300 text-rose-600 hover:bg-rose-600 hover:text-white" title="Delete Entry"><i class="fa-solid fa-trash"></i></button>` : ''}
      </div>`;
    }).join('')
    : '<p class="text-center text-slate-400 py-6">No Udhar transactions for this customer.</p>';
  document.getElementById('khataModal').classList.remove('hidden');
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
