<?php
require_once 'config.php';
requireAdmin();

// Download individual Excel file from data/ folder
if (isset($_GET['download_csv'])) {
    $allowed = ['pos', 'sales', 'inventory', 'settings'];
    $name = $_GET['download_csv'];
    if (in_array($name, $allowed)) {
        syncAllExcelFiles($pdo);
        $path = __DIR__ . '/data/' . $name . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '_data_' . date('Y-m-d') . '.csv"');
        readfile($path);
        exit;
    }
}

// Download full SQL Database Backup
if (isset($_GET['action']) && $_GET['action'] === 'download_sql') {
    $tables = ['users', 'pharmacy_settings', 'system_security', 'security_logs', 'medicines', 'sales', 'sale_items'];
    $sql = "-- ZA-PharmaCare SQL Backup\n-- Generated: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
        $sql .= "DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n";
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(fn($c) => "`$c`", array_keys($row));
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), array_values($row));
            $sql .= "INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
        $sql .= "\n";
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="za_pharmacare_backup_' . date('Y-m-d_H-i') . '.sql"');
    echo $sql;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'sync_excel') {
        syncAllExcelFiles($pdo);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'All 4 Excel files in data/ folder synced!'];
    } elseif ($act === 'restore_sql' && !empty($_FILES['sql_file']['tmp_name'])) {
        $content = file_get_contents($_FILES['sql_file']['tmp_name']);
        try {
            $pdo->exec($content);
            syncAllExcelFiles($pdo);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Database restored & Excel files synced!'];
        } catch (Exception $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Restore failed: ' . $e->getMessage()];
        }
    }
    header("Location: backup.php"); exit;
}

$pageTitle = 'System Backup & Excel Data';
$excelFiles = [
    'pos' => ['title' => 'POS Transactions', 'desc' => 'Itemized POS sales record', 'icon' => 'fa-cash-register'],
    'sales' => ['title' => 'Sales Invoices', 'desc' => 'Customer bills & medicines list', 'icon' => 'fa-file-invoice-dollar'],
    'inventory' => ['title' => 'Medicine Inventory', 'desc' => 'All stock, batch & expiry dates', 'icon' => 'fa-pills'],
    'settings' => ['title' => 'Settings & Users', 'desc' => 'Pharmacy branding & user roles', 'icon' => 'fa-gear']
];
$logs = $pdo->query("SELECT * FROM security_logs ORDER BY id DESC LIMIT 12")->fetchAll();
include 'includes/layout_top.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
  <!-- SQL Database Backup & Restore -->
  <div class="animate-fade-up bg-white p-6 rounded-2xl shadow-sm border border-slate-100 space-y-5">
    <div class="flex items-center gap-3 border-b pb-4">
      <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl"><i class="fa-solid fa-database"></i></div>
      <div><h3 class="font-extrabold text-lg text-slate-800">MySQL Database Backup</h3><p class="text-xs text-slate-400">Export or restore complete pharmacy database (.sql)</p></div>
    </div>

    <a href="backup.php?action=download_sql" class="flex items-center justify-center gap-2 w-full bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-bold py-3.5 rounded-xl shadow-lg transition">
      <i class="fa-solid fa-download"></i> Download Full SQL Backup Now
    </a>

    <form method="POST" enctype="multipart/form-data" class="border-t pt-4 space-y-3">
      <input type="hidden" name="action" value="restore_sql">
      <label class="block text-xs font-bold text-slate-600 uppercase">Restore Database from .SQL File</label>
      <input type="file" name="sql_file" accept=".sql" required class="w-full text-xs bg-slate-50 border border-dashed border-slate-300 rounded-xl p-3">
      <button type="submit" onclick="return confirm('Restore database from this SQL file? Current data will be overwritten!')" class="w-full bg-slate-800 hover:bg-slate-900 text-white font-bold py-2.5 rounded-xl text-xs transition">
        <i class="fa-solid fa-upload mr-1"></i> Upload &amp; Restore Database
      </button>
    </form>
  </div>

  <!-- Auto-Synced data/ Folder Excel Files -->
  <div class="animate-fade-up delay-1 bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
    <div class="flex justify-between items-center border-b pb-4 mb-4">
      <div><h3 class="font-extrabold text-lg text-slate-800">Auto-Saved Excel Files (<code class="text-emerald-600">data/</code>)</h3><p class="text-xs text-slate-400">Live synchronized with MySQL</p></div>
      <form method="POST"><input type="hidden" name="action" value="sync_excel"><button type="submit" class="bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white px-3 py-1.5 rounded-xl text-xs font-bold transition"><i class="fa-solid fa-rotate mr-1"></i> Sync All</button></form>
    </div>

    <div class="space-y-3">
      <?php foreach ($excelFiles as $key => $info): $path = __DIR__ . '/data/' . $key . '.csv'; $exists = file_exists($path); ?>
        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-100">
          <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i class="fa-solid <?= $info['icon'] ?>"></i></div>
            <div>
              <p class="font-bold text-sm text-slate-800">data/<?= $key ?>.csv</p>
              <p class="text-[11px] text-slate-400"><?= $info['desc'] ?> &bull; <?= $exists ? round(filesize($path)/1024, 1) . ' KB' : 'Pending' ?></p>
            </div>
          </div>
          <a href="backup.php?download_csv=<?= $key ?>" class="bg-white border border-slate-200 hover:border-emerald-500 text-emerald-700 px-3 py-1.5 rounded-xl text-xs font-bold transition">
            <i class="fa-solid fa-file-excel mr-1"></i> Download
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Security Audit Logs -->
<div class="animate-fade-up delay-2 bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
  <div class="p-5 border-b border-slate-100"><h3 class="font-extrabold text-slate-800">Security &amp; System Audit Logs</h3></div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="p-3">Event</th><th class="p-3">Details</th><th class="p-3">IP</th><th class="p-3">Time</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($logs as $l): ?>
          <tr><td class="p-3 font-bold text-emerald-700"><?= e($l['event_type']) ?></td><td class="p-3"><?= e($l['details']) ?></td><td class="p-3 font-mono"><?= e($l['ip_address']) ?></td><td class="p-3 text-slate-400"><?= e($l['created_at']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($logs)): ?><tr><td colspan="4" class="p-5 text-center text-slate-400">No security events recorded yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include 'includes/layout_bottom.php'; ?>