<?php
session_name('admin_session'); session_start();

if (!isset($_SESSION['username'])) {
    header('Location: /void-system/login/login.php');
    exit();
}

include 'void-website/config_customers.php';

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = ($role === 'admin');



if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!$isAdmin && in_array($action, ['add', 'edit', 'delete'], true)) {
        header('Location: customer.php');
        exit();
    } elseif ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? '');
        $address = trim($_POST['address'] ?? '');
        if ($name !== '' && $contactNumber !== '' && preg_match('/^[0-9+\-\s()]{7,20}$/', $contactNumber)) {
            $stmt = $conn->prepare("INSERT INTO customer_acc (username, password, email) VALUES (?, '', '')");
            if ($stmt) {
                $stmt->bind_param("s", $name);
                $stmt->execute();
                $customerId = $stmt->insert_id;
                $stmt->close();
                // Insert address
                $stmt2 = $conn->prepare("INSERT INTO address (customer_id, recipient_name, phone, street, city, province, postal_code, country) VALUES (?, ?, ?, ?, '', '', '', '')");
                if ($stmt2) {
                    $stmt2->bind_param("isss", $customerId, $name, $contactNumber, $address);
                    $stmt2->execute();
                    $stmt2->close();
                }
            }
        }
    } elseif ($action === 'edit') {
        $customerId = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
        $name = trim($_POST['name'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? '');
        $address = trim($_POST['address'] ?? '');
        if ($customerId !== false && $customerId > 0 && $name !== '' && $contactNumber !== '' && preg_match('/^[0-9+\-\s()]{7,20}$/', $contactNumber)) {
            $stmt = $conn->prepare("UPDATE customer_acc SET username = ? WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("si", $name, $customerId);
                $stmt->execute();
                $stmt->close();
            }
            // Update address (only latest)
            $stmt2 = $conn->prepare("UPDATE address SET recipient_name = ?, phone = ?, street = ? WHERE customer_id = ? ORDER BY id DESC LIMIT 1");
            if ($stmt2) {
                $stmt2->bind_param("sssi", $name, $contactNumber, $address, $customerId);
                $stmt2->execute();
                $stmt2->close();
            }
        }
    } elseif ($action === 'delete') {
        $customerId = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
        if ($customerId !== false && $customerId > 0) {
            $stmt = $conn->prepare("DELETE FROM customer_acc WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $customerId);
                $stmt->execute();
                $stmt->close();
            }
            $stmt2 = $conn->prepare("DELETE FROM address WHERE customer_id = ?");
            if ($stmt2) {
                $stmt2->bind_param("i", $customerId);
                $stmt2->execute();
                $stmt2->close();
            }
        }
    }
    header('Location: customer.php');
    exit();
}

$customers = $conn->query("SELECT ca.id, ca.username AS name, a.street AS address, a.phone AS contact_number, ca.created_at FROM customer_acc ca LEFT JOIN address a ON ca.id = a.customer_id ORDER BY ca.id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers</title>
    <link rel="stylesheet" href="/void-system/void-website/index_design.css?v=<?php echo filemtime(__DIR__ . '/void-website/index_design.css'); ?>">
    <style>
        .customers-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }

        .customers-subheading {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
        }

        .customers-topbar .customer-controls {
            margin-bottom: 0;
            justify-content: flex-end;
            gap: 12px;
        }

        .customers-topbar .customer-search {
            width: 180px;
            flex: 0 0 auto;
        }

        .customers-topbar .customer-search .search-input {
            margin-bottom: 0;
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
<body class="customer-page">

<div class="sidebar">
    <img src="void-website/Void_Logo_W.png" class="logoDb">
    <a href="dashboard.php"><img src="img/dashboard.png.png" class="sidebar-icon" alt="">Dashboard</a>
    <a href="inventory.php"><img src="img/inventory.png.png" class="sidebar-icon" alt="">Inventory</a>
    <a href="order.php"><img src="img/order.png.png" class="sidebar-icon" alt="">Orders</a>
    <a class="active" href="customer.php"><img src="img/customer.png.png" class="sidebar-icon" alt="">Customers</a>
    <a href="account.php"><img src="img/user.png.png" class="sidebar-icon" alt="">Account</a>
    <form class="sidebar-logout-form" method="POST" action="logout.php">
        <button type="submit" class="sidebar-logout-btn">Logout</button>
    </form>
</div>

<div class="main-content">
    <div class="header-bar">
        <h2 class="page-title">Customers</h2>
    </div>

    <div class="content-body">
        <div class="content-card">
            <div class="customers-topbar">
                <h3 class="customers-subheading">Customer Lists</h3>
                <div class="customer-controls">
                    <div class="customer-search search-with-icon">
                        <img src="img/search.png.png" class="search-icon" alt="">
                        <input type="text" id="customerSearch" class="search-input" placeholder="Search customers...">
                    </div>
                        <div class="customer-actions">
                        
                        </div>
                </div>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Address</th>
                            <th>Contact Number</th>
                            <th>Created</th>
                            <?php if ($isAdmin): ?>
                                <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="customersTableBody">
                        <?php if ($customers && $customers->num_rows > 0): ?>
                            <?php while ($customer = $customers->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo (int) $customer['id']; ?></td>
                                    <td><?php echo htmlspecialchars($customer['name']); ?></td>
                                    <td><?php echo htmlspecialchars($customer['address']); ?></td>
                                    <td><?php echo htmlspecialchars($customer['contact_number']); ?></td>
                                    <td><?php echo htmlspecialchars($customer['created_at']); ?></td>
                                    <?php if ($isAdmin): ?>
                                        <td class="actions-cell">
                                            <button
                                                type="button"
                                                class="edit-icon-btn"
                                                onclick='openEditCustomerModal(<?php echo (int) $customer['id']; ?>, <?php echo json_encode($customer['name']); ?>, <?php echo json_encode($customer['address']); ?>, <?php echo json_encode($customer['contact_number']); ?>)'
                                            ><img src="img/edit.png.png" alt="Edit"></button>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $isAdmin ? '6' : '5'; ?>">No customers yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>



<div id="editCustomerModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeEditCustomerModal()">&times;</span>
        <h3>Edit Customer</h3>
        <form method="POST" action="">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" id="edit_customer_id" name="customer_id">

            <label for="edit_name">Name:</label>
            <input type="text" id="edit_name" name="name" required>

            <label for="edit_address">Address:</label>
            <input type="text" id="edit_address" name="address" required>

            <label for="edit_contact_number">Contact Number:</label>
            <input type="text" id="edit_contact_number" name="contact_number" required>

            <button type="submit">Save Changes</button>
        </form>
    </div>
</div>


<script>
function openEditCustomerModal(id, name, address, contactNumber) {
    document.getElementById('edit_customer_id').value = id;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_address').value = address;
    document.getElementById('edit_contact_number').value = contactNumber;
    document.getElementById('editCustomerModal').style.display = 'block';
}

function closeEditCustomerModal() {
    document.getElementById('editCustomerModal').style.display = 'none';
}

window.onclick = function(event) {
    const editModal = document.getElementById('editCustomerModal');
    if (event.target === editModal) {
        editModal.style.display = 'none';
    }
};

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('customerSearch');
    const tableBody = document.getElementById('customersTableBody');

    if (!searchInput || !tableBody) {
        return;
    }

    function applyCustomerSearch() {
        const query = searchInput.value.toLowerCase().trim();
        const rows = tableBody.querySelectorAll('tr');

        rows.forEach(function(row) {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    }

    searchInput.addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applyCustomerSearch();
        }
    });
});
</script>

</body>
</html>