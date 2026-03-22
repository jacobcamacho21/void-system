<?php
session_name('admin_session'); session_start();

if (!isset($_SESSION['username'])) {
    header('Location: /void-system/login/login.php');
    exit();
}

require_once __DIR__ . '/config/config.php';

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$isAdmin = ($role === 'admin');

$conn->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('staff','admin') NOT NULL DEFAULT 'staff'
)");

$idColumn = 'id';
$idColumnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'id'");
if (!$idColumnCheck || $idColumnCheck->num_rows === 0) {
    $userIdColumnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'user_id'");
    if ($userIdColumnCheck && $userIdColumnCheck->num_rows > 0) {
        $idColumn = 'user_id';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if (!$isAdmin && in_array($action, ['add', 'edit', 'delete'], true)) {
        header('Location: account.php');
        exit();
    }

    if ($action === 'add') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $passwordInput = (string) ($_POST['password'] ?? '');
        $roleInput = strtolower(trim((string) ($_POST['role'] ?? 'staff')));
        $allowedRoles = ['staff', 'admin'];
        $newRole = in_array($roleInput, $allowedRoles, true) ? $roleInput : 'staff';

        if ($username !== '' && $passwordInput !== '') {
            $checkStmt = $conn->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
            if ($checkStmt) {
                $checkStmt->bind_param('s', $username);
                $checkStmt->execute();
                $checkStmt->store_result();

                if ($checkStmt->num_rows === 0) {
                    $hashedPassword = password_hash($passwordInput, PASSWORD_DEFAULT);
                    $insertStmt = $conn->prepare('INSERT INTO users (username, password, role) VALUES (?, ?, ?)');
                    if ($insertStmt) {
                        $insertStmt->bind_param('sss', $username, $hashedPassword, $newRole);
                        $insertStmt->execute();
                        $insertStmt->close();
                    }
                }

                $checkStmt->close();
            }
        }

        header('Location: account.php');
        exit();
    }

    if ($action === 'edit') {
        $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        $username = trim((string) ($_POST['username'] ?? ''));
        $passwordInput = (string) ($_POST['password'] ?? '');
        $roleInput = strtolower(trim((string) ($_POST['role'] ?? 'staff')));
        $allowedRoles = ['staff', 'admin'];
        $newRole = in_array($roleInput, $allowedRoles, true) ? $roleInput : 'staff';

        if ($userId !== false && $userId > 0 && $username !== '') {
            $checkStmt = $conn->prepare("SELECT {$idColumn} FROM users WHERE username = ? AND {$idColumn} <> ? LIMIT 1");
            if ($checkStmt) {
                $checkStmt->bind_param('si', $username, $userId);
                $checkStmt->execute();
                $checkStmt->store_result();

                if ($checkStmt->num_rows === 0) {
                    if ($passwordInput !== '') {
                        $hashedPassword = password_hash($passwordInput, PASSWORD_DEFAULT);
                        $updateStmt = $conn->prepare("UPDATE users SET username = ?, password = ?, role = ? WHERE {$idColumn} = ?");
                        if ($updateStmt) {
                            $updateStmt->bind_param('sssi', $username, $hashedPassword, $newRole, $userId);
                            $updateStmt->execute();
                            $updateStmt->close();
                        }
                    } else {
                        $updateStmt = $conn->prepare("UPDATE users SET username = ?, role = ? WHERE {$idColumn} = ?");
                        if ($updateStmt) {
                            $updateStmt->bind_param('ssi', $username, $newRole, $userId);
                            $updateStmt->execute();
                            $updateStmt->close();
                        }
                    }
                }

                $checkStmt->close();
            }
        }

        header('Location: account.php');
        exit();
    }

    if ($action === 'delete') {
        $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

        if ($userId !== false && $userId > 0) {
            $deleteStmt = $conn->prepare("DELETE FROM users WHERE {$idColumn} = ?");
            if ($deleteStmt) {
                $deleteStmt->bind_param('i', $userId);
                $deleteStmt->execute();
                $deleteStmt->close();
            }
        }

        header('Location: account.php');
        exit();
    }
}

$usersStmt = $conn->prepare("SELECT {$idColumn} AS user_key, username, role FROM users ORDER BY {$idColumn} ASC");
$users = [];
if ($usersStmt) {
    $usersStmt->execute();
    $result = $usersStmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    $usersStmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account</title>
    <link rel="stylesheet" href="/void-system/void-website/index_design.css?v=<?php echo filemtime(__DIR__ . '/void-website/index_design.css'); ?>">
    <style>
        body.account-page {
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
        }

        .accounts-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }

        .accounts-subheading {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
        }

        .accounts-controls {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            margin-bottom: 0;
        }

        .accounts-search {
            width: 220px;
            max-width: 100%;
        }

        .accounts-search .search-input {
            margin-bottom: 0;
        }

        .account-role-pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
            border: 1px solid #d4d4d4;
            background: #f5f5f5;
        }

        .account-role-pill.admin {
            background: #fff3cd;
            border-color: #f1df9a;
            color: #6c5a1a;
        }

        .account-role-pill.staff {
            background: #f2f4f7;
            border-color: #d8dde5;
            color: #3f4855;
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

        .role-hint {
            font-size: 13px;
            color: #555;
            margin-bottom: 12px;
        }

        .modal-content form select {
            width: 100%;
            padding: 10px;
            box-sizing: border-box;
            margin-bottom: 15px;
            background-color: rgb(241, 241, 241);
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
            color: #111;
        }

        .modal-content form select:focus {
            outline: none;
            border-color: #000;
            box-shadow: 0 0 0 2px rgba(0, 0, 0, 0.08);
        }

        .status-success {
            color: green;
        }

        .status-error {
            color: #b00020;
        }
    </style>
</head>
<body class="account-page">

    <div class="sidebar">
        <img src="void-website/Void_Logo_W.png" class="logoDb">
        <a href="dashboard.php"><img src="img/dashboard.png.png" class="sidebar-icon" alt="">Dashboard</a>
        <a href="inventory.php"><img src="img/inventory.png.png" class="sidebar-icon" alt="">Inventory</a>
        <a href="order.php"><img src="img/order.png.png" class="sidebar-icon" alt="">Orders</a>
        <a href="customer.php"><img src="img/customer.png.png" class="sidebar-icon" alt="">Customers</a>
        <a class="active" href="account.php"><img src="img/user.png.png" class="sidebar-icon" alt="">Account</a>
        <form class="sidebar-logout-form" method="POST" action="logout.php">
            <button type="submit" class="sidebar-logout-btn">Logout</button>
        </form>
    </div>

<div class="main-content">
    <div class="header-bar">
        <h2 class="page-title">Accounts</h2>
    </div>

    <div class="content-body">
        <div class="content-card">
            <div class="accounts-topbar">
                <h3 class="accounts-subheading">User Management</h3>
                <div class="accounts-controls">
                    <div class="accounts-search search-with-icon">
                        <img src="img/search.png.png" class="search-icon" alt="">
                        <input type="text" id="accountSearch" class="search-input" placeholder="Search username or role...">
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="inventory-actions">
                        <button type="button" onclick="openAddAccountModal()">Add Account</button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$isAdmin): ?>
                <p class="role-hint">Staff access: view only. Only admin can add or edit accounts.</p>
            <?php endif; ?>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Role</th>
                            <?php if ($isAdmin): ?>
                                <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="accountsTableBody">
                        <?php if (count($users) > 0): ?>
                            <?php foreach ($users as $user): ?>
                                <?php $rowRole = strtolower((string) ($user['role'] ?? 'staff')); ?>
                                <tr>
                                    <td><?php echo (int) ($user['user_key'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars((string) $user['username']); ?></td>
                                    <td>
                                        <span class="account-role-pill <?php echo $rowRole === 'admin' ? 'admin' : 'staff'; ?>">
                                            <?php echo htmlspecialchars($rowRole); ?>
                                        </span>
                                    </td>
                                    <?php if ($isAdmin): ?>
                                    <td>
                                        <button
                                            type="button"
                                            class="edit-icon-btn"
                                            onclick='openEditAccountModal(<?php echo (int) ($user['user_key'] ?? 0); ?>, <?php echo json_encode((string) $user['username']); ?>, <?php echo json_encode($rowRole); ?>)'
                                        ><img src="img/edit.png.png" alt="Edit"></button>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $isAdmin ? '4' : '3'; ?>">No accounts found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<div id="addAccountModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeAddAccountModal()">&times;</span>
        <h3>Add Account</h3>
        <form method="POST" action="">
            <input type="hidden" name="action" value="add">

            <label for="add_username">Username:</label>
            <input type="text" id="add_username" name="username" required>

            <label for="add_password">Password:</label>
            <input type="password" id="add_password" name="password" required>

            <label for="add_role">Role:</label>
            <select id="add_role" name="role" required>
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
            </select>

            <button type="submit">Create Account</button>
        </form>
    </div>
</div>

<div id="editAccountModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeEditAccountModal()">&times;</span>
        <h3>Edit Account</h3>
        <form method="POST" action="">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" id="edit_user_id" name="user_id">

            <label for="edit_username">Username:</label>
            <input type="text" id="edit_username" name="username" required>

            <label for="edit_password">New Password (optional):</label>
            <input type="password" id="edit_password" name="password">

            <label for="edit_role">Role:</label>
            <select id="edit_role" name="role" required>
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
            </select>

            <button type="submit">Save Changes</button>
        </form>

        <form method="POST" action="" style="margin-top: 10px;" onsubmit="return confirm('Delete this account?');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" id="delete_user_id" name="user_id">
            <button type="submit">Delete Account</button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
<?php if ($isAdmin): ?>
function openAddAccountModal() {
    document.getElementById('addAccountModal').style.display = 'block';
}

function closeAddAccountModal() {
    document.getElementById('addAccountModal').style.display = 'none';
}

function openEditAccountModal(userId, username, role) {
    document.getElementById('edit_user_id').value = userId;
    document.getElementById('delete_user_id').value = userId;
    document.getElementById('edit_username').value = username;
    document.getElementById('edit_password').value = '';
    document.getElementById('edit_role').value = role;
    document.getElementById('editAccountModal').style.display = 'block';
}

function closeEditAccountModal() {
    document.getElementById('editAccountModal').style.display = 'none';
}

window.onclick = function(event) {
    var addModal = document.getElementById('addAccountModal');
    var editModal = document.getElementById('editAccountModal');

    if (event.target === addModal) {
        addModal.style.display = 'none';
    }

    if (event.target === editModal) {
        editModal.style.display = 'none';
    }
};
<?php endif; ?>

document.addEventListener('DOMContentLoaded', function () {
    var searchInput = document.getElementById('accountSearch');
    var tableBody = document.getElementById('accountsTableBody');

    if (!searchInput || !tableBody) {
        return;
    }

    function applySearch() {
        var query = searchInput.value.toLowerCase().trim();
        var rows = tableBody.querySelectorAll('tr');

        rows.forEach(function (row) {
            var text = row.textContent.toLowerCase();
            row.style.display = text.indexOf(query) !== -1 ? '' : 'none';
        });
    }

    searchInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applySearch();
        }
    });
});
</script>
</body>
</html>