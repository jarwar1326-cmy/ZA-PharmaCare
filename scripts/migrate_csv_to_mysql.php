<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!in_array('--confirm', $argv, true)) {
    fwrite(STDERR, "This imports database/*.csv into an empty MySQL database.\n");
    fwrite(STDERR, "Configure ZA_DB_* environment variables, then run: php scripts/migrate_csv_to_mysql.php --confirm\n");
    exit(2);
}

require_once __DIR__ . '/../includes/mysql_database.php';

$sourceDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
$pdo = null;

try {
    $pdo = new MysqlBackedPDO(false);

    foreach ($pdo->getTableNames() as $table) {
        if ($pdo->rowCountForTable($table) !== 0) {
            throw new RuntimeException("MySQL table $table is not empty. Import was cancelled to protect existing records.");
        }
        $path = $sourceDirectory . DIRECTORY_SEPARATOR . $table . '.csv';
        if (!is_file($path) && !in_array($table, ZA_OPTIONAL_IMPORT_TABLES, true)) {
            throw new RuntimeException("Required source file is missing: database/$table.csv.");
        }
    }

    $importedCounts = [];
    $pdo->beginTransaction();
    foreach ($pdo->getTableNames() as $table) {
        $path = $sourceDirectory . DIRECTORY_SEPARATOR . $table . '.csv';
        if (!is_file($path)) {
            $importedCounts[$table] = 0;
            continue;
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException("Could not read database/$table.csv.");
        }
        try {
            $importedCounts[$table] = $pdo->importCsvTable($table, $stream);
        } finally {
            fclose($stream);
        }
    }
    $pdo->backfillManufacturerCatalog();
    foreach ($pdo->getTableNames() as $table) {
        $count = $pdo->rowCountForTable($table);
        if ($count < $importedCounts[$table]) {
            throw new RuntimeException("Verification failed for $table: expected at least {$importedCounts[$table]} imported rows, found $count.");
        }
    }
    $pdo->prepare('INSERT INTO za_schema_migrations (version) VALUES (1)')->execute();
    $pdo->commit();

    foreach ($pdo->getTableNames() as $table) {
        printf("%s: %d rows imported\n", $table, $importedCounts[$table]);
    }
    fwrite(STDOUT, "MySQL import verified. Original CSV files were left untouched.\n");
} catch (Throwable $error) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'CSV-to-MySQL migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
