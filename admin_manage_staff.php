<?php
// admin_manage_staff.php - Administrative Staff Management (Add, Edit, Delete) for Admin Role
require_once 'config/db.php';
require_once 'includes/auth.php';

// 1. Restrict page access strictly to Administrator roles
authorize(['admin', 'super_admin']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Helper check to verify current admin role
$current_user_id = (int)($_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0));
$current_role    = strtolower(trim($_SESSION['user']['role'] ?? ($_SESSION['role'] ?? '')));

$can_manage = in_array($current_role, ['admin', 'super_admin'], true);

$msg = '';
$error = '';
$edit_staff = null;

// Define allowed administrative roles for management in this module
$allowed_staff_roles = [
    'school_principal' => 'School Principal',
    'vice_principal'   => 'Vice Principal',
    'record_office'    => 'Record Office',
    'finance'          => 'Finance'
];

// Detect roles table column name (role_name vs name) and resolve/ensure role_id
$roles_cols = [];
try {
    $roles_cols = $pdo->query("SHOW COLUMNS FROM `roles`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $roles_cols = [];
}
$role_col = in_array('role_name', $roles_cols, true) ? 'role_name' : (in_array('name', $roles_cols, true) ? 'name' : 'role_name');

function resolveOrCreateRoleId(PDO $pdo, string $roleKey, string $roleCol): ?int {
    $roleKey = strtolower(trim($roleKey));
    if ($roleKey === '' || $roleCol === '') {
        return null;
    }

    $stmt = $pdo->prepare("SELECT `id` FROM `roles` WHERE LOWER(`{$roleCol}`) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleKey]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }

    // Create the role row if missing so users.role_id foreign key always succeeds
    try {
        $ins = $pdo->prepare("INSERT INTO `roles` (`{$roleCol}`) VALUES (?)");
        $ins->execute([$roleKey]);
        return (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        $stmt->execute([$roleKey]);
        $retryId = $stmt->fetchColumn();
        return $retryId !== false ? (int)$retryId : null;
    }
}

// Detect users table columns so INSERT/UPDATE matches your exact schema
$users_cols = [];
try {
    $users_cols = $pdo->query("SHOW COLUMNS FROM `users`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $users_cols = [];
}
$has_password_col      = in_array('password', $users_cols, true);
$has_password_hash_col = in_array('password_hash', $users_cols, true);
$has_role_col          = in_array('role', $users_cols, true);
$has_role_id_col       = in_array('role_id', $users_cols, true);
$has_created_at_col    = in_array('created_at', $users_cols, true);

// 2. Handle GET Request (Fetch staff details for editing)
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    if (!$can_manage) {
        $error = "Access denied: You are not authorized to edit administrative records.";
    } else {
        $edit_id = (int)$_GET['id'];
        $stmt = $pdo->prepare("
            SELECT id AS user_id, username, email, first_name, last_name, gender, role
            FROM users
            WHERE id = ? AND role IN ('school_principal', 'vice_principal', 'record_office', 'finance')
        ");
        $stmt->execute([$edit_id]);
        $edit_staff = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$edit_staff) {
            $error = "Staff record not found or invalid role.";
        }
    }
}

// 3. Handle POST Requests (Add, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $username   = strtolower(trim($_POST['username'] ?? ''));
        $password   = $_POST['password'] ?? '';
        $gender     = trim($_POST['gender'] ?? 'male');
        $role       = strtolower(trim($_POST['role'] ?? ''));

        if (!empty($first_name) && !empty($last_name) && !empty($username) && !empty($password) && array_key_exists($role, $allowed_staff_roles)) {
            try {
                $stmt_chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $stmt_chk->execute([$username]);
                if ($stmt_chk->fetch()) {
                    $error = "Username '{$username}' is already taken. Please choose another.";
                } else {
                    $role_id = $has_role_id_col ? resolveOrCreateRoleId($pdo, $role, $role_col) : null;
                    if ($has_role_id_col && !$role_id) {
                        $error = "Could not resolve or create role '{$role}' in roles table.";
                    } else {
                        $hashed_pw = password_hash($password, PASSWORD_BCRYPT);

                        $fields = ['username', 'email', 'first_name', 'last_name', 'gender'];
                        $params = [$username, $email ?: null, $first_name, $last_name, $gender];

                        if ($has_password_col) {
                            $fields[] = 'password';
                            $params[] = $hashed_pw;
                        }
                        if ($has_password_hash_col) {
                            $fields[] = 'password_hash';
                            $params[] = $hashed_pw;
                        }
                        if ($has_role_col) {
                            $fields[] = 'role';
                            $params[] = $role;
                        }
                        if ($has_role_id_col) {
                            $fields[] = 'role_id';
                            $params[] = $role_id;
                        }

                        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
                        $fieldList    = implode(', ', $fields);

                        $stmt_user = $pdo->prepare("INSERT INTO users ({$fieldList}) VALUES ({$placeholders})");
                        $stmt_user->execute($params);

                        $role_title = $allowed_staff_roles[$role];
                        $msg = "Account for {$first_name} {$last_name} ({$role_title}) created successfully.";
                    }
                }
            } catch (PDOException $e) {
                $error = "Failed to create staff account: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields and select a valid staff role.";
        }
    }

    // ACTION 2: Update Administrative Staff Record
    if ($action === 'update_staff') {
        if (!$can_manage) {
            $error = "Access denied: You are not authorized to update records.";
        } else {
            $user_id    = (int)($_POST['user_id'] ?? 0);
            $first_name = trim($_POST['first_name'] ?? '');
            $last_name  = trim($_POST['last_name'] ?? '');
            $email      = trim($_POST['email'] ?? '');
            $username   = strtolower(trim($_POST['username'] ?? ''));
            $password   = $_POST['password'] ?? '';
            $gender     = trim($_POST['gender'] ?? 'male');
            $role       = strtolower(trim($_POST['role'] ?? ''));

            if ($user_id > 0 && !empty($first_name) && !empty($last_name) && !empty($username) && array_key_exists($role, $allowed_staff_roles)) {
                try {
                    $role_id = $has_role_id_col ? resolveOrCreateRoleId($pdo, $role, $role_col) : null;
                    if ($has_role_id_col && !$role_id) {
                        $error = "Could not resolve or create role '{$role}' in roles table.";
                    } else {
                        $setClauses = [
                            'first_name = ?',
                            'last_name = ?',
                            'email = ?',
                            'username = ?',
                            'gender = ?'
                        ];
                        $params = [$first_name, $last_name, $email ?: null, $username, $gender];

                        if ($has_role_col) {
                            $setClauses[] = 'role = ?';
                            $params[] = $role;
                        }
                        if ($has_role_id_col) {
                            $setClauses[] = 'role_id = ?';
                            $params[] = $role_id;
                        }
                        if (!empty($password)) {
                            $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                            if ($has_password_col) {
                                $setClauses[] = 'password = ?';
                                $params[] = $hashed_pw;
                            }
                            if ($has_password_hash_col) {
                                $setClauses[] = 'password_hash = ?';
                                $params[] = $hashed_pw;
                            }
                        }

                        $params[] = $user_id;
                        $sql = "UPDATE users SET " . implode(', ', $setClauses) . " WHERE id = ?";
                        $stmt_u = $pdo->prepare($sql);
                        $stmt_u->execute($params);

                        $msg = "Staff record updated successfully.";
                        $edit_staff = null;
                    }
                } catch (PDOException $e) {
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
            $error = "Access denied: You are not authorized to delete records.";
        } else {
            $user_id = (int)($_POST['user_id'] ?? 0);

            if ($user_id === $current_user_id) {
                $error = "Security warning: You cannot delete your own active administrator account.";
            } elseif ($user_id > 0) {
                try {
                    $stmt_del = $pdo->prepare("DELETE FROM users WHERE id = ? AND role IN ('school_principal', 'vice_principal', 'record_office', 'finance')");
                    $stmt_del->execute([$user_id]);

                    if ($stmt_del->rowCount() > 0) {
                        $msg = "Administrative staff account deleted successfully.";
                    } else {
                        $error = "Record deletion failed or record does not exist.";
                    }
                } catch (PDOException $e) {
                    $error = "Failed to delete account: " . $e->getMessage();
                }
            } else {
                $error = "Invalid user ID specified for deletion.";
            }
        }
    }
}

// 4. Fetch list of administrative staff members
$created_select = $has_created_at_col ? ', created_at' : ', NULL AS created_at';
$staff_members = $pdo->query("
    SELECT id AS user_id, username, email, first_name, last_name, gender, role{$created_select}
    FROM users
    WHERE role IN ('school_principal', 'vice_principal', 'record_office', 'finance')
    ORDER BY role ASC, first_name ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Manage Administrative Staff</title>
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
        .badge-principal { background: #6f42c1; }
        .badge-vice { background: #17a2b8; }
        .badge-record { background: #28a745; }
        .badge-finance { background: #fd7e14; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Administrative Staff Management (Admin Control)</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Add / Edit Administrative Staff Form -->
    <div class="card">
        <h3 style="margin-top: 0; color: #0066cc;">
            <?= $edit_staff ? 'Edit Staff Account' : 'Register Administrative Staff' ?>
        </h3>
        <form method="POST" action="admin_manage_staff.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="action" value="<?= $edit_staff ? 'update_staff' : 'add_staff' ?>">

            <?php if ($edit_staff): ?>
                <input type="hidden" name="user_id" value="<?= (int)$edit_staff['user_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="role">Assigned System Role *</label>
                    <select name="role" id="role" required>
                        <option value="">-- Select Administrative Role --</option>
                        <?php foreach ($allowed_staff_roles as $role_key => $role_label): ?>
                            <option value="<?= htmlspecialchars($role_key) ?>" <?= ($edit_staff['role'] ?? '') === $role_key ? 'selected' : '' ?>>
                                <?= htmlspecialchars($role_label) ?>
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
                    <a href="admin_manage_staff.php" class="btn btn-warning">Cancel Edit</a>
                    <button type="submit" class="btn btn-primary">Update Staff Account</button>
                <?php else: ?>
                    <button type="submit" class="btn btn-primary">Create Staff Account</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Active Staff Accounts Table -->
    <div class="card">
        <h3>Current Administrative Staff Accounts</h3>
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
                                $badge_class = 'badge-principal';
                                if ($st['role'] === 'vice_principal') $badge_class = 'badge-vice';
                                if ($st['role'] === 'record_office')  $badge_class = 'badge-record';
                                if ($st['role'] === 'finance')        $badge_class = 'badge-finance';
                            ?>
                            <span class="badge <?= $badge_class ?>">
                                <?= htmlspecialchars($allowed_staff_roles[$st['role']] ?? ucfirst($st['role'])) ?>
                            </span>
                        </td>
                        <td><code><?= htmlspecialchars($st['username']) ?></code></td>
                        <td><?= htmlspecialchars($st['email'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(ucfirst($st['gender'] ?? 'N/A')) ?></td>
                        <td><?= !empty($st['created_at']) ? htmlspecialchars(date('M d, Y', strtotime($st['created_at']))) : '-' ?></td>
                        <td style="white-space: nowrap;">
                            <a href="admin_manage_staff.php?action=edit&id=<?= (int)$st['user_id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="admin_manage_staff.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to permanently delete this account?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="action" value="delete_staff">
                                <input type="hidden" name="user_id" value="<?= (int)$st['user_id'] ?>">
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