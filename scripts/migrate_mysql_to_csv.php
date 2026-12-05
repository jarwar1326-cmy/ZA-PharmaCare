<?php
$host = getenv('ZA_DB_HOST') ?: 'localhost';
$database = getenv('ZA_DB_NAME') ?: 'za_pharmacare';
$username = getenv('ZA_DB_USER') ?: 'root';
$password = getenv('ZA_DB_PASSWORD') ?: '';
$databaseDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
$tables = [
    'users', 'medicines', 'customers', 'suppliers', 'purchases', 'purchase_items',
    'sales', 'sale_items', 'sales_returns', 'online_orders', 'online_order_items',
    'pharmacy_settings', 'system_security', 'security_logs'
];

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);

    if (!is_dir($databaseDir) && !mkdir($databaseDir, 0755, true) && !is_dir($databaseDir)) {
        throw new RuntimeException('Could not create the database folder.');
    }
    if (glob($databaseDir . DIRECTORY_SEPARATOR . '*.csv')) {
        throw new RuntimeException('Database CSV files already exist; refusing to overwrite them.');
    }

    foreach ($tables as $table) {
        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_NUM);
        $path = $databaseDir . DIRECTORY_SEPARATOR . $table . '.csv';
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException("Could not write $table.csv.");
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $columns);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);
        echo $table . ': ' . count($rows) . " rows exported\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'MySQL-to-CSV migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
