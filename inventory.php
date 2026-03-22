<?php
session_name('admin_session'); session_start();

if (!isset($_SESSION['username'])) {
    header('Location: /void-system/login/login.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory</title>
    <link rel="stylesheet" href="/void-system/void-website/index_design.css?v=<?php echo filemtime(__DIR__ . '/void-website/index_design.css'); ?>">
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
        }

        .inventory-subheading {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
        }

        .inventory-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .inventory-controls {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            margin-bottom: 0;
        }

        .inventory-search {
            width: 180px;
            max-width: 100%;
        }

        .inventory-search .search-input {
            width: 100%;
        }

        .inventory-summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .inventory-summary-card {
            background: #ffffff;
            border: 1px solid #d9d9d9;
            border-radius: 8px;
            padding: 14px 16px;
            box-shadow: rgb(192, 192, 192) 0px 1px 5px;
        }

        .inventory-summary-label {
            margin: 0 0 6px;
            font-size: 13px;
            color: #555;
        }

        .inventory-summary-value {
            margin: 0;
            font-size: 30px;
            font-weight: 700;
            color: #0c0c0c;
            line-height: 1.1;
        }

        .inventory-summary-note {
            margin: 6px 0 0;
            font-size: 12px;
            color: #333;
        }

        @media (max-width: 900px) {
            .inventory-summary-grid {
                grid-template-columns: 1fr;
            }
        }

        .content-card button.edit-icon-btn {
            background: transparent;
            border: none;
            padding: 0;
            margin: 0;
            cursor: pointer;
            line-height: 0;
            border-radius: 0;
        }

        .content-card button.edit-icon-btn:hover {
            opacity: 0.6;
            border: none;
            color: inherit;
            transform: translateY(-2px);
        }

        .content-card button.edit-icon-btn img {
            width: 18px;
            height: 18px;
            display: block;
        }
        
    </style>
</head>
<body>
<?php
include 'config/dbInventory.php';

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = ($role === 'admin');


$sql = "CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(255) NOT NULL,
    product_size VARCHAR(50),
    category VARCHAR(50) NOT NULL DEFAULT 'General',
    stock INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00
)";
$conn->query($sql);


$requiredColumns = [
    'product_name' => "ALTER TABLE products ADD COLUMN product_name VARCHAR(255) NOT NULL AFTER product_id",
    'product_size' => "ALTER TABLE products ADD COLUMN product_size VARCHAR(50) NULL AFTER product_name",
    'category' => "ALTER TABLE products ADD COLUMN category VARCHAR(50) NOT NULL DEFAULT 'General' AFTER product_size",
    'stock' => "ALTER TABLE products ADD COLUMN stock INT NOT NULL DEFAULT 0 AFTER category",
    'unit_price' => "ALTER TABLE products ADD COLUMN unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER stock"
];

foreach ($requiredColumns as $columnName => $alterSql) {
    $columnResult = $conn->query("SHOW COLUMNS FROM products LIKE '" . $conn->real_escape_string($columnName) . "'");
    if ($columnResult && $columnResult->num_rows === 0) {
        $conn->query($alterSql);
    }
}


$conn->query("ALTER TABLE products DROP COLUMN IF EXISTS color");


if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'edit') {
        // Edit existing product
        $productId = $_POST['id'];
        $size = $_POST['size'];
        $stock = $_POST['stock'];
        $price = $_POST['price'];

        $stmt = $conn->prepare("UPDATE products SET product_size = ?, stock = ?, unit_price = ? WHERE product_id = ?");
        $stmt->bind_param("sidi", $size, $stock, $price, $productId);
        $stmt->execute();
        $stmt->close();
        header("Location: inventory.php");
        exit();
    } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
        // Delete product
        $productId = $_POST['id'];

        $stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
        $stmt->bind_param("i", $productId);
        $stmt->execute();
        $stmt->close();
        header("Location: inventory.php");
        exit();
    } else {
        // Add new product
        $name = $_POST['name'];
        $size = $_POST['size'];
        $stock = $_POST['stock'];
        $price = $_POST['price'];
        $category = trim((string) ($_POST['category'] ?? 'General'));
        if ($category === '') {
            $category = 'General';
        }

        $stmt = $conn->prepare("INSERT INTO products (product_name, product_size, category, stock, unit_price) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssid", $name, $size, $category, $stock, $price);
        $stmt->execute();
        $stmt->close();
        header("Location: inventory.php");
        exit();
    }
}

// Fetch products
$inventorySummary = [
    'total_products' => 0,
    'low_stock_products' => 0
];

$summaryResult = $conn->query("SELECT COUNT(*) AS total_products, SUM(CASE WHEN stock <= 5 THEN 1 ELSE 0 END) AS low_stock_products FROM products");
if ($summaryResult && $summaryResult->num_rows > 0) {
    $summaryRow = $summaryResult->fetch_assoc();
    $inventorySummary['total_products'] = (int) ($summaryRow['total_products'] ?? 0);
    $inventorySummary['low_stock_products'] = (int) ($summaryRow['low_stock_products'] ?? 0);
}

$result = $conn->query("SELECT product_id AS id, product_name AS name, product_size AS size, unit_price AS price, stock, category FROM products");
?>
<div class="sidebar">
    <img src="void-website/Void_Logo_W.png" class="logoDb">
    <a href="dashboard.php"><img src="img/dashboard.png.png" class="sidebar-icon" alt="">Dashboard</a>
    <a class="active" href="inventory.php"><img src="img/inventory.png.png" class="sidebar-icon" alt="">Inventory</a>
    <a href="order.php"><img src="img/order.png.png" class="sidebar-icon" alt="">Orders</a>
    <a href="customer.php"><img src="img/customer.png.png" class="sidebar-icon" alt="">Customers</a>
    <a href="account.php"><img src="img/user.png.png" class="sidebar-icon" alt="">Account</a>
    <form class="sidebar-logout-form" method="POST" action="logout.php">
        <button type="submit" class="sidebar-logout-btn">Logout</button>
    </form>
</div>

<div class="main-content">
    <div class="header-bar">
        <h2 class="page-title">Inventory</h2>
    </div>
    
    <div class="content-body">
        <div class="inventory-summary-grid">
            <div class="inventory-summary-card">
                <p class="inventory-summary-label">Total products</p>
                <p class="inventory-summary-value"><?php echo (int) $inventorySummary['total_products']; ?></p>
                <p class="inventory-summary-note">All product entries currently in inventory</p>
            </div>
            <div class="inventory-summary-card">
                <p class="inventory-summary-label">Low stock items</p>
                <p class="inventory-summary-value"><?php echo (int) $inventorySummary['low_stock_products']; ?></p>
                <p class="inventory-summary-note">Products with stock at 5 or below</p>
            </div>
        </div>

        <div class="content-card">
            <div class="inventory-topbar">
                <h3 class="inventory-subheading">Products</h3>
                <div class="inventory-controls">
                    <div class="inventory-search search-with-icon">
                        <img src="img/search.png.png" class="search-icon" alt="">
                        <input type="text" class="search-input" placeholder="Search by name, size, price...">
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="inventory-actions">
                        <button type="button" onclick="openAddProductModal()">Add Product</button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Image</th>
                            <th>Product</th>
                            <th>Size</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <?php if ($isAdmin): ?>
                            <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($result->num_rows > 0) {
                            $count = 1;
                            while ($row = $result->fetch_assoc()) {
                                echo "<tr>";
                                echo "<td>" . $count++ . "</td>";                                echo "<td><img src='void-website/Products/Items_Models/" . htmlspecialchars($row['name']) . ".png' alt='Product Image' style='width:50px; height:50px;'></td>";                                echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                                echo "<td>" . htmlspecialchars($row['size']) . "</td>";
                                echo "<td>₱" . number_format((float) $row['price'], 2) . "</td>";
                                echo "<td>" . $row['stock'] . "</td>";
                                if ($isAdmin) {
                                    echo "<td><button type='button' class='edit-icon-btn' onclick='openEditModal(" . $row['id'] . ", \"" . htmlspecialchars($row['size']) . "\", " . $row['stock'] . ", " . (float) $row['price'] . ")'><img src='img/edit.png.png' alt='Edit'></button></td>";
                                }
                                echo "</tr>";
                            }
                        } else {
                            $colspan = $isAdmin ? 7 : 6;
                            echo "<tr><td colspan='$colspan'>No products found.</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- Add Modal -->
<div id="addProductModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeAddProductModal()">&times;</span>
        <h3>Add Product</h3>
        <form method="POST" action="">
            <label for="addName">Product Name:</label>
            <input type="text" id="addName" name="name" required>
            <label for="addSize">Size:</label>
            <input type="text" id="addSize" name="size">
            <label for="addCategory">Category:</label>
            <input type="text" id="addCategory" name="category" value="General">
            <label for="addPrice">Price:</label>
            <input type="number" id="addPrice" name="price" step="0.01" min="0" required>
            <label for="addStock">Stock:</label>
            <input type="number" id="addStock" name="stock" required>
            <button type="submit">Add Product</button>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeEditModal()">&times;</span>
        <h3>Edit Product</h3>
        <form method="POST" action="">
            <input type="hidden" id="editId" name="id">
            <input type="hidden" name="action" value="edit">
            <label for="editSize">Size:</label>
            <input type="text" id="editSize" name="size" required>
            <label for="editPrice">Price:</label>
            <input type="number" id="editPrice" name="price" step="0.01" min="0" required>
            <label for="editStock">Stock:</label>
            <input type="number" id="editStock" name="stock" required>
            <button type="submit">Save Changes</button>
        </form>
        <form method="POST" action="" style="margin-top: 10px;">
            <input type="hidden" id="deleteId" name="id">
            <input type="hidden" name="action" value="delete">
            <button type="submit" onclick="return confirm('Are you sure you want to delete this product?')">Delete Product</button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
<?php if ($isAdmin): ?>
function openAddProductModal() {
    document.getElementById('addProductModal').style.display = 'block';
}

function closeAddProductModal() {
    document.getElementById('addProductModal').style.display = 'none';
}

function openEditModal(id, size, stock, price) {
    document.getElementById('editId').value = id;
    document.getElementById('deleteId').value = id;
    document.getElementById('editSize').value = size;
    document.getElementById('editPrice').value = price;
    document.getElementById('editStock').value = stock;
    document.getElementById('editModal').style.display = 'block';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

window.onclick = function(event) {
    const addModal = document.getElementById('addProductModal');
    const editModal = document.getElementById('editModal');
    if (event.target == addModal) {
        addModal.style.display = 'none';
    }
    if (event.target == editModal) {
        editModal.style.display = 'none';
    }
}
<?php endif; ?>

// Search functionality
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.querySelector('.search-input');
    const tableBody = document.querySelector('tbody');

    function applyInventorySearch() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const rows = tableBody.querySelectorAll('tr');

        rows.forEach(row => {
            const nameCell = row.cells[2]; // Product name is in the 3rd column (index 2)
            const sizeCell = row.cells[3]; // Size is in the 4th column (index 3)
            const priceCell = row.cells[4]; // Price is in the 5th column (index 4)
            if (nameCell && sizeCell && priceCell) {
                const nameText = nameCell.textContent.toLowerCase();
                const sizeText = sizeCell.textContent.toLowerCase();
                const priceText = priceCell.textContent.toLowerCase();
                if (nameText.includes(searchTerm) || sizeText.includes(searchTerm) || priceText.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            }
        });
    }

    searchInput.addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applyInventorySearch();
        }
    });
});
</script>

</body>
</html>
