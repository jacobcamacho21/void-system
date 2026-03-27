<?php
session_name('ecommerce_session'); session_start();
// --- Ensure orders table has all required columns for normalized schema ---
$order_mig_conn = new mysqli('localhost', 'root', '', 'void_inventory');
if (!$order_mig_conn->connect_error) {
    // Add order_ref if missing
    $colCheck = $order_mig_conn->query("SHOW COLUMNS FROM orders LIKE 'order_ref'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $order_mig_conn->query("ALTER TABLE orders ADD COLUMN order_ref VARCHAR(32) NOT NULL AFTER customer_id");
    }
    // Add total_amount if missing
    $colCheck = $order_mig_conn->query("SHOW COLUMNS FROM orders LIKE 'total_amount'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $order_mig_conn->query("ALTER TABLE orders ADD COLUMN total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER order_ref");
    }
    // Add status if missing
    $colCheck = $order_mig_conn->query("SHOW COLUMNS FROM orders LIKE 'status'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $order_mig_conn->query("ALTER TABLE orders ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'Pending' AFTER total_amount");
    }
    // Add created_at if missing
    $colCheck = $order_mig_conn->query("SHOW COLUMNS FROM orders LIKE 'created_at'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $order_mig_conn->query("ALTER TABLE orders ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER status");
    }
    // Add order_ref to order_items if missing
    $colCheck = $order_mig_conn->query("SHOW COLUMNS FROM order_items LIKE 'order_ref'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $order_mig_conn->query("ALTER TABLE order_items ADD COLUMN order_ref VARCHAR(32) NOT NULL AFTER order_id");
    }
    $order_mig_conn->close();
}
require_once __DIR__ . '/config_customers.php';
if (!isset($_SESSION['customer_username'])) {
    header('Location: Login.php');
    exit();
}
$username = $_SESSION['customer_username'];
// Get customer id
$customer_id = null;
$stmt = $conn->prepare('SELECT id FROM customer_acc WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$stmt->bind_result($customer_id);
$stmt->fetch();
$stmt->close();
// Fetch latest address if exists
$nameValue = '';
$phoneValue = '';
$addressValue = '';
$cityValue = '';
$provinceValue = '';
$postalValue = '';
$countryValue = '';
if ($customer_id) {
    $stmt = $conn->prepare('SELECT recipient_name, phone, street, city, province, postal_code, country FROM address WHERE customer_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->bind_param('i', $customer_id);
    $stmt->execute();
    $stmt->bind_result($nameValue, $phoneValue, $addressValue, $cityValue, $provinceValue, $postalValue, $countryValue);
    $stmt->fetch();
    $stmt->close();
}
$orderSuccess = false;
$formError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $postal = trim($_POST['postal'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $payment = $_POST['payment'] ?? '';
    if ($name === '' || $phone === '' || $address === '' || $city === '' || $province === '' || $postal === '' || $country === '' || $payment === '') {
        $formError = 'All fields are required.';
    } else {
        // Save address only if not already saved
        if ($customer_id) {
            $stmt = $conn->prepare('SELECT COUNT(*) FROM address WHERE customer_id = ? AND recipient_name = ? AND phone = ? AND street = ? AND city = ? AND province = ? AND postal_code = ? AND country = ?');
            $stmt->bind_param('isssssss', $customer_id, $name, $phone, $address, $city, $province, $postal, $country);
            $stmt->execute();
            $stmt->bind_result($addr_count);
            $stmt->fetch();
            $stmt->close();
            if ($addr_count == 0) {
                $stmt = $conn->prepare('INSERT INTO address (customer_id, recipient_name, phone, street, city, province, postal_code, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('isssssss', $customer_id, $name, $phone, $address, $city, $province, $postal, $country);
                $stmt->execute();
                $stmt->close();
            }
        }

        // --- ORDER PLACEMENT LOGIC (normalized schema) ---
        $order_conn = new mysqli('localhost', 'root', '', 'void_inventory');
        if ($order_conn->connect_error) {
            $formError = 'Order DB connection failed.';
        } else {
            $cart = $_SESSION['cart'] ?? [];
            $allSuccess = true;
            $insufficientStock = [];
            $total_amount = 0;
            // First, check stock for all items and calculate total
            foreach ($cart as $item) {
                $product = $item['product'];
                $size = $item['size'];
                $qty = (int)$item['quantity'];
                $normProduct = strtolower(str_replace(' ', '', $product));
                $stmt = $order_conn->prepare('SELECT stock, unit_price FROM products WHERE REPLACE(LOWER(product_name), " ", "") = ? AND product_size = ?');
                $stmt->bind_param('ss', $normProduct, $size);
                $stmt->execute();
                $stmt->bind_result($stock, $unit_price);
                $stmt->fetch();
                $stmt->close();
                if ($stock === null || $stock < $qty) {
                    $insufficientStock[] = $product . ' (' . $size . ')';
                } else {
                    if (!$unit_price) {
                        $unit_price = 350;
                        if ($product === 'Philemon' || $product === 'Evoker') $unit_price = 400;
                        if ($product === 'Bubbles') $unit_price = 300;
                    }
                    $total_amount += $unit_price * $qty;
                }
            }
            if (count($insufficientStock) > 0) {
                $formError = 'Order failed: insufficient stock for: ' . implode(', ', $insufficientStock) . '.';
                $allSuccess = false;
            } else {
                // All items have enough stock, proceed to place order and decrease stock
                $order_ref = uniqid('ORD');
                $status = 'Pending';
                // Insert order header
                $order_stmt = $order_conn->prepare('INSERT INTO orders (customer_id, order_ref, total_amount, status, created_at) VALUES (?, ?, ?, ?, NOW())');
                $order_stmt->bind_param('isds', $customer_id, $order_ref, $total_amount, $status);
                if (!$order_stmt->execute()) {
                    $allSuccess = false;
                    $formError = 'Order failed: could not create order.';
                } else {
                    $order_id = $order_stmt->insert_id;
                    // Insert order items
                    foreach ($cart as $item) {
                        $product = $item['product'];
                        $size = $item['size'];
                        $qty = (int)$item['quantity'];
                        $normProduct = strtolower(str_replace(' ', '', $product));
                        // Decrease stock
                        $stmt = $order_conn->prepare('UPDATE products SET stock = stock - ? WHERE REPLACE(LOWER(product_name), " ", "") = ? AND product_size = ? AND stock >= ?');
                        $stmt->bind_param('issi', $qty, $normProduct, $size, $qty);
                        $stmt->execute();
                        if ($stmt->affected_rows === 0) {
                            $allSuccess = false;
                        }
                        $stmt->close();
                        // Get product_id and unit_price
                        $prod_stmt = $order_conn->prepare('SELECT product_id, unit_price, product_name FROM products WHERE REPLACE(LOWER(product_name), " ", "") = ? AND product_size = ? LIMIT 1');
                        $prod_stmt->bind_param('ss', $normProduct, $size);
                        $prod_stmt->execute();
                        $prod_stmt->bind_result($product_id, $unit_price, $dbProductName);
                        $prod_stmt->fetch();
                        $prod_stmt->close();
                        if (!$product_id) $product_id = null;
                        if (!$unit_price) {
                            $unit_price = 350;
                            if ($product === 'Philemon' || $product === 'Evoker') $unit_price = 400;
                            if ($product === 'Bubbles') $unit_price = 300;
                        }
                        $finalProductName = $dbProductName ?: $product;
                        // Insert into order_items (normalized, use order_ref)
                        $item_stmt = $order_conn->prepare('INSERT INTO order_items (order_id, order_ref, product_id, product_name, product_size, quantity, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?)');
                        $item_stmt->bind_param('isissid', $order_id, $order_ref, $product_id, $finalProductName, $size, $qty, $unit_price);
                        $item_stmt->execute();
                        $item_stmt->close();
                    }
                }
                $order_stmt->close();
            }
            $order_conn->close();
            if ($allSuccess && count($insufficientStock) === 0) {
                // Clear cart
                $_SESSION['cart'] = [];
                $orderSuccess = true;
                header('Location: Profile.php?order=success');
                exit();
            } else if (count($insufficientStock) === 0) {
                $formError = 'Order failed: unknown error.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout</title>
    <link rel="stylesheet" href="index_design.css">
    <style>
        body { background: #f3f3f3; }
        .checkout-main {
            max-width: 1100px;
            margin: 40px auto;
            display: flex;
            gap: 40px;
            align-items: flex-start;
        }
        .checkout-left, .checkout-right {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px #0001;
            padding: 32px 32px 32px 32px;
        }
        .checkout-left {
            flex: 1.2;
            min-width: 320px;
        }
        .checkout-right {
            flex: 1;
            min-width: 320px;
        }
        .checkout-title { font-size: 2rem; margin-bottom: 18px; }
        .checkout-label { font-weight: 600; margin-top: 18px; display: block; }
        .checkout-input { width: 100%; padding: 10px; margin-top: 6px; border: 1px solid #ccc; border-radius: 6px; }
        .checkout-error { color: #c00; font-size: 0.95em; margin-top: 4px; }
        .checkout-btn {
            margin-top: 24px;
            width: 100%;
            padding: 15px 0;
            background: #000;
            color: #fff;
            border: 1px solid #000;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .checkout-btn:hover {
            background: #fff;
            color: #000;
            border: 1px solid #000;
        }
        .checkout-success { color: #080; font-size: 1.1em; margin-top: 18px; text-align: center; }
        .checkout-section { margin-bottom: 18px; }
        .cart-summary-title { font-size: 1.3rem; font-weight: 700; margin-bottom: 18px; }
        .cart-summary-list { list-style: none; padding: 0; margin: 0 0 18px 0; }
        .cart-summary-item { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; }
        .cart-summary-img { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; border: 1px solid #eee; }
        .cart-summary-details { flex: 1; }
        .cart-summary-name { font-weight: 600; font-size: 1.05em; }
        .cart-summary-size { font-size: 0.95em; color: #666; }
        .cart-summary-qty { font-size: 0.95em; color: #444; }
        .cart-summary-price { font-weight: 600; }
        .cart-summary-total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 1.08em;
            font-weight: 500;
            border-bottom: 1px solid #f0f0f0;
            padding: 10px 0;
        }
        .cart-summary-total-row:last-child {
            border-bottom: none;
            font-size: 1.18em;
            font-weight: 700;
            padding-bottom: 0;
        }
        .cart-summary-total-row:first-child {
            border-top: 1px solid #eee;
        }
        @media (max-width: 900px) {
            .checkout-main { flex-direction: column; gap: 24px; }
        }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="logo">
            <a href="Index.php" class="logo-link">
                <img src="Void_Logo.png" alt="VOID logo">
            </a>
        </div>
    </div>
    <div class="checkout-main">
        <div class="checkout-left">
            <div class="checkout-title">Checkout</div>
            <?php if ($orderSuccess): ?>
                <div class="checkout-success">Thank you! Your order has been placed (COD).</div>
            <?php else: ?>
            <form method="post">
                <div class="checkout-section">
                    <label class="checkout-label" for="name">Full Name</label>
                    <input type="text" id="name" name="name" class="checkout-input" value="<?= htmlspecialchars($nameValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="checkout-input" value="<?= htmlspecialchars($phoneValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="address">Street Address</label>
                    <input type="text" id="address" name="address" class="checkout-input" value="<?= htmlspecialchars($addressValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="city">City</label>
                    <input type="text" id="city" name="city" class="checkout-input" value="<?= htmlspecialchars($cityValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="province">Province</label>
                    <input type="text" id="province" name="province" class="checkout-input" value="<?= htmlspecialchars($provinceValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="postal">Postal Code</label>
                    <input type="text" id="postal" name="postal" class="checkout-input" value="<?= htmlspecialchars($postalValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="country">Country</label>
                    <input type="text" id="country" name="country" class="checkout-input" value="<?= htmlspecialchars($countryValue) ?>" required>
                </div>
                <div class="checkout-section">
                    <label class="checkout-label" for="payment">Payment Method</label>
                    <select id="payment" name="payment" class="checkout-input" required>
                        <option value="">Select Payment Method</option>
                        <option value="cod" selected>Cash on Delivery (COD)</option>
                    </select>
                </div>
                <?php if ($formError): ?><div class="checkout-error"><?= $formError ?></div><?php endif; ?>
                <button type="submit" class="checkout-btn">Place Order</button>
            </form>
            <?php endif; ?>
        </div>
        <div class="checkout-right">
            <div class="cart-summary-title">Order Summary</div>
            <ul class="cart-summary-list">
            <?php
            $cart = $_SESSION['cart'] ?? [];
            $total = 0;
            $shipping = 50;
            foreach ($cart as $item) {
                $name = htmlspecialchars($item['product']);
                $size = htmlspecialchars($item['size']);
                $qty = (int)$item['quantity'];
                // Demo price logic (match cart.js)
                $price = 350;
                if ($name === 'Philemon' || $name === 'Evoker') $price = 400;
                if ($name === 'Bubbles') $price = 300;
                $subtotal = $price * $qty;
                $total += $subtotal;
                $imgWithSpaces = $name . '.png';
                $imgNoSpaces = str_replace(' ', '', $name) . '.png';
                echo '<li class="cart-summary-item">';
                echo '<img src="' . htmlspecialchars($imgWithSpaces) . '" class="cart-summary-img" alt="' . $name . '" onerror="this.onerror=null;this.src=\'' . htmlspecialchars($imgNoSpaces) . '\';">';
                echo '<div class="cart-summary-details">';
                echo '<div class="cart-summary-name">' . $name . '</div>';
                echo '<div class="cart-summary-size">Size: ' . $size . '</div>';
                echo '<div class="cart-summary-qty">Qty: ' . $qty . '</div>';
                echo '</div>';
                echo '<div class="cart-summary-price">₱' . $price . '</div>';
                echo '</li>';
            }
            ?>
            </ul>
            <div class="cart-summary-total-row">
                <span>Subtotal</span>
                <span>₱<?= $total ?></span>
            </div>
            <div class="cart-summary-total-row">
                <span>Shipping</span>
                <span>₱<?= $shipping ?></span>
            </div>
            <div class="cart-summary-total-row" style="font-size:1.2em;">
                <span>Total</span>
                <span>₱<?= $total + $shipping ?></span>
            </div>
        </div>
    </div>
</body>
</html>
