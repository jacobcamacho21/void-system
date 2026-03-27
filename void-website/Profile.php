<?php
session_name('ecommerce_session'); session_start();
if (!isset($_SESSION['customer_username'])) {
    header('Location: Login.php');
    exit();
}
require_once __DIR__ . '/config_customers.php'; // Connects to customers_db for ecommerce site
// Get customer info
$username = $_SESSION['customer_username'];
$display_name = $username;
$email = '';
$customer_id = null;

$stmt = $conn->prepare("SELECT id, email, username FROM customer_acc WHERE username = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->bind_result($dbId, $dbEmail, $dbName);
    if ($stmt->fetch()) {
        $customer_id = $dbId;
        $email = $dbEmail;
        $display_name = $dbName;
    }
    $stmt->close();
}

// Handle name edit
$nameError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_name'])) {
    $newName = trim($_POST['new_name'] ?? '');
    if ($newName && $customer_id) {
        $stmt = $conn->prepare("UPDATE customer_acc SET username=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param("si", $newName, $customer_id);
            $stmt->execute();
            $stmt->close();
            $_SESSION['customer_username'] = $newName;
            header('Location: Profile.php');
            exit();
        }
    } else {
        $nameError = 'Name cannot be empty.';
    }
}

// Handle address add/edit
$addressError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_address'])) {
        $recipient = trim($_POST['recipient_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $street = trim($_POST['street'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $postal = trim($_POST['postal_code'] ?? '');
        $country = trim($_POST['country'] ?? '');
        if ($recipient && $phone && $street && $city && $province && $postal && $country && $customer_id) {
            $stmt = $conn->prepare("INSERT INTO address (customer_id, recipient_name, phone, street, city, province, postal_code, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("isssssss", $customer_id, $recipient, $phone, $street, $city, $province, $postal, $country);
                $stmt->execute();
                $stmt->close();
            }
            // Now only updates the address table in customers_db
        } else {
            $addressError = 'All fields are required.';
        }
    }
    if (isset($_POST['edit_address'])) {
        $edit_id = intval($_POST['edit_id']);
        $recipient = trim($_POST['recipient_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $street = trim($_POST['street'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $postal = trim($_POST['postal_code'] ?? '');
        $country = trim($_POST['country'] ?? '');
        if ($recipient && $phone && $street && $city && $province && $postal && $country && $customer_id) {
            $stmt = $conn->prepare("UPDATE address SET recipient_name=?, phone=?, street=?, city=?, province=?, postal_code=?, country=? WHERE id=? AND customer_id=?");
            if ($stmt) {
                $stmt->bind_param("sssssssii", $recipient, $phone, $street, $city, $province, $postal, $country, $edit_id, $customer_id);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $addressError = 'All fields are required for edit.';
        }
    }
}

// Fetch addresses
$addresses = [];
if ($customer_id) {
    $stmt = $conn->prepare("SELECT id, recipient_name, phone, street, city, province, postal_code, country FROM address WHERE customer_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $stmt->bind_result($aid, $r, $p, $s, $c, $pr, $po, $co);
        while ($stmt->fetch()) {
            $addresses[] = [
                'id' => $aid,
                'recipient_name' => $r,
                'phone' => $p,
                'street' => $s,
                'city' => $c,
                'province' => $pr,
                'postal_code' => $po,
                'country' => $co
            ];
        }
        $stmt->close();
    }
}

// Fetch orders for this customer
$orders = [];
if ($customer_id) {
    $order_conn = new mysqli('localhost', 'root', '', 'void_inventory');
    if (!$order_conn->connect_error) {
        // Fetch all orders for this customer, grouped by order_ref and created_at
        $stmt = $order_conn->prepare("SELECT order_ref, created_at FROM orders WHERE customer_id = ? GROUP BY order_ref, created_at ORDER BY created_at DESC LIMIT 20");
        if ($stmt) {
            $stmt->bind_param("i", $customer_id);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($oref, $created);
            while ($stmt->fetch()) {
                // Fetch all items for this order_ref from order_items (normalized)
                $items = [];
                $item_stmt = $order_conn->prepare("SELECT product_name, product_size, quantity, unit_price FROM order_items WHERE order_ref = ?");
                if ($item_stmt) {
                    $item_stmt->bind_param("s", $oref);
                    $item_stmt->execute();
                    $item_stmt->bind_result($pname, $psize, $qty, $uprice);
                    while ($item_stmt->fetch()) {
                        $items[] = [
                            'product_name' => $pname,
                            'product_size' => $psize,
                            'quantity' => $qty,
                            'unit_price' => $uprice
                        ];
                    }
                    $item_stmt->close();
                }
                $orders[] = [
                    'order_ref' => $oref,
                    'created_at' => $created,
                    'items' => $items
                ];
            }
            $stmt->close();
        }
        $order_conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VOID Profile</title>
    <link rel="stylesheet" href="index_design.css">
    <style>
        body { background: #f7f7f7; margin: 0; font-family: Arial, Helvetica, sans-serif; }
        .topbar { background: #fff; border-bottom: 1px solid #eee; }
        /* .profile-container { max-width: 900px; margin: 40px auto; } */
        .profile-title { font-size: 24px; font-weight: 700; margin-bottom: 24px; }
        .profile-box { background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); padding: 24px 32px; margin-bottom: 24px; }
        .profile-row { margin-bottom: 12px; }
        .profile-label { font-weight: 600; margin-right: 8px; }
        .profile-edit { color: #1a73e8; text-decoration: none; font-size: 15px; margin-left: 6px; cursor: pointer; }
        .profile-email { color: #222; font-size: 16px; }
        .address-section { background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); padding: 24px 32px; }
        .address-title { font-weight: 600; font-size: 18px; margin-bottom: 8px; }
        .address-add { color: #1a73e8; text-decoration: none; font-size: 15px; margin-left: 8px; cursor: pointer; }
        .address-empty { color: #888; font-size: 15px; margin-top: 12px; }
        .logout-btn { margin-top: 32px; background: #000; color: #fff; border: none; border-radius: 6px; padding: 10px 32px; font-size: 16px; cursor: pointer; transition: background 0.3s, color 0.3s, box-shadow 0.3s; }
        .logout-btn:hover { background: #fff; color: #000; box-shadow: 0 0 0 2px #000 inset; }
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
    <div class="profile-container">
        <!-- Left Column: Profile and Addresses -->
        <div class="profile-left-col">
            <div>
                <div class="profile-title">Profile</div>
                <div class="profile-box">
                    <div class="profile-row">
                        <span class="profile-label">Name</span>
                        <span id="displayName"><?php echo htmlspecialchars($display_name); ?></span>
                        <a class="profile-edit" href="#" id="editNameBtn">✎</a>
                    </div>
                    <div class="profile-row">
                        <span class="profile-label">Email</span>
                        <span class="profile-email"><?php echo htmlspecialchars($email); ?></span>
                    </div>
                </div>
                <!-- Edit Name Modal -->
                <div id="editNameModal" style="display:none;position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(0,0,0,0.35);z-index:1000;align-items:center;justify-content:center;">
                    <div style="background:#fff;padding:32px 24px;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,0.12);width:350px;max-width:90vw;position:relative;">
                        <form method="post">
                            <h3 style="margin-bottom:18px;">Edit Name</h3>
                            <?php if ($nameError): ?>
                                <div style="color:#c00;margin-bottom:8px;"> <?= htmlspecialchars($nameError) ?> </div>
                            <?php endif; ?>
                            <input type="text" name="new_name" id="new_name" value="<?php echo htmlspecialchars($display_name); ?>" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                            <button type="submit" name="edit_name" style="width:100%;padding:10px;background:#000;color:#fff;border:none;border-radius:6px;font-size:16px;margin-top:10px;cursor:pointer;transition:background 0.3s,color 0.3s,box-shadow 0.3s;">Save Name</button>
                            <button type="button" id="closeNameModalBtn" style="width:100%;padding:10px;background:#eee;color:#222;border:none;border-radius:6px;font-size:16px;margin-top:8px;cursor:pointer;">Cancel</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="address-section">
                <span class="address-title">Addresses</span>
                <a class="address-add" href="#" id="addAddressBtn">+ Add</a>
                <?php if ($addressError): ?>
                    <div style="color:#c00;margin:8px 0;"> <?= htmlspecialchars($addressError) ?> </div>
                <?php endif; ?>
                <?php if (count($addresses) === 0): ?>
                    <div class="address-empty">
                        <i>No addresses added</i>
                    </div>
                <?php else: ?>
                    <?php foreach ($addresses as $addr): ?>
                        <div style="margin:18px 0;padding:16px;border-radius:6px;background:#fafafa;border:1px solid #eee;">
                            <b><?= htmlspecialchars($addr['recipient_name'] ?? '-') ?></b> <span style="color:#888;">(<?= htmlspecialchars($addr['phone'] ?? '-') ?>)</span><br>
                            <?= htmlspecialchars($addr['street'] ?? '-') ?>, <?= htmlspecialchars($addr['city'] ?? '-') ?>, <?= htmlspecialchars($addr['province'] ?? '-') ?><br>
                            <?= htmlspecialchars($addr['postal_code'] ?? '-') ?>, <?= htmlspecialchars($addr['country'] ?? '-') ?>
                            <a href="#" class="edit-address-btn" data-id="<?= $addr['id'] ?? '' ?>" data-recipient="<?= htmlspecialchars($addr['recipient_name'] ?? '-') ?>" data-phone="<?= htmlspecialchars($addr['phone'] ?? '-') ?>" data-street="<?= htmlspecialchars($addr['street'] ?? '-') ?>" data-city="<?= htmlspecialchars($addr['city'] ?? '-') ?>" data-province="<?= htmlspecialchars($addr['province'] ?? '-') ?>" data-postal="<?= htmlspecialchars($addr['postal_code'] ?? '-') ?>" data-country="<?= htmlspecialchars($addr['country'] ?? '-') ?>" style="color:#1a73e8;margin-left:8px;font-size:14px;">Edit</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <!-- Add Modal -->
            </div>
            <form method="post" action="Logout.php" style="margin-top:2px;">
                <button type="submit" class="logout-btn">Logout</button>
            </form>
            <div id="addressModal" style="display:none;position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(0,0,0,0.35);z-index:1000;align-items:center;justify-content:center;">
                <div style="background:#fff;padding:32px 24px;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,0.12);width:350px;max-width:90vw;position:relative;">
                    <form method="post">
                        <h3 style="margin-bottom:18px;">Add Address</h3>
                        <input type="text" name="recipient_name" placeholder="Recipient Name" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="phone" placeholder="Phone" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="street" placeholder="Street Address" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="city" placeholder="City" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="province" placeholder="Province" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="postal_code" placeholder="Postal Code" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="country" placeholder="Country" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <button type="submit" name="add_address" style="width:100%;padding:10px;background:#000;color:#fff;border:none;border-radius:6px;font-size:16px;margin-top:10px;cursor:pointer;transition:background 0.3s,color 0.3s,box-shadow 0.3s;">Add Address</button>
                        <button type="button" id="closeModalBtn" style="width:100%;padding:10px;background:#eee;color:#222;border:none;border-radius:6px;font-size:16px;margin-top:8px;cursor:pointer;">Cancel</button>
                    </form>
                </div>
            </div>
            <!-- Edit Modal -->
        </div>
        <!-- Right Column: Orders -->
        <div class="profile-orders-col">
            <div class="profile-title" style="margin-bottom:0; margin-top:0;">Orders</div>
            <div style="background:#fff; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.04); padding:24px 32px;">
                <?php if (count($orders) === 0): ?>
                    <div style="color:#888;">No orders found.</div>
                <?php else: ?>
                    <table style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr style="background:#fafafa;">
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Order #</th>
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Product</th>
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Qty</th>
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Price</th>
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Date</th>
                                <th style="text-align:left; padding:8px 6px; font-size:15px;">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <?php
                                    $order_total = 0;
                                    foreach ($order['items'] as $item) {
                                        $order_total += ((float)($item['unit_price'] ?? 0)) * ((int)($item['quantity'] ?? 0));
                                    }
                                    if ($order_total > 0) {
                                        $order_total += 50; // Add shipping fee
                                    }
                                ?>
                                <?php if (count($order['items']) === 0): ?>
                                    <tr>
                                        <td style="padding:7px 6px; color:#222; font-size:14px;">#<?= htmlspecialchars($order['order_ref'] ?? '-') ?></td>
                                        <td colspan="3" style="padding:7px 6px; color:#888; font-size:14px;">No items</td>
                                        <td style="padding:7px 6px; color:#888; font-size:13px;\"><?= htmlspecialchars($order['created_at'] ?? '-') ?></td>
                                        <td style="padding:7px 6px; color:#888; font-size:13px;">₱0.00</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($order['items'] as $idx => $item): ?>
                                        <tr>
                                            <?php if ($idx === 0): ?>
                                                <td style="padding:7px 6px; color:#222; font-size:14px;" rowspan="<?= count($order['items']) ?>">#<?= htmlspecialchars($order['order_ref'] ?? '-') ?></td>
                                            <?php endif; ?>
                                            <td style="padding:7px 6px; color:#222; font-size:14px;">
                                                <?= htmlspecialchars($item['product_name']) ?>
                                                <?php if ($item['product_size']): ?>
                                                    <span style="color:#888; font-size:13px;">(<?= htmlspecialchars($item['product_size']) ?>)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:7px 6px; color:#222; font-size:14px;">x<?= htmlspecialchars($item['quantity']) ?></td>
                                            <td style="padding:7px 6px; color:#222; font-size:14px;">₱<?= number_format((float)($item['unit_price'] ?? 0),2) ?></td>
                                            <?php if ($idx === 0): ?>
                                                <td style="padding:7px 6px; color:#888; font-size:13px;\" rowspan="<?= count($order['items']) ?>"><?= htmlspecialchars($order['created_at'] ?? '-') ?></td>
                                                <td style="padding:7px 6px; color:#222; font-size:14px; font-weight:bold; background:#f5f5f5;" rowspan="<?= count($order['items']) ?>">₱<?= number_format($order_total,2) ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <div id="editAddressModal" style="display:none;position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(0,0,0,0.35);z-index:1000;align-items:center;justify-content:center;">
                <div style="background:#fff;padding:32px 24px;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,0.12);width:350px;max-width:90vw;position:relative;">
                    <form method="post">
                        <h3 style="margin-bottom:18px;">Edit Address</h3>
                        <input type="hidden" name="edit_id" id="edit_id">
                        <input type="text" name="recipient_name" id="edit_recipient" placeholder="Recipient Name" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="phone" id="edit_phone" placeholder="Phone" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="street" id="edit_street" placeholder="Street Address" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="city" id="edit_city" placeholder="City" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="province" id="edit_province" placeholder="Province" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="postal_code" id="edit_postal" placeholder="Postal Code" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <input type="text" name="country" id="edit_country" placeholder="Country" required style="width:100%;padding:10px;margin:8px 0;border-radius:6px;border:1px solid #ccc;">
                        <button type="submit" name="edit_address" style="width:100%;padding:10px;background:#000;color:#fff;border:none;border-radius:6px;font-size:16px;margin-top:10px;cursor:pointer;transition:background 0.3s,color 0.3s,box-shadow 0.3s;">Save Changes</button>
                        <button type="button" id="closeEditModalBtn" style="width:100%;padding:10px;background:#eee;color:#222;border:none;border-radius:6px;font-size:16px;margin-top:8px;cursor:pointer;">Cancel</button>
                        <button type="submit" name="delete_address" onclick="return confirm('Are you sure you want to delete this address?');" style="width:100%;padding:10px;background:#d32f2f;color:#fff;border:none;border-radius:6px;font-size:16px;margin-top:8px;cursor:pointer;">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    </div>
    <script>
        const addBtn = document.getElementById('addAddressBtn');
        const modal = document.getElementById('addressModal');
        const closeBtn = document.getElementById('closeModalBtn');
        if (addBtn) addBtn.onclick = () => { modal.style.display = 'flex'; };
        if (closeBtn) closeBtn.onclick = () => { modal.style.display = 'none'; };
        window.onclick = function(e) {
            if (e.target === modal) modal.style.display = 'none';
            if (e.target === editModal) editModal.style.display = 'none';
            if (e.target === nameModal) nameModal.style.display = 'none';
        };

        // Edit address modal logic
        const editBtns = document.querySelectorAll('.edit-address-btn');
        const editModal = document.getElementById('editAddressModal');
        const closeEditBtn = document.getElementById('closeEditModalBtn');
        if (closeEditBtn) closeEditBtn.onclick = () => { editModal.style.display = 'none'; };
        editBtns.forEach(btn => {
            btn.onclick = function() {
                document.getElementById('edit_id').value = btn.dataset.id;
                document.getElementById('edit_recipient').value = btn.dataset.recipient;
                document.getElementById('edit_phone').value = btn.dataset.phone;
                document.getElementById('edit_street').value = btn.dataset.street;
                document.getElementById('edit_city').value = btn.dataset.city;
                document.getElementById('edit_province').value = btn.dataset.province;
                document.getElementById('edit_postal').value = btn.dataset.postal;
                document.getElementById('edit_country').value = btn.dataset.country;
                editModal.style.display = 'flex';
            };
        });

        // Edit name modal logic
        const editNameBtn = document.getElementById('editNameBtn');
        const nameModal = document.getElementById('editNameModal');
        const closeNameBtn = document.getElementById('closeNameModalBtn');
        if (editNameBtn) editNameBtn.onclick = () => { nameModal.style.display = 'flex'; };
        if (closeNameBtn) closeNameBtn.onclick = () => { nameModal.style.display = 'none'; };
    </script>
</body>
</html>