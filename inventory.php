<?php
require_once 'config.php';
requireRole(['Admin', 'Inventory Manager']);
require_once __DIR__ . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

$pageTitle = 'Medicine Inventory';

function normalizeImportHeader(string $value): string
{
    $value = preg_replace('/^\xEF\xBB\xBF/u', '', $value) ?: $value;
    $value = strtolower(trim($value));
    return preg_replace('/[^a-z0-9]+/', ' ', $value) ?: '';
}

function findImportHeaderMap(array $headers): array
{
    $aliases = [
        'name' => ['name', 'medicine name', 'medicine', 'drug name', 'product name', 'item name', 'item'],
        'generic_name' => ['generic name', 'generic', 'formula', 'generic formula'],
        'strength' => ['strength', 'potency', 'dose', 'dosage'],
        'manufacturer' => ['manufacturer', 'mfg', 'company', 'brand', 'manufacturer company'],
        'category' => ['category', 'type', 'group', 'medicine type'],
        'batch_no' => ['batch no', 'batch number', 'batch', 'lot no', 'lot number', 'lot'],
        'manufacturing_date' => ['manufacturing date', 'mfg date', 'manufacture date', 'manufactured date'],
        'expiry_date' => ['expiry date', 'expiry', 'exp date', 'expiration date', 'expire date'],
        'quantity' => ['quantity', 'qty', 'stock quantity', 'stock', 'opening stock', 'current stock'],
        'cost_price' => ['cost price', 'purchase price', 'buy price', 'cost', 'unit cost', 'pp'],
        'selling_price' => ['selling price', 'sale price', 'retail price', 'selling', 'mrp', 'unit price'],
        'min_stock' => ['min stock', 'minimum stock', 'reorder level', 'low stock', 'minimum quantity'],
        'requires_rx' => ['rx required', 'prescription required', 'requires rx', 'rx', 'prescription'],
        'is_cold_chain' => ['cold chain', 'coldchain', 'refrigerated', 'chilled'],
    ];
    $map = [];
    foreach ($headers as $index => $header) {
        $normalized = normalizeImportHeader((string)$header);
        if ($normalized === '') continue;
        foreach ($aliases as $field => $fieldAliases) {
            if (!isset($map[$field]) && in_array($normalized, $fieldAliases, true)) {
                $map[$field] = (int)$index;
            }
        }
    }
    return $map;
}

function importCellValue(array $row, array $map, string $field, string $default = ''): string
{
    if (!isset($map[$field])) return $default;
    $value = $row[$map[$field]] ?? null;
    if ($value === null) return $default;
    if ($value instanceof DateTimeInterface) return $value->format('Y-m-d');
    return trim((string)$value);
}

function medicineBrandKey(string $name, string $strength = ''): string
{
    $details = medicineDisplayDetails(['name' => $name, 'strength' => $strength]);
    $brandName = trim($details['name']);
    return function_exists('mb_strtolower')
        ? mb_strtolower($brandName, 'UTF-8')
        : strtolower($brandName);
}

function medicineBrandNameExists($pdo, string $name, array $excludedIds = []): bool
{
    $brandKey = medicineBrandKey($name);
    $excludedLookup = array_fill_keys(array_map('intval', $excludedIds), true);
    foreach ($pdo->query('SELECT id, name, strength FROM medicines')->fetchAll() as $medicine) {
        if (isset($excludedLookup[(int)$medicine['id']])) continue;
        if (medicineBrandKey((string)$medicine['name'], (string)($medicine['strength'] ?? '')) === $brandKey) {
            return true;
        }
    }
    return false;
}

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
        $allowedExtensions = ['csv', 'xlsx', 'xls', 'xlsm', 'xltx', 'xltm', 'ods', 'slk', 'gnumeric'];
        $extension = strtolower(pathinfo($upload['name'] ?? '', PATHINFO_EXTENSION));
        if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 10 * 1024 * 1024) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Choose a valid Excel/CSV file smaller than 10 MB.'];
            header('Location: inventory.php'); exit;
        }
        if (!in_array($extension, $allowedExtensions, true)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Unsupported file format. Upload CSV, XLS, XLSX, XLSM, ODS, SLK, or Gnumeric.'];
            header('Location: inventory.php'); exit;
        }

        $importCommitted = false;
        $importTempPath = null;
        try {
            if (!is_uploaded_file($upload['tmp_name'])) {
                throw new RuntimeException('The uploaded file could not be verified.');
            }
            $importTempPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
                . '.medicine-import-' . bin2hex(random_bytes(8)) . '.' . $extension;
            if (!move_uploaded_file($upload['tmp_name'], $importTempPath)) {
                throw new RuntimeException('Could not stage the uploaded spreadsheet.');
            }
            $reader = IOFactory::createReaderForFile($importTempPath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($importTempPath);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = min($sheet->getHighestRow(), 30);
            $highestColumn = $sheet->getHighestColumn();

            $headerRow = null;
            $headerMap = [];
            for ($rowNumber = 1; $rowNumber <= $highestRow; $rowNumber++) {
                $headers = $sheet->rangeToArray("A{$rowNumber}:{$highestColumn}{$rowNumber}", null, true, false)[0] ?? [];
                $candidate = findImportHeaderMap($headers);
                if (isset($candidate['name'])) {
                    $headerRow = $rowNumber;
                    $headerMap = $candidate;
                    break;
                }
            }
            if ($headerRow === null || !isset($headerMap['name'])) {
                throw new RuntimeException('Could not find a medicine/name column in the spreadsheet.');
            }
            if (!isset($headerMap['expiry_date'])) {
                throw new RuntimeException('Could not find an expiry date column in the spreadsheet.');
            }

            $manufacturerNames = [];
            foreach ($pdo->query('SELECT company_name FROM manufacturers')->fetchAll(PDO::FETCH_COLUMN) as $companyName) {
                $manufacturerNames[strtolower(trim($companyName))] = $companyName;
            }
            $existingMedicineBrandKeys = [];
            foreach ($pdo->query('SELECT name, strength FROM medicines')->fetchAll() as $existingMedicine) {
                $existingMedicineBrandKeys[medicineBrandKey(
                    (string)$existingMedicine['name'],
                    (string)($existingMedicine['strength'] ?? '')
                )] = true;
            }
            $parseFlag = static function (string $value, string $label): int {
                $normalized = strtolower(trim($value));
                if ($normalized === '' || in_array($normalized, ['0', 'no', 'false'], true)) return 0;
                if (in_array($normalized, ['1', 'yes', 'true'], true)) return 1;
                throw new RuntimeException("$label must be 0/1 or Yes/No.");
            };
            $parseDate = static function ($value, Worksheet $sheet, int $rowNumber, int $columnIndex): ?string {
                if ($value === null || trim((string)$value) === '') return null;
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1) . $rowNumber;
                $cell = $sheet->getCell($coordinate);
                if (is_numeric($value) && ((float)$value >= 20000 && (float)$value <= 80000)) {
                    try {
                        return Date::excelToDateTimeObject((float)$value, 'Asia/Karachi')->format('Y-m-d');
                    } catch (Throwable $error) {
                    }
                }
                $text = trim((string)$value);
                $text = preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?(\s*[AaPp][Mm])?\s*$/', '', $text) ?: $text;
                foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d', 'j M Y', 'd-M-Y', 'd M Y', 'm-Y', 'Y-m'] as $format) {
                    $date = DateTimeImmutable::createFromFormat('!' . $format, $text);
                    $errors = DateTimeImmutable::getLastErrors();
                    if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                        return $date->format('Y-m-d');
                    }
                }
                return null;
            };

            $pdo->beginTransaction();
            $rows = [];
            $highestRow = $sheet->getHighestRow();
            for ($line = $headerRow + 1; $line <= $highestRow; $line++) {
                $row = $sheet->rangeToArray("A{$line}:{$highestColumn}{$line}", null, true, false)[0] ?? [];
                if (count(array_filter($row, static fn($value) => $value !== null && trim((string)$value) !== '')) === 0) continue;

                $name = importCellValue($row, $headerMap, 'name');
                if ($name === '') continue;
                $strength = importCellValue($row, $headerMap, 'strength');
                if (isset($existingMedicineBrandKeys[medicineBrandKey($name, $strength)])) {
                    throw new RuntimeException("Spreadsheet row $line uses a medicine brand that already exists in inventory.");
                }
                $category = importCellValue($row, $headerMap, 'category', 'General');
                $batchNo = importCellValue($row, $headerMap, 'batch_no', 'N/A');
                $expiryValue = importCellValue($row, $headerMap, 'expiry_date');
                $expiryIndex = $headerMap['expiry_date'];
                $expiryDate = $parseDate($expiryValue, $sheet, $line, $expiryIndex);
                if ($expiryDate === null) throw new RuntimeException("Spreadsheet row $line has an invalid expiry date.");

                $manufacturingValue = importCellValue($row, $headerMap, 'manufacturing_date');
                $manufacturingDate = null;
                if ($manufacturingValue !== '') {
                    $manufacturingIndex = $headerMap['manufacturing_date'] ?? 0;
                    $manufacturingDate = $parseDate($manufacturingValue, $sheet, $line, $manufacturingIndex);
                    if ($manufacturingDate === null) throw new RuntimeException("Spreadsheet row $line has an invalid manufacturing date.");
                }

                $quantityText = importCellValue($row, $headerMap, 'quantity', '0');
                $quantity = filter_var(str_replace(',', '', $quantityText), FILTER_VALIDATE_INT);
                $minimumText = importCellValue($row, $headerMap, 'min_stock', '15');
                $rowMinStock = filter_var(str_replace(',', '', $minimumText), FILTER_VALIDATE_INT);
                if ($quantity === false || $quantity < 0 || $rowMinStock === false || $rowMinStock < 1) {
                    throw new RuntimeException("Spreadsheet row $line has an invalid quantity or minimum stock.");
                }
                $costText = importCellValue($row, $headerMap, 'cost_price', '0');
                $sellingText = importCellValue($row, $headerMap, 'selling_price', '0');
                foreach (['cost price' => $costText, 'selling price' => $sellingText] as $priceField => $priceText) {
                    $priceText = str_replace([',', 'Rs.', 'PKR'], '', $priceText);
                    if (!is_numeric(trim($priceText)) || !is_finite((float)$priceText) || (float)$priceText < 0) {
                        throw new RuntimeException("Spreadsheet row $line has an invalid $priceField.");
                    }
                }
                if ($manufacturingDate !== null && $manufacturingDate > $expiryDate) {
                    throw new RuntimeException("Spreadsheet row $line has manufacturing date after expiry date.");
                }

                $manufacturer = importCellValue($row, $headerMap, 'manufacturer');
                $manufacturerKey = strtolower($manufacturer);
                $manufacturerValue = null;
                if ($manufacturerKey !== '') {
                    if (!isset($manufacturerNames[$manufacturerKey])) {
                        $insertManufacturer = $pdo->prepare('INSERT IGNORE INTO manufacturers (company_name) VALUES (?)');
                        $insertManufacturer->execute([$manufacturer]);
                        $manufacturerNames[$manufacturerKey] = $manufacturer;
                    }
                    $manufacturerValue = $manufacturerNames[$manufacturerKey];
                }
                $rows[] = [
                    $name,
                    importCellValue($row, $headerMap, 'generic_name') ?: null,
                    $strength ?: null,
                    $manufacturerValue,
                    $category ?: 'General',
                    $batchNo ?: 'N/A',
                    $manufacturingDate,
                    $expiryDate,
                    $quantity,
                    (float)str_replace([',', 'Rs.', 'PKR'], '', $costText),
                    (float)str_replace([',', 'Rs.', 'PKR'], '', $sellingText),
                    $rowMinStock,
                    $parseFlag(importCellValue($row, $headerMap, 'requires_rx'), 'Rx Required'),
                    $parseFlag(importCellValue($row, $headerMap, 'is_cold_chain'), 'Cold Chain')
                ];
            }
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
            if ($importTempPath !== null && is_file($importTempPath)) unlink($importTempPath);
            $importTempPath = null;
            if (!$rows) throw new RuntimeException('The spreadsheet has no medicine rows to import.');

            $insert = $pdo->prepare('INSERT INTO medicines (name, generic_name, strength, manufacturer, category, batch_no, manufacturing_date, expiry_date, quantity, cost_price, selling_price, min_stock, requires_rx, is_cold_chain) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($rows as $row) $insert->execute($row);
            $pdo->commit();
            $importCommitted = true;
            syncInventoryExcel($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => count($rows) . ' medicines imported successfully.'];
        } catch (Throwable $error) {
            if ($importTempPath !== null && is_file($importTempPath)) unlink($importTempPath);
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
        $validManufacturingDate = $manufacturingDate === '' || ($manufactured
            && ($manufacturingErrors === false || ($manufacturingErrors['warning_count'] === 0 && $manufacturingErrors['error_count'] === 0))
            && $manufactured->format('Y-m-d') === $manufacturingDate);
        $validExpiryDate = $expiry
            && ($expiryErrors === false || ($expiryErrors['warning_count'] === 0 && $expiryErrors['error_count'] === 0))
            && $expiry->format('Y-m-d') === $expiryDate;

        if (!$validManufacturingDate || !$validExpiryDate || ($manufacturingDate !== '' && $manufactured > $expiry)) {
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

        if (medicineBrandNameExists($pdo, $name)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'This medicine brand already exists in inventory. Generic names may be shared, but each brand must be unique.'];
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
        $existingStatement = $pdo->prepare('SELECT * FROM medicines WHERE id = ?');
        $existingStatement->execute([$medicineId ?: 0]);
        $existingMedicine = $existingStatement->fetch();
        if (!$existingMedicine) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Medicine record not found.'];
            header('Location: inventory.php'); exit;
        }
        $groupKey = medicineVariantGroupKey($existingMedicine);
        $groupMedicineIds = [];
        foreach ($pdo->query('SELECT id, name, generic_name, strength, manufacturer, category FROM medicines')->fetchAll() as $candidate) {
            if (medicineVariantGroupKey($candidate) === $groupKey) {
                $groupMedicineIds[] = (int)$candidate['id'];
            }
        }

        $name = trim($_POST['name'] ?? '');
        $genericName = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        if ($name === '' || $category === '' || !$groupMedicineIds) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Enter a medicine name and category before updating.'];
            header('Location: inventory.php'); exit;
        }
        if (medicineBrandNameExists($pdo, $name, $groupMedicineIds)) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Another medicine already uses this brand name. Each brand must be unique.'];
            header('Location: inventory.php'); exit;
        }
        $pdo->beginTransaction();
        try {
            $groupPlaceholders = implode(',', array_fill(0, count($groupMedicineIds), '?'));
            $pdo->prepare("UPDATE medicines SET name=?, generic_name=?, manufacturer=?, category=? WHERE id IN ($groupPlaceholders)")
                ->execute(array_merge(
                    [$name, $genericName ?: null, $manufacturerName ?: null, $category],
                    $groupMedicineIds
                ));
            $pdo->prepare("UPDATE medicines SET strength=?, batch_no=?, manufacturing_date=?, expiry_date=?, quantity=?, cost_price=?, selling_price=?, min_stock=? WHERE id=?")
                ->execute([
                    $editValue('strength'), $editValue('batch_no'), $manufacturingDate ?: null, $expiryDate,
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
        $medicineId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($medicineId === false || $medicineId < 1) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Select a valid medicine record to delete.'];
            header('Location: inventory.php'); exit;
        }
        $delete = $pdo->prepare('DELETE FROM medicines WHERE id = ?');
        $delete->execute([$medicineId]);
        if ($delete->rowCount() !== 1) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Medicine record was not found or has already been deleted.'];
            header('Location: inventory.php'); exit;
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine deleted!'];
    }
    syncInventoryExcel($pdo);
    header("Location: inventory.php"); exit;
}

$medicines = $pdo->query("SELECT * FROM medicines ORDER BY quantity ASC, id DESC")->fetchAll();
$medicineGroups = [];
foreach ($medicines as $medicine) {
    $displayDetails = medicineDisplayDetails($medicine);
    $medicine['display_name'] = $displayDetails['name'];
    $medicine['display_strength'] = $displayDetails['strength'];
    $medicine['is_out_of_stock'] = (int)$medicine['quantity'] === 0;
    $medicine['is_expired'] = strtotime($medicine['expiry_date']) < time();
    $medicine['is_expiring_soon'] = !$medicine['is_expired'] && strtotime($medicine['expiry_date']) <= strtotime('+30 days');
    $medicine['is_low_stock'] = !$medicine['is_out_of_stock']
        && (int)$medicine['quantity'] < max(1, (int)($medicine['min_stock'] ?? 15));

    $groupKey = medicineVariantGroupKey($medicine);
    if (!isset($medicineGroups[$groupKey])) {
        $medicineGroups[$groupKey] = [
            'name' => $displayDetails['name'],
            'generic_name' => $medicine['generic_name'] ?? '',
            'manufacturer' => $medicine['manufacturer'] ?? '',
            'category' => $medicine['category'],
            'variants' => []
        ];
    }
    $medicineGroups[$groupKey]['variants'][] = $medicine;
}
foreach ($medicineGroups as &$medicineGroup) {
    usort($medicineGroup['variants'], static function ($a, $b) {
        return strcmp($a['display_strength'], $b['display_strength'])
            ?: strcmp($a['expiry_date'], $b['expiry_date'])
            ?: strcmp($a['batch_no'], $b['batch_no']);
    });
}
unset($medicineGroup);
$manufacturers = $pdo->query("SELECT company_name FROM manufacturers ORDER BY company_name ASC")->fetchAll(PDO::FETCH_COLUMN);
include 'includes/layout_top.php';
?>

<div class="animate-fade-up box-cyan bg-white p-4 rounded-2xl flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3 mb-6">
  <div class="flex flex-col sm:flex-row gap-3 flex-1">
    <div class="relative flex-1">
      <i class="fa-solid fa-magnifying-glass absolute left-4 top-3.5 text-slate-400"></i>
      <input type="text" id="liveSearch" onkeyup="filterTable()" placeholder="Search medicine, salt, manufacturer, or batch..."
        class="w-full bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl pl-11 pr-4 py-2.5 text-sm focus:outline-none focus:bg-white focus:border-[#4F46E5]">
    </div>
    <select id="catFilter" onchange="filterTable()" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#4F46E5]">
      <option value="all">All Categories</option>
      <option value="Tablet">Tablet</option><option value="Capsule">Capsule</option>
      <option value="Syrup">Syrup</option><option value="Antibiotic">Antibiotic</option>
      <option value="Injection">Injection</option><option value="Drops">Drops</option>
      <option value="Cream/Gel">Cream/Gel</option>
    </select>
    <select id="statusFilter" onchange="filterTable()" class="bg-[#F1F5F9] border border-[#CBD5E1] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#4F46E5]">
      <option value="all">All Stock</option>
      <option value="out">Out of Stock (0)</option>
      <option value="low">Low Stock</option>
      <option value="expiring">Expired / Expiring (&le;30d)</option>
    </select>
  </div>

  <?php if (canManageInventory()): ?>
  <button type="button" id="addMedicineButton" onclick="window.openMedicineAddModal()" class="bg-[#4F46E5] hover:bg-[#3730A3] text-white px-5 py-2.5 rounded-full font-bold text-sm transition-all">
    <i class="fa-solid fa-plus mr-1.5"></i> Add Medicine
  </button>
  <?php else: ?>
  <div class="bg-[#FEF3C7] border border-amber-200 text-[#92400E] px-4 py-2.5 rounded-full text-xs font-bold flex items-center justify-center gap-2">
    <i class="fa-solid fa-lock"></i> View-Only Mode
  </div>
  <?php endif; ?>
</div>

<?php if (canManageInventory()): ?>
<div class="animate-fade-up delay-1 box-indigo bg-white p-4 rounded-2xl mb-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
  <div>
    <h3 class="font-bold text-slate-900"><i class="fa-solid fa-file-excel text-[#059669] mr-1.5"></i> Bulk Medicine Import</h3>
    <p class="text-xs text-slate-500 mt-1">Upload CSV, XLS, XLSX, XLSM, ODS, SLK, or Gnumeric spreadsheets. Column names can vary; every row is checked before medicines are saved.</p>
  </div>
  <div class="flex flex-col sm:flex-row sm:items-center gap-2 shrink-0">
    <a href="inventory.php?download=template" class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-full border border-[#A5F3FC] bg-[#CFFAFE] text-[#155E75] font-semibold text-[10px] whitespace-nowrap hover:bg-[#0E7490] hover:text-white transition">
      <i class="fa-solid fa-download text-[9px]"></i> Download Template
    </a>
    <form method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row sm:items-center gap-1.5">
      <input type="hidden" name="action" value="import">
      <input type="file" name="medicine_file" accept=".csv,.xls,.xlsx,.xlsm,.xltx,.xltm,.ods,.slk,.gnumeric,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="max-w-[180px] text-[10px] text-slate-600 file:mr-1.5 file:rounded-full file:border-0 file:bg-[#EEF2FF] file:text-[#3730A3] file:px-2 file:py-1 file:text-[10px] file:font-semibold">
      <button type="submit" class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-full bg-[#0E7490] hover:bg-[#155E75] text-white font-semibold text-[10px] whitespace-nowrap transition">
        <i class="fa-solid fa-upload text-[9px]"></i> Import
      </button>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="animate-fade-up delay-1 bg-white rounded-2xl border border-[#CBD5E1] overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" id="medTable">
      <thead style="background: #1e1b4b;" class="text-white uppercase text-[10px] font-bold tracking-wider">
        <tr>
          <th class="p-3">Medicine &amp; Strength</th><th class="p-3">Category</th><th class="p-3">Batch No</th>
          <th class="p-3">Manufactured / Expiry</th><th class="p-3">Stock</th><th class="p-3">Selling Price</th>
          <th class="p-3 text-center">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($medicineGroups as $group):
          $variants = $group['variants'];
          $firstVariant = $variants[0];
          $searchText = strtolower($group['name'] . ' ' . $group['generic_name'] . ' ' . $group['manufacturer'] . ' ' . $group['category']);
          foreach ($variants as $variant) {
              $searchText .= ' ' . strtolower($variant['display_strength'] . ' ' . $variant['batch_no']);
          }
          $isOut = $firstVariant['is_out_of_stock'];
          $isLow = $firstVariant['is_low_stock'];
          $isExp = $firstVariant['is_expired'];
          $isSoon = $firstVariant['is_expiring_soon'];
          $firstVariantJson = e(json_encode($firstVariant, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));
        ?>
        <tr class="hover:bg-[#EEF2FF] transition med-row"
            data-cat="<?= e($group['category']) ?>" data-search="<?= e($searchText) ?>"
            data-out="<?= $isOut ? '1' : '0' ?>" data-low="<?= $isLow ? '1' : '0' ?>" data-exp="<?= ($isExp || $isSoon) ? '1' : '0' ?>">
          <td class="p-3">
            <div class="flex items-center gap-3">
              <div class="w-9 h-9 rounded-xl <?= $isOut ? 'bg-[#FFE4E6] text-[#9F1239]' : 'bg-[#CFFAFE] text-[#155E75]' ?> flex items-center justify-center shrink-0"><i class="fa-solid fa-capsules"></i></div>
              <div class="min-w-0">
                <p class="font-bold text-slate-900"><?= e($group['name']) ?></p>
                <p class="text-xs text-slate-500 truncate"><?= e($group['generic_name']) ?> <?= $group['manufacturer'] ? '&bull; ' . e($group['manufacturer']) : '' ?></p>
                <?php if (count($variants) > 1): ?>
                  <label class="sr-only" for="inventoryStrength<?= (int)$firstVariant['id'] ?>">Strength, batch, and price for <?= e($group['name']) ?></label>
                  <select id="inventoryStrength<?= (int)$firstVariant['id'] ?>" class="inventory-variant-select mt-1 max-w-full bg-white border border-[#CBD5E1] rounded-lg px-2 py-1 text-[10px] font-semibold">
                    <?php foreach ($variants as $variant):
                      $variantJson = e(json_encode($variant, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));
                    ?>
                      <option value="<?= (int)$variant['id'] ?>" data-medicine="<?= $variantJson ?>"
                        data-out="<?= $variant['is_out_of_stock'] ? '1' : '0' ?>" data-low="<?= $variant['is_low_stock'] ? '1' : '0' ?>"
                        data-exp="<?= ($variant['is_expired'] || $variant['is_expiring_soon']) ? '1' : '0' ?>">
                        <?= e($variant['display_strength'] ?: 'Unspecified strength') ?> · <?= e($variant['batch_no']) ?> · Rs. <?= number_format((float)$variant['selling_price'], 2) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <span class="mt-1 inline-flex max-w-full rounded-lg bg-slate-50 px-2 py-1 text-[10px] font-semibold text-slate-600">
                    <?= e($firstVariant['display_strength'] ?: 'Unspecified strength') ?>
                  </span>
                <?php endif; ?>
              </div>
            </div>
          </td>
          <td class="p-3">
            <span class="px-2.5 py-0.5 rounded-full text-xs bg-[#F1F5F9] text-slate-700 font-semibold"><?= e($group['category']) ?></span>
          </td>
          <td class="p-3 text-xs font-mono text-slate-600 inventory-batch"><?= e($firstVariant['batch_no']) ?></td>
          <td class="p-3 text-xs">
            <p class="text-slate-500 font-mono inventory-manufacturing">Mfg: <?= e($firstVariant['manufacturing_date'] ?: '-') ?></p>
            <span class="font-mono font-bold inventory-expiry <?= $isExp ? 'text-[#9F1239]' : ($isSoon ? 'text-[#B45309]' : 'text-slate-700') ?>"><?= e($firstVariant['expiry_date']) ?> <?= $isExp ? '(Expired)' : '' ?></span>
          </td>
          <td class="p-3">
            <span class="inventory-stock px-2.5 py-1 rounded-full text-xs font-bold font-mono tabular-nums <?= $isOut ? 'bg-[#FFE4E6] text-[#9F1239]' : ($isLow ? 'bg-[#FEF3C7] text-[#92400E]' : 'bg-[#D1FAE5] text-[#065F46]') ?>"><?= $isOut ? 'Out of Stock (0)' : (int)$firstVariant['quantity'] . ' units' ?></span>
          </td>
          <td class="p-3 font-mono font-bold text-slate-900 tabular-nums inventory-price">Rs. <?= number_format((float)$firstVariant['selling_price'], 2) ?></td>
          <td class="p-3 text-center whitespace-nowrap">
            <div class="inline-flex items-center gap-1">
              <button type="button" onclick="window.showMedicineDetails(JSON.parse(this.dataset.medicine))" class="inventory-view-button text-[#0E7490] bg-[#CFFAFE] hover:bg-[#0E7490] hover:text-white p-2 rounded-xl transition" data-medicine="<?= $firstVariantJson ?>" title="View medicine details" aria-label="View <?= e($group['name']) ?>"><i class="fa-solid fa-eye"></i></button>
              <?php if (canManageInventory()): ?>
                <button type="button" onclick="window.openMedicineEditModal(JSON.parse(this.dataset.medicine))" class="inventory-edit-button text-[#4F46E5] bg-[#EEF2FF] hover:bg-[#4F46E5] hover:text-white p-2 rounded-xl transition" data-medicine="<?= $firstVariantJson ?>" title="Edit selected strength" aria-label="Edit <?= e($group['name']) ?>"><i class="fa-solid fa-pen-to-square"></i></button>
                <button type="button" onclick="window.confirmMedicineDelete(this)" class="inventory-delete-button text-[#E11D48] bg-[#FFE4E6] hover:bg-[#E11D48] hover:text-white p-2 rounded-xl transition" data-medicine="<?= $firstVariantJson ?>" title="Delete selected strength" aria-label="Delete selected strength of <?= e($group['name']) ?>"><i class="fa-solid fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (canManageInventory()): ?>
<form id="deleteForm" method="POST" class="hidden" data-no-ajax><input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="deleteId"></form>

<!-- Add/Edit Modal -->
<div id="medModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-[#CBD5E1] shadow-2xl max-w-2xl w-full p-6 transform transition-all scale-95 opacity-0 max-h-[92vh] overflow-y-auto" id="medModalBox">
    <div class="flex justify-between items-center border-b border-slate-200 pb-3 mb-4">
      <h3 id="modalTitle" class="text-lg font-bold text-slate-900">Add Medicine</h3>
      <button type="button" onclick="window.closeMedicineModal()" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark text-xl"></i></button>
    </div>
    <form id="medicineForm" method="POST" data-no-ajax class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5 text-sm">
      <input type="hidden" name="action" id="formAction" value="add"><input type="hidden" name="id" id="medId">
      <div class="sm:col-span-2"><label class="block text-xs font-bold text-slate-500 mb-1">Medicine Name (without strength) *</label><input type="text" name="name" id="f_name" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Generic / Salt Formula</label><input type="text" name="generic_name" id="f_generic" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Manufacturer</label><select name="manufacturer" id="f_manufacturer" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"><option value="">Select manufacturer (optional)</option><?php foreach ($manufacturers as $manufacturer): ?><option value="<?= e($manufacturer) ?>"><?= e($manufacturer) ?></option><?php endforeach; ?></select><a href="manufacturers.php" class="text-[11px] text-[#4F46E5] hover:underline">Manage manufacturers</a></div>
      <div><label class="block text-xs font-bold text-slate-500 mb-1">Category *</label><select name="category" id="f_category" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Antibiotic</option><option>Injection</option><option>Drops</option><option>Cream/Gel</option></select></div>
      <div class="sm:col-span-2 lg:col-span-3 rounded-xl border border-[#C7D2FE] bg-[#EEF2FF]/50 p-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
          <div><p class="font-bold text-slate-800">Strengths, Stock &amp; Prices</p><p class="text-[11px] text-slate-500">Add a row for each strength and batch; set its own stock and prices.</p></div>
          <button type="button" id="addStrengthButton" onclick="window.addMedicineVariant()" class="px-3.5 py-2 rounded-full bg-white border border-[#C7D2FE] text-[#3730A3] text-xs font-bold"><i class="fa-solid fa-plus mr-1"></i> Add Strength</button>
        </div>
        <div id="medicineVariants" class="space-y-3"></div>
      </div>
      <div class="sm:col-span-2 lg:col-span-3 flex justify-end gap-2 mt-2">
        <button type="button" onclick="window.closeMedicineModal()" class="px-4 py-2.5 rounded-full bg-[#F1F5F9] text-slate-700 font-semibold">Cancel</button>
        <button type="submit" id="medicineSubmitButton" class="px-6 py-2.5 rounded-full bg-[#4F46E5] hover:bg-[#3730A3] text-white font-bold">Save Medicine</button>
      </div>
      <template id="medicineVariantTemplate">
        <div class="medicine-variant grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 rounded-xl border border-[#CBD5E1] bg-white p-3">
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Strength *</label><input type="text" data-field="strength" placeholder="e.g. 20 mg" class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Batch No *</label><input type="text" data-field="batch_no" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Manufacturing Date *</label><input type="date" data-field="manufacturing_date" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Expiry Date *</label><input type="date" data-field="expiry_date" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Stock Quantity *</label><input type="number" data-field="quantity" min="0" step="1" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Min Stock Alert</label><input type="number" data-field="min_stock" min="1" value="15" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Cost Price (PKR) *</label><input type="number" data-field="cost_price" step="0.01" min="0" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div><label class="block text-xs font-bold text-slate-500 mb-1">Selling Price (PKR) *</label><input type="number" data-field="selling_price" step="0.01" min="0" required class="w-full border border-[#CBD5E1] rounded-xl px-3 py-2"></div>
          <div class="sm:col-span-2 lg:col-span-4 flex justify-end"><button type="button" class="remove-medicine-variant px-3.5 py-1.5 rounded-full text-xs font-bold text-[#9F1239] bg-[#FFE4E6] border border-rose-200"><i class="fa-solid fa-trash mr-1"></i> Remove Strength</button></div>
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
    const matchText = row.dataset.search.includes(q);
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

document.querySelectorAll('.inventory-variant-select').forEach(select => {
  select.addEventListener('change', () => {
    const option = select.selectedOptions[0];
    const medicine = JSON.parse(option.dataset.medicine);
    const row = select.closest('.med-row');
    const stock = row.querySelector('.inventory-stock');
    const expiry = row.querySelector('.inventory-expiry');
    const editButton = row.querySelector('.inventory-edit-button');
    const deleteButton = row.querySelector('.inventory-delete-button');
    const viewButton = row.querySelector('.inventory-view-button');
    const isOut = Number(medicine.quantity) === 0;
    const isLow = Number(option.dataset.low) === 1;

    row.dataset.out = option.dataset.out;
    row.dataset.low = option.dataset.low;
    row.dataset.exp = option.dataset.exp;
    row.querySelector('.inventory-batch').textContent = medicine.batch_no || '';
    row.querySelector('.inventory-manufacturing').textContent = `Mfg: ${medicine.manufacturing_date || '-'}`;
    expiry.textContent = `${medicine.expiry_date || ''}${medicine.is_expired ? ' (Expired)' : ''}`;
    expiry.classList.remove('text-[#9F1239]', 'text-[#B45309]', 'text-slate-700');
    expiry.classList.add(medicine.is_expired ? 'text-[#9F1239]' : (medicine.is_expiring_soon ? 'text-[#B45309]' : 'text-slate-700'));
    stock.classList.remove('bg-[#FFE4E6]', 'text-[#9F1239]', 'bg-[#FEF3C7]', 'text-[#92400E]', 'bg-[#D1FAE5]', 'text-[#065F46]');
    if (isOut) {
      stock.textContent = 'Out of Stock (0)';
      stock.classList.add('bg-[#FFE4E6]', 'text-[#9F1239]');
    } else {
      stock.textContent = `${medicine.quantity} units`;
      stock.classList.add(...(isLow ? ['bg-[#FEF3C7]', 'text-[#92400E]'] : ['bg-[#D1FAE5]', 'text-[#065F46]']));
    }
    row.querySelector('.inventory-price').textContent = `Rs. ${Number(medicine.selling_price).toFixed(2)}`;
    if (editButton) editButton.dataset.medicine = option.dataset.medicine;
    if (deleteButton) {
      deleteButton.dataset.medicine = option.dataset.medicine;
      deleteButton.setAttribute('aria-label', `Delete selected strength of ${medicine.display_name || medicine.name}`);
    }
    viewButton.dataset.medicine = option.dataset.medicine;
  });
});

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
    if (field === 'manufacturing_date') input.required = !isEdit;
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
    document.getElementById('f_name').value = data.display_name || data.name;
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
  document.getElementById('medicineSubmitButton').textContent = mode === 'edit' ? 'Update Medicine' : 'Save Medicine';
}
function closeModal() {
  const modal = document.getElementById('medModal'), box = document.getElementById('medModalBox');
  box.classList.remove('scale-100', 'opacity-100'); box.classList.add('scale-95', 'opacity-0');
  setTimeout(() => modal.classList.add('hidden'), 180);
}
function confirmDeleteFromButton(button) {
  try {
    const medicine = JSON.parse(button.dataset.medicine);
    confirmDelete(Number(medicine.id), medicine.display_name || medicine.name, medicine.display_strength || medicine.strength);
  } catch (error) {
    console.error('Could not read the selected medicine for deletion:', error);
    Swal.fire({ icon: 'error', title: 'Medicine details unavailable', text: 'Refresh the inventory page and try again.' });
  }
}
function confirmDelete(id, name, strength = '') {
  if (!Number.isInteger(id) || id < 1) {
    Swal.fire({ icon: 'error', title: 'Invalid medicine', text: 'Select a valid medicine record and try again.' });
    return;
  }
  const itemName = `${name}${strength ? ` (${strength})` : ''}`;
  Swal.fire({ title: 'Delete ' + itemName + '?', text: "This action cannot be undone!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#e11d48', confirmButtonText: 'Yes, delete it!' })
  .then((res) => {
    if (!res.isConfirmed) return;
    const form = document.getElementById('deleteForm');
    document.getElementById('deleteId').value = String(id);
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.submit();
  });
}
window.openMedicineAddModal = () => openModal('add');
window.openMedicineEditModal = data => openModal('edit', data);
window.confirmMedicineDelete = confirmDeleteFromButton;
window.addMedicineVariant = addMedicineVariant;
window.closeMedicineModal = closeModal;
<?php endif; ?>

function showMedicineDetails(medicine) {
  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  })[character]);
  const displayValue = value => value === null || value === undefined || value === '' ? '-' : value;
  const fields = [
    ['Medicine', medicine.display_name || medicine.name],
    ['Generic / Salt', medicine.generic_name],
    ['Strength', medicine.display_strength || medicine.strength],
    ['Manufacturer', medicine.manufacturer],
    ['Category', medicine.category],
    ['Batch', medicine.batch_no],
    ['Manufacturing Date', medicine.manufacturing_date],
    ['Expiry Date', medicine.expiry_date],
    ['Stock', medicine.quantity],
    ['Cost Price', `Rs. ${Number(medicine.cost_price || 0).toFixed(2)}`],
    ['Selling Price', `Rs. ${Number(medicine.selling_price || 0).toFixed(2)}`],
    ['Minimum Stock', medicine.min_stock],
    ['Prescription Required', Number(medicine.requires_rx) === 1 ? 'Yes' : 'No'],
    ['Cold Chain', Number(medicine.is_cold_chain) === 1 ? 'Yes' : 'No']
  ];
  Swal.fire({
    title: 'Medicine Details',
    html: `<div class="text-left text-sm">${fields.map(([label, value]) => `
      <div class="flex justify-between gap-4 border-b border-slate-100 py-2">
        <span class="font-semibold text-slate-500">${escapeHtml(label)}</span>
        <span class="text-right font-medium text-slate-800">${escapeHtml(displayValue(value))}</span>
      </div>`).join('')}</div>`,
    confirmButtonText: 'Close',
    confirmButtonColor: '#4F46E5'
  });
}
window.showMedicineDetails = showMedicineDetails;
</script>

<?php include 'includes/layout_bottom.php'; ?>
