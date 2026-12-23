<?php
require_once __DIR__ . '/db_connect.php';

echo "Database connected successfully!<br>";

$tables = ['users', 'event_proposals'];
foreach ($tables as $table) {
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($res && $res->num_rows > 0) {
        echo "Table '{$table}' exists.<br>";
    } else {
        echo "Table '{$table}' is MISSING. Please import setup_f1.sql into MySQL.<br>";
    }
}
