<?php

session_name('admin_session'); session_start();

$errors=[
    'login' => $_SESSION['login_error'] ?? '',
    'register' => $_SESSION['register_error'] ?? ''
];
$activeForm = $_SESSION['active_form'] ?? 'login';
$registerRole = $_SESSION['register_role'] ?? '';

unset($_SESSION['login_error']);
unset($_SESSION['register_error']);
unset($_SESSION['active_form']);
unset($_SESSION['register_role']);

function showError($error) {
    return !empty($error) ? "<p class='error-message'>$error</p>" : '';
}

function isActiveForm($formName, $activeForm) {
    return $formName === $activeForm ? " active" : "";
}

?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link rel="stylesheet" href="../void-website/index_design.css">
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background-image: linear-gradient(to bottom, rgb(238, 238, 238), rgb(163, 163, 163));
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="dbLogin<?= isActiveForm('login', $activeForm); ?>" id="dbLogin">
            <img src="../void-website/Void_Logo_Login.png"   class="logoLogin">
            <form action="login_register.php" method="post">
                <?= showError($errors['login']); ?>
                <input type="text" name="username" placeholder="Username" required>
                <input type="password" name="password" placeholder="Password" required>
            <button type="submit" name="login">Login</button>
            <p>Don't have an account? <a href="#" onclick="showForm('dbRegister')">Register here</a></p>
            </form>
        </div>
    
        <div class="dbLogin <?= isActiveForm('register', $activeForm); ?>" id="dbRegister">
            <img src="../void-website/Void_Logo_Login.png"   class="logoLogin">
            <form action="login_register.php" method="post">
                <?= showError($errors['register']); ?>
                <input type="text" name="username" placeholder="Username" required>
                <input type="password" name="password" placeholder="Password" required>
                <select name="role" required>
                    <option value="" disabled <?= $registerRole === '' ? 'selected' : ''; ?>>Select Role</option>
                    <option value="staff" <?= $registerRole === 'staff' ? 'selected' : ''; ?>>Staff</option>
                    <option value="admin" <?= $registerRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
            <button type="submit" name="register">Register</button>
            <p>Already have an account? <a href="#" onclick="showForm('dbLogin')">Login here</a></p>
            </form>
        </div>
    </div>
    <script src="../script.js"></script>
</body>
</html>