<?php
// principal_manage_teachers.php - Teacher Management Panel (Principal Control)
require_once 'config/db.php';
require_once 'includes/auth.php';

// Restrict access strictly to School Principal, Vice Principal, and Admins
authorize(['school_principal', 'vice_principal', 'admin', 'super_admin']);

$msg = '';
$error = '';
$edit_teacher = null;

/**
 * Safely fetches or inserts the specified role to guarantee a valid role_id.
 * Prevents foreign key constraint errors (users_ibfk_1).
 */
function getOrCreateRoleId(PDO $pdo, string $roleName): int {
    // 1. Check if the role already exists in the roles table
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName]);
    $id = $stmt->fetchColumn();

    if ($id !== false) {
        return (int)$id;
    }

    // 2. If missing, insert the role automatically
    $stmt_ins = $pdo->prepare("INSERT INTO roles (role_name) VALUES (?)");
    $stmt_ins->execute([strtolower($roleName)]);
    return (int)$pdo->lastInsertId();
}

// 1. Handle Edit GET Request
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("
        SELECT u.id AS teacher_id, u.username, u.email, u.first_name, u.last_name, u.gender,
               tp.qualification, tp.specialization, tp.phone
        FROM users u
        LEFT JOIN teacher_profiles tp ON u.id = tp.user_id
        JOIN roles r ON u.role_id = r.id
        WHERE u.id = ? AND LOWER(r.role_name) = 'teacher'
    ");
    $stmt->execute([$edit_id]);
    $edit_teacher = $stmt->fetch();

    if (!$edit_teacher) {
        $error = "Teacher record not found or invalid role.";
    }
}

// 2. Handle Form POST Submissions (Add, Edit, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION: Register New Teacher Account
    if ($action === 'add_teacher') {
        $first_name     = trim($_POST['first_name'] ?? '');
        $last_name      = trim($_POST['last_name'] ?? '');
        $gender         = trim($_POST['gender'] ?? 'male');
        $email          = trim($_POST['email'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $qualification  = trim($_POST['qualification'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');
        $username       = strtolower(trim($_POST['username'] ?? ''));
        $password       = $_POST['password'] ?? '';

        // Safely fetch/insert role ID
        $teacher_role_id = getOrCreateRoleId($pdo, 'teacher');

        if (!empty($first_name) && !empty($last_name) && !empty($username) && !empty($password)) {
            try {
                // Check if username already exists
                $stmt_chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $stmt_chk->execute([$username]);
                if ($stmt_chk->fetch()) {
                    $error = "Username '{$username}' is already in use. Please choose another.";
                } else {
                    $hashed_pw = password_hash($password, PASSWORD_BCRYPT);

                    // Insert user record
                    $stmt_u = $pdo->prepare("
                        INSERT INTO users (username, password, password_hash, email, first_name, last_name, gender, role_id)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt_u->execute([$username, $hashed_pw, $hashed_pw, $email ?: null, $first_name, $last_name, $gender, $teacher_role_id]);
                    $new_user_id = (int)$pdo->lastInsertId();

                    // Optional: Insert profile metadata if teacher_profiles table exists
                    try {
                        $stmt_p = $pdo->prepare("
                            INSERT INTO teacher_profiles (user_id, qualification, specialization, phone)
                            VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE qualification = VALUES(qualification), specialization = VALUES(specialization), phone = VALUES(phone)
                        ");
                        $stmt_p->execute([$new_user_id, $qualification, $specialization, $phone]);
                    } catch (Exception $ex) {
                        // Suppress if teacher_profiles table is not created yet
                    }

                    $msg = "Teacher account for {$first_name} {$last_name} registered successfully.";
                }
            } catch (Exception $e) {
                $error = "Failed to add teacher: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields marked with *.";
        }
    }

    // ACTION: Update Existing Teacher Account
    if ($action === 'update_teacher') {
        $teacher_id     = (int)($_POST['teacher_id'] ?? 0);
        $first_name     = trim($_POST['first_name'] ?? '');
        $last_name      = trim($_POST['last_name'] ?? '');
        $gender         = trim($_POST['gender'] ?? 'male');
        $email          = trim($_POST['email'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $qualification  = trim($_POST['qualification'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');
        $username       = strtolower(trim($_POST['username'] ?? ''));
        $password       = $_POST['password'] ?? '';

        if ($teacher_id > 0 && !empty($first_name) && !empty($last_name) && !empty($username)) {
            try {
                if (!empty($password)) {
                    $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ?, password = ?, password_hash = ?
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $hashed_pw, $hashed_pw, $teacher_id]);
                } else {
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ? 
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $teacher_id]);
                }

                // Update metadata profile
                try {
                    $stmt_p = $pdo->prepare("
                        INSERT INTO teacher_profiles (user_id, qualification, specialization, phone)
                        VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE qualification = VALUES(qualification), specialization = VALUES(specialization), phone = VALUES(phone)
                    ");
                    $stmt_p->execute([$teacher_id, $qualification, $specialization, $phone]);
                } catch (Exception $ex) {
                    // Suppress if teacher_profiles table is absent
                }

                $msg = "Teacher account updated successfully.";
                $edit_teacher = null; // Exit edit mode
            } catch (Exception $e) {
                $error = "Failed to update record: " . $e->getMessage();
            }
        } else {
            $error = "Required fields missing for update.";
        }
    }

    // ACTION: Delete Teacher Account
    if ($action === 'delete_teacher') {
        $teacher_id = (int)($_POST['teacher_id'] ?? 0);

        if ($teacher_id > 0) {
            try {
                $stmt_del = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt_del->execute([$teacher_id]);
                $msg = "Teacher account deleted successfully.";
            } catch (Exception $e) {
                $error = "Failed to delete teacher account: " . $e->getMessage();
            }
        }
    }
}

// 3. Fetch All Teaching Staff
$teachers = $pdo->query("
    SELECT u.id AS teacher_id, u.username, u.email, u.first_name, u.last_name, u.gender, u.created_at,
           tp.qualification, tp.specialization, tp.phone
    FROM users u
    JOIN roles r ON u.role_id = r.id
    LEFT JOIN teacher_profiles tp ON u.id = tp.user_id
    WHERE LOWER(r.role_name) = 'teacher'
    ORDER BY u.first_name ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Management - Principal Control Panel</title>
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
        <h2 style="margin-top: 15px;">Teacher Management (Principal Control)</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Register / Edit Teacher Form -->
    <div class="card">
        <h3 style="margin-top: 0; color: #0066cc;">
            <?= $edit_teacher ? 'Edit Teacher Details' : 'Register New Teacher' ?>
        </h3>
        <form method="POST" action="principal_teachers.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <input type="hidden" name="action" value="<?= $edit_teacher ? 'update_teacher' : 'add_teacher' ?>">
            
            <?php if ($edit_teacher): ?>
                <input type="hidden" name="teacher_id" value="<?= $edit_teacher['teacher_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="first_name">First Name *</label>
                    <input type="text" name="first_name" id="first_name" value="<?= htmlspecialchars($edit_teacher['first_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name *</label>
                    <input type="text" name="last_name" id="last_name" value="<?= htmlspecialchars($edit_teacher['last_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select name="gender" id="gender">
                        <option value="male" <?= ($edit_teacher['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                        <option value="female" <?= ($edit_teacher['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" name="email" id="email" value="<?= htmlspecialchars($edit_teacher['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="text" name="phone" id="phone" value="<?= htmlspecialchars($edit_teacher['phone'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="qualification">Qualification (Degree/Diploma)</label>
                    <input type="text" name="qualification" id="qualification" placeholder="e.g., B.Sc. in Physics" value="<?= htmlspecialchars($edit_teacher['qualification'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="specialization">Specialization / Main Subject</label>
                    <input type="text" name="specialization" id="specialization" placeholder="e.g., Physics / Math" value="<?= htmlspecialchars($edit_teacher['specialization'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="username">Portal Username *</label>
                    <input type="text" name="username" id="username" value="<?= htmlspecialchars($edit_teacher['username'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password <?= $edit_teacher ? '(Leave blank to retain)' : '*' ?></label>
                    <input type="password" name="password" id="password" <?= $edit_teacher ? '' : 'required' ?>>
                </div>
            </div>

            <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <?php if ($edit_teacher): ?>
                    <a href="principal_teachers.php" class="btn btn-warning">Cancel Edit</a>
                    <button type="submit" class="btn btn-primary">Update Teacher</button>
                <?php else: ?>
                    <button type="submit" class="btn btn-primary">Register Teacher</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Teaching Staff List Table -->
    <div class="card">
        <h3>Current Teaching Staff</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Full Name</th>
                    <th>Gender</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Qualification</th>
                    <th>Specialization</th>
                    <th>Username</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($teachers)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: #777;">No teacher records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($teachers as $t): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($t['first_name'] . ' ' . $t['last_name']) ?></strong></td>
                        <td><?= htmlspecialchars(ucfirst($t['gender'] ?? 'N/A')) ?></td>
                        <td><?= htmlspecialchars($t['email'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($t['phone'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($t['qualification'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($t['specialization'] ?? '-') ?></td>
                        <td><code><?= htmlspecialchars($t['username']) ?></code></td>
                        <td style="white-space: nowrap;">
                            <a href="principal_teachers.php?action=edit&id=<?= $t['teacher_id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="principal_teachers.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this teacher account?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="delete_teacher">
                                <input type="hidden" name="teacher_id" value="<?= $t['teacher_id'] ?>">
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