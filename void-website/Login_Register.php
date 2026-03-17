<?php
session_start();
require_once '../config/config.php';

if (isset($_POST['register'])) {
    $username = trim($_POST['username'] ?? '');
    $passwordInput = $_POST['password'] ?? '';
    $email = trim($_POST['email'] ?? '');

    if ($username === '' || $passwordInput === '' || $email === '') {
        $_SESSION['register_error'] = "All fields are required.";
        $_SESSION['active_form'] = 'register';
        header("Location: Register.php");
        exit();
    }

    $checkUsername = $conn->prepare("SELECT 1 FROM customers WHERE username = ? LIMIT 1");
    $checkEmail = $conn->prepare("SELECT 1 FROM customers WHERE email = ? LIMIT 1");
    if ($checkUsername) {
        $checkUsername->bind_param("s", $username);
        $checkUsername->execute();
        $checkUsername->store_result();
    }
    if ($checkEmail) {
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $checkEmail->store_result();
    }

    if (($checkUsername && $checkUsername->num_rows > 0) || ($checkEmail && $checkEmail->num_rows > 0)) {
        $_SESSION['register_error'] = "Username or email already exists.";
        $_SESSION['active_form'] = 'register';
    } else {
        $password = password_hash($passwordInput, PASSWORD_DEFAULT);
        $insertUser = $conn->prepare("INSERT INTO customers (username, password, email) VALUES (?, ?, ?)");
        if ($insertUser) {
            $insertUser->bind_param("sss", $username, $password, $email);
            $insertUser->execute();
            $insertUser->close();

            // Also add to void-system customers table (void_inventory DB)
            require_once '../config/dbInventory.php';
            if ($conn) {
                $stmt2 = $conn->prepare("INSERT INTO customers (customer_name, address, contact_number) VALUES (?, '', '')");
                if ($stmt2) {
                    $stmt2->bind_param("s", $username);
                    $stmt2->execute();
                    $stmt2->close();
                }
            }
        } else {
            $_SESSION['register_error'] = "Registration failed. Please try again.";
            $_SESSION['active_form'] = 'register';
        }
    }

    if ($checkUsername) {
        $checkUsername->close();
    }
    if ($checkEmail) {
        $checkEmail->close();
    }

    header("Location: Login.php");
    exit();
}

if (isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT username, password FROM customers WHERE username = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $stmt->bind_result($dbUsername, $dbPassword);

        if ($stmt->fetch() && is_string($dbPassword) && password_verify($password, $dbPassword)) {
            session_regenerate_id(true);
            $_SESSION['customer_username'] = $dbUsername;
            header("Location: Index.php");
            $stmt->close();
            exit();
        }
        $stmt->close();
    }

    $_SESSION['login_error'] = "Invalid username or password.";
    $_SESSION['active_form'] = 'login';
    header("Location: Login.php");
    exit();
}
