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
$conn->query("CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    customer_name VARCHAR(255) NOT NULL,
    order_ref VARCHAR(32) NOT NULL,
    product_id INT NULL,
    product_name VARCHAR(255) NOT NULL,
    product_size VARCHAR(50) NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

// Ensure all required columns exist in orders table
$requiredOrderColumns = [
    'product_name' => "ALTER TABLE orders ADD COLUMN product_name VARCHAR(255) NOT NULL DEFAULT '' AFTER product_id",
    'product_size' => "ALTER TABLE orders ADD COLUMN product_size VARCHAR(50) NULL AFTER product_name",
    'quantity' => "ALTER TABLE orders ADD COLUMN quantity INT NOT NULL DEFAULT 0 AFTER product_size",
    'unit_price' => "ALTER TABLE orders ADD COLUMN unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER quantity"
];
foreach ($requiredOrderColumns as $col => $alterSql) {
    $colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE '" . $col . "'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        if (!$conn->query($alterSql)) {
            error_log("Failed to add column $col: " . $conn->error);
        }
    }
}
// Force reconnect to ensure schema is up to date
$conn->close();
$conn = new mysqli('localhost', 'root', '', 'void_inventory');
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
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

        if ($isLegacyOrder && $deleteOrderId !== false && $deleteOrderId > 0) {
            $fetchStmt = $conn->prepare("SELECT id, customer_id, customer_name FROM orders WHERE id = ?");
            $deleteStmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
        } else {
            $fetchStmt = $conn->prepare("SELECT id, customer_id, customer_name FROM orders WHERE order_ref = ?");
            $deleteStmt = $conn->prepare("DELETE FROM orders WHERE order_ref = ?");
        }

        $stockRestoreByIdStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE product_id = ?");
        $stockRestoreByNameStmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE REPLACE(LOWER(product_name), ' ', '') = ? LIMIT 1");

        if ($fetchStmt && $deleteStmt && $stockRestoreByIdStmt && $stockRestoreByNameStmt) {
            $conn->begin_transaction();

            try {
                if ($isLegacyOrder && $deleteOrderId !== false && $deleteOrderId > 0) {
                    $fetchStmt->bind_param("i", $deleteOrderId);
                } else {
                    $fetchStmt->bind_param("s", $deleteOrderRef);
                }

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

                if ($isLegacyOrder && $deleteOrderId !== false && $deleteOrderId > 0) {
                    $deleteStmt->bind_param("i", $deleteOrderId);
                } else {
                    $deleteStmt->bind_param("s", $deleteOrderRef);
                }

                if (!$deleteStmt->execute()) {
                    throw new Exception('Unable to delete order.');
                }

                $conn->commit();
                $successMessage = 'Order deleted successfully.';
            } catch (Exception $e) {
                $conn->rollback();
                $errorMessage = $e->getMessage();
            }

            $fetchStmt->close();
            $deleteStmt->close();
            $stockRestoreByIdStmt->close();
            $stockRestoreByNameStmt->close();
        } else {
            $errorMessage = 'Unable to prepare delete request.';
            if ($fetchStmt) {
                $fetchStmt->close();
            }
            if ($deleteStmt) {
                $deleteStmt->close();
            }
            if ($stockRestoreByIdStmt) {
                $stockRestoreByIdStmt->close();
            }
            if ($stockRestoreByNameStmt) {
                $stockRestoreByNameStmt->close();
            }
        }
    }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    if (!$canCreateOrder) {
        $errorMessage = 'Only admin and staff can create orders.';
    } else {
    $selectedCustomerId = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
    $customerName = '';
    $orderItemsRaw = trim((string) ($_POST['order_items'] ?? ''));
    $orderItems = [];

    if ($selectedCustomerId !== false && $selectedCustomerId > 0) {
        // Fetch customer name from customers_db.customer_acc
        $customerName = '';
        $customerConn = new mysqli('localhost', 'root', '', 'customers_db');
        if ($customerConn->connect_error === false) {
            $customerStmt = $customerConn->prepare("SELECT username AS name FROM customer_acc WHERE id = ? LIMIT 1");
            if ($customerStmt) {
                $customerStmt->bind_param("i", $selectedCustomerId);
                $customerStmt->execute();
                $customerResult = $customerStmt->get_result();
                if ($customerResult && $customerResult->num_rows > 0) {
                    $customerRow = $customerResult->fetch_assoc();
                    $customerName = trim((string) ($customerRow['name'] ?? ''));
                }
                $customerStmt->close();
            }
            $customerConn->close();
        }
    }

    if ($orderItemsRaw !== '') {
        $decodedItems = json_decode($orderItemsRaw, true);
        if (is_array($decodedItems)) {
            foreach ($decodedItems as $item) {
                $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
                $productName = trim((string) ($item['product_name'] ?? ''));
                $productSize = trim((string) ($item['product_size'] ?? ''));
                $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
                $unitPrice = filter_var($item['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
                // If product_name is missing but product_id is present, fetch product_name from DB
                if ($productId !== false && $productId > 0 && $productName === '') {
                    $prodStmt = $conn->prepare("SELECT product_name FROM products WHERE product_id = ? LIMIT 1");
                    if ($prodStmt) {
                        $prodStmt->bind_param("i", $productId);
                        $prodStmt->execute();
                        $prodResult = $prodStmt->get_result();
                        if ($prodResult && $prodResult->num_rows > 0) {
                            $prodRow = $prodResult->fetch_assoc();
                            $productName = trim((string) ($prodRow['product_name'] ?? ''));
                        }
                        $prodStmt->close();
                    }
                }
                if ($productId !== false && $productId > 0 && $productName !== '' && $productSize !== '' && $quantity !== false && $quantity > 0 && $unitPrice !== false) {
                    $orderItems[] = [
                        'product_id' => (int) $productId,
                        'product_name' => $productName,
                        'product_size' => $productSize,
                        'quantity' => (int) $quantity,
                        'unit_price' => (float) $unitPrice
                    ];
                }
            }
        }
    }

    if ($customerName === '' || empty($orderItems)) {
        $errorMessage = 'Please select a valid customer and add at least one item.';
    } else {
        $orderStmt = $conn->prepare("INSERT INTO orders (customer_id, order_ref, product_id, product_name, product_size, quantity, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($orderStmt) {
            $conn->begin_transaction();
            $orderRef = 'ORD-' . strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 10));
            try {
                foreach ($orderItems as $item) {
                    $orderStmt->bind_param("isissid", $selectedCustomerId, $orderRef, $item['product_id'], $item['product_name'], $item['product_size'], $item['quantity'], $item['unit_price']);
                    if (!$orderStmt->execute()) {
                        throw new Exception('Unable to create order. Please try again.');
                    }
                }
                $conn->commit();
                $successMessage = 'Order created successfully.';
            } catch (Exception $e) {
                $conn->rollback();
                $errorMessage = $e->getMessage();
            }
            $orderStmt->close();
        } else {
            $errorMessage = 'Unable to prepare order request.';
        }
    }
    }
}


// Use customers_db for customer options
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

$orderRows = $conn->query("SELECT id, order_ref, customer_id, product_name, product_size, quantity, unit_price, created_at FROM orders ORDER BY created_at DESC, id DESC");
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
if ($web_conn->connect_error) {
    die('Could not connect to customers_db: ' . $web_conn->connect_error);
}
$addressRes = $web_conn->query("SELECT customer_id, recipient_name FROM address WHERE customer_id IS NOT NULL AND recipient_name != '' ORDER BY id DESC");
if ($addressRes && $addressRes->num_rows > 0) {
    while ($row = $addressRes->fetch_assoc()) {
        $cid = (int)$row['customer_id'];
        if (!isset($addressNameMap[$cid])) {
            $addressNameMap[$cid] = $row['recipient_name'];
        }
    }
}
unset($web_conn);

// Group by order_ref
$orderSummaries = [];
if ($orderRows && $orderRows->num_rows > 0) {
    $grouped = [];
    while ($orderRow = $orderRows->fetch_assoc()) {
        $orderRef = $orderRow['order_ref'];
        if (!isset($grouped[$orderRef])) {
            $customerName = '';
            if (isset($orderRow['customer_id'])) {
                $cid = (int)$orderRow['customer_id'];
                if (isset($addressNameMap[$cid])) {
                    $customerName = $addressNameMap[$cid];
                } elseif (isset($customerNameMap[$cid])) {
                    $customerName = $customerNameMap[$cid];
                }
            }
            $grouped[$orderRef] = [
                'order_ref' => $orderRef,
                'customer_name' => $customerName,
                'products' => [],
                'quantity' => 0,
                'subtotal' => 0,
                'created_at' => (string)($orderRow['created_at'] ?? '')
            ];
        }
        $productDisplay = $orderRow['product_name'] ?? '';
        if (!empty($orderRow['product_size'])) {
            $productDisplay .= ' (' . $orderRow['product_size'] . ')';
        }
        $grouped[$orderRef]['products'][] = $productDisplay;
        $grouped[$orderRef]['quantity'] += isset($orderRow['quantity']) ? (int)$orderRow['quantity'] : 0;
        $grouped[$orderRef]['subtotal'] += (isset($orderRow['quantity']) ? (int)$orderRow['quantity'] : 0) * (isset($orderRow['unit_price']) ? (float)$orderRow['unit_price'] : 0.0);
    }
    // Only show the most recent 20 orders
    $orderSummaries = array_slice(array_values($grouped), 0, 20);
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
<body class="orders-page" data-open-order-modal="<?php echo $errorMessage !== '' ? '1' : '0'; ?>">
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
                        <?php foreach ($orderSummaries as $orderSummary): ?>
                            <tr class="order-summary-row">
                                <td><?php echo htmlspecialchars($orderSummary['order_ref']); ?></td>
                                <td><?php echo htmlspecialchars($orderSummary['customer_name']); ?></td>
                                <td><?php echo htmlspecialchars(implode(', ', $orderSummary['products'])); ?></td>
                                <td><?php echo (int)$orderSummary['quantity']; ?></td>
                                <td>₱<?php echo number_format($orderSummary['subtotal'], 2); ?></td>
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

<div id="orderModal" class="orders-modal">
    <div class="orders-modal-content">
        <div class="orders-modal-header">
            <h3>Create Order</h3>
            <button type="button" class="orders-modal-close" onclick="closeOrderModal()">&times;</button>
        </div>
        <div class="orders-modal-body">
            <div class="orders-form-panel">
                <form method="POST" action="" id="createOrderForm">
                    <div class="orders-section-header">
                        <h4>Products</h4>
                    </div>

                    <div class="orders-product-controls">
                        <select id="product_selector">
                            <option value="">Select</option>
                        </select>
                        <select id="product_size_selector">
                            <option value="">Select size</option>
                        </select>
                        <input type="number" id="product_quantity" min="1" value="1" placeholder="Qty">
                        <button type="button" id="confirm_add_item_btn" class="action-btn">Confirm</button>
                    </div>

                    <div class="orders-items-table-wrap">
                        <table class="orders-items-table">
                            <thead>
                                <tr>
                                    <th>Products</th>
                                    <th>Size</th>
                                    <th>Quantity</th>
                                    <th>Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="orderItemsTableBody">
                                <tr>
                                    <td colspan="5" class="orders-empty-items">No items added.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <input type="hidden" id="order_items" name="order_items" value="[]">

                    <div class="orders-payment-box">
                        <h4>Payment</h4>
                        <div class="orders-payment-row">
                            <span>Subtotal</span>
                            <strong id="summarySubtotal">₱0.00</strong>
                        </div>
                        <!-- Tax removed -->
                        <div class="orders-payment-row total">
                            <span>Total</span>
                            <strong id="summaryTotal">₱0.00</strong>
                        </div>
                    </div>

                    <label for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" required onchange="updateCustomerDetails()">
                        <option value="">Select customer</option>
                        <?php foreach ($customerOptions as $customer): ?>
                            <option
                                value="<?php echo (int) $customer['id']; ?>"
                                data-name="<?php echo htmlspecialchars($customer['name']); ?>"
                                data-address="<?php echo htmlspecialchars($customer['address']); ?>"
                                data-contact="<?php echo htmlspecialchars($customer['contact_number']); ?>"
                            >
                                <?php echo htmlspecialchars($customer['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="orders-form-actions">
                        <button type="submit" name="create_order" <?php echo (!$canCreateOrder || empty($customerOptions) || empty($productOptions)) ? 'disabled' : ''; ?>>Create Order</button>
                        <button type="button" onclick="closeOrderModal()">Cancel</button>
                    </div>

                    <?php if (empty($customerOptions) || empty($productOptions)): ?>
                        <p class="status-error">
                            <?php if (empty($customerOptions) && empty($productOptions)): ?>
                                No customers and products found. Add customer and product first.
                            <?php elseif (empty($customerOptions)): ?>
                                No customers found. Add a customer first.
                            <?php else: ?>
                                No products found. Add products first.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </form>
            </div>

            <div class="orders-right-panel">
                <div class="orders-info-card customer-details-panel">
                    <h4>Customer</h4>
                    <div class="customer-detail-row">
                        <span class="customer-detail-value" id="detailName">No customer selected</span>
                        </div>
                    <h4>Contact Information</h4>
                    <div class="customer-detail-row">
                        <span class="customer-detail-value" id="detailContact">-</span>
                    </div>
                    <h4>Shipping Address</h4>
                    <div class="customer-detail-row">
                        <span class="customer-detail-value" id="detailAddress">-</span>
                    </div>
                </div>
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