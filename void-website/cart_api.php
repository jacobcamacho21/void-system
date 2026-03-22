<?php
session_name('ecommerce_session'); session_start();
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
    $key = $product . '_' . $size;
    // Check stock in DB before adding to cart
    include_once '../config/dbInventory.php';
    // Normalize product name for DB query (ignore spaces and case)
    $stmt = $conn->prepare('SELECT stock FROM products WHERE REPLACE(LOWER(product_name), " ", "") = ? AND product_size=?');
    $normProduct = strtolower(str_replace(' ', '', $product));
    $stmt->bind_param('ss', $normProduct, $size);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    $currentInCart = isset($_SESSION['cart'][$key]) ? $_SESSION['cart'][$key]['quantity'] : 0;
    if ($row && $row['stock'] >= $currentInCart + $quantity) {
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