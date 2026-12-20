<?php
require_once 'config.php';
requireAdmin();
$pharmacy = getPharmacySettings($pdo);

if (isset($_GET['download_csv'])) {
    $allowed = ['pos', 'sales', 'inventory', 'settings', 'customers', 'purchases', 'udhar'];
    $name = is_string($_GET['download_csv']) ? $_GET['download_csv'] : '';
    if (in_array($name, $allowed, true)) {
        syncAllExcelFiles($pdo);
        $path = __DIR__ . '/data/' . $name . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '_data_' . date('Y-m-d') . '.csv"');
        readfile($path);
        exit;
    }
}

if (isset($_GET['download_table'])) {
    $name = is_string($_GET['download_table']) ? $_GET['download_table'] : '';
    if (in_array($name, $pdo->getTableNames(), true)) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '_database_' . date('Y-m-d') . '.csv"');
        echo $pdo->exportTableCsv($name);
        exit;
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'download_database') {
    $temporaryPath = tempnam(sys_get_temp_dir(), 'za-db-');
    if ($temporaryPath === false) {
        throw new RuntimeException('Could not create a temporary database archive.');
    }
    $archive = new ZipArchive();
    if ($archive->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        unlink($temporaryPath);
        throw new RuntimeException('Could not create the database ZIP archive.');
    }
    try {
        foreach ($pdo->getTableNames() as $table) {
            if (!$archive->addFromString('database/' . $table . '.csv', $pdo->exportTableCsv($table))) {
                throw new RuntimeException("Could not add $table.csv to the database archive.");
            }
        }
        $archive->close();
    } catch (Throwable $error) {
        $archive->close();
        unlink($temporaryPath);
        throw $error;
    }
    header('Content-Type: application/zip');
    $archivePrefix = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $pharmacy['pharmacy_name']), '_'));
    header('Content-Disposition: attachment; filename="' . ($archivePrefix ?: 'pharmacy') . '_database_' . date('Y-m-d_H-i') . '.zip"');
    header('Content-Length: ' . filesize($temporaryPath));
    readfile($temporaryPath);
    unlink($temporaryPath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'sync_excel') {
        syncAllExcelFiles($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'All Excel-compatible reports in data/ were refreshed.'];
    } elseif ($action === 'restore_database' && isset($_FILES['database_file']['tmp_name'])) {
        $upload = $_FILES['database_file'];
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database backup upload failed.'];
        } else {
            $archive = new ZipArchive();
            $opened = $archive->open($upload['tmp_name']);
            if ($opened !== true) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Upload a valid pharmacy CSV database ZIP backup.'];
            } else {
                try {
                    $contents = [];
                    foreach ($pdo->getTableNames() as $table) {
                        $entry = 'database/' . $table . '.csv';
                        $contents[$table . '.csv'] = $archive->getFromName($entry);
                        if ($contents[$table . '.csv'] === false) {
                            if ($table === 'manufacturers') {
                                unset($contents[$table . '.csv']);
                                continue;
                            }
                            throw new RuntimeException('The backup is missing ' . $table . '.csv.');
                        }
                    }
                    $pdo->restoreCsvTables($contents);
                    try {
                        syncAllExcelFiles($pdo);
                        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'CSV database restored successfully.'];
                    } catch (Throwable $error) {
                        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database restored, but the business report CSV files could not be refreshed: ' . $error->getMessage()];
                    }
                } catch (Throwable $error) {
                    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Restore failed: ' . $error->getMessage()];
                } finally {
                    $archive->close();
                }
            }
        }
    }
    header('Location: backup.php');
    exit;
}

$pageTitle = 'Database Backup & Excel Data';
$excelFiles = [
    'pos' => ['title' => 'POS Transactions', 'desc' => 'Itemized POS sales record', 'icon' => 'fa-cash-register'],
    'sales' => ['title' => 'Sales Invoices', 'desc' => 'Customer bills & medicines list', 'icon' => 'fa-file-invoice-dollar'],
    'inventory' => ['title' => 'Medicine Inventory', 'desc' => 'All stock, batch & expiry dates', 'icon' => 'fa-pills'],
    'settings' => ['title' => 'Settings & Users', 'desc' => 'Pharmacy branding & user roles', 'icon' => 'fa-gear'],
    'customers' => ['title' => 'Customers & Refills', 'desc' => 'Patient profiles & chronic refills', 'icon' => 'fa-users'],
    'purchases' => ['title' => 'Purchases & Returns', 'desc' => 'Supplier GRN & expiry returns', 'icon' => 'fa-truck-ramp-box'],
    'udhar' => ['title' => 'Udhar Khata Ledger', 'desc' => 'Customer credit & vasooli history', 'icon' => 'fa-hand-holding-dollar']
];
$databaseFiles = $pdo->getTableNames();
$logs = $pdo->query('SELECT * FROM security_logs ORDER BY id DESC LIMIT 12')->fetchAll();
include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <div class="animate-fade-up box-indigo box-hover bg-white p-6 rounded-2xl space-y-5">
    <div class="flex items-center gap-3 border-b pb-4">
      <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl"><i class="fa-solid fa-database"></i></div>
      <div><h3 class="font-extrabold text-lg text-slate-800">CSV Database Backup</h3><p class="text-xs text-slate-400">Download or restore all database tables together.</p></div>
    </div>
    <a href="backup.php?action=download_database" class="flex items-center justify-center gap-2 w-full bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-bold py-3.5 rounded-xl shadow-lg transition">
      <i class="fa-solid fa-download"></i> Download Full Database ZIP
    </a>
    <form method="POST" enctype="multipart/form-data" class="border-t pt-4 space-y-3">
      <input type="hidden" name="action" value="restore_database">
      <label class="block text-xs font-bold text-slate-600 uppercase">Restore from a database ZIP backup</label>
      <input type="file" name="database_file" accept=".zip" required class="w-full text-xs bg-slate-50 border border-dashed border-slate-300 rounded-xl p-3">
      <button type="submit" onclick="return confirm('Restore every database table from this ZIP? Current data will be replaced.')" class="w-full bg-slate-800 hover:bg-slate-900 text-white font-bold py-2.5 rounded-xl text-xs transition">
        <i class="fa-solid fa-upload mr-1"></i> Upload &amp; Restore Database
      </button>
    </form>
  </div>

  <div class="animate-fade-up delay-1 box-cyan box-hover bg-white p-6 rounded-2xl">
    <div class="flex justify-between items-center border-b pb-4 mb-4">
      <div><h3 class="font-extrabold text-lg text-slate-800">Live Database Files (<code class="text-emerald-600">database/</code>)</h3><p class="text-xs text-slate-400">CSV tables are the primary data store; Excel can open them.</p></div>
    </div>
    <div class="space-y-2 max-h-80 overflow-y-auto">
      <?php foreach ($databaseFiles as $table): ?>
        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-100">
          <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i class="fa-solid fa-table"></i></div>
            <div><p class="font-bold text-sm text-slate-800"><?= e($table) ?>.csv</p><p class="text-[11px] text-slate-400">Primary table data</p></div>
          </div>
          <a href="backup.php?download_table=<?= e($table) ?>" class="bg-white border border-slate-200 hover:border-emerald-500 text-emerald-700 px-3 py-1.5 rounded-xl text-xs font-bold transition"><i class="fa-solid fa-file-excel mr-1"></i> Download</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="animate-fade-up delay-2 box-emerald bg-white p-6 rounded-2xl mb-6">
  <div class="flex justify-between items-center border-b pb-4 mb-4">
    <div><h3 class="font-extrabold text-lg text-slate-800">Business Reports (<code class="text-emerald-600">data/</code>)</h3><p class="text-xs text-slate-400">Derived, Excel-compatible exports from the CSV database.</p></div>
    <form method="POST"><input type="hidden" name="action" value="sync_excel"><button type="submit" class="bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white px-3 py-1.5 rounded-xl text-xs font-bold transition"><i class="fa-solid fa-rotate mr-1"></i> Refresh Reports</button></form>
  </div>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
    <?php foreach ($excelFiles as $key => $info): $path = __DIR__ . '/data/' . $key . '.csv'; $exists = file_exists($path); ?>
      <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-100">
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0"><i class="fa-solid <?= e($info['icon']) ?>"></i></div>
          <div class="min-w-0"><p class="font-bold text-sm text-slate-800 truncate"><?= e($info['title']) ?></p><p class="text-[11px] text-slate-400 truncate"><?= e($info['desc']) ?><?= $exists ? ' · ' . round(filesize($path) / 1024, 1) . ' KB' : '' ?></p></div>
        </div>
        <a href="backup.php?download_csv=<?= e($key) ?>" class="bg-white border border-slate-200 text-emerald-700 px-3 py-1.5 rounded-xl text-xs font-bold"><i class="fa-solid fa-download"></i></a>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="animate-fade-up delay-3 box-amber bg-white rounded-2xl overflow-hidden">
  <div class="p-5 border-b border-slate-100"><h3 class="font-extrabold text-slate-800">Security &amp; System Audit Logs</h3></div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="p-3">Event</th><th class="p-3">Details</th><th class="p-3">IP</th><th class="p-3">Time</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($logs as $log): ?>
          <tr><td class="p-3 font-bold text-emerald-700"><?= e($log['event_type']) ?></td><td class="p-3"><?= e($log['details']) ?></td><td class="p-3 font-mono"><?= e($log['ip_address']) ?></td><td class="p-3 text-slate-400"><?= e($log['created_at']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($logs)): ?><tr><td colspan="4" class="p-5 text-center text-slate-400">No security events recorded yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include 'includes/layout_bottom.php'; ?>
