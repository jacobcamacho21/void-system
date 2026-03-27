
<?php
session_name('admin_session'); session_start();

if (!isset($_SESSION['username'])) {
    header('Location: /void-system/login/login.php');
    exit();
}

// Determine user role
$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = ($role === 'admin');

include 'config/dbInventory.php';




// Ensure normalized tables exist
$conn->query("CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(255) NOT NULL,
    product_size VARCHAR(50),
    category VARCHAR(50) NOT NULL DEFAULT 'General',
    stock INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00
)");
$conn->query("CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_ref VARCHAR(64) NOT NULL,
    customer_id INT NULL,
    total_amount DECIMAL(10,2) DEFAULT 0.00,
    status VARCHAR(32) DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$conn->query("CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_ref VARCHAR(64) NOT NULL,
    product_id INT NULL,
    product_name VARCHAR(255) NOT NULL,
    product_size VARCHAR(50),
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00
)");

$dashboardMetrics = [
    'revenue' => 0.0,
    'orders' => 0,
    'active_products' => 0,
    'stock_health' => 0.0,
    'orders_today' => 0,
    'low_stock' => 0
];

$allowedRanges = [7, 30, 90];
$selectedDays = (int) ($_GET['range'] ?? 30);
if (!in_array($selectedDays, $allowedRanges, true)) {
    $selectedDays = 30;
}
$intervalDays = $selectedDays - 1;



// Calculate revenue from order_items (normalized)
if ($isAdmin) {
    $revenueResult = $conn->query("SELECT COALESCE(SUM(quantity * unit_price), 0) AS revenue FROM order_items");
    if ($revenueResult && $row = $revenueResult->fetch_assoc()) {
        $dashboardMetrics['revenue'] = (float) ($row['revenue'] ?? 0);
    }
}

// Count total orders (one per order header)
$ordersResult = $conn->query("SELECT COUNT(*) AS total_orders FROM orders");
if ($ordersResult && $row = $ordersResult->fetch_assoc()) {
    $dashboardMetrics['orders'] = (int) ($row['total_orders'] ?? 0);
}

// Count today's orders
$ordersTodayResult = $conn->query("SELECT COUNT(*) AS orders_today FROM orders WHERE DATE(created_at) = CURDATE()");
if ($ordersTodayResult && $row = $ordersTodayResult->fetch_assoc()) {
    $dashboardMetrics['orders_today'] = (int) ($row['orders_today'] ?? 0);
}

// Count low stock items (stock <= 5)
$lowStockResult = $conn->query("SELECT COUNT(*) AS low_stock FROM products WHERE stock <= 5");
if ($lowStockResult && $row = $lowStockResult->fetch_assoc()) {
    $dashboardMetrics['low_stock'] = (int) ($row['low_stock'] ?? 0);
}

$productStatsResult = $conn->query("SELECT COUNT(*) AS total_products, SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END) AS active_products FROM products");
if ($productStatsResult && $row = $productStatsResult->fetch_assoc()) {
    $totalProducts = (int) ($row['total_products'] ?? 0);
    $activeProducts = (int) ($row['active_products'] ?? 0);
    $dashboardMetrics['active_products'] = $activeProducts;
    $dashboardMetrics['stock_health'] = $totalProducts > 0 ? ($activeProducts / $totalProducts) * 100 : 0;
}

$trendMap = [];

// Calculate daily revenue and order count from normalized tables
$trendQuery = "SELECT d.day_key,
    COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS day_total,
    COUNT(DISTINCT o.order_ref) AS order_count
FROM (
    SELECT DATE(created_at) AS day_key
    FROM orders
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL {$intervalDays} DAY)
    GROUP BY DATE(created_at)
    ) d
LEFT JOIN orders o ON DATE(o.created_at) = d.day_key
LEFT JOIN order_items oi ON oi.order_ref = o.order_ref
GROUP BY d.day_key
ORDER BY d.day_key ASC";
$trendResult = $conn->query($trendQuery);
$trendMap = [];
$orderCountMap = [];
if ($trendResult) {
    while ($row = $trendResult->fetch_assoc()) {
        $dayKey = (string) ($row['day_key'] ?? '');
        if ($dayKey !== '') {
            $trendMap[$dayKey] = (float) ($row['day_total'] ?? 0);
            $orderCountMap[$dayKey] = (int) ($row['order_count'] ?? 0);
        }
    }
}


// Prepare both revenue and order count arrays for the chart
$trendValues = [];
$orderCountValues = [];
for ($i = $intervalDays; $i >= 0; $i--) {
    $dateKey = date('Y-m-d', strtotime("-{$i} days"));
    $trendValues[] = $trendMap[$dateKey] ?? 0.0;
    $orderCountValues[] = $orderCountMap[$dateKey] ?? 0;
}

$chartWidth = 940;
$chartHeight = 240;
$chartPadding = 20;
$maxValue = max($trendValues ?: [0]);
$minValue = min($trendValues ?: [0]);

if ($maxValue === $minValue) {
    $maxValue += 1;
}

$points = [];
$countValues = count($trendValues);
foreach ($trendValues as $index => $value) {
    $x = $chartPadding;
    if ($countValues > 1) {
        $x = $chartPadding + ($index * (($chartWidth - ($chartPadding * 2)) / ($countValues - 1)));
    }

    $normalized = ($value - $minValue) / ($maxValue - $minValue);
    $y = ($chartHeight - $chartPadding) - ($normalized * ($chartHeight - ($chartPadding * 2)));
    $points[] = round($x, 2) . ',' . round($y, 2);
}

$polylinePoints = implode(' ', $points);
$areaPoints = $polylinePoints;
if ($countValues > 0) {
    $areaPoints .= ' ' . ($chartWidth - $chartPadding) . ',' . ($chartHeight - $chartPadding);
    $areaPoints .= ' ' . $chartPadding . ',' . ($chartHeight - $chartPadding);
}

$yAxisMax = $maxValue;
$yAxisMid = $maxValue / 2;
$yAxisMin = 0;

$xTickIndexes = [0];
if ($countValues > 2) {
    $xTickIndexes[] = (int) floor(($countValues - 1) / 2);
}
if ($countValues > 1) {
    $xTickIndexes[] = $countValues - 1;
}
$xTickIndexes = array_values(array_unique($xTickIndexes));

$xTicks = [];
foreach ($xTickIndexes as $idx) {
    $x = $chartPadding;
    if ($countValues > 1) {
        $x = $chartPadding + ($idx * (($chartWidth - ($chartPadding * 2)) / ($countValues - 1)));
    }

    $offsetFromToday = $intervalDays - $idx;
    $dateLabel = date('M d', strtotime("-{$offsetFromToday} days"));
    $xTicks[] = [
        'x' => $x,
        'label' => $dateLabel
    ];
}

$topProducts = [];
$topProductsResult = $conn->query("SELECT
        product_name,
        COUNT(*) AS line_count,
        SUM(quantity) AS units_sold,
        COALESCE(SUM(quantity * unit_price), 0) AS product_revenue
    FROM order_items
    GROUP BY product_name
    ORDER BY units_sold DESC
    LIMIT 6");
if ($topProductsResult) {
    while ($row = $topProductsResult->fetch_assoc()) {
        $topProducts[] = $row;
    }
}

$usersDbConn = new mysqli('localhost', 'root', '', 'users_db');
$totalUsers = 0;
if (!$usersDbConn->connect_error) {
    $usersResult = $usersDbConn->query('SELECT COUNT(*) AS total_users FROM users');
    if ($usersResult && $row = $usersResult->fetch_assoc()) {
        $totalUsers = (int) ($row['total_users'] ?? 0);
    }
    $usersDbConn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link rel="stylesheet" href="/void-system/void-website/index_design.css?v=<?php echo filemtime(__DIR__ . '/void-website/index_design.css'); ?>">
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
        }

        .dashboard-intro {
            margin-bottom: 16px;
        }

        .dashboard-intro h3 {
            font-size: 24px;
            font-weight: 700;
            color: #1a1a1a;
            margin: 0 0 4px;
        }

        .dashboard-intro p {
            margin: 0;
            color: #666;
            font-size: 13px;
        }

        .dashboard-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .dashboard-stat-card {
            background: #ffffff;
            border: 1px solid #dcdcdc;
            border-radius: 8px;
            padding: 14px 16px;
            box-shadow: rgb(192, 192, 192) 0px 1px 5px;
        }

        .dashboard-stat-label {
            margin: 0 0 8px;
            font-size: 12px;
            color: #666;
        }

        .dashboard-stat-value {
            margin: 0;
            font-size: 28px;
            font-weight: 700;
            color: #111;
            line-height: 1.1;
        }

        .dashboard-stat-note {
            margin: 6px 0 0;
            font-size: 12px;
            color: #4b4b4b;
        }

        .dashboard-panel {
            background: #ffffff;
            border: 1px solid #dcdcdc;
            border-radius: 8px;
            box-shadow: rgb(192, 192, 192) 0px 1px 5px;
            overflow: hidden;
            margin-bottom: 14px;
        }

        .dashboard-panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 16px;
            border-bottom: 1px solid #ececec;
            gap: 12px;
        }

        .dashboard-panel-title {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #111;
        }

        .dashboard-panel-subtitle {
            margin: 2px 0 0;
            font-size: 12px;
            color: #666;
        }

        .dashboard-range-pill {
            background: #f3f3f3;
            border: 1px solid #d8d8d8;
            border-radius: 20px;
            padding: 6px 10px;
            font-size: 12px;
            color: #303030;
        }

        .dashboard-range-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .dashboard-range-link {
            display: inline-block;
            text-decoration: none;
            background: #f3f3f3;
            border: 1px solid #d8d8d8;
            border-radius: 999px;
            padding: 6px 10px;
            font-size: 12px;
            font-weight: 600;
            color: #333;
            transition: 0.2s;
        }

        .dashboard-range-link:hover {
            background: #111;
            color: #fff;
            border-color: #111;
        }

        .dashboard-range-link.active {
            background: #111;
            color: #fff;
            border-color: #111;
        }

        .dashboard-chart-wrap {
            padding: 12px 16px 16px;
        }

        .dashboard-chart {
            width: 100%;
            height: auto;
            display: block;
            background: linear-gradient(to bottom, #ffffff, #f6f6f6);
            border: 1px solid #ececec;
            border-radius: 8px;
        }

        .dashboard-chart-axis-label {
            font-size: 11px;
            fill: #666;
            font-family: Arial, Helvetica, sans-serif;
        }

        .dashboard-chart-axis-title {
            font-size: 11px;
            fill: #444;
            font-weight: 700;
            font-family: Arial, Helvetica, sans-serif;
        }

        .dashboard-table-wrap {
            padding: 0 16px 16px;
        }

        .dashboard-table-wrap table {
            margin-top: 0;
        }

        .dashboard-empty {
            padding: 18px 8px;
            text-align: center;
            color: #666;
            font-size: 13px;
        }

        @media (max-width: 1100px) {
            .dashboard-stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .dashboard-stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="sidebar">
    <img src="void-website/Void_Logo_W.png" class="logoDb">
    <a class="active" href="dashboard.php"><img src="img/dashboard.png.png" class="sidebar-icon" alt="">Dashboard</a>
    <a href="inventory.php"><img src="img/inventory.png.png" class="sidebar-icon" alt="">Inventory</a>
    <a href="order.php"><img src="img/order.png.png" class="sidebar-icon" alt="">Orders</a>
    <a href="customer.php"><img src="img/customer.png.png" class="sidebar-icon" alt="">Customers</a>
    <a href="account.php"><img src="img/user.png.png" class="sidebar-icon" alt="">Account</a>
    <form class="sidebar-logout-form" method="POST" action="logout.php">
        <button type="submit" class="sidebar-logout-btn">Logout</button>
    </form>
</div>

<div class="main-content">
    <div class="header-bar">
        <h2 class="page-title">Dashboard</h2>
    </div>

    <div class="content-body">
        <div class="dashboard-intro">
            <h3>Welcome, <?php echo htmlspecialchars((string) ($_SESSION['username'] ?? 'User')); ?></h3>
            <p>Overview of revenue, orders, product movement, and account activity.</p>
        </div>

        <div class="dashboard-stats-grid" style="<?php echo !$isAdmin ? 'grid-template-columns: repeat(2, 1fr);' : ''; ?>">
            <?php if ($isAdmin): ?>
                <div class="dashboard-stat-card">
                    <p class="dashboard-stat-label">Total Revenue</p>
                    <p class="dashboard-stat-value">P<?php echo number_format($dashboardMetrics['revenue'], 2); ?></p>
                    <p class="dashboard-stat-note">Total sales value from all recorded orders</p>
                </div>
                <div class="dashboard-stat-card">
                    <p class="dashboard-stat-label">Total Orders</p>
                    <p class="dashboard-stat-value"><?php echo number_format($dashboardMetrics['orders']); ?></p>
                    <p class="dashboard-stat-note">Unique order groups processed in the system</p>
                </div>
                <div class="dashboard-stat-card">
                    <p class="dashboard-stat-label">Active Products</p>
                    <p class="dashboard-stat-value"><?php echo number_format($dashboardMetrics['active_products']); ?></p>
                    <p class="dashboard-stat-note">Products currently with stock available</p>
                </div>
                <div class="dashboard-stat-card">
                    <p class="dashboard-stat-label">Stock Health</p>
                    <p class="dashboard-stat-value"><?php echo number_format($dashboardMetrics['stock_health'], 1); ?>%</p>
                    <p class="dashboard-stat-note">In-stock product ratio across inventory</p>
                </div>
            <?php else: ?>
                <div class="dashboard-stat-card" style="flex: 1; min-width: 0; width: 100%; max-width: 100%;">
                    <p class="dashboard-stat-label">Low Stock Items</p>
                    <p class="dashboard-stat-value"><?php echo number_format($dashboardMetrics['low_stock']); ?></p>
                    <p class="dashboard-stat-note">Products with stock 5 or less</p>
                </div>
                <div class="dashboard-stat-card" style="flex: 1; min-width: 0; width: 100%; max-width: 100%;">
                    <p class="dashboard-stat-label">Orders Today</p>
                    <p class="dashboard-stat-value"><?php echo number_format($dashboardMetrics['orders_today']); ?></p>
                    <p class="dashboard-stat-note">Orders placed today</p>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isAdmin): ?>
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <div>
                    <h3 class="dashboard-panel-title">Sales Trend</h3>
                    <p class="dashboard-panel-subtitle">Daily revenue across the last <?php echo (int) $selectedDays; ?> days</p>
                </div>
                <div class="dashboard-range-controls">
                    <a class="dashboard-range-link <?php echo $selectedDays === 7 ? 'active' : ''; ?>" href="dashboard.php?range=7">7 Days</a>
                    <a class="dashboard-range-link <?php echo $selectedDays === 30 ? 'active' : ''; ?>" href="dashboard.php?range=30">30 Days</a>
                    <a class="dashboard-range-link <?php echo $selectedDays === 90 ? 'active' : ''; ?>" href="dashboard.php?range=90">90 Days</a>
                    <span class="dashboard-range-pill">Last <?php echo (int) $selectedDays; ?> Days</span>
                </div>
            </div>
            <div class="dashboard-chart-wrap">
                <svg class="dashboard-chart" viewBox="0 0 <?php echo $chartWidth; ?> <?php echo $chartHeight; ?>" preserveAspectRatio="none" role="img" aria-label="Sales trend chart">
                    <text x="6" y="24" class="dashboard-chart-axis-title">Revenue</text>
                    <line x1="20" y1="220" x2="920" y2="220" stroke="#d9d9d9" stroke-width="1"></line>
                    <line x1="20" y1="140" x2="920" y2="140" stroke="#efefef" stroke-width="1"></line>
                    <line x1="20" y1="60" x2="920" y2="60" stroke="#efefef" stroke-width="1"></line>
                    <text x="22" y="58" class="dashboard-chart-axis-label">P<?php echo number_format($yAxisMax, 0); ?></text>
                    <text x="22" y="138" class="dashboard-chart-axis-label">P<?php echo number_format($yAxisMid, 0); ?></text>
                    <text x="22" y="218" class="dashboard-chart-axis-label">P<?php echo number_format($yAxisMin, 0); ?></text>
                    <polygon points="<?php echo htmlspecialchars($areaPoints); ?>" fill="rgba(0,0,0,0.08)"></polygon>
                    <polyline points="<?php echo htmlspecialchars($polylinePoints); ?>" fill="none" stroke="#4b4b4b" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"></polyline>
                    <?php foreach ($xTicks as $tick): ?>
                        <line x1="<?php echo round((float) $tick['x'], 2); ?>" y1="220" x2="<?php echo round((float) $tick['x'], 2); ?>" y2="224" stroke="#bfbfbf" stroke-width="1"></line>
                        <text x="<?php echo round((float) $tick['x'], 2); ?>" y="236" text-anchor="middle" class="dashboard-chart-axis-label"><?php echo htmlspecialchars((string) $tick['label']); ?></text>
                    <?php endforeach; ?>
                </svg>
            </div>
        </div>
        <?php endif; ?>

        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <div>
                    <h3 class="dashboard-panel-title">Top Products</h3>
                    <p class="dashboard-panel-subtitle">Best-selling items based on order quantities</p>
                </div>
                <span class="dashboard-range-pill">Accounts: <?php echo number_format($totalUsers); ?></span>
            </div>
            <div class="dashboard-table-wrap">
                <?php if (count($topProducts) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Order Lines</th>
                                <th>Units Sold</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topProducts as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string) ($item['product_name'] ?? '-')); ?></td>
                                    <td><?php echo (int) ($item['line_count'] ?? 0); ?></td>
                                    <td><?php echo (int) ($item['units_sold'] ?? 0); ?></td>
                                    <td>P<?php echo number_format((float) ($item['product_revenue'] ?? 0), 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="dashboard-empty">No order data yet. Create orders to populate dashboard insights.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


</body>
</html>