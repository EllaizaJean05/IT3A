<?php

function redirect($path) {
    header("Location: " . BASE_URL . $path);
    exit;
}


function loginUser($pdo, $login, $password) {
    $sql = "SELECT user_id, user_email, user_username, user_password, user_role
            FROM users
            WHERE (user_email = :email_login OR user_username = :username_login)
              AND user_status = 'active'
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':email_login' => $login,
        ':username_login' => $login
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($password, $user['user_password'])) {
        return false;
    }

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['user_email'] = $user['user_email'];
    $_SESSION['user_username'] = $user['user_username'];
    $_SESSION['user_role'] = $user['user_role'];

    return true;
}

function requireLogin() {
    if (empty($_SESSION['user_id'])) {
        redirect('/index.php');
    }
}

function requireRole($role) {
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== $role) {
        http_response_code(403);
        exit('Access Denied');
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf() {
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Invalid security token. Please go back and try again.');
    }
}

function logActivity($pdo, $user_id, $user_email, $action, $status = 'success') {
    try {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        if (strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }
        $user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255);

        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
            (user_id, user_email, activity_log_action, activity_log_status,
             activity_log_ip_address, activity_log_user_agent)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        return $stmt->execute([
            $user_id, $user_email, $action, $status, $ip, $user_agent
        ]);
    } catch (PDOException $e) {
        error_log('Activity Log Error: ' . $e->getMessage());
        return false;
    }
}

function currentUserEmail() {
    return $_SESSION['user_email'] ?? null;
}
