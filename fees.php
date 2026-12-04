<?php
// fees.php
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['super_admin', 'admin', 'finance']);

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'record_payment') {
        $fee_id = (int)$_POST['fee_id'];
        $payment = (float)$_POST['payment_amount'];

        $stmt = $pdo->prepare("SELECT * FROM fees WHERE id = ?");
        $stmt->execute([$fee_id]);
        $fee = $stmt->fetch();

        if ($fee) {
            $new_paid = $fee['amount_paid'] + $payment;
            $status = 'Pending';
            if ($new_paid >= $fee['amount_due']) {
                $status = 'Paid';
            } elseif ($new_paid > 0) {
                $status = 'Partial';
            }

            $update = $pdo->prepare("UPDATE fees SET amount_paid = ?, status = ? WHERE id = ?");
            $update->execute([$new_paid, $status, $fee_id]);
            $msg = "Payment recorded successfully.";
        }
    } elseif ($action === 'create_fee') {
        $stmt = $pdo->prepare("INSERT INTO fees (student_id, term_id, amount_due, amount_paid, status) VALUES (?, ?, ?, 0.00, 'Pending')");
        $stmt->execute([$_POST['student_id'], $_POST['term_id'], $_POST['amount_due']]);
        $msg = "Fee assessment assigned.";
    }
}

$terms = $pdo->query("SELECT * FROM academic_terms ORDER BY id DESC")->fetchAll();
$selected_term = $_GET['term_id'] ?? ($terms[0]['id'] ?? 0);

$fees_stmt = $pdo->prepare("
    SELECT f.*, s.student_code, u.first_name, u.last_name 
    FROM fees f
    JOIN students s ON f.student_id = s.id
    JOIN users u ON s.user_id = u.id
    WHERE f.term_id = ?
");
$fees_stmt->execute([$selected_term]);
$fee_records = $fees_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Financial Fee Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { border: 1px solid #eee; padding: 10px; text-align: left; }
        th { background: #f1f1f1; }
        input, select { padding: 8px; border: 1px solid #ccc; border-radius: 4px; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; }
        .btn-primary { background: #0066cc; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; color: white; font-weight: bold; }
        .badge-Paid { background: #28a745; }
        .badge-Partial { background: #ffc107; color: black; }
        .badge-Pending { background: #dc3545; }
    </style>
</head>
<body>

    <a href="dashboard.php" style="text-decoration: none; font-weight: bold;">&larr; Back to Dashboard</a>
    <h2 style="margin-top: 15px;">Finance & Fee Operations</h2>

    <?php if ($msg): ?><p style="color: green; font-weight: bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <div class="card">
        <form method="GET">
            <label><strong>Filter Academic Term: </strong></label>
            <select name="term_id" onchange="this.form.submit()">
                <?php foreach ($terms as $t): ?>
                    <option value="<?= $t['id'] ?>" <?= $t['id'] == $selected_term ? 'selected' : '' ?>>
                        Year: <?= htmlspecialchars($t['year_code']) ?> | Term: <?= htmlspecialchars($t['semester_code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="card">
        <h3>Assign New Fee Billing</h3>
        <form method="POST" style="display: flex; gap: 10px; margin-top: 10px;">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="create_fee">
            <input type="hidden" name="term_id" value="<?= $selected_term ?>">
            
            <input type="number" name="student_id" placeholder="Student ID" required>
            <input type="number" step="0.01" name="amount_due" placeholder="Amount Due ($)" required>
            
            <button type="submit" class="btn btn-primary">Assign Fee</button>
        </form>
    </div>

    <div class="card">
        <h3>Fee Ledger</h3>
        <table>
            <thead>
                <tr>
                    <th>Student Code</th>
                    <th>Student Name</th>
                    <th>Amount Due</th>
                    <th>Amount Paid</th>
                    <th>Balance Remaining</th>
                    <th>Status</th>
                    <th>Record Payment</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fee_records as $f): ?>
                <tr>
                    <td><?= htmlspecialchars($f['student_code']) ?></td>
                    <td><?= htmlspecialchars($f['first_name'] . ' ' . $f['last_name']) ?></td>
                    <td>$<?= number_format($f['amount_due'], 2) ?></td>
                    <td>$<?= number_format($f['amount_paid'], 2) ?></td>
                    <td>$<?= number_format($f['amount_due'] - $f['amount_paid'], 2) ?></td>
                    <td><span class="badge badge-<?= $f['status'] ?>"><?= $f['status'] ?></span></td>
                    <td>
                        <?php if ($f['status'] !== 'Paid'): ?>
                            <form method="POST" style="display:inline-flex; gap: 5px;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="record_payment">
                                <input type="hidden" name="fee_id" value="<?= $f['id'] ?>">
                                <input type="number" step="0.01" name="payment_amount" placeholder="Amount" style="width: 80px;" required>
                                <button type="submit" class="btn btn-primary">Pay</button>
                            </form>
                        <?php else: ?>
                            <em>Cleared</em>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</body>
</html>