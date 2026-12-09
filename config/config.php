<?php
// TAGAY uses its own database. Keep the existing IT3A folder/project URL.
define('BASE_URL', 'http://localhost/it3a-1');

define('DB_HOST', 'localhost');
define('DB_NAME', 'tagay_db');
define('DB_USER', 'root');
define('DB_PASS', '');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    // Do not expose database credentials/details to ordinary users.
    error_log($e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check config/config.php and MySQL.');
}
