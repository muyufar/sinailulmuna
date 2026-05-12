<?php

require_once __DIR__ . '/init_error_log.php';

$host = '127.0.0.1';
$port = '3306';
$dbName = 'u700125577_santri';
$dbUser = 'u700125577_santri';
$dbPass = 'Nugo@1990';

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $exception) {
    error_log('Koneksi database gagal: ' . $exception->getMessage());
    die('Koneksi database gagal: ' . $exception->getMessage());
}

function table_exists(PDO $pdo, string $tableName): bool
{
    $statement = $pdo->prepare('SHOW TABLES LIKE :table_name');
    $statement->execute(['table_name' => $tableName]);

    return (bool) $statement->fetchColumn();
}

function column_exists(PDO $pdo, string $tableName, string $columnName): bool
{
    $statement = $pdo->prepare('SHOW COLUMNS FROM `' . $tableName . '` LIKE :column_name');
    $statement->execute(['column_name' => $columnName]);
    return (bool) $statement->fetchColumn();
}
