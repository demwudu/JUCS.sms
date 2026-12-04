<?php
// record_office_manage_parents.php - Manage Parent Accounts (Record Office)
require_once 'config/db.php';
require_once 'includes/auth.php';

// Restrict access strictly to Record Office, Super Admin, and Admin roles
authorize(['record_office', 'super_admin', 'admin']);

$current_user_id = $_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0);

$msg = '';
$error = '';
$edit_parent = null;

// Helper function to resolve role_id strictly by 'role_name' column
function getRoleIdByName(PDO $pdo, string $roleName): ?int {
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

// 1. Handle Edit Request (Fetch parent data for editing)
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("
        SELECT u.id AS parent_id, u.username, u.email, u.first_name, u.last_name, u.gender
        FROM users u
        JOIN roles r ON u.role_id = r.id
        WHERE u.id = ? AND LOWER(r.role_name) = 'parent'
    ");
    $stmt->execute([$edit_id]);
    $edit_parent = $stmt->fetch();

    if (!$edit_parent) {
        $error = "Parent record not found or invalid role.";
    }
}

// 2. Handle Form Post Submissions (Add, Edit, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token mismatch validation failed.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION 1: Add New Parent Account
    if ($action === 'add_parent') {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $username   = strtolower(trim($_POST['username'] ?? ''));
        $password   = $_POST['password'] ?? '';
        $gender     = trim($_POST['gender'] ?? 'male');

        $parent_role_id = getRoleIdByName($pdo, 'parent');

        if (!$parent_role_id) {
            $error = "The 'parent' role was not found in the roles table.";
        } elseif (!empty($first_name) && !empty($last_name) && !empty($username) && !empty($password)) {
            try {
                // Check if username is already in use
                $stmt_chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $stmt_chk->execute([$username]);
                if ($stmt_chk->fetch()) {
                    $error = "Username '{$username}' is already in use. Please choose another.";
                } else {
                    $hashed_pw = password_hash($password, PASSWORD_BCRYPT);

                    $stmt_u = $pdo->prepare("
                        INSERT INTO users (username, password, password_hash, email, first_name, last_name, gender, role_id)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt_u->execute([$username, $hashed_pw, $hashed_pw, $email ?: null, $first_name, $last_name, $gender, $parent_role_id]);

                    $msg = "Parent account for {$first_name} {$last_name} created successfully.";
                }
            } catch (Exception $e) {
                $error = "Failed to add parent account: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields.";
        }
    }

    // ACTION 2: Update Parent Account
    if ($action === 'update_parent') {
        $parent_id  = (int)($_POST['parent_id'] ?? 0);
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $username   = strtolower(trim($_POST['username'] ?? ''));
        $password   = $_POST['password'] ?? '';
        $gender     = trim($_POST['gender'] ?? 'male');

        if ($parent_id > 0 && !empty($first_name) && !empty($last_name) && !empty($username)) {
            try {
                if (!empty($password)) {
                    $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ?, password = ?, password_hash = ?
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $hashed_pw, $hashed_pw, $parent_id]);
                } else {
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ? 
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $parent_id]);
                }

                $msg = "Parent record updated successfully.";
                $edit_parent = null; // Exit edit mode
            } catch (Exception $e) {
                $error = "Failed to update record: " . $e->getMessage();
            }
        } else {
            $error = "Required fields missing for update.";
        }
    }

    // ACTION 3: Delete Parent Account
    if ($action === 'delete_parent') {
        $parent_id = (int)($_POST['parent_id'] ?? 0);

        if ($parent_id > 0) {
            try {
                $stmt_del = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt_del->execute([$parent_id]);
                $msg = "Parent account deleted successfully.";
            } catch (Exception $e) {
                $error = "Failed to delete parent account: " . $e->getMessage();
            }
        }
    }
}

// 3. Fetch All Registered Parent Accounts
$parents = $pdo->query("
    SELECT u.id AS parent_id, u.username, u.email, u.first_name, u.last_name, u.gender, u.created_at
    FROM users u
    JOIN roles r ON u.role_id = r.id
    WHERE LOWER(r.role_name) = 'parent'
    ORDER BY u.first_name ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Record Office - Manage Student Parents</title>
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
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Record Office: Parent & Guardian Management</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Add / Edit Parent Form -->
    <div class="card">
        <h3 style="margin-top: 0; color: #0066cc;">
            <?= $edit_parent ? 'Edit Parent Record' : 'Register New Student Parent' ?>
        </h3>
        <form method="POST" action="record_office_manage_parents.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <input type="hidden" name="action" value="<?= $edit_parent ? 'update_parent' : 'add_parent' ?>">
            
            <?php if ($edit_parent): ?>
                <input type="hidden" name="parent_id" value="<?= $edit_parent['parent_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="first_name">First Name *</label>
                    <input type="text" name="first_name" id="first_name" value="<?= htmlspecialchars($edit_parent['first_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name *</label>
                    <input type="text" name="last_name" id="last_name" value="<?= htmlspecialchars($edit_parent['last_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select name="gender" id="gender">
                        <option value="male" <?= ($edit_parent['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                        <option value="female" <?= ($edit_parent['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" name="email" id="email" value="<?= htmlspecialchars($edit_parent['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" name="username" id="username" value="<?= htmlspecialchars($edit_parent['username'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password <?= $edit_parent ? '(Leave blank to retain)' : '*' ?></label>
                    <input type="password" name="password" id="password" <?= $edit_parent ? '' : 'required' ?>>
                </div>
            </div>

            <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <?php if ($edit_parent): ?>
                    <a href="record_office_manage_parents.php" class="btn btn-warning">Cancel Edit</a>
                    <button type="submit" class="btn btn-primary">Update Parent Account</button>
                <?php else: ?>
                    <button type="submit" class="btn btn-primary">Create Parent Account</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Active Parents Table -->
    <div class="card">
        <h3>Registered Parents & Guardians</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Gender</th>
                    <th>Date Added</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($parents)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #777;">No parent records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($parents as $p): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></strong></td>
                        <td><code><?= htmlspecialchars($p['username']) ?></code></td>
                        <td><?= htmlspecialchars($p['email'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(ucfirst($p['gender'] ?? 'N/A')) ?></td>
                        <td><?= htmlspecialchars(date('M d, Y', strtotime($p['created_at']))) ?></td>
                        <td style="white-space: nowrap;">
                            <a href="record_office_manage_parents.php?action=edit&id=<?= $p['parent_id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="record_office_manage_parents.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this parent account?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="delete_parent">
                                <input type="hidden" name="parent_id" value="<?= $p['parent_id'] ?>">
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