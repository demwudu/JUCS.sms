<?php
// record_office_students.php - Student Management, Edit, Delete & Bulk CSV Import Module
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize Vice Principal alongside other administrative roles
authorize(['vice_principal', 'record_office', 'super_admin', 'admin', 'school_principal']);

$msg = '';
$error = '';
$import_summary = null;
$edit_student = null;

// Fetch active classes for dropdowns
$classes = $pdo->query("SELECT id, class_name, section FROM classes ORDER BY class_name ASC, section ASC")->fetchAll();

// Handle GET Actions (Fetch student for editing)
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("
        SELECT s.id AS student_id, s.student_code, s.class_id, s.gender AS student_gender,
               u.id AS user_id, u.first_name, u.last_name, u.email, u.username, u.gender AS user_gender
        FROM students s
        JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
    ");
    $stmt->execute([$edit_id]);
    $edit_student = $stmt->fetch();
}

// Handle POST Actions (Create, Update, Delete, Bulk Import)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION 1: Add Single Student
    if ($action === 'add_single') {
        $first_name   = trim($_POST['first_name'] ?? '');
        $last_name    = trim($_POST['last_name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $student_code = trim($_POST['student_code'] ?? '');
        $class_id     = (int)($_POST['class_id'] ?? 0);
        $gender       = trim($_POST['gender'] ?? 'male');
        $username     = strtolower(trim($_POST['username'] ?? ''));
        $password     = $_POST['password'] ?? '12345678';

        if (!empty($first_name) && !empty($last_name) && !empty($student_code) && $class_id > 0 && !empty($username)) {
            try {
                $pdo->beginTransaction();

                $hashed_pw = password_hash($password, PASSWORD_BCRYPT);

                // Insert into users table (setting both password and password_hash)
                $stmt_user = $pdo->prepare("
                    INSERT INTO users (username, password, password_hash, email, first_name, last_name, gender, role)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'student')
                ");
                $stmt_user->execute([$username, $hashed_pw, $hashed_pw, $email ?: null, $first_name, $last_name, $gender]);
                $user_id = $pdo->lastInsertId();

                // Insert into students table
                $stmt_student = $pdo->prepare("
                    INSERT INTO students (user_id, student_code, class_id, gender)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt_student->execute([$user_id, $student_code, $class_id, $gender]);

                $pdo->commit();
                $msg = "Student account for {$first_name} {$last_name} ({$student_code}) created successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to create student: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields (First Name, Last Name, Student Code, Class, Username).";
        }
    }

    // ACTION 2: Update Student Record
    if ($action === 'update_student') {
        $student_id   = (int)($_POST['student_id'] ?? 0);
        $user_id      = (int)($_POST['user_id'] ?? 0);
        $first_name   = trim($_POST['first_name'] ?? '');
        $last_name    = trim($_POST['last_name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $student_code = trim($_POST['student_code'] ?? '');
        $class_id     = (int)($_POST['class_id'] ?? 0);
        $gender       = trim($_POST['gender'] ?? 'male');
        $username     = strtolower(trim($_POST['username'] ?? ''));
        $password     = $_POST['password'] ?? '';

        if ($student_id > 0 && $user_id > 0 && !empty($first_name) && !empty($last_name) && !empty($student_code) && $class_id > 0) {
            try {
                $pdo->beginTransaction();

                // Update users table
                if (!empty($password)) {
                    $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ?, password = ?, password_hash = ? 
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $hashed_pw, $hashed_pw, $user_id]);
                } else {
                    $stmt_u = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, username = ?, gender = ? 
                        WHERE id = ?
                    ");
                    $stmt_u->execute([$first_name, $last_name, $email ?: null, $username, $gender, $user_id]);
                }

                // Update students table
                $stmt_s = $pdo->prepare("
                    UPDATE students 
                    SET student_code = ?, class_id = ?, gender = ? 
                    WHERE id = ?
                ");
                $stmt_s->execute([$student_code, $class_id, $gender, $student_id]);

                $pdo->commit();
                $msg = "Student record updated successfully.";
                $edit_student = null;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to update student: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields for update.";
        }
    }

    // ACTION 3: Delete Student Record
    if ($action === 'delete_student') {
        $student_id = (int)($_POST['student_id'] ?? 0);
        if ($student_id > 0) {
            try {
                $pdo->beginTransaction();

                // Get linked user ID
                $stmt_get = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
                $stmt_get->execute([$student_id]);
                $linked_user_id = $stmt_get->fetchColumn();

                // Delete student profile first
                $stmt_del_s = $pdo->prepare("DELETE FROM students WHERE id = ?");
                $stmt_del_s->execute([$student_id]);

                // Delete user account
                if ($linked_user_id) {
                    $stmt_del_u = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $stmt_del_u->execute([$linked_user_id]);
                }

                $pdo->commit();
                $msg = "Student record deleted successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to delete student record: " . $e->getMessage();
            }
        }
    }

    // ACTION 4: Bulk CSV Import
    if ($action === 'bulk_import') {
        $default_class_id = (int)($_POST['default_class_id'] ?? 0);

        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['csv_file']['tmp_name'];
            $handle = fopen($file_tmp, 'r');

            if ($handle !== false) {
                fgetcsv($handle, 1000, ','); // Skip header row
                
                $success_count = 0;
                $fail_count = 0;
                $errors_list = [];
                $row_num = 1;

                while (($data = fgetcsv($handle, 1000, ',')) !== false) {
                    $row_num++;
                    // CSV Format: student_code, first_name, last_name, email, gender, username, password, class_id
                    $student_code = trim($data[0] ?? '');
                    $first_name   = trim($data[1] ?? '');
                    $last_name    = trim($data[2] ?? '');
                    $email        = trim($data[3] ?? '');
                    $gender       = strtolower(trim($data[4] ?? 'male'));
                    $username     = strtolower(trim($data[5] ?? ''));
                    $password     = trim($data[6] ?? '12345678');
                    $row_class_id = !empty($data[7]) ? (int)$data[7] : $default_class_id;

                    if (empty($student_code) || empty($first_name) || empty($last_name) || empty($username) || $row_class_id <= 0) {
                        $fail_count++;
                        $errors_list[] = "Row {$row_num}: Missing required fields or class ID.";
                        continue;
                    }

                    try {
                        $pdo->beginTransaction();

                        $hashed_pw = password_hash($password, PASSWORD_BCRYPT);
                        $stmt_user = $pdo->prepare("
                            INSERT INTO users (username, password, password_hash, email, first_name, last_name, gender, role)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'student')
                        ");
                        $stmt_user->execute([$username, $hashed_pw, $hashed_pw, $email ?: null, $first_name, $last_name, $gender]);
                        $user_id = $pdo->lastInsertId();

                        $stmt_student = $pdo->prepare("
                            INSERT INTO students (user_id, student_code, class_id, gender)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt_student->execute([$user_id, $student_code, $row_class_id, $gender]);

                        $pdo->commit();
                        $success_count++;
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $fail_count++;
                        $errors_list[] = "Row {$row_num} ({$student_code}): " . $e->getMessage();
                    }
                }
                fclose($handle);

                $import_summary = [
                    'success' => $success_count,
                    'failed'  => $fail_count,
                    'errors'  => $errors_list
                ];
            } else {
                $error = "Failed to open CSV file.";
            }
        } else {
            $error = "Please select a valid CSV file.";
        }
    }
}

// Fetch recent students list
$recent_students = $pdo->query("
    SELECT s.id AS student_id, s.student_code, s.gender, u.id AS user_id, u.first_name, u.last_name, u.email, u.username, c.class_name, c.section
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
    ORDER BY s.id DESC
    LIMIT 100
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Records Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-top: 10px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"], input[type="email"], input[type="password"], input[type="file"], select { padding: 8px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .btn-warning { background: #ff9800; }
        .btn-danger { background: #dc3545; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .csv-sample { background: #f4f4f4; padding: 10px; font-family: monospace; border-radius: 4px; font-size: 0.8rem; border: 1px solid #ddd; margin-top: 10px; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Student Records Management</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="grid-2">
        <!-- FORM 1: Add or Edit Student -->
        <div class="card">
            <h3 style="margin-top: 0; color: #0066cc;">
                <?= $edit_student ? 'Edit Student Record' : 'Add Individual Student' ?>
            </h3>
            <form method="POST" action="record_office_students.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="<?= $edit_student ? 'update_student' : 'add_single' ?>">
                
                <?php if ($edit_student): ?>
                    <input type="hidden" name="student_id" value="<?= $edit_student['student_id'] ?>">
                    <input type="hidden" name="user_id" value="<?= $edit_student['user_id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="student_code">Student Code / ID *</label>
                        <input type="text" name="student_code" id="student_code" value="<?= htmlspecialchars($edit_student['student_code'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="class_id">Assign Class *</label>
                        <select name="class_id" id="class_id" required>
                            <option value="">-- Select Class --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= ($edit_student['class_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['class_name'] . ' - ' . $c['section']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="first_name">First Name *</label>
                        <input type="text" name="first_name" id="first_name" value="<?= htmlspecialchars($edit_student['first_name'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="last_name">Last Name *</label>
                        <input type="text" name="last_name" id="last_name" value="<?= htmlspecialchars($edit_student['last_name'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select name="gender" id="gender" required>
                            <option value="male" <?= ($edit_student['student_gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                            <option value="female" <?= ($edit_student['student_gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" name="email" id="email" value="<?= htmlspecialchars($edit_student['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="username">Portal Username *</label>
                        <input type="text" name="username" id="username" value="<?= htmlspecialchars($edit_student['username'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="password">Password <?= $edit_student ? '(Leave blank to keep unchanged)' : '*' ?></label>
                        <input type="text" name="password" id="password" placeholder="<?= $edit_student ? 'Unchanged' : '12345678' ?>">
                    </div>
                </div>

                <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                    <?php if ($edit_student): ?>
                        <a href="record_office_students.php" class="btn btn-warning">Cancel Edit</a>
                        <button type="submit" class="btn btn-primary">Update Student</button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary">Register Student</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- FORM 2: Bulk CSV Upload -->
        <div class="card">
            <h3 style="margin-top: 0; color: #28a745;">Bulk Upload Students (CSV)</h3>
            <form method="POST" action="record_office_students.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="bulk_import">

                <div class="form-group" style="margin-bottom: 12px;">
                    <label for="default_class_id">Default Class (if omitted in CSV):</label>
                    <select name="default_class_id" id="default_class_id">
                        <option value="">-- Select Fallback Class --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['class_name'] . ' - ' . $c['section']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="csv_file">Select CSV File *</label>
                    <input type="file" name="csv_file" id="csv_file" accept=".csv" required>
                </div>

                <button type="submit" class="btn btn-success">Upload & Process CSV</button>
            </form>

            <h4 style="margin-bottom: 5px; margin-top: 20px;">CSV Header Format:</h4>
            <div class="csv-sample">
                student_code,first_name,last_name,email,gender,username,password,class_id<br>
                STU001,Abebe,Bikila,abebe@school.edu,male,abikila,Pass123!,1
            </div>
        </div>
    </div>

    <!-- Student List with Edit and Delete Controls -->
    <div class="card">
        <h3>All Registered Students</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Code</th>
                    <th>Full Name</th>
                    <th>Gender</th>
                    <th>Class</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recent_students)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #777;">No student records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($recent_students as $st): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($st['student_code']) ?></strong></td>
                        <td><?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?></td>
                        <td><?= htmlspecialchars(ucfirst($st['gender'] ?? 'N/A')) ?></td>
                        <td><?= htmlspecialchars(($st['class_name'] ?? 'N/A') . ' (' . ($st['section'] ?? '') . ')') ?></td>
                        <td><code><?= htmlspecialchars($st['username']) ?></code></td>
                        <td><?= htmlspecialchars($st['email'] ?? '-') ?></td>
                        <td style="white-space: nowrap;">
                            <a href="record_office_edit_students.php?action=edit&id=<?= $st['student_id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="record_office_students.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to permanently delete this student record?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="delete_student">
                                <input type="hidden" name="student_id" value="<?= $st['student_id'] ?>">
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