<?php
session_name('ecommerce_session'); session_start();
unset($_SESSION['customer_username']);
header('Location: Index.php');
exit();
