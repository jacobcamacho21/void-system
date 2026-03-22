<?php
session_name('ecommerce_session'); session_start();
$registerError = $_SESSION['register_error'] ?? '';
$activeForm = $_SESSION['active_form'] ?? 'register';
unset($_SESSION['register_error']);
unset($_SESSION['active_form']);
function showError($error) {
    return !empty($error) ? "<p class='error-message'>$error</p>" : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VOID Register</title>
    <link rel="stylesheet" href="index_design.css">
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background: #000;
            position: relative;
            overflow: hidden;
        }
        body::before {
            content: '';
            position: fixed;
            top: 0; left: 0; width: 100vw; height: 100vh;
            background: url('Homepage.png') center 40%/cover no-repeat;
            opacity: 0.18;
            z-index: 0;
        }
        .container {
            background: #fff;
            padding: 32px 24px;
            border-radius: 12px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.12);
            width: 350px;
            text-align: center;
            position: relative;
            z-index: 1;
        }
        .logoLogin { width: 80px; margin-bottom: 18px; }
        input {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            border-radius: 6px;
            border: 1px solid #ccc;
            font-size: 15px;
        }
        button {
            width: 100%;
            padding: 10px;
            background: #000;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            margin-top: 10px;
            cursor: pointer;
            transition: background 0.3s, color 0.3s, box-shadow 0.3s;
        }
        button:hover {
            background: #fff;
            color: #000;
            box-shadow: 0 0 0 2px #000 inset;
        }
        .switch-link { margin-top: 16px; font-size: 14px; }
        .switch-link a { color: #000; text-decoration: underline; }
        .error-message { color: #c00; margin-bottom: 8px; }
    </style>
</head>
<body>
    <div class="container">
        <img src="Void_Logo_Login.png" class="logoLogin" alt="VOID logo">
        <form action="Login_Register.php" method="post">
            <?php echo showError($registerError); ?>
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <input type="email" name="email" placeholder="Email" required>
            <button type="submit" name="register">Register</button>
        </form>
        <div class="switch-link">
            Already have an account? <a href="Login.php">Login here</a>
        </div>
    </div>
</body>
</html>