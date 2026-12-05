<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/functions.php';

if (!empty($_SESSION['user_id'])) {
    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'], 'logout', 'success');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'],
        $params['secure'], $params['httponly']);
}
session_destroy();
header('Location: ' . BASE_URL . '/index.php');
exit;
