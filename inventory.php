<?php
require_once 'config.php';
requireRole(['Admin', 'Inventory Manager']);
$pageTitle = 'Medicine Inventory';

if (($_GET['download'] ?? '') === 'template') {
    if (!canManageInventory()) {
        http_response_code(403);
        exit('Access denied.');
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="medicine-import-template.csv"');
    header('X-Content-Type-Options: nosniff');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'wb');
    fputcsv($output, ['Name', 'Generic Name', 'Strength', 'Manufacturer', 'Category', 'Batch No', 'Manufacturing Date', 'Expiry Date', 'Quantity', 'Cost Price', 'Selling Price', 'Min Stock', 'Rx Required', 'Cold Chain']);
    fclose($output);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!canManageInventory()) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Access Denied! Inventory Manager access is required.'];
        header("Location: inventory.php"); exit;
    }

    $action = $_POST['action'] ?? '';
    $editVariant = $_POST['variants'][0] ?? [];
    if (!is_array($editVariant)) $editVariant = [];
    $editValue = static fn($field): string => is_scalar($editVariant[$field] ?? null) ? trim((string)$editVariant[$field]) : '';
    $minStockValue = $editVariant['min_stock'] ?? ($_POST['min_stock'] ?? 15);
    $minStock = max(1, is_scalar($minStockValue) ? (int)$minStockValue : 15);

    if ($action === 'import') {
        $upload = $_FILES['medicine_file'] ?? null;
        if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5 * 1024 * 1024) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Choose a valid CSV file smaller than 5 MB.'];
            header('Location: inventory.php'); exit;
        }

        $expectedHeaders = ['Name', 'Generic Name', 'Strength', 'Manufacturer', 'Category', 'Batch No', 'Manufacturing Date', 'Expiry Date', 'Quantity', 'Cost Price', 'Selling Price', 'Min Stock', 'Rx Required', 'Cold Chain'];
        $stream = fopen($upload['tmp_name'], 'rb');
        if ($stream === false) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not read the uploaded CSV file.'];
            header('Location: inventory.php'); exit;
        }

        $importCommitted = false;
        try {
            $headers = fgetcsv($stream);
            if (!is_array($headers) || count($headers) !== count($expectedHeaders)) {
                throw new RuntimeException('The CSV header does not match the downloaded medicine template.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
            if (array_map(static fn($header) => strtolower(trim((string)$header)), $headers)
                !== array_map('strtolower', $expectedHeaders)) {
                throw new RuntimeException('The CSV header does not match the downloaded medicine template.');
            }

            $manufacturerNames = [];
            foreach ($pdo->query('SELECT company_name FROM manufacturers')->fetchAll(PDO::FETCH_COLUMN) as $companyName) {
                $manufacturerNames[strtolower(trim($companyName))] = $companyName;
            }
            $validDate = static function (string $value): bool {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                $errors = DateTimeImmutable::getLastErrors();
                return $date
                    && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                    && $date->format('Y-m-d') === $value;
            };
            $parseFlag = static function (string $value, string $label): int {
                $normalized = strtolower(trim($value));
                if ($normalized === '' || in_array($normalized, ['0', 'no', 'false'], true)) return 0;
                if (in_array($normalized, ['1', 'yes', 'true'], true)) return 1;
                throw new RuntimeException("$label must be 0/1 or Yes/No.");
            };

            $rows = [];
            $line = 1;
            while (($row = fgetcsv($stream)) !== false) {
                $line++;
                if (count($row) === 1 && trim((string)$row[0]) === '') continue;
                if (count($row) !== count($expectedHeaders)) {
                    throw new RuntimeException("CSV row $line has the wrong number of columns.");
                }
                $medicine = array_combine($expectedHeaders, array_map('trim', $row));
                foreach (['Name', 'Category', 'Batch No', 'Manufacturing Date', 'Expiry Date', 'Quantity', 'Cost Price', 'Selling Price'] as $required) {
                    if ($medicine[$required] === '') throw new RuntimeException("CSV row $line is missing $required.");
                }
                $quantity = filter_var($medicine['Quantity'], FILTER_VALIDATE_INT);
                $rowMinStock = $medicine['Min Stock'] === '' ? 15 : filter_var($medicine['Min Stock'], FILTER_VALIDATE_INT);
                if ($quantity === false || $quantity < 0 || $rowMinStock === false || $rowMinStock < 1) {
                    throw new RuntimeException("CSV row $line has an invalid quantity or minimum stock.");
                }
                foreach (['Cost Price', 'Selling Price'] as $priceField) {
                    if (!is_numeric($medicine[$priceField]) || !is_finite((float)$medicine[$priceField]) || (float)$medicine[$priceField] < 0) {
                        throw new RuntimeException("CSV row $line has an invalid $priceField.");
                    }
                }
                if (!$validDate($medicine['Manufacturing Date']) || !$validDate($medicine['Expiry Date'])
                    || $medicine['Manufacturing Date'] > $medicine['Expiry Date']) {
                    throw new RuntimeException("CSV row $line has invalid manufacturing or expiry dates.");
                }
                $manufacturerKey = strtolower($medicine['Manufacturer']);
                if ($manufacturerKey !== '' && !isset($manufacturerNames[$manufacturerKey])) {
                    throw new RuntimeException("CSV row $line refers to an unknown manufacturer. Add it in Manufacturer Management first.");
                }
                $rows[] = [
                    $medicine['Name'], $medicine['Generic Name'] ?: null, $medicine['Strength'] ?: null,
                    $manufacturerKey === '' ? null : $manufacturerNames[$manufacturerKey], $medicine['Category'],
                    $medicine['Batch No'], $medicine['Manufacturing Date'], $medicine['Expiry Date'],
                    $quantity, (float)$medicine['Cost Price'], (float)$medicine['Selling Price'], $rowMinStock,
                    $parseFlag($medicine['Rx Required'], 'Rx Required'), $parseFlag($medicine['Cold Chain'], 'Cold Chain')
                ];
            }
            fclose($stream);
            if (!$rows) throw new RuntimeException('The CSV has no medicine rows to import.');

            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO medicines (name, generic_name, strength, manufacturer, category, batch_no, manufacturing_date, expiry_date, quantity, cost_price, selling_price, min_stock, requires_rx, is_cold_chain) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($rows as $row) $insert->execute($row);
            $pdo->commit();
            $importCommitted = true;
            syncInventoryExcel($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => count($rows) . ' medicines imported successfully.'];
        } catch (Throwable $error) {
            if (is_resource($stream)) fclose($stream);
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = $importCommitted
                ? 'Medicines were imported, but the inventory CSV could not be refreshed: '
                : 'Medicine import failed: ';
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $message . $error->getMessage()];
        }
        header('Location: inventory.php'); exit;
    }

    if ($action === 'edit') {
        $manufacturingDate = $editValue('manufacturing_date');
        $expiryDate = $editValue('expiry_date');
        $manufactured = DateTimeImmutable::createFromFormat('!Y-m-d', $manufacturingDate);
        $manufacturingErrors = DateTimeImmutable::getLastErrors();
        $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
        $expiryErrors = DateTimeImmutable::getLastErrors();
        $validManufacturingDate = $manufactured
            && ($manufacturingErrors === false || ($manufacturingErrors['warning_count'] === 0 && $manufacturingErrors['error_count'] === 0))
            && $manufactured->format('Y-m-d') === $manufacturingDate;
        $validExpiryDate = $expiry
            && ($expiryErrors === false || ($expiryErrors['warning_count'] === 0 && $expiryErrors['error_count'] === 0))
            && $expiry->format('Y-m-d') === $expiryDate;

        if (!$validManufacturingDate || !$validExpiryDate || $manufactured > $expiry) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Enter valid manufacturing and expiry dates; manufacturing date must not be after expiry.'];
            header("Location: inventory.php"); exit;
        }
        $quantity = filter_var($editValue('quantity'), FILTER_VALIDATE_INT);
        $costPrice = $editValue('cost_price');
        $sellingPrice = $editValue('selling_price');
        if ($editValue('batch_no') === '' || $quantity === false || $quantity < 0
            || !is_numeric($costPrice) || !is_finite((float)$costPrice) || (float)$costPrice < 0
            || !is_numeric($sellingPrice) || !is_finite((float)$sellingPrice) || (float)$sellingPrice < 0) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Enter a valid batch, stock quantity, cost price, and selling price.'];
            header("Location: inventory.php"); exit;
        }
    }

    $manufacturerName = trim($_POST['manufacturer'] ?? '');
    if ($manufacturerName !== '') {
        $manufacturerCheck = $pdo->prepare('SELECT company_name FROM manufacturers WHERE company_name = ?');
        $manufacturerCheck->execute([$manufacturerName]);
        $manufacturerName = (string)$manufacturerCheck->fetchColumn();
        if ($manufacturerName === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a manufacturer from Manufacturer Management.'];
            header('Location: inventory.php'); exit;
        }
    }

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $genericName = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $variants = $_POST['variants'] ?? null;
        $validVariants = [];
        $addError = '';
        $isValidDate = static function (string $value): bool {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            $errors = DateTimeImmutable::getLastErrors();
            return $date
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format('Y-m-d') === $value;
        };

        if ($name === '' || $category === '') {
            $addError = 'Medicine name and category are required.';
        } elseif (!is_array($variants) || !$variants) {
            $addError = 'Add at least one strength and price variant.';
        } else {
            foreach ($variants as $variant) {
                if (!is_array($variant)) {
                    $addError = 'A medicine strength entry is invalid.';
                    break;
                }
                $value = static fn($field): string => is_scalar($field) ? trim((string)$field) : '';
                $strength = $value($variant['strength'] ?? '');
                $batchNo = $value($variant['batch_no'] ?? '');
                $variantManufacturingDate = $value($variant['manufacturing_date'] ?? '');
                $variantExpiryDate = $value($variant['expiry_date'] ?? '');
                $quantity = filter_var($value($variant['quantity'] ?? ''), FILTER_VALIDATE_INT);
                $variantMinStock = filter_var($value($variant['min_stock'] ?? ''), FILTER_VALIDATE_INT);
                $costPrice = $value($variant['cost_price'] ?? '');
                $sellingPrice = $value($variant['selling_price'] ?? '');

                if ($strength === '' || $batchNo === '' || !$isValidDate($variantManufacturingDate)
                    || !$isValidDate($variantExpiryDate) || $variantManufacturingDate > $variantExpiryDate
                    || $quantity === false || $quantity < 0 || $variantMinStock === false || $variantMinStock < 1
                    || !is_numeric($costPrice) || !is_finite((float)$costPrice) || (float)$costPrice < 0
                    || !is_numeric($sellingPrice) || !is_finite((float)$sellingPrice) || (float)$sellingPrice < 0) {
                    $addError = 'Each strength needs a valid batch, dates, stock quantity, minimum stock, cost price, and selling price.';
                    break;
                }

                $validVariants[] = [
                    $strength, $batchNo, $variantManufacturingDate, $variantExpiryDate,
                    $quantity, (float)$costPrice, (float)$sellingPrice, $variantMinStock
                ];
            }
        }

        if ($addError !== '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $addError];
            header('Location: inventory.php'); exit;
        }

        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO medicines (name, generic_name, strength, manufacturer, category, batch_no, manufacturing_date, expiry_date, quantity, cost_price, selling_price, min_stock) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($validVariants as $variant) {
                $insert->execute([
                    $name, $genericName ?: null, $variant[0], $manufacturerName ?: null, $category,
                    $variant[1], $variant[2], $variant[3], $variant[4], $variant[5], $variant[6], $variant[7]
                ]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => count($validVariants) . ' strength variant(s) added successfully!'];
    } elseif ($action === 'edit') {
        $medicineId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $existingStatement = $pdo->prepare('SELECT name, generic_name, manufacturer, category FROM medicines WHERE id = ?');
        $existingStatement->execute([$medicineId ?: 0]);
        $existingMedicine = $existingStatement->fetch();
        if (!$existingMedicine) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Medicine record not found.'];
            header('Location: inventory.php'); exit;
        }

        $name = trim($_POST['name'] ?? '');
        $genericName = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE medicines SET name=?, generic_name=?, manufacturer=?, category=? WHERE lower(trim(name))=lower(trim(?)) AND lower(trim(COALESCE(generic_name,'')))=lower(trim(COALESCE(?,''))) AND lower(trim(COALESCE(manufacturer,'')))=lower(trim(COALESCE(?,''))) AND lower(trim(category))=lower(trim(?))")
                ->execute([
                    $name, $genericName ?: null, $manufacturerName ?: null, $category,
                    $existingMedicine['name'], $existingMedicine['generic_name'], $existingMedicine['manufacturer'], $existingMedicine['category']
                ]);
            $pdo->prepare("UPDATE medicines SET strength=?, batch_no=?, manufacturing_date=?, expiry_date=?, quantity=?, cost_price=?, selling_price=?, min_stock=? WHERE id=?")
                ->execute([
                    $editValue('strength'), $editValue('batch_no'), $manufacturingDate, $expiryDate,
                    (int)$editValue('quantity'), (float)$editValue('cost_price'), (float)$editValue('selling_price'),
                    $minStock, $medicineId
                ]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine updated successfully!'];
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM medicines WHERE id = ?")->execute([(int)$_POST['id']]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine deleted!'];
    }
    syncInventoryExcel($pdo);
    header("Location: inventory.php"); exit;
}

$medicines = $pdo->query("SELECT * FROM medicines ORDER BY quantity ASC, id DESC")->fetchAll();
$manufacturers = $pdo->query("SELECT company_name FROM manufacturers ORDER BY company_name ASC")->fetchAll(PDO::FETCH_COLUMN);
include 'includes/layout_top.php';
?>

<div class="animate-fade-up bg-white p-4 rounded-2xl shadow-sm border border-slate-100 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3 mb-6">
  <div class="flex flex-col sm:flex-row gap-3 flex-1">
    <div class="relative flex-1">
      <i class="fa-solid fa-magnifying-glass absolute left-4 top-3.5 text-slate-400"></i>
      <input type="text" id="liveSearch" onkeyup="filterTable()" placeholder="Search medicine, salt, manufacturer, or batch..."
        class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-11 pr-4 py-2.5 text-sm focus:outline-none focus:bg-white focus:border-emerald-500">
    </div>
    <select id="catFilter" onchange="filterTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-emerald-500">
      <option value="all">All Categories</option>
      <option value="Tablet">Tablet</option><option value="Capsule">Capsule</option>
      <option value="Syrup">Syrup</option><option value="Antibiotic">Antibiotic</option>
      <option value="Injection">Injection</option><option value="Drops">Drops</option>
      <option value="Cream/Gel">Cream/Gel</option>
    </select>
    <select id="statusFilter" onchange="filterTable()" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-emerald-500">
      <option value="all">All Stock</option>
      <option value="out">Out of Stock (0)</option>
      <option value="low">Low Stock</option>
      <option value="expiring">Expired / Expiring (&le;30d)</option>
    </select>
  </div>

  <?php if (canManageInventory()): ?>
  <button onclick="openModal('add')" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg transform hover:-translate-y-0.5 transition-all">
    <i class="fa-solid fa-plus mr-1.5"></i> Add Medicine
  </button>
  <?php else: ?>
  <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-xs font-bold flex items-center justify-center gap-2">
    <i class="fa-solid fa-lock"></i> View-Only Mode
  </div>
  <?php endif; ?>
</div>

<?php if (canManageInventory()): ?>
<div class="animate-fade-up delay-1 bg-white p-4 rounded-2xl shadow-sm border border-slate-100 mb-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
  <div>
    <h3 class="font-bold text-slate-800"><i class="fa-solid fa-file-excel text-emerald-600 mr-1"></i> Bulk Medicine Import</h3>
    <p class="text-xs text-slate-500 mt-1">Download the CSV template, fill it in Excel, and upload it. Every row is checked before any medicines are saved.</p>
  </div>
  <div class="flex flex-col sm:flex-row gap-2">
    <a href="inventory.php?download=template" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-emerald-200 text-emerald-800 font-bold text-sm hover:bg-emerald-50">
      <i class="fa-solid fa-download"></i> Download Blank Template
    </a>
    <form method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row gap-2">
      <input type="hidden" name="action" value="import">
      <input type="file" name="medicine_file" accept=".csv,text/csv" required class="max-w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:font-semibold">
      <button type="submit" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm whitespace-nowrap">
        <i class="fa-solid fa-upload mr-1"></i> Import CSV
      </button>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="animate-fade-up delay-1 bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" id="medTable">
      <thead class="bg-slate-50 text-slate-500 uppercase text-[10px] border-b border-slate-100">
        <tr>
          <th class="p-3">Medicine &amp; Manufacturer</th><th class="p-3">Category</th><th class="p-3">Batch No</th>
          <th class="p-3">Manufactured / Expiry</th><th class="p-3">Stock</th><th class="p-3">Selling Price</th>
          <?php if (canManageInventory()): ?><th class="p-3 text-center">Actions</th><?php endif; ?>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($medicines as $m):
          $isExp = strtotime($m['expiry_date']) < time();
          $isSoon = !$isExp && strtotime($m['expiry_date']) <= strtotime('+30 days');
          $isOut = (int)$m['quantity'] === 0;
          $threshold = max(1, (int)($m['min_stock'] ?? 15));
          $isLow = !$isOut && (int)$m['quantity'] < $threshold;
        ?>
        <tr class="hover:bg-teal-700 transition med-row"
            data-cat="<?= e($m['category']) ?>" data-out="<?= $isOut ? '1' : '0' ?>"
            data-low="<?= $isLow ? '1' : '0' ?>" data-exp="<?= ($isExp || $isSoon) ? '1' : '0' ?>">
          <td class="p-3">
            <div class="flex items-center gap-3">
              <div class="w-9 h-9 rounded-xl <?= $isOut ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' ?> flex items-center justify-center shrink-0"><i class="fa-solid fa-capsules"></i></div>
              <div>
                <p class="font-bold text-slate-800"><?= e($m['name']) ?></p>
                <p class="text-xs text-slate-400"><?= e($m['generic_name']) ?> <?= !empty($m['strength']) ? '&bull; ' . e($m['strength']) : '' ?> <?= $m['manufacturer'] ? '&bull; ' . e($m['manufacturer']) : '' ?></p>
              </div>
            </div>
          </td>
          <td class="p-3">
            <span class="px-2.5 py-0.5 rounded-full text-xs bg-slate-100 text-slate-600 font-semibold"><?= e($m['category']) ?></span>
          </td>
          <td class="p-3 text-xs font-mono text-slate-600"><?= e($m['batch_no']) ?></td>
          <td class="p-3 text-xs">
            <p class="text-slate-500">Mfg: <?= e($m['manufacturing_date'] ?: '-') ?></p>
            <span class="font-bold <?= $isExp ? 'text-rose-700' : ($isSoon ? 'text-orange-700' : 'text-slate-600') ?>"><?= e($m['expiry_date']) ?> <?= $isExp ? '(Expired)' : '' ?></span>
          </td>
          <td class="p-3">
            <?php if ($isOut): ?>
              <span class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-rose-100 text-rose-700 animate-pulse">Out of Stock (0)</span>
            <?php else: ?>
              <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $isLow ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>"><?= (int)$m['quantity'] ?> units</span>
            <?php endif; ?>
          </td>
          <td class="p-3 font-extrabold text-slate-800">Rs. <?= number_format((float)$m['selling_price'], 2) ?></td>
          <?php if (canManageInventory()): ?>
          <td class="p-3 text-center whitespace-nowrap space-x-1">
            <button onclick='openModal("edit", <?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-blue-600 hover:bg-blue-50 p-2 rounded-xl transition" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>
            <button onclick='confirmDelete(<?= (int)$m["id"] ?>, <?= json_encode($m["name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-rose-600 hover:bg-rose-50 p-2 rounded-xl transition" title="Delete"><i class="fa-solid fa-trash"></i></button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (canManageInventory()): ?>
<form id="deleteForm" method="POST" class="hidden"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="deleteId"></form>

<!-- Add/Edit Modal -->
<div id="medModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-6 transform transition-all scale-95 opacity-0 max-h-[92vh] overflow-y-auto" id="medModalBox">
    <div class="flex justify-between items-center border-b pb-3 mb-4">
      <h3 id="modalTitle" class="text-lg font-extrabold text-slate-800">Add Medicine</h3>
      <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form id="medicineForm" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-sm">
      <input type="hidden" name="action" id="formAction" value="add"><input type="hidden" name="id" id="medId">
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Medicine Name (without strength) *</label><input type="text" name="name" id="f_name" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Generic / Salt Formula</label><input type="text" name="generic_name" id="f_generic" class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Manufacturer</label><select name="manufacturer" id="f_manufacturer" class="w-full border border-slate-200 rounded-xl px-3 py-2"><option value="">Select manufacturer (optional)</option><?php foreach ($manufacturers as $manufacturer): ?><option value="<?= e($manufacturer) ?>"><?= e($manufacturer) ?></option><?php endforeach; ?></select><a href="manufacturers.php" class="text-[11px] text-emerald-700 hover:underline">Manage manufacturers</a></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Category *</label><select name="category" id="f_category" class="w-full border border-slate-200 rounded-xl px-3 py-2"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Antibiotic</option><option>Injection</option><option>Drops</option><option>Cream/Gel</option></select></div>
      <div class="sm:col-span-2 lg:col-span-3 rounded-xl border border-emerald-100 bg-emerald-50/50 p-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
          <div><p class="font-bold text-slate-800">Strengths, Stock &amp; Prices</p><p class="text-[11px] text-slate-500">Add a row for each strength and batch; set its own stock and prices.</p></div>
          <button type="button" id="addStrengthButton" onclick="addMedicineVariant()" class="px-3 py-2 rounded-lg bg-white border border-emerald-200 text-emerald-800 text-xs font-bold"><i class="fa-solid fa-plus mr-1"></i> Add Strength</button>
        </div>
        <div id="medicineVariants" class="space-y-3"></div>
      </div>
      <div class="sm:col-span-2 lg:col-span-3 flex justify-end gap-2 mt-2">
        <button type="button" onclick="closeModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 font-semibold">Cancel</button>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">Save Medicine</button>
      </div>
      <template id="medicineVariantTemplate">
        <div class="medicine-variant grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 rounded-lg border border-slate-200 bg-white p-3">
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Strength *</label><input type="text" data-field="strength" placeholder="e.g. 20 mg" class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label><input type="text" data-field="batch_no" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Manufacturing Date *</label><input type="date" data-field="manufacturing_date" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label><input type="date" data-field="expiry_date" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Stock Quantity *</label><input type="number" data-field="quantity" min="0" step="1" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Min Stock Alert</label><input type="number" data-field="min_stock" min="1" value="15" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Cost Price (PKR) *</label><input type="number" data-field="cost_price" step="0.01" min="0" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Selling Price (PKR) *</label><input type="number" data-field="selling_price" step="0.01" min="0" required class="w-full border border-slate-200 rounded-xl px-3 py-2"></div>
          <div class="sm:col-span-2 lg:col-span-4 flex justify-end"><button type="button" class="remove-medicine-variant px-3 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200"><i class="fa-solid fa-trash mr-1"></i> Remove Strength</button></div>
        </div>
      </template>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
function filterTable() {
  const q = document.getElementById('liveSearch').value.toLowerCase();
  const cat = document.getElementById('catFilter').value;
  const st = document.getElementById('statusFilter').value;
  document.querySelectorAll('.med-row').forEach(row => {
    const matchText = row.innerText.toLowerCase().includes(q);
    const matchCat = (cat === 'all') || (row.dataset.cat === cat);
    let matchStatus = true;
    if (st === 'out') matchStatus = row.dataset.out === '1';
    if (st === 'low') matchStatus = row.dataset.low === '1';
    if (st === 'expiring') matchStatus = row.dataset.exp === '1';
    row.style.display = (matchText && matchCat && matchStatus) ? '' : 'none';
  });
}

<?php if (canManageInventory()): ?>
let medicineVariantIndex = 0;

function addMedicineVariant(data = {}) {
  const container = document.getElementById('medicineVariants');
  const index = medicineVariantIndex++;
  const fragment = document.getElementById('medicineVariantTemplate').content.cloneNode(true);
  const row = fragment.querySelector('.medicine-variant');
  const isEdit = document.getElementById('formAction').value === 'edit';

  row.querySelectorAll('[data-field]').forEach(input => {
    const field = input.dataset.field;
    input.name = `variants[${index}][${field}]`;
    input.value = data[field] == null ? (field === 'min_stock' ? '15' : '') : data[field];
    if (field === 'strength') input.required = !isEdit;
  });
  row.querySelector('.remove-medicine-variant').addEventListener('click', () => {
    row.remove();
    updateMedicineVariantControls();
  });
  container.appendChild(fragment);
  updateMedicineVariantControls();
}

function updateMedicineVariantControls() {
  const isEdit = document.getElementById('formAction').value === 'edit';
  document.getElementById('addStrengthButton').classList.toggle('hidden', isEdit);
  const rows = document.querySelectorAll('#medicineVariants .medicine-variant');
  rows.forEach(row => row.querySelector('.remove-medicine-variant').classList.toggle('hidden', isEdit || rows.length < 2));
}

function openModal(mode, data = null) {
  const modal = document.getElementById('medModal'), box = document.getElementById('medModalBox');
  modal.classList.remove('hidden');
  setTimeout(() => { box.classList.remove('scale-95', 'opacity-0'); box.classList.add('scale-100', 'opacity-100'); }, 10);
  const variants = document.getElementById('medicineVariants');
  variants.replaceChildren();
  medicineVariantIndex = 0;
  if (mode === 'edit' && data) {
    document.getElementById('modalTitle').textContent = 'Edit Medicine';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('medId').value = data.id;
    document.getElementById('f_name').value = data.name;
    document.getElementById('f_generic').value = data.generic_name || '';
    document.getElementById('f_manufacturer').value = data.manufacturer || '';
    document.getElementById('f_category').value = data.category;
    addMedicineVariant(data);
  } else {
    document.getElementById('modalTitle').textContent = 'Add New Medicine';
    document.getElementById('formAction').value = 'add';
    document.getElementById('medId').value = '';
    document.getElementById('medicineForm').reset();
    addMedicineVariant();
  }
}
function closeModal() {
  const modal = document.getElementById('medModal'), box = document.getElementById('medModalBox');
  box.classList.remove('scale-100', 'opacity-100'); box.classList.add('scale-95', 'opacity-0');
  setTimeout(() => modal.classList.add('hidden'), 180);
}
function confirmDelete(id, name) {
  Swal.fire({ title: 'Delete ' + name + '?', text: "This action cannot be undone!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, delete it!' })
  .then((res) => { if (res.isConfirmed) { document.getElementById('deleteId').value = id; document.getElementById('deleteForm').requestSubmit(); } });
}
<?php endif; ?>
</script>

<?php include 'includes/layout_bottom.php'; ?>
