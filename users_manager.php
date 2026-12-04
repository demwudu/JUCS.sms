<?php
// users_manager.php
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['super_admin', 'admin']);

$msg = '';
$error = '';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $username   = trim($_POST['username'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $password   = $_POST['password'] ?? '';
        $role_id    = (int)($_POST['role_id'] ?? 0);
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');

        if ($username && $email && $password && $role_id && $first_name && $last_name) {
            $pass_hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role_id, first_name, last_name) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$username, $email, $pass_hash, $role_id, $first_name, $last_name]);
                $msg = "User successfully created.";
            } catch (PDOException $e) {
                $error = "Error creating user: Username or Email may already exist.";
            }
        } else {
            $error = "All fields are required.";
        }
    } elseif ($action === 'toggle_status') {
        $user_id = (int)$_POST['user_id'];
        $status  = $_POST['status'] === 'active' ? 'inactive' : 'active';
        $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
        $stmt->execute([$status, $user_id]);
        $msg = "User status updated.";
    }
}

// Fetch Roles & Users
$roles = $pdo->query("SELECT * FROM roles ORDER BY role_name ASC")->fetchAll();
$users = $pdo->query("
    SELECT u.*, r.role_name 
    FROM users u 
    JOIN roles r ON u.role_id = r.id 
    ORDER BY u.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>User Management System</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .btn { padding: 10px 18px; border-radius: 4px; border: none; color: white; cursor: pointer; font-weight: bold; }
        .btn-primary { background: #0066cc; }
        .btn-toggle { background: #6c757d; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { border: 1px solid #eee; padding: 10px; text-align: left; }
        th { background: #f1f1f1; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; color: white; }
        .badge-active { background: #28a745; }
        .badge-inactive { background: #dc3545; }
    </style>
</head>
<body>

    <a href="dashboard.php" style="text-decoration: none; font-weight: bold;">&larr; Back to Dashboard</a>
    <h2 style="margin-top: 15px;">User Account Management</h2>

    <?php if ($msg): ?><p style="color: green; font-weight: bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color: red; font-weight: bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <div class="card">
        <h3>Create New User Account</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="create">
            <div class="form-grid">
                <div>
                    <label>First Name</label>
                    <input type="text" name="first_name" required>
                </div>
                <div>
                    <label>Last Name</label>
                    <input type="text" name="last_name" required>
                </div>
                <div>
                    <label>Username</label>
                    <input type="text" name="username" required autocomplete="off">
                </div>
                <div>
                    <label>Email</label>
                    <input type="email" name="email" required>
                </div>
                <div>
                    <label>Password</label>
                    <input type="password" name="password" required>
                </div>
                <div>
                    <label>System Role</label>
                    <select name="role_id" required>
                        <option value="">Select Role...</option>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= $r['id'] ?>"><?= htmlspecialchars(str_replace('_', ' ', $r['role_name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 15px;">Create User</button>
        </form>
    </div>

    <div class="card">
        <h3>Existing Accounts</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $u['id'] ?></td>
                    <td><?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?></td>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><strong><?= htmlspecialchars(str_replace('_', ' ', $u['role_name'])) ?></strong></td>
                    <td>
                        <span class="badge badge-<?= $u['status'] ?>"><?= $u['status'] ?></span>
                    </td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="status" value="<?= $u['status'] ?>">
                            <button type="submit" class="btn btn-toggle"><?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</body>
</html>