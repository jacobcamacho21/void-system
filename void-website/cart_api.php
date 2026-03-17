<?php
session_start();
include_once '../config/dbInventory.php';

// Initialize cart if not set
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $product = $_POST['product'];
    $size = $_POST['size'];
    $quantity = intval($_POST['quantity']);
    // Normalize size to lowercase for comparison
    $sizeLower = strtolower($size);
    // Check stock (case-insensitive)
    $stmt = $conn->prepare('SELECT stock FROM products WHERE product_name=? AND LOWER(product_size)=?');
    $stmt->bind_param('ss', $product, $sizeLower);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    if ($row && $row['stock'] >= $quantity) {
        // Decrease stock
        $conn->query("UPDATE products SET stock = stock - $quantity WHERE product_name='$product' AND LOWER(product_size)='$sizeLower'");
        // Add to cart
        $key = $product . '_' . $size;
        if (isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key]['quantity'] += $quantity;
        } else {
            $_SESSION['cart'][$key] = [
                'product' => $product,
                'size' => $size,
                'quantity' => $quantity
            ];
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Not enough stock']);
    }
    exit;
}

// Handle remove from cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove') {
    $key = $_POST['key'];
    if (isset($_SESSION['cart'][$key])) {
        $item = $_SESSION['cart'][$key];
        // Restore stock
        $conn->query("UPDATE products SET stock = stock + {$item['quantity']} WHERE product_name='{$item['product']}' AND product_size='{$item['size']}'");
        unset($_SESSION['cart'][$key]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Item not found in cart']);
    }
    exit;
}

// Handle get cart
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get') {
    echo json_encode(array_values($_SESSION['cart']));
    exit;
}
?>