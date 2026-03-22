<?php
session_name('admin_session'); session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /void-system/dashboard.php');
    exit();
}

unset($_SESSION['username']);

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();
header('Location: /void-system/login/login.php');
exit();
