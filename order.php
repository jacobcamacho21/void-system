<?php
session_name('admin_session'); session_start();

if (!isset($_SESSION['username'])) {
    header('Location: /void-system/login/login.php');
    exit();
}

include 'config/dbInventory.php';

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = ($role === 'admin');
$canCreateOrder = in_array($role, ['admin', 'staff'], true);



// Ensure 'orders' table exists (all order data in one table)

// Ensure normalized orders table (header only)
$conn->query("CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    order_ref VARCHAR(32) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status VARCHAR(32) NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

// Remove legacy item columns if they exist
$legacyCols = ['product_id', 'product_name', 'product_size', 'quantity', 'unit_price'];
foreach ($legacyCols as $col) {
    $colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE '" . $col . "'");
    if ($colCheck && $colCheck->num_rows > 0) {
        $conn->query("ALTER TABLE orders DROP COLUMN $col");
    }
}
// Ensure total_amount exists
$colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE 'total_amount'");
if (!$colCheck || $colCheck->num_rows === 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER order_ref");
}



$conn->query("CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(255) NOT NULL,
    product_size VARCHAR(50),
    category VARCHAR(50) NOT NULL DEFAULT 'General',
    stock INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00
)");

$hasCustomerIdColumn = false;
$checkCustomerIdColumn = $conn->query("SHOW COLUMNS FROM orders LIKE 'customer_id'");
if ($checkCustomerIdColumn && $checkCustomerIdColumn->num_rows > 0) {
    $hasCustomerIdColumn = true;
} else {
    if ($conn->query("ALTER TABLE orders ADD COLUMN customer_id INT NULL AFTER id")) {
        $hasCustomerIdColumn = true;
    }
}




$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order'])) {
    if (!$isAdmin) {
        $errorMessage = 'Only admin can delete orders.';
    } else {
        $deleteOrderRef = trim((string) ($_POST['delete_order_ref'] ?? ''));
        $deleteOrderId = filter_input(INPUT_POST, 'delete_order_id', FILTER_VALIDATE_INT);

        if ($deleteOrderRef === '' && ($deleteOrderId === false || $deleteOrderId <= 0)) {
            $errorMessage = 'Invalid order selected for deletion.';
        } else {
            $isLegacyOrder = strncmp($deleteOrderRef, 'LEGACY-', 7) === 0;
            $conn->begin_transaction();
            try {
                // Check if order_ref exists and is not empty for this order
                $orderRefExists = false;
                if ($deleteOrderRef !== '' && !$isLegacyOrder) {
                    $checkOrderRef = $conn->prepare("SELECT id FROM orders WHERE order_ref = ?");
                    $checkOrderRef->bind_param("s", $deleteOrderRef);
                    $checkOrderRef->execute();
                    $checkOrderRef->store_result();
                    if ($checkOrderRef->num_rows > 0) {
                        $orderRefExists = true;
                    }
                    $checkOrderRef->close();
                }
                if ($isLegacyOrder || !$orderRefExists) {
                    // Legacy order: restore stock from orders table, then delete order
                    $fetchStmt = $conn->prepare("SELECT quantity, product_id, product_name FROM orders WHERE id = ?");
                    $deleteStmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
                    $fetchStmt->bind_param("i", $deleteOrderId);
                    $deleteStmt->bind_param("i", $deleteOrderId);
                } else {
                    // Normalized order: restore stock from order_items, then delete items and order
                    $fetchStmt = $conn->prepare("SELECT product_id, product_name, quantity FROM order_items WHERE order_ref = ?");
                    $deleteItemsStmt = $conn->prepare("DELETE FROM order_items WHERE order_ref = ?");
                    $deleteOrderStmt = $conn->prepare("DELETE FROM orders WHERE order_ref = ?");
                    $fetchStmt->bind_param("s", $deleteOrderRef);
                    $deleteItemsStmt->bind_param("s", $deleteOrderRef);
                    $deleteOrderStmt->bind_param("s", $deleteOrderRef);
                }

                $stockRestoreByIdStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE product_id = ?");
                $stockRestoreByNameStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE REPLACE(LOWER(product_name), ' ', '') = ? LIMIT 1");

                // Fetch items to restore stock
                $fetchStmt->execute();
                $orderItemsResult = $fetchStmt->get_result();
                if (!$orderItemsResult || $orderItemsResult->num_rows === 0) {
                    throw new Exception('Order not found.');
                }
                while ($itemRow = $orderItemsResult->fetch_assoc()) {
                    $itemQuantity = (int) ($itemRow['quantity'] ?? 0);
                    $itemProductId = (int) ($itemRow['product_id'] ?? 0);
                    $itemProductName = trim((string) ($itemRow['product_name'] ?? ''));
                    if ($itemQuantity > 0) {
                        if ($itemProductId > 0) {
                            $stockRestoreByIdStmt->bind_param("ii", $itemQuantity, $itemProductId);
                            if (!$stockRestoreByIdStmt->execute()) {
                                throw new Exception('Unable to restore stock for deleted order.');
                            }
                        } elseif ($itemProductName !== '') {
                            $normProductName = strtolower(str_replace(' ', '', $itemProductName));
                            $stockRestoreByNameStmt->bind_param("is", $itemQuantity, $normProductName);
                            if (!$stockRestoreByNameStmt->execute()) {
                                throw new Exception('Unable to restore stock for deleted order.');
                            }
                        }
                    }
                }

                // Delete order/items
                if ($isLegacyOrder && $deleteOrderId !== false && $deleteOrderId > 0) {
                    if (!$deleteStmt->execute()) {
                        throw new Exception('Unable to delete order.');
                    }
                    $deleteStmt->close();
                } else {
                    if (!$deleteItemsStmt->execute()) {
                        throw new Exception('Unable to delete order items.');
                    }
                    if (!$deleteOrderStmt->execute()) {
                        throw new Exception('Unable to delete order.');
                    }
                    $deleteItemsStmt->close();
                    $deleteOrderStmt->close();
                }

                $conn->commit();
                $successMessage = 'Order deleted successfully.';
                $fetchStmt->close();
                $stockRestoreByIdStmt->close();
$stockRestoreByNameStmt->close();
            } catch (Exception $e) {
                $conn->rollback();
                $errorMessage = $e->getMessage();
            }
        }
    }
}
$customerConn = new mysqli('localhost', 'root', '', 'customers_db');
$customerConn = new mysqli('localhost', 'root', '', 'customers_db');
if ($customerConn->connect_error) {
    die('Could not connect to customers_db: ' . $customerConn->connect_error);
}
$customers = $customerConn->query("SELECT id, username AS name, created_at FROM customer_acc ORDER BY username ASC");
$customerOptions = [];
if ($customers && $customers->num_rows > 0) {
    while ($customer = $customers->fetch_assoc()) {
        $customerOptions[] = $customer;
    }
}
$customerConn->close();

$products = $conn->query("SELECT product_id AS id, product_name AS name, product_size AS size, unit_price AS price, stock FROM products ORDER BY product_name ASC, product_size ASC");
$productOptions = [];
if ($products && $products->num_rows > 0) {
    while ($product = $products->fetch_assoc()) {
        $productOptions[] = $product;
    }
}

$productPriceByIdMap = [];
$productCatalog = [];
foreach ($productOptions as $productOption) {
    $productId = (int) $productOption['id'];
    $productName = (string) $productOption['name'];
    $productSize = trim((string) ($productOption['size'] ?? ''));
    $productStock = (int) $productOption['stock'];
    $productPrice = (float) $productOption['price'];

    $productPriceByIdMap[$productId] = $productPrice;

    if (!isset($productCatalog[$productName])) {
        $productCatalog[$productName] = [];
    }

    $productCatalog[$productName][] = [
        'id' => $productId,
        'size' => $productSize,
        'price' => $productPrice,
        'stock' => $productStock
    ];
}




// Fetch recent order items (one row per item)

// Fetch recent orders (one row per order)

// Fetch recent orders (header only)
$orderRows = $conn->query("SELECT id, order_ref, customer_id, total_amount, created_at FROM orders ORDER BY created_at DESC, id DESC LIMIT 20");

// Build order summaries using normalized order_items
$orderSummaries = [];
if ($orderRows && $orderRows->num_rows > 0) {
    // Build a map of customer_id => most recent recipient_name from address table
    $addressNameMap = [];
    $web_conn = new mysqli('localhost', 'root', '', 'customers_db');
    if (!$web_conn->connect_error) {
        $addressRes = $web_conn->query("SELECT customer_id, recipient_name FROM address WHERE recipient_name IS NOT NULL AND recipient_name != '' ORDER BY id DESC");
        if ($addressRes && $addressRes->num_rows > 0) {
            while ($row = $addressRes->fetch_assoc()) {
                if (!isset($addressNameMap[$row['customer_id']])) {
                    $addressNameMap[$row['customer_id']] = $row['recipient_name'];
                }
            }
        }
        $web_conn->close();
    }
    while ($order = $orderRows->fetch_assoc()) {
        $order_ref = $order['order_ref'];
        $order_id = $order['id'];
        $customer_id = $order['customer_id'];
        $created_at = $order['created_at'];
        $subtotal = (float)($order['total_amount'] ?? 0);
        $products = [];
        $quantity = 0;

        // Fetch order items for this order_ref
        $itemsStmt = $conn->prepare("SELECT product_name, quantity, unit_price FROM order_items WHERE order_ref = ?");
        $itemsStmt->bind_param("s", $order_ref);
        $itemsStmt->execute();
        $itemsResult = $itemsStmt->get_result();
        if ($itemsResult && $itemsResult->num_rows > 0) {
            while ($item = $itemsResult->fetch_assoc()) {
                $products[] = $item['product_name'];
                $quantity += (int)$item['quantity'];
            }
        }
        $itemsStmt->close();

        // Fallback for legacy orders (no order_items)
        if (empty($products)) {
            $legacyStmt = $conn->prepare("SELECT product_name, quantity, unit_price FROM orders WHERE order_ref = ?");
            $legacyStmt->bind_param("s", $order_ref);
            $legacyStmt->execute();
            $legacyResult = $legacyStmt->get_result();
            if ($legacyResult && $legacyResult->num_rows > 0) {
                while ($item = $legacyResult->fetch_assoc()) {
                    $products[] = $item['product_name'];
                    $quantity += (int)$item['quantity'];
                }
            }
            $legacyStmt->close();
        }

        // Prefer recipient_name if available, else fallback to username
        $customer_name = $addressNameMap[(int)$customer_id] ?? ($customerNameMap[(int)$customer_id] ?? '-');

        $orderSummaries[] = [
            'order_ref' => $order_ref,
            'customer_id' => $customer_id,
            'customer_name' => $customer_name,
            'products' => $products,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'created_at' => $created_at
        ];
    }
}

// Build a map of customer_id => customer_name for quick lookup from customers_db
$customerNameMap = [];
$customerConn = new mysqli('localhost', 'root', '', 'customers_db');
if ($customerConn->connect_error) {
    die('Could not connect to customers_db: ' . $customerConn->connect_error);
}
$customerRes = $customerConn->query("SELECT id AS customer_id, username AS customer_name FROM customer_acc");
if ($customerRes && $customerRes->num_rows > 0) {
    while ($row = $customerRes->fetch_assoc()) {
        $customerNameMap[(int)$row['customer_id']] = $row['customer_name'];
    }
}
$customerConn->close();
// Build a map of customer_id => most recent recipient_name from address table (from website DB)
$addressNameMap = [];
$web_conn = new mysqli('localhost', 'root', '', 'customers_db');
        $deleteOrderRef = trim((string) ($_POST['delete_order_ref'] ?? ''));
        $deleteOrderId = filter_input(INPUT_POST, 'delete_order_id', FILTER_VALIDATE_INT);

        if (($deleteOrderRef === '' || $deleteOrderRef === null) && ($deleteOrderId === false || $deleteOrderId <= 0)) {
            // Only show error if this is a real delete POST, not just page load
            if (isset($_POST['delete_order'])) {
                $errorMessage = 'Invalid order selected for deletion.';
            }
        } else {
            $conn->begin_transaction();
            try {
                // If order_ref is empty, always use id (legacy order)
                if ($deleteOrderRef === '' || $deleteOrderRef === null) {
                    $fetchStmt = $conn->prepare("SELECT quantity, product_id, product_name FROM orders WHERE id = ?");
                    $deleteStmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
                    $fetchStmt->bind_param("i", $deleteOrderId);
                    $deleteStmt->bind_param("i", $deleteOrderId);
                } else {
                    // Normalized order: restore stock from order_items, then delete items and order
                    $fetchStmt = $conn->prepare("SELECT product_id, product_name, quantity FROM order_items WHERE order_ref = ?");
                    $deleteItemsStmt = $conn->prepare("DELETE FROM order_items WHERE order_ref = ?");
                    $deleteOrderStmt = $conn->prepare("DELETE FROM orders WHERE order_ref = ?");
                    $fetchStmt->bind_param("s", $deleteOrderRef);
                    $deleteItemsStmt->bind_param("s", $deleteOrderRef);
                    $deleteOrderStmt->bind_param("s", $deleteOrderRef);
                }

                $stockRestoreByIdStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE product_id = ?");
                $stockRestoreByNameStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE REPLACE(LOWER(product_name), ' ', '') = ? LIMIT 1");

                // Fetch items to restore stock
                $fetchStmt->execute();
                $orderItemsResult = $fetchStmt->get_result();
                if (!$orderItemsResult || $orderItemsResult->num_rows === 0) {
                    throw new Exception('Order not found.');
                }
                while ($itemRow = $orderItemsResult->fetch_assoc()) {
                    $itemQuantity = (int) ($itemRow['quantity'] ?? 0);
                    $itemProductId = (int) ($itemRow['product_id'] ?? 0);
                    $itemProductName = trim((string) ($itemRow['product_name'] ?? ''));
                    if ($itemQuantity > 0) {
                        if ($itemProductId > 0) {
                            $stockRestoreByIdStmt->bind_param("ii", $itemQuantity, $itemProductId);
                            if (!$stockRestoreByIdStmt->execute()) {
                                throw new Exception('Unable to restore stock for deleted order.');
                            }
                        } elseif ($itemProductName !== '') {
                            $normProductName = strtolower(str_replace(' ', '', $itemProductName));
                            $stockRestoreByNameStmt->bind_param("is", $itemQuantity, $normProductName);
                            if (!$stockRestoreByNameStmt->execute()) {
                                throw new Exception('Unable to restore stock for deleted order.');
                            }
                        }
                    }
                }

                // Delete order/items
                if ($deleteOrderRef === '' || $deleteOrderRef === null) {
                    if (!$deleteStmt->execute()) {
                        throw new Exception('Unable to delete order.');
                    }
                    $deleteStmt->close();
                } else {
                    if (!$deleteItemsStmt->execute()) {
                        throw new Exception('Unable to delete order items.');
                    }
                    if (!$deleteOrderStmt->execute()) {
                        throw new Exception('Unable to delete order.');
                    }
                    $deleteItemsStmt->close();
                    $deleteOrderStmt->close();
                }

                $conn->commit();
                $successMessage = 'Order deleted successfully.';
                $fetchStmt->close();
                $stockRestoreByIdStmt->close();
                $stockRestoreByNameStmt->close();
            } catch (Exception $e) {
                $conn->rollback();
                $errorMessage = $e->getMessage();
            }
        }

$ordersSummary = [
    'total_orders' => 0,
    'orders_today' => 0
];

// Fetch order summary from the correct orders DB (void_inventory)
$ordersDbConn = new mysqli('localhost', 'root', '', 'void_inventory');
if ($ordersDbConn->connect_error) {
    // fallback to 0 if cannot connect
    $ordersSummary = [ 'total_orders' => 0, 'orders_today' => 0 ];
} else {
    $hasCreatedAt = false;
    $checkCreatedAt = $ordersDbConn->query("SHOW COLUMNS FROM orders LIKE 'created_at'");
    if ($checkCreatedAt && $checkCreatedAt->num_rows > 0) {
        $hasCreatedAt = true;
    }
    if ($hasCreatedAt) {
        $ordersSummaryResult = $ordersDbConn->query("SELECT
            COUNT(DISTINCT id) AS total_orders,
            COUNT(DISTINCT CASE WHEN DATE(created_at) = CURDATE() THEN id END) AS orders_today
        FROM orders");
    } else {
        $ordersSummaryResult = $ordersDbConn->query("SELECT COUNT(DISTINCT id) AS total_orders, 0 AS orders_today FROM orders");
    }
    if ($ordersSummaryResult && $ordersSummaryResult->num_rows > 0) {
        $ordersSummaryRow = $ordersSummaryResult->fetch_assoc();
        $ordersSummary['total_orders'] = (int) ($ordersSummaryRow['total_orders'] ?? 0);
        $ordersSummary['orders_today'] = (int) ($ordersSummaryRow['orders_today'] ?? 0);
    }
    $ordersDbConn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders</title>
    <link rel="stylesheet" href="/void-system/void-website/index_design.css?v=<?php echo filemtime(__DIR__ . '/void-website/index_design.css'); ?>">
    <style>
        .orders-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }

        .orders-subheading {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
        }

        .orders-topbar .inventory-controls {
            margin-bottom: 0;
            justify-content: flex-end;
            gap: 12px;
        }

        .orders-topbar .inventory-search {
            width: 180px;
            flex: 0 0 auto;
        }

        .orders-topbar .inventory-search .search-input {
            margin-bottom: 0;
        }

        .orders-summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .orders-summary-card {
            background: #ffffff;
            border: 1px solid #d9d9d9;
            border-radius: 6px;
            padding: 14px 16px;
            box-shadow: rgb(192, 192, 192) 0px 1px 5px;
        }

        .orders-summary-label {
            margin: 0 0 6px;
            font-size: 13px;
            color: #555;
        }

        .orders-summary-value {
            margin: 0;
            font-size: 30px;
            font-weight: 700;
            color: #0c0c0c;
            line-height: 1.1;
        }

        .orders-summary-note {
            margin: 6px 0 0;
            font-size: 12px;
            color: #333;
        }

        .order-delete-form button.delete-icon-btn {
            background: transparent;
            border: none;
            padding: 0;
            margin: 0;
            cursor: pointer;
            line-height: 0;
            border-radius: 0;
        }

        .order-delete-form button.delete-icon-btn:hover {
            opacity: 0.6;
            border: none;
            color: inherit;
            transform: translateY(-2px);
            background: transparent;
        }

        .order-delete-form button.delete-icon-btn img {
            width: 18px;
            height: 18px;
            display: block;
        }

        .orders-product-controls {
            grid-template-columns: minmax(270px, 2fr) 120px 85px 120px;
        }

        @media (max-width: 900px) {
            .orders-summary-grid {
                grid-template-columns: 1fr;
            }

            .orders-product-controls {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="orders-page">
<script>
window.orderProductCatalog = <?php echo json_encode($productCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>

<div class="sidebar">
    <img src="void-website/Void_Logo_W.png" class="logoDb">
    <a href="dashboard.php"><img src="img/dashboard.png.png" class="sidebar-icon" alt="">Dashboard</a>
    <a href="inventory.php"><img src="img/inventory.png.png" class="sidebar-icon" alt="">Inventory</a>
    <a class="active" href="order.php"><img src="img/order.png.png" class="sidebar-icon" alt="">Orders</a>
    <a href="customer.php"><img src="img/customer.png.png" class="sidebar-icon" alt="">Customers</a>
    <a href="account.php"><img src="img/user.png.png" class="sidebar-icon" alt="">Account</a>
    <form class="sidebar-logout-form" method="POST" action="logout.php">
        <button type="submit" class="sidebar-logout-btn">Logout</button>
    </form>
</div>

<div class="main-content">
    <div class="header-bar">
        <h2 class="page-title">Orders</h2>
    </div>

    <div class="content-body">
        <div class="orders-summary-grid">
            <div class="orders-summary-card">
                <p class="orders-summary-label">Total orders</p>
                <p class="orders-summary-value"><?php echo (int) $ordersSummary['total_orders']; ?></p>
                
            </div>
            <div class="orders-summary-card">
                <p class="orders-summary-label">Orders today</p>
                <p class="orders-summary-value"><?php echo (int) $ordersSummary['orders_today']; ?></p>
                
            </div>
        </div>

        <div class="content-card">
            <div class="orders-topbar">
                <h3 class="orders-subheading">Recent Orders</h3>
                <div class="inventory-controls">
                    <div class="inventory-search search-with-icon">
                        <img src="img/search.png.png" class="search-icon" alt="">
                        <input type="text" id="orderSearch" class="search-input" placeholder="Search orders...">
                    </div>
                </div>
            </div>

            <?php if ($successMessage !== ''): ?>
                <p class="status-success"><?php echo htmlspecialchars($successMessage); ?></p>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <p class="status-error"><?php echo htmlspecialchars($errorMessage); ?></p>
            <?php endif; ?>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Products</th>
                            <th>Qty</th>
                            <th>Total</th>
                            <th>Created</th>
                            <?php if ($isAdmin): ?>
                                <th>Action</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="ordersTableBody">
                    <?php if (!empty($orderSummaries)): ?>
                        <?php foreach ($orderSummaries as $orderSummary):
                            // Prepare details for modal (fetch all info for this order)
                            // Fetch latest address for this customer
                            $address = '-';
                            if (!empty($orderSummary['customer_id'])) {
                                $addrConn = new mysqli('localhost', 'root', '', 'customers_db');
                                if (!$addrConn->connect_error) {
                                    $addrRes = $addrConn->query("SELECT street, city, province, postal_code, country FROM address WHERE customer_id = " . (int)$orderSummary['customer_id'] . " ORDER BY id DESC LIMIT 1");
                                    if ($addrRes && $addrRes->num_rows > 0) {
                                        $addrRow = $addrRes->fetch_assoc();
                                        $address = $addrRow['street'] . ', ' . $addrRow['city'] . ', ' . $addrRow['province'] . ' ' . $addrRow['postal_code'] . ', ' . $addrRow['country'];
                                    }
                                    $addrConn->close();
                                }
                            }
                            $orderDetails = [
                                'order_id' => $orderSummary['order_ref'],
                                'created_at' => $orderSummary['created_at'],
                                'customer_name' => $orderSummary['customer_name'],
                                'customer_address' => $address,
                                'total_qty' => $orderSummary['quantity'],
                                'subtotal' => $orderSummary['subtotal'],
                                'shipping' => 50,
                                'tax' => 0,
                                'total' => $orderSummary['subtotal'] + 50,
                                'items' => []
                            ];
                            // Fetch order items for this order_ref
                            $items = [];
                            $itemsStmt = $conn->prepare("SELECT product_name, product_size, quantity, unit_price FROM order_items WHERE order_ref = ?");
                            $itemsStmt->bind_param("s", $orderSummary['order_ref']);
                            $itemsStmt->execute();
                            $itemsResult = $itemsStmt->get_result();
                            if ($itemsResult && $itemsResult->num_rows > 0) {
                                while ($item = $itemsResult->fetch_assoc()) {
                                    $item['line_total'] = (float)$item['unit_price'] * (int)$item['quantity'];
                                    $items[] = $item;
                                }
                            }
                            $itemsStmt->close();
                            // Fallback for legacy orders (no order_items)
                            if (empty($items)) {
                                $legacyStmt = $conn->prepare("SELECT product_name, product_size, quantity, unit_price FROM orders WHERE order_ref = ?");
                                $legacyStmt->bind_param("s", $orderSummary['order_ref']);
                                $legacyStmt->execute();
                                $legacyResult = $legacyStmt->get_result();
                                if ($legacyResult && $legacyResult->num_rows > 0) {
                                    while ($item = $legacyResult->fetch_assoc()) {
                                        $item['line_total'] = (float)$item['unit_price'] * (int)$item['quantity'];
                                        $items[] = $item;
                                    }
                                }
                                $legacyStmt->close();
                            }
                            $orderDetails['items'] = $items;
                            $orderDetails['total'] = $orderSummary['subtotal'];
                            // Optionally, add shipping if available (not present in current schema)
                            $dataOrderDetails = htmlspecialchars(json_encode($orderDetails), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        ?>
                            <tr class="order-summary-row" data-order-details="<?php echo $dataOrderDetails; ?>">
                                <td><?php echo htmlspecialchars($orderSummary['order_ref']); ?></td>
                                <td><?php echo htmlspecialchars($orderSummary['customer_name']); ?></td>
                                <td><?php echo htmlspecialchars(implode(', ', $orderSummary['products'])); ?></td>
                                <td><?php echo (int)$orderSummary['quantity']; ?></td>
                                <td>₱<?php echo number_format($orderSummary['subtotal'] + 50, 2); ?></td>
                                <td><?php echo htmlspecialchars($orderSummary['created_at']); ?></td>
                                <?php if ($isAdmin): ?>
                                    <td>
                                        <form method="POST" action="" class="order-delete-form" onsubmit="return confirm('Delete this order?');">
                                            <input type="hidden" name="delete_order" value="1">
                                            <input type="hidden" name="delete_order_ref" value="<?php echo htmlspecialchars($orderSummary['order_ref']); ?>">
                                            <button type="submit" class="delete-icon-btn"><img src="img/delete.png.png" alt="Delete"></button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo $isAdmin ? '7' : '6'; ?>">No orders yet.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>



<div id="orderDetailsModal" class="orders-modal">
    <div class="orders-modal-content">
        <div class="orders-modal-header">
            <h3>Order Details</h3>
            <button type="button" class="orders-modal-close" onclick="closeOrderDetailsModal()">&times;</button>
        </div>
        <div class="orders-modal-body">
            <div class="orders-form-panel">
                <div class="orders-payment-box" style="margin-bottom: 12px;">
                    <div class="orders-payment-row">
                        <span>Order ID</span>
                        <strong id="detailsOrderId">-</strong>
                    </div>
                    <div class="orders-payment-row">
                        <span>Created</span>
                        <strong id="detailsCreatedAt">-</strong>
                    </div>
                </div>

                <div class="orders-items-table-wrap">
                    <table class="orders-items-table">
                        <thead>
                            <tr>
                                <th>Products</th>
                                <th>Size</th>
                                <th>Qty</th>
                                <th>Unit Price</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody id="detailsItemsTableBody">
                            <tr>
                                <td colspan="5" class="orders-empty-items">No items.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="orders-payment-box">
                    <h4>Payment</h4>
                    <div class="orders-payment-row">
                        <span>Subtotal</span>
                        <strong id="detailsSubtotal">₱0.00</strong>
                    </div>
                    <div class="orders-payment-row">
                        <span>Shipping</span>
                        <strong id="detailsShipping">₱0.00</strong>
                    </div>
                    <div class="orders-payment-row muted" style="display:none;">
                        <span>Estimated tax (10%)</span>
                        <strong id="detailsTax">₱0.00</strong>
                    </div>
                    <div class="orders-payment-row total">
                        <span>Total</span>
                        <strong id="detailsTotal">₱0.00</strong>
                    </div>
                </div>
            </div>

            <div class="orders-right-panel">
                <div class="orders-info-card customer-details-panel">
                    <h4>Customer</h4>
                    <div class="customer-detail-row">
                        <span class="customer-detail-value" id="detailsCustomerName">-</span>
                    </div>

                    <div class="customer-detail-row">
                        <h4 style="margin-bottom:2px;">Address</h4>
                        <span class="customer-detail-value" id="detailsCustomerAddress">-</span>
                    </div>
                    <h4>Total Quantity</h4>
                    <div class="customer-detail-row">
                        <span class="customer-detail-value" id="detailsTotalQty">0</span>
                    </div>

                    <?php if ($isAdmin): ?>
                        <form method="POST" action="" id="detailsDeleteForm" class="order-delete-form" onsubmit="return confirm('Delete this order?');">
                            <input type="hidden" name="delete_order" value="1">
                            <input type="hidden" id="detailsDeleteOrderRef" name="delete_order_ref" value="">
                            <input type="hidden" id="detailsDeleteOrderId" name="delete_order_id" value="">
                            <button type="submit" class="delete-icon-btn"><img src="img/delete.png.png" alt="Delete"></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="/void-system/script.js?v=<?php echo filemtime(__DIR__ . '/script.js'); ?>"></script>

</body>
</html>