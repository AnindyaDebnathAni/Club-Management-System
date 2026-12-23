<?php
declare(strict_types=1);

$localCfgPath = __DIR__ . '/../config/db.local.php';
$cfg = file_exists($localCfgPath)
    ? require $localCfgPath
    : [
        'host' => getenv('CLUB_DB_HOST') ?: 'localhost',
        'port' => getenv('CLUB_DB_PORT') ?: 3306,
        'user' => getenv('CLUB_DB_USER') ?: 'root',
        'pass' => getenv('CLUB_DB_PASS') !== false ? getenv('CLUB_DB_PASS') : '',
        'name' => getenv('CLUB_DB_NAME') ?: 'club_management_db',
    ];

$servername = (string) ($cfg['host'] ?? 'localhost');
$port       = (int) ($cfg['port'] ?? 3306);
$username   = (string) ($cfg['user'] ?? 'root');
$password   = (string) ($cfg['pass'] ?? '');
$database   = (string) ($cfg['name'] ?? 'club_management_db');

$conn = new mysqli($servername, $username, $password, $database, $port);

if ($conn->connect_error) {
    error_log('F6 MySQL Connection Failed: ' . $conn->connect_error);
    http_response_code(500);
    die('Database connection failed. Please ensure MySQL Server is running and check config/db.local.php or db_connect.php.');
}

$conn->set_charset('utf8mb4');
$mysqli = $conn;
