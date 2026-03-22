<?php

session_name('admin_session'); session_start();
require_once '../config/config.php';

if (isset($_POST['register'])) {
    $username = trim($_POST['username'] ?? '');
    $passwordInput = $_POST['password'] ?? '';
    $roleInput = strtolower(trim($_POST['role'] ?? 'staff'));
    $allowedRoles = ['staff', 'admin'];
    $role = in_array($roleInput, $allowedRoles, true) ? $roleInput : 'staff';
    $_SESSION['register_role'] = $role;

    if ($username === '' || $passwordInput === '') {
        $_SESSION['register_error'] = "Username and password are required.";
        $_SESSION['active_form'] = 'register';
        header("Location: login.php");
        exit();
    }

    $checkUsername = $conn->prepare("SELECT 1 FROM users WHERE username = ? LIMIT 1");
    if ($checkUsername) {
        $checkUsername->bind_param("s", $username);
        $checkUsername->execute();
        $checkUsername->store_result();
    }

    if($checkUsername && $checkUsername->num_rows > 0) {
        $_SESSION['register_error'] = "Username already exists.";
        $_SESSION['active_form'] = 'register';
    } else {
        $password = password_hash($passwordInput, PASSWORD_DEFAULT);
        $insertUser = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        if ($insertUser) {
            $insertUser->bind_param("sss", $username, $password, $role);
            $insertUser->execute();
            $insertUser->close();
        } else {
            $_SESSION['register_error'] = "Registration failed. Please try again.";
            $_SESSION['active_form'] = 'register';
        }
    }

    if ($checkUsername) {
        $checkUsername->close();
    }

    header("Location: login.php");
    exit();
}

if(isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT username, password, role FROM users WHERE username = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $stmt->bind_result($dbUsername, $dbPassword, $dbRole);

        if ($stmt->fetch() && is_string($dbPassword) && password_verify($password, $dbPassword)) {
            session_regenerate_id(true);
            $_SESSION['username'] = $dbUsername;
            $_SESSION['role'] = strtolower(trim((string) $dbRole));
            
            if ($_SESSION['role'] === 'admin') {
                header("Location: ../dashboard.php");
            } else {
                header("Location: ../dashboard.php");
            }
            $stmt->close();
            exit();
        }
        $stmt->close();
    }

    $_SESSION['login_error'] = "Invalid username or password.";
    $_SESSION['active_form'] = 'login';
    header("Location: login.php");
    exit();
}

?>