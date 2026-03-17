<?php
session_start();
unset($_SESSION['customer_username']);
header('Location: Index.php');
exit();
