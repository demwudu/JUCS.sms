<?php
// my_fees.php - Student & Parent Personal Fee Statement Portal
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize Student and Parent roles
authorize(['student', 'parent']);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$student_profile = null;
$linked_students = [];
$selected_student_id = 0;

if ($user_role === 'student') {
    // Fetch student profile directly linked to logged in user
    $stmt = $pdo->prepare("
        SELECT s.id AS student_id, s.student_code, s.class_id, c.class_name, c.section, u.first_name, u.last_name, u.email
        FROM students s
        JOIN users u ON s.user_id = u.id
        JOIN classes c ON s.class_id = c.id
        WHERE s.user_id = ?
    ");
    $stmt->execute([$user_id]);
    $student_profile = $stmt->fetch();
    if ($student_profile) {
        $selected_student_id = $student_profile['student_id'];
    }
} elseif ($user_role === 'parent') {
    // Fetch all dependent students linked to parent
    $stmt = $pdo->prepare("
        SELECT s.id AS student_id, s.student_code, c.class_name, c.section, u.first_name, u.last_name
        FROM students s
        JOIN users u ON s.user_id = u.id
        JOIN classes c ON s.class_id = c.id
        WHERE s.parent_user_id = ?
        ORDER BY u.first_name ASC
    ");
    $stmt->execute([$user_id]);
    $linked_students = $stmt->fetchAll();

    // Determine target student ID for display
    if (!empty($linked_students)) {
        $requested_id = (int)($_GET['student_id'] ?? 0);
        $valid_ids = array_column($linked_students, 'student_id');
        
        if ($requested_id > 0 && in_array($requested_id, $valid_ids, true)) {
            $selected_student_id = $requested_id;
        } else {
            $selected_student_id = $linked_students[0]['student_id'];
        }

        // Load profile for selected student
        foreach ($linked_students as $st) {
            if ($st['student_id'] == $selected_student_id) {
                $student_profile = $st;
                break;
            }
        }
    }
}

// Fetch fee records for selected student
$fee_records = [];
$total_billed = 0.00;
$total_paid   = 0.00;
$total_due    = 0.00;

if ($selected_student_id > 0) {
    $fees_stmt = $pdo->prepare("
        SELECT * FROM fees 
        WHERE student_id = ? 
        ORDER BY due_date DESC
    ");
    $fees_stmt->execute([$selected_student_id]);
    $fee_records = $fees_stmt->fetchAll();

    foreach ($fee_records as $f) {
        $total_billed += (float)$f['amount'];
        $total_paid   += (float)$f['paid_amount'];
    }
    $total_due = $total_billed - $total_paid;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Statement & Payment History</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: #fff; border: 1px solid #e0e0e0; padding: 15px; border-radius: 6px; text-align: center; }
        .stat-card h4 { margin: 0 0 5px; color: #666; font-size: 0.85rem; text-transform: uppercase; }
        .stat-card .amount { font-size: 1.5rem; font-weight: bold; }
        .amount-due { color: #c62828; }
        .amount-paid { color: #2e7d32; }
        .amount-total { color: #0066cc; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        
        select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.95rem; }
        .btn { padding: 9px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-success { background: #28a745; }

        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; font-weight: bold; }
        .badge-paid { background: #e8f5e9; color: #2e7d32; }
        .badge-partial { background: #fff3e0; color: #ef6c00; }
        .badge-unpaid { background: #ffebee; color: #c62828; }

        @media print {
            .no-print { display: none !important; }
            body { background: white; margin: 0; }
            .card { box-shadow: none; border: none; padding: 0; }
            table { border: 1px solid #000; }
            th, td { border: 1px solid #000; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Fee Statement & Billing History</h2>
    </div>

    <?php if ($user_role === 'parent' && !empty($linked_students)): ?>
    <!-- Student Switcher for Parent -->
    <div class="card no-print">
        <form method="GET" action="my_fees.php" style="display: flex; align-items: center; gap: 10px;">
            <label for="student_id"><strong>Select Child / Student:</strong></label>
            <select name="student_id" id="student_id" onchange="this.form.submit()">
                <?php foreach ($linked_students as $st): ?>
                    <option value="<?= $st['student_id'] ?>" <?= $st['student_id'] == $selected_student_id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?> (<?= htmlspecialchars($st['student_code']) ?> - Class <?= htmlspecialchars($st['class_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($student_profile): ?>

    <!-- Summary Balances Header -->
    <div class="grid-summary">
        <div class="stat-card">
            <h4>Total Charges</h4>
            <div class="amount amount-total">$<?= number_format($total_billed, 2) ?></div>
        </div>
        <div class="stat-card">
            <h4>Total Paid</h4>
            <div class="amount amount-paid">$<?= number_format($total_paid, 2) ?></div>
        </div>
        <div class="stat-card">
            <h4>Outstanding Balance</h4>
            <div class="amount amount-due">$<?= number_format($total_due, 2) ?></div>
        </div>
    </div>

    <!-- Student Information & Action Bar -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 15px;">
            <div>
                <h3 style="margin: 0; color: #003366;">
                    Statement for <?= htmlspecialchars($student_profile['first_name'] . ' ' . $student_profile['last_name']) ?>
                </h3>
                <p style="margin: 5px 0 0; color: #666; font-size: 0.95rem;">
                    Student ID: <strong><?= htmlspecialchars($student_profile['student_code']) ?></strong> | 
                    Class: <strong><?= htmlspecialchars($student_profile['class_name']) ?> (<?= htmlspecialchars($student_profile['section']) ?>)</strong>
                </p>
            </div>
            <button onclick="window.print()" class="btn btn-success no-print">Print Statement</button>
        </div>

        <!-- Ledger Table -->
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Fee Title / Description</th>
                    <th>Due Date</th>
                    <th>Billed Amount</th>
                    <th>Amount Paid</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($fee_records)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #777;">No fee records found on statement.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($fee_records as $fee): 
                        $billed  = (float)$fee['amount'];
                        $paid    = (float)$fee['paid_amount'];
                        $balance = $billed - $paid;
                        $status  = $fee['status'] ?? ($balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));
                    ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($fee['title'] ?? 'Tuition Fee') ?></strong></td>
                        <td><?= htmlspecialchars($fee['due_date'] ?? 'N/A') ?></td>
                        <td>$<?= number_format($billed, 2) ?></td>
                        <td style="color: #2e7d32;">$<?= number_format($paid, 2) ?></td>
                        <td style="color: <?= $balance > 0 ? '#c62828' : '#333' ?>;"><strong>$<?= number_format($balance, 2) ?></strong></td>
                        <td>
                            <span class="badge badge-<?= htmlspecialchars($status) ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
        <div class="card">
            <p style="color: #666; text-align: center;">No student account record found linked to your profile.</p>
        </div>
    <?php endif; ?>

</body>
</html>