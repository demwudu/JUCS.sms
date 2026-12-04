<?php
// classes_manager.php - Class & Section Management
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize Vice Principal alongside other academic leadership roles
authorize([
    'vice_principal', 'super_admin', 'admin', 
    'school_principal', 'unit_leader', 'record_office'
]);

$msg = '';
$error = '';
$edit_class = null;

// Handle GET Actions (Fetch class for editing)
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['id'])) {
    $edit_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_class = $stmt->fetch();
}

// Handle POST Actions (Create, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION 1: Add New Class
    if ($action === 'add_class') {
        $class_name = trim($_POST['class_name'] ?? '');
        $section    = trim($_POST['section'] ?? '');

        if (!empty($class_name) && !empty($section)) {
            try {
                // Check if class and section combination already exists
                $check_stmt = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? AND section = ?");
                $check_stmt->execute([$class_name, $section]);

                if ($check_stmt->fetch()) {
                    $error = "A class with name '{$class_name}' and section '{$section}' already exists.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO classes (class_name, section) VALUES (?, ?)");
                    $stmt->execute([$class_name, $section]);
                    $msg = "Class '{$class_name} ({$section})' added successfully.";
                }
            } catch (Exception $e) {
                $error = "Failed to add class: " . $e->getMessage();
            }
        } else {
            $error = "Please provide both Class Name and Section.";
        }
    }

    // ACTION 2: Update Existing Class
    if ($action === 'update_class') {
        $class_id   = (int)($_POST['class_id'] ?? 0);
        $class_name = trim($_POST['class_name'] ?? '');
        $section    = trim($_POST['section'] ?? '');

        if ($class_id > 0 && !empty($class_name) && !empty($section)) {
            try {
                // Check for duplicate class name/section among other classes
                $check_stmt = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? AND section = ? AND id != ?");
                $check_stmt->execute([$class_name, $section, $class_id]);

                if ($check_stmt->fetch()) {
                    $error = "Another class with name '{$class_name}' and section '{$section}' already exists.";
                } else {
                    $stmt = $pdo->prepare("UPDATE classes SET class_name = ?, section = ? WHERE id = ?");
                    $stmt->execute([$class_name, $section, $class_id]);
                    $msg = "Class details updated successfully.";
                    $edit_class = null; // Clear edit mode
                }
            } catch (Exception $e) {
                $error = "Failed to update class: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields for class update.";
        }
    }

    // ACTION 3: Delete Class
    if ($action === 'delete_class') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        if ($class_id > 0) {
            try {
                // Check if any students are enrolled in this class
                $check_students = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
                $check_students->execute([$class_id]);
                $student_count = $check_students->fetchColumn();

                if ($student_count > 0) {
                    $error = "Cannot delete class: There are currently {$student_count} student(s) assigned to this class.";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
                    $stmt->execute([$class_id]);
                    $msg = "Class deleted successfully.";
                }
            } catch (Exception $e) {
                $error = "Failed to delete class: " . $e->getMessage();
            }
        }
    }
}

// Fetch all classes along with assigned student counts
$classes_stmt = $pdo->query("
    SELECT c.id, c.class_name, c.section, COUNT(s.id) AS student_count
    FROM classes c
    LEFT JOIN students s ON c.id = s.class_id
    GROUP BY c.id, c.class_name, c.section
    ORDER BY c.class_name ASC, c.section ASC
");
$classes_list = $classes_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class & Section Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid-layout { display: grid; grid-template-columns: 350px 1fr; gap: 20px; }
        @media (max-width: 768px) { .grid-layout { grid-template-columns: 1fr; } }
        .form-group { display: flex; flex-direction: column; gap: 5px; margin-bottom: 12px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"] { padding: 8px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; font-size: 0.9rem; }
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
        .badge-count { background: #e3f2fd; color: #0d47a1; padding: 2px 8px; border-radius: 12px; font-weight: bold; font-size: 0.8rem; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Class & Section Directory</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="grid-layout">
        <!-- Add / Edit Class Form -->
        <div class="card">
            <h3 style="margin-top: 0; color: #0066cc;">
                <?= $edit_class ? 'Edit Class' : 'Add New Class' ?>
            </h3>
            <form method="POST" action="classes_manager.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="<?= $edit_class ? 'update_class' : 'add_class' ?>">
                
                <?php if ($edit_class): ?>
                    <input type="hidden" name="class_id" value="<?= $edit_class['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="class_name">Class / Grade Name *</label>
                    <input type="text" name="class_name" id="class_name" placeholder="e.g. Grade 9, Grade 12" value="<?= htmlspecialchars($edit_class['class_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="section">Section / Stream *</label>
                    <input type="text" name="section" id="section" placeholder="e.g. Section A, Natural Science" value="<?= htmlspecialchars($edit_class['section'] ?? '') ?>" required>
                </div>

                <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                    <?php if ($edit_class): ?>
                        <a href="classes_manager.php" class="btn btn-warning">Cancel Edit</a>
                        <button type="submit" class="btn btn-primary">Update Class</button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary">Save Class</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Class Records Directory -->
        <div class="card">
            <h3 style="margin-top: 0;">Existing Classes</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Class Name</th>
                        <th>Section</th>
                        <th>Enrolled Students</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($classes_list)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #777;">No class records found.</td>
                        </tr>
                    <?php else: ?>
                        <?php $count = 1; foreach ($classes_list as $c): ?>
                        <tr>
                            <td><?= $count++ ?></td>
                            <td><strong><?= htmlspecialchars($c['class_name']) ?></strong></td>
                            <td><?= htmlspecialchars($c['section']) ?></td>
                            <td><span class="badge-count"><?= $c['student_count'] ?> Students</span></td>
                            <td style="white-space: nowrap;">
                                <a href="classes_manager.php?action=edit&id=<?= $c['id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                                <form method="POST" action="classes_manager.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this class?');">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="action" value="delete_class">
                                    <input type="hidden" name="class_id" value="<?= $c['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>