<?php
require_once 'config.php';
requireAdmin();
$pageTitle = 'Customer Management';

// AJAX Khata Ledger Loader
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
                    $pdo->prepare("UPDATE customers SET udhar_balance = MAX(0, udhar_balance - ?) WHERE id = ?")->execute([$amount, $cid]);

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
                            $pdo->prepare("UPDATE sales SET total_amount = MAX(0, total_amount - ?), udhar_amount = MAX(0, udhar_amount - ?) WHERE id = ?")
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
                    $pdo->prepare("UPDATE customers SET udhar_balance = MAX(0, udhar_balance - ?) WHERE id = ?")->execute([$amt, $cid]);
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
$customers = $pdo->query("SELECT * FROM customers ORDER BY name COLLATE NOCASE ASC, id DESC")->fetchAll();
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
<div class="no-print animate-fade-up bg-white rounded-2xl border border-slate-200 shadow-sm px-6 py-5 mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
  <div>
    <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Customer Management</h1>
    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400 mt-1 flex items-center gap-2">
      <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span>
      <?= strtoupper(date('M Y')) ?> OVERVIEW
    </p>
  </div>
  <div class="inline-flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-2 rounded-xl text-xs font-bold shadow-sm">
    <i class="fa-regular fa-calendar"></i>
    <span><?= date('l, d M Y') ?></span>
  </div>
</div>

<!-- 2 Side-by-Side KPI Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-6">
  <div class="animate-fade-up box-hover bg-white rounded-2xl p-6 flex justify-between items-center" style="border: 1.5px solid #f59e0b; box-shadow: 0 8px 22px -8px rgba(245, 158, 11, 0.22);">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">TOTAL CUSTOMERS</p>
      <h3 class="text-3xl font-extrabold text-slate-900 mt-1 counter"><?= count($customers) ?></h3>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-2">ACTIVE PORTFOLIO</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center text-xl">
      <i class="fa-solid fa-users"></i>
    </div>
  </div>

  <div class="animate-fade-up delay-1 box-hover bg-white rounded-2xl p-6 flex justify-between items-center" style="border: 1.5px solid #f43f5e; box-shadow: 0 8px 22px -8px rgba(244, 63, 94, 0.22);">
    <div>
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">TOTAL OUTSTANDING DEBT</p>
      <h3 class="text-3xl font-extrabold text-rose-600 mt-1 counter">Rs. <?= number_format($totalUdhar, 0) ?></h3>
      <p class="text-[11px] font-bold uppercase tracking-wider text-rose-500 mt-2">TOTAL COLLECTION PENDING (<?= $udharCount ?> ACCOUNTS)</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center text-xl">
      <i class="fa-solid fa-file-invoice-dollar"></i>
    </div>
  </div>
</div>

<!-- Search, Sort & Action Buttons Row -->
<div class="no-print animate-fade-up delay-1 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3 mb-5">
  <div class="relative flex-1 max-w-md">
    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-400 text-sm"></i>
    <input type="text" id="custSearch" onkeyup="applyCustomerView()" placeholder="Search by name or phone..."
      class="w-full bg-white border border-slate-300 rounded-xl pl-10 pr-4 py-2.5 text-sm shadow-sm focus:outline-none focus:border-amber-500">
  </div>

  <div class="flex flex-wrap items-center gap-2.5">
    <label for="custSort" class="text-[11px] font-bold uppercase tracking-wider text-slate-500">SORT BY:</label>
    <select id="custSort" onchange="applyCustomerView()" class="bg-white border border-slate-300 rounded-xl px-3.5 py-2 text-xs font-bold text-slate-700 shadow-sm">
      <option value="name_asc" <?= $initialFilter === 'all' ? 'selected' : '' ?>>Name (A-Z)</option>
      <option value="debt_desc">Highest Debt First</option>
      <option value="udhar_only" <?= $initialFilter === 'udhar' ? 'selected' : '' ?>>Udhar Pending Only</option>
      <option value="refill_due">Refill Due (&le;7 Days)</option>
      <option value="newest">Newest First</option>
    </select>

    <button type="button" onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white hover:text-white px-4 py-2.5 rounded-xl font-bold text-xs border border-blue-700 shadow">
      <i class="fa-solid fa-print mr-1.5"></i> Print / Save PDF
    </button>
    <button type="button" onclick="openUdharModal(null, 'Udhar')" class="bg-rose-700 hover:bg-rose-800 text-white hover:text-white px-4 py-2.5 rounded-xl font-bold text-xs border border-rose-800 shadow">
      <i class="fa-solid fa-hand-holding-dollar mr-1"></i> Add Udhar
    </button>
    <button type="button" onclick="openCustModal('add')" class="bg-amber-800 hover:bg-amber-900 text-white hover:text-white px-4 py-2.5 rounded-xl font-bold text-xs border border-amber-900 shadow">
      <i class="fa-solid fa-user-plus mr-1.5"></i> Add Customer
    </button>
  </div>
</div>

<!-- Customer Table -->
<div class="animate-fade-up delay-2 bg-white rounded-2xl border border-slate-200 shadow-md overflow-hidden mb-6">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-sm" id="customerTable">
      <thead style="background: linear-gradient(90deg, #92400e, #78350f);" class="text-white uppercase text-[11px] font-extrabold tracking-wider">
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
        <tr class="cust-row hover:bg-amber-50/40 transition"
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
                <span class="text-[10px] px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 font-bold"><?= e($c['chronic_condition']) ?></span>
              <?php endif; ?>
              <?php if (!empty($c['next_refill_date'])): ?>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold <?= $due ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' ?>">Refill: <?= e($c['next_refill_date']) ?></span>
              <?php endif; ?>
              <?php if (!empty($c['allergies'])): ?>
                <span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold">Allergy: <?= e($c['allergies']) ?></span>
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
              <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-extrabold bg-rose-100 text-rose-700 border border-rose-300">
                Rs. <?= number_format($udhar, 2) ?>
              </span>
            <?php else: ?>
              <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700 border border-emerald-300">
                Rs. 0 (Clear)
              </span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3.5 text-center whitespace-nowrap space-x-1 no-print">
            <?php if ($udhar > 0): ?>
              <button onclick='openUdharModal(<?= (int)$c["id"] ?>, "Payment", <?= json_encode($c["name"]) ?>, <?= $udhar ?>)'
                class="bg-emerald-600 hover:bg-emerald-700 text-white hover:text-white px-2.5 py-1.5 rounded-xl text-xs font-bold" title="Receive Vasooli (Moves to Sales History)">
                <i class="fa-solid fa-money-bill-wave mr-1"></i> Vasooli
              </button>
              <form method="POST" class="inline" onsubmit="return confirm('Delete all Udhar balance and pending Udhar bills for <?= e($c['name']) ?>?')">
                <input type="hidden" name="action" value="clear_udhar">
                <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                <button type="submit" class="bg-rose-50 border border-rose-300 text-rose-700 hover:bg-rose-600 hover:text-white px-2.5 py-1.5 rounded-xl text-xs font-bold" title="Delete Udhar">
                  <i class="fa-solid fa-eraser mr-1"></i> Del Udhar
                </button>
              </form>
            <?php endif; ?>
            <button onclick='viewKhata(<?= (int)$c["id"] ?>)' class="bg-indigo-50 text-indigo-700 border border-indigo-300 hover:bg-indigo-600 hover:text-white px-2.5 py-1.5 rounded-xl text-xs font-bold" title="View Khata Ledger">
              <i class="fa-solid fa-book mr-1"></i> Khata
            </button>
            <button onclick='openCustModal("edit", <?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600 bg-blue-50 border border-blue-200 hover:bg-blue-600 hover:text-white p-2 rounded-xl" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this customer and all their Khata history?')">
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button type="submit" class="text-rose-600 bg-rose-50 border border-rose-200 hover:bg-rose-600 hover:text-white p-2 rounded-xl" title="Delete Customer"><i class="fa-solid fa-trash"></i></button>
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
<div class="no-print animate-fade-up delay-3 box-purple bg-white rounded-2xl overflow-hidden">
  <div class="p-4 border-b border-slate-200 flex justify-between items-center">
    <h3 class="font-extrabold text-slate-800 text-base"><i class="fa-solid fa-clock-rotate-left text-amber-600 mr-1.5"></i> Recent Udhar &amp; Vasooli Activity</h3>
    <span class="text-xs text-slate-500">Last 15 Khata entries (<?= $refillDueCount ?> refills due)</span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-100/80 text-slate-500 uppercase"><tr><th class="p-3">Customer</th><th class="p-3">Type</th><th class="p-3">Amount</th><th class="p-3">Method</th><th class="p-3">Note</th><th class="p-3">Date</th><th class="p-3 text-center">Delete</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($recentUdharTxns as $t): ?>
          <tr>
            <td class="p-3 font-bold text-slate-800"><?= e($t['customer_name']) ?> <span class="font-mono text-slate-400"><?= e($t['customer_phone'] ?? '') ?></span></td>
            <td class="p-3"><span class="px-2 py-0.5 rounded-full font-bold <?= $t['txn_type'] === 'Payment' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>"><?= e($t['txn_type'] === 'Payment' ? 'Vasooli' : 'Udhar') ?></span></td>
            <td class="p-3 font-extrabold <?= $t['txn_type'] === 'Payment' ? 'text-emerald-700' : 'text-rose-700' ?>">Rs. <?= number_format((float)$t['amount'], 2) ?></td>
            <td class="p-3"><?= e($t['payment_method']) ?></td>
            <td class="p-3 text-slate-500"><?= e($t['note'] ?: '-') ?></td>
            <td class="p-3 text-slate-400"><?= date('d M Y, h:i A', strtotime($t['created_at'])) ?></td>
            <td class="p-3 text-center">
              <form method="POST" class="inline" onsubmit="return confirm('Delete this Udhar transaction entry?')">
                <input type="hidden" name="action" value="delete_udhar_txn">
                <input type="hidden" name="txn_id" value="<?= (int)$t['id'] ?>">
                <button type="submit" class="text-rose-600 bg-rose-50 border border-rose-200 hover:bg-rose-600 hover:text-white px-2.5 py-1 rounded-lg font-bold" title="Delete Entry">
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
        <button type="button" onclick="document.getElementById('custModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 text-white font-bold">Save Customer</button>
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
      <div>
        <label class="block text-xs font-bold text-slate-500 mb-1">Note / Reference</label>
        <input type="text" name="note" placeholder="e.g. Partial payment, slip #..." class="w-full border border-slate-300 rounded-xl px-3 py-2">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('udharModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 text-white font-bold">Save Khata Entry</button>
      </div>
    </form>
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
  document.getElementById('uMethodWrap').classList.toggle('hidden', document.getElementById('u_type').value === 'Udhar');
}
function openUdharModal(custId, type, name = '', due = '') {
  document.getElementById('u_type').value = type;
  if (custId) document.getElementById('u_customer').value = String(custId);
  document.getElementById('u_amount').value = due !== '' ? due : '';
  document.getElementById('uModalTitle').textContent = type === 'Payment' ? ('Receive Vasooli' + (name ? ' — ' + name : '')) : 'Add Manual Udhar Entry';
  toggleUdharMethod();
  document.getElementById('udharModal').classList.remove('hidden');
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
    ? data.transactions.map(t => `
      <div class="p-3 rounded-xl border ${t.txn_type === 'Payment' ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200'} flex justify-between items-center gap-2">
        <div class="min-w-0 flex-1">
          <p class="font-bold">${t.txn_type === 'Payment' ? 'Vasooli Received' : 'Udhar Added'} (${t.payment_method})</p>
          <p class="text-slate-500">${t.note || '-'} &bull; By ${t.recorded_by}</p>
        </div>
        <div class="text-right shrink-0">
          <p class="font-extrabold ${t.txn_type === 'Payment' ? 'text-emerald-700' : 'text-rose-700'}">${t.txn_type === 'Payment' ? '-' : '+'} Rs. ${parseFloat(t.amount).toFixed(2)}</p>
          <p class="text-[10px] text-slate-400">${t.created_at}</p>
        </div>
        <button type="button" onclick="deleteTxn(${t.id})" class="px-2 py-1.5 rounded-lg bg-white border border-rose-300 text-rose-600 hover:bg-rose-600 hover:text-white" title="Delete Entry">
          <i class="fa-solid fa-trash"></i>
        </button>
      </div>`).join('')
    : '<p class="text-center text-slate-400 py-6">No Udhar transactions for this customer.</p>';
  document.getElementById('khataModal').classList.remove('hidden');
}
</script>

<?php include 'includes/layout_bottom.php'; ?>
