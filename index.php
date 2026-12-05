<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/functions.php';

if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? '';
    if (in_array($role, ['admin', 'manager', 'user'], true)) {
        redirect('/app/' . $role . '/index.php');
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login === '' || $password === '') {
        $error = 'Enter your username/email and password.';
        logActivity($pdo, null, $login, 'login', 'failed');
    } elseif (loginUser($pdo, $login, $password)) {
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'], 'login', 'success');
        redirect('/app/' . $_SESSION['user_role'] . '/index.php');
    } else {
        $error = 'Invalid login credentials.';
        logActivity($pdo, null, $login, 'login', 'failed');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>TAGAY Login</title></head>
<body>
<h1>TAGAY: Tindahan Availability Around You</h1>
<h2>Sign In</h2>
<?php if ($error): ?><p><?= e($error) ?></p><?php endif; ?>
<form method="POST">
    <label>Username or Email</label><br>
    <input type="text" name="login" required><br><br>
    <label>Password</label><br>
    <input type="password" name="password" required><br><br>
    <button type="submit">Sign In</button>
</form>
</body>
</html>
