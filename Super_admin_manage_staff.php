<?php
// super_admin_manage_staff.php - Manage Super Admin & Admin Accounts (Add, Edit, Delete)
require_once 'config/db.php';
require_once 'includes/auth.php';

// 1. Restrict page access strictly to Super Admin
authorize(['super_admin']);

$current_user_id = $_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0);
$current_role    = strtolower($_SESSION['user']['role'] ?? ($_SESSION['role'] ?? ''));

$can_manage = ($current_role === 'super_admin');

$msg = '';
$error = '';
$edit_staff = null;

// Allowed administrative roles for management in this module
$allowed_staff_roles = [
    'super_admin' => 'Super Admin',
    'admin'       => 'Admin',
];

// Helper function to safely get role_id by role_name from the database roles table
function getRoleIdByName(PDO $pdo, string $roleName): ?int {
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName, $roleName]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

// 2. Handle GET Request (Fetch staff details for editing)
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    if (!$can_manage) {
        $error = "Access denied: Only a Super Admin can edit administrative accounts.";
    } else {
        $edit_id = (int)$_GET['id'];
        $stmt = $pdo->prepare("
            SELECT u.id AS user_id, u.username, u.email, u.first_name, u.last_name, u.gender, r.role_name AS role, u.role_id 
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE u.id = ? AND LOWER(r.role_name) IN ('super_admin', 'admin')
        ");
        $stmt->execute([$edit_id]);
        $edit_staff = $stmt->fetch();

        if (!$edit_staff) {
            $error = "Staff record not found or invalid role.";
        }
    }
}

// 3. Handle POST Requests (Add, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection Check
    if (function_exists('verify_csrf')) {
        if (!verify_csrf($_POST['csrf_token'] ?? '')) {
            die("CSRF verification failed.");
        }
    } elseif (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token mismatch.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION 1: Add New Administrative Staff
    if ($action === 'add_staff') {
        if (!$can_manage) {
            $error = "Access denied: Only a Super Admin can create administrative accounts.";
        } else {
            $first_name = trim($_POST['first_name'] ?? '');
            $last_name  = trim($_POST['last_name'] ?? '');
            $email      = trim($_POST['email'] ?? '');
            $username   = strtolower(trim($_POST['username'] ?? ''));
            $password   = $_POST['password'] ?? '';
            $gender     = trim($_POST['gender'] ?? 'male');
            $role_key   = trim($_POST['role'] ?? '');

            // Fetch the proper integer ID for the selected role to avoid FK constraint errors
            $role_id = getRoleIdByName($pdo, $role_key);

            if (!$role_id) {
                $error = "The selected role '{$role_key}' does not exist in the 'roles' database table.";
            } elseif (!empty($first_name) && !empty($last_name) && !empty($username) && !empty($password) && array_key_exists($role_key, $allowed_staff_roles)) {
                try {
                    // Check if username already exists
                    $stmt_chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                    $stmt_chk->execute([$username]);
                    if ($stmt_chk->fetch()) {
                        $error = "Username '{$username}' is already taken. Please choose another.";
                    } else {
                        $hashed_pw = password_hash($password, PASSWORD_BCRYPT);

                        // Insert using role_id instead of string role
                        $stmt_user = $pdo->prepare("
                            INSERT INTO users (username, password, password_hash, email, first_name, last_name, gender, role_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt_user->execute([$username, $hashed_pw, $hashed_pw, $email ?: null, $first_name, $last_name, $gender, $role_id]);

                        $role_title = $allowed_staff_roles[$role_key];
                        $msg = "Account for {$first_name} {$last_name} ({$role_title}) created successfully.";
                    }
                } catch (Exception $e) {
                    $error = "Failed to create staff account: " . $e->getMessage();
                }
            } else {
                $error = "Please fill in all required fields and select a valid staff role.";
            }
        }
    }

    // ACTION 2: Update Administrative Staff Record
    if ($action === 'update_staff') {
        if (!$can_manage) {
            $error = "Access denied: Only a Super Admin can update administrative accounts.";
        } else {
            $user_id    = (int)($_POST['user_id'] ?? 0);
            $first_name = trim($_POST['first_name'] ?? '');
            $last_name  = trim($_POST['last_name'] ?? '');
            $email      = trim($_POST['email'] ?? '');
            $username   = strtolower(trim($_POST['username'] ?? ''));
            $password   = $_POST['password'] ?? '';
            $gender     = trim($_POST['gender'] ?? 'male');
            $role_key   = trim($_POST['role'] ?? '');

            $role_id = getRoleIdByName($pdo, $role_key);

            if (!$role_id) {
                $error = "The selected role does not exist in the 'roles' database table.";
            } elseif ($user_id > 0 && !empty($first_name) && !empty($last_name) && !empty($username) && array_key_exists($role_key, $allowed_staff_roles)) {
                try {
                    // Update user credentials
                    if (!empty($password)) {
                        $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                        $stmt_u = $pdo->prepare("
                            UPDATE users 
                            SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ?, role_id = ?, password = ?, password_hash = ? 
                            WHERE id = ?
                        ");
                        $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $role_id, $hashed_pw, $hashed_pw, $user_id]);
                    } else {
                        $stmt_u = $pdo->prepare("
                            UPDATE users 
                            SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ?, role_id = ? 
                            WHERE id = ?
                        ");
                        $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $role_id, $user_id]);
                    }

                    $msg = "Staff record updated successfully.";
                    $edit_staff = null; // Clear edit mode
                } catch (Exception $e) {
                    $error = "Failed to update record: " . $e->getMessage();
                }
            } else {
                $error = "Please fill in all required fields for updating the record.";
            }
        }
    }

    // ACTION 3: Delete Administrative Staff Account
    if ($action === 'delete_staff') {
        if (!$can_manage) {
            $error = "Access denied: Only a Super Admin can delete administrative accounts.";
        } else {
            $user_id = (int)($_POST['user_id'] ?? 0);

            if ($user_id === $current_user_id) {
                $error = "Security warning: You cannot delete your own active Super Admin account.";
            } elseif ($user_id > 0) {
                try {
                    $stmt_del = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $stmt_del->execute([$user_id]);

                    if ($stmt_del->rowCount() > 0) {
                        $msg = "Administrative staff account deleted successfully.";
                    } else {
                        $error = "Record deletion failed or record does not exist.";
                    }
                } catch (Exception $e) {
                    $error = "Failed to delete account: " . $e->getMessage();
                }
            } else {
                $error = "Invalid user ID specified for deletion.";
            }
        }
    }
}

// 4. Fetch list of administrative staff members (Super Admins & Admins)
$staff_members = $pdo->query("
    SELECT u.id AS user_id, u.username, u.email, u.first_name, u.last_name, u.gender, r.role_name AS role, u.created_at
    FROM users u
    JOIN roles r ON u.role_id = r.id
    WHERE LOWER(r.role_name) IN ('super_admin', 'admin')
    ORDER BY r.role_name ASC, u.first_name ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin - Manage Admin Accounts</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 10px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"], input[type="email"], input[type="password"], select { padding: 8px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-warning { background: #ff9800; }
        .btn-danger { background: #dc3545; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .badge { padding: 3px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: bold; color: white; display: inline-block; }
        .badge-super { background: #dc3545; }
        .badge-admin { background: #0066cc; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Super Admin & Admin Staff Management</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Add / Edit Administrative Staff Form -->
    <div class="card">
        <h3 style="margin-top: 0; color: #0066cc;">
            <?= $edit_staff ? 'Edit Administrative Account' : 'Register New Admin Account' ?>
        </h3>
        <form method="POST" action="super_admin_manage_staff.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <input type="hidden" name="action" value="<?= $edit_staff ? 'update_staff' : 'add_staff' ?>">
            
            <?php if ($edit_staff): ?>
                <input type="hidden" name="user_id" value="<?= $edit_staff['user_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="role">Assigned System Role *</label>
                    <select name="role" id="role" required>
                        <option value="">-- Select Administrative Role --</option>
                        <?php foreach ($allowed_staff_roles as $role_key => $role_label): ?>
                            <option value="<?= $role_key ?>" <?= ($edit_staff['role'] ?? '') === $role_key ? 'selected' : '' ?>>
                                <?= $role_label ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="first_name">First Name *</label>
                    <input type="text" name="first_name" id="first_name" value="<?= htmlspecialchars($edit_staff['first_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name *</label>
                    <input type="text" name="last_name" id="last_name" value="<?= htmlspecialchars($edit_staff['last_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select name="gender" id="gender">
                        <option value="male" <?= ($edit_staff['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                        <option value="female" <?= ($edit_staff['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" name="email" id="email" value="<?= htmlspecialchars($edit_staff['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="username">Portal Username *</label>
                    <input type="text" name="username" id="username" value="<?= htmlspecialchars($edit_staff['username'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password <?= $edit_staff ? '(Leave blank to retain current)' : '*' ?></label>
                    <input type="password" name="password" id="password" <?= $edit_staff ? '' : 'required' ?>>
                </div>
            </div>

            <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <?php if ($edit_staff): ?>
                    <a href="super_admin_manage_staff.php" class="btn btn-warning">Cancel Edit</a>
                    <button type="submit" class="btn btn-primary">Update Account</button>
                <?php else: ?>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Active Staff Accounts Table -->
    <div class="card">
        <h3>Current Super Admin & Admin Accounts</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>Role</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Gender</th>
                    <th>Date Added</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staff_members)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #777;">No administrative staff accounts found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($staff_members as $st): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?></strong></td>
                        <td>
                            <?php 
                                $badge_class = (strtolower($st['role']) === 'super_admin') ? 'badge-super' : 'badge-admin';
                            ?>
                            <span class="badge <?= $badge_class ?>">
                                <?= htmlspecialchars($allowed_staff_roles[strtolower($st['role'])] ?? ucfirst($st['role'])) ?>
                            </span>
                        </td>
                        <td><code><?= htmlspecialchars($st['username']) ?></code></td>
                        <td><?= htmlspecialchars($st['email'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(ucfirst($st['gender'] ?? 'N/A')) ?></td>
                        <td><?= htmlspecialchars(date('M d, Y', strtotime($st['created_at']))) ?></td>
                        <td style="white-space: nowrap;">
                            <a href="super_admin_manage_staff.php?action=edit&id=<?= $st['user_id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="super_admin_manage_staff.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to permanently delete this account?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="delete_staff">
                                <input type="hidden" name="user_id" value="<?= $st['user_id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>