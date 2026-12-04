<?php
// fee_reports.php - Financial Fee Collection, Balance Summary, CSV Export & Printable Reports
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['finance', 'school_principal', 'vice_principal', 'admin', 'super_admin']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Ensure fee tables exist if not already created in the database
$ddl_statements = [
    "CREATE TABLE IF NOT EXISTS `fee_categories` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `category_name` VARCHAR(120) NOT NULL,
        `description` VARCHAR(255) DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_fee_cat_name` (`category_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `fee_payments` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `receipt_no` VARCHAR(60) DEFAULT NULL,
        `student_id` INT UNSIGNED NOT NULL,
        `term_id` INT UNSIGNED DEFAULT NULL,
        `fee_category_id` INT UNSIGNED DEFAULT NULL,
        `fee_type` VARCHAR(120) NOT NULL DEFAULT 'Tuition Fee',
        `amount_due` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Cash',
        `transaction_ref` VARCHAR(120) DEFAULT NULL,
        `payment_status` ENUM('Paid', 'Partial', 'Pending', 'Failed') NOT NULL DEFAULT 'Paid',
        `paid_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `recorded_by` INT UNSIGNED DEFAULT NULL,
        `remarks` VARCHAR(255) DEFAULT NULL,
        KEY `idx_fp_student` (`student_id`),
        KEY `idx_fp_term` (`term_id`),
        KEY `idx_fp_paid_at` (`paid_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];

foreach ($ddl_statements as $sql) {
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        // Ignore if table already exists with a custom schema
    }
}

// Detect which payment table exists (`fee_payments` or `payments`) and inspect columns
$payment_table = 'fee_payments';
$payment_cols = [];
try {
    $payment_cols = $pdo->query("SHOW COLUMNS FROM `fee_payments`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    try {
        $payment_table = 'payments';
        $payment_cols = $pdo->query("SHOW COLUMNS FROM `payments`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e2) {
        $payment_cols = [];
    }
}

$has_col = static fn(string $c) => in_array($c, $payment_cols, true);

// Map dynamic column expressions safely
$col_receipt     = $has_col('receipt_no') ? 'p.receipt_no' : ($has_col('reference_no') ? 'p.reference_no' : "CONCAT('REC-', p.id)");
$col_fee_type    = $has_col('fee_type') ? 'p.fee_type' : ($has_col('description') ? 'p.description' : "'School Fee'");
$col_amount_due  = $has_col('amount_due') ? 'p.amount_due' : ($has_col('total_amount') ? 'p.total_amount' : ($has_col('amount') ? 'p.amount' : '0'));
$col_amount_paid = $has_col('amount_paid') ? 'p.amount_paid' : ($has_col('amount') ? 'p.amount' : '0');
$col_method      = $has_col('payment_method') ? 'p.payment_method' : ($has_col('gateway') ? 'p.gateway' : "'Cash'");
$col_tx_ref      = $has_col('transaction_ref') ? 'p.transaction_ref' : ($has_col('tx_ref') ? 'p.tx_ref' : "''");
$col_status      = $has_col('payment_status') ? 'p.payment_status' : ($has_col('status') ? 'p.status' : "'Paid'");
$col_date        = $has_col('paid_at') ? 'p.paid_at' : ($has_col('payment_date') ? 'p.payment_date' : ($has_col('created_at') ? 'p.created_at' : 'NOW()'));
$col_remarks     = $has_col('remarks') ? 'p.remarks' : "''";

// Fetch filter dropdown options
$terms = [];
try {
    $terms = $pdo->query("SELECT * FROM academic_terms ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

$classes = [];
try {
    $classes = $pdo->query("SELECT id AS class_id, class_name, section FROM classes ORDER BY class_name ASC, section ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Read filter parameters
$selected_term   = (int)($_GET['term_id'] ?? 0);
$selected_class  = (int)($_GET['class_id'] ?? 0);
$selected_status = trim($_GET['status'] ?? '');
$selected_method = trim($_GET['method'] ?? '');
$date_from       = trim($_GET['date_from'] ?? '');
$date_to         = trim($_GET['date_to'] ?? '');
$search_student  = trim($_GET['q'] ?? '');

// Build WHERE clause
$where = ["1=1"];
$params = [];

if ($selected_term > 0 && $has_col('term_id')) {
    $where[] = "p.term_id = ?";
    $params[] = $selected_term;
}
if ($selected_class > 0) {
    $where[] = "s.class_id = ?";
    $params[] = $selected_class;
}
if ($selected_status !== '') {
    $where[] = "LOWER({$col_status}) = LOWER(?)";
    $params[] = $selected_status;
}
if ($selected_method !== '') {
    $where[] = "LOWER({$col_method}) = LOWER(?)";
    $params[] = $selected_method;
}
if ($date_from !== '') {
    $where[] = "DATE({$col_date}) >= ?";
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where[] = "DATE({$col_date}) <= ?";
    $params[] = $date_to;
}
if ($search_student !== '') {
    $where[] = "(s.student_code LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR {$col_receipt} LIKE ? OR {$col_tx_ref} LIKE ?)";
    $like = '%' . $search_student . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$where_sql = implode(' AND ', $where);

// Main query joining students, users, and classes
$records = [];
$query_error = '';
if (!empty($payment_cols)) {
    try {
        $sql = "
            SELECT
                p.id AS payment_id,
                {$col_receipt} AS receipt_no,
                {$col_fee_type} AS fee_type,
                {$col_amount_due} AS amount_due,
                {$col_amount_paid} AS amount_paid,
                {$col_method} AS payment_method,
                {$col_tx_ref} AS transaction_ref,
                {$col_status} AS payment_status,
                {$col_date} AS paid_at,
                {$col_remarks} AS remarks,
                s.student_code,
                s.roll_number,
                u.first_name,
                u.last_name,
                c.class_name,
                c.section
            FROM `{$payment_table}` p
            LEFT JOIN students s ON (p.student_id = s.id OR p.student_id = s.user_id)
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE {$where_sql}
            ORDER BY {$col_date} DESC, p.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $query_error = "Error loading fee records: " . $e->getMessage();
    }
}

// Calculate summary totals & breakdowns
$total_expected  = 0.0;
$total_collected = 0.0;
$total_balance   = 0.0;
$method_totals   = [];
$class_totals    = [];

foreach ($records as $r) {
    $due     = (float)($r['amount_due'] ?? 0);
    $paid    = (float)($r['amount_paid'] ?? 0);
    $balance = max(0, $due - $paid);

    $total_expected  += $due;
    $total_collected += $paid;
    $total_balance   += $balance;

    $m_key = trim($r['payment_method'] ?: 'Unknown');
    if (!isset($method_totals[$m_key])) {
        $method_totals[$m_key] = ['count' => 0, 'collected' => 0.0];
    }
    $method_totals[$m_key]['count']++;
    $method_totals[$m_key]['collected'] += $paid;

    $c_key = trim(($r['class_name'] ?? 'Unassigned') . (!empty($r['section']) ? ' - Sec ' . $r['section'] : ''));
    if (!isset($class_totals[$c_key])) {
        $class_totals[$c_key] = ['due' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
    }
    $class_totals[$c_key]['due']     += $due;
    $class_totals[$c_key]['paid']    += $paid;
    $class_totals[$c_key]['balance'] += $balance;
}

// ==========================================
// CSV EXPORT HANDLER
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fee_report_' . date('Y-m-d_His') . '.csv"');
    header('Cache-Control: max-age=0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Receipt No',
        'Date',
        'Student Code',
        'Student Name',
        'Class',
        'Fee Type',
        'Amount Due (ETB)',
        'Amount Paid (ETB)',
        'Remaining Balance (ETB)',
        'Payment Method',
        'Transaction Ref',
        'Status',
        'Remarks'
    ]);

    foreach ($records as $r) {
        $due = (float)($r['amount_due'] ?? 0);
        $paid = (float)($r['amount_paid'] ?? 0);
        $bal = max(0, $due - $paid);
        $stu_name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'N/A';
        $cls_label = trim(($r['class_name'] ?? '') . (!empty($r['section']) ? ' - Sec ' . $r['section'] : ''));

        fputcsv($out, [
            $r['receipt_no'] ?? '',
            !empty($r['paid_at']) ? date('Y-m-d H:i', strtotime($r['paid_at'])) : '',
            $r['student_code'] ?? '',
            $stu_name,
            $cls_label,
            $r['fee_type'] ?? '',
            number_format($due, 2, '.', ''),
            number_format($paid, 2, '.', ''),
            number_format($bal, 2, '.', ''),
            $r['payment_method'] ?? '',
            $r['transaction_ref'] ?? '',
            $r['payment_status'] ?? '',
            $r['remarks'] ?? ''
        ]);
    }

    fputcsv($out, []);
    fputcsv($out, ['SUMMARY TOTALS', '', '', '', '', '', number_format($total_expected, 2, '.', ''), number_format($total_collected, 2, '.', ''), number_format($total_balance, 2, '.', '')]);

    fclose($out);
    exit;
}

$export_query_string = http_build_query(array_merge($_GET, ['export' => 'csv']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Fee Reports & Financial Summary</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 25px; background: #f4f6f9; color: #222; }
        .card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .kpi-box { background: #fff; padding: 18px; border-radius: 8px; border-left: 4px solid #0066cc; box-shadow: 0 2px 6px rgba(0,0,0,0.05); }
        .kpi-box.green { border-left-color: #198754; }
        .kpi-box.amber { border-left-color: #f59e0b; }
        .kpi-box.slate { border-left-color: #475569; }
        .kpi-label { font-size: 0.82rem; font-weight: 600; color: #64748b; text-transform: uppercase; }
        .kpi-value { font-size: 1.45rem; font-weight: 700; margin-top: 6px; color: #0f172a; }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 12px; align-items: end; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        label { font-weight: 600; font-size: 0.84rem; color: #475569; }
        input[type="text"], input[type="date"], select {
            padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 0.9rem; background: #fff;
        }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 0.88rem; }
        th, td { border: 1px solid #e2e8f0; padding: 9px 10px; text-align: left; }
        th { background: #f1f5f9; color: #334155; font-weight: 600; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: #fff; cursor: pointer; font-weight: 600; font-size: 0.88rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #198754; }
        .btn-secondary { background: #64748b; }
        .btn-dark { background: #1e293b; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.78rem; font-weight: 700; display: inline-block; }
        .st-paid { background: #dcfce7; color: #166534; }
        .st-partial { background: #fef3c7; color: #92400e; }
        .st-pending { background: #e0f2fe; color: #075985; }
        .st-failed { background: #fee2e2; color: #991b1b; }
        .alert-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 5px; margin-bottom: 16px; font-weight: 600; }
        .split-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; }
        .print-header { display: none; }

        @media print {
            body { margin: 0; background: #fff; color: #000; font-size: 10pt; }
            .no-print { display: none !important; }
            .card, .kpi-box { box-shadow: none; border: 1px solid #999; page-break-inside: avoid; }
            .print-header { display: block; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 14px; }
            th, td { border-color: #666 !important; padding: 6px 8px; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>

    <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
        <div>
            <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
            <h2 style="margin: 10px 0 2px;">School Fee Collection & Financial Reports</h2>
            <p style="color: #64748b; margin: 0;">Detailed breakdown of tuition & fee payments, balances, and payment channels</p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="fee_reports.php?<?= htmlspecialchars($export_query_string) ?>" class="btn btn-success">&#128196; Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-dark">&#128424; Print Report</button>
        </div>
    </div>

    <div class="print-header">
        <h2 style="margin: 0;">Official School Fee Collection Report</h2>
        <p style="margin: 4px 0 0;">Generated on: <?= date('M d, Y H:i') ?></p>
    </div>

    <?php if ($query_error): ?>
        <div class="alert-err"><?= htmlspecialchars($query_error) ?></div>
    <?php endif; ?>

    <!-- Filter Form -->
    <div class="card no-print">
        <form method="GET" action="fee_reports.php">
            <div class="filter-grid">
                <div class="form-group">
                    <label for="term_id">Academic Session / Term</label>
                    <select name="term_id" id="term_id">
                        <option value="0">All Terms</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $selected_term === (int)$t['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars(($t['year_name'] ?? $t['year_code'] ?? '') . ' - ' . ($t['term_name'] ?? $t['semester_code'] ?? ('Term #' . $t['id']))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="class_id">Class / Grade</label>
                    <select name="class_id" id="class_id">
                        <option value="0">All Classes</option>
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= (int)$cls['class_id'] ?>" <?= $selected_class === (int)$cls['class_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cls['class_name'] . (!empty($cls['section']) ? ' - Sec ' . $cls['section'] : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Payment Status</label>
                    <select name="status" id="status">
                        <option value="">All Statuses</option>
                        <?php foreach (['Paid', 'Partial', 'Pending', 'Failed'] as $st): ?>
                            <option value="<?= $st ?>" <?= strcasecmp($selected_status, $st) === 0 ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="method">Payment Method</label>
                    <select name="method" id="method">
                        <option value="">All Methods</option>
                        <?php foreach (['Telebirr', 'Chapa', 'Cash', 'Bank Transfer'] as $m): ?>
                            <option value="<?= $m ?>" <?= strcasecmp($selected_method, $m) === 0 ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="date_from">From Date</label>
                    <input type="date" name="date_from" id="date_from" value="<?= htmlspecialchars($date_from) ?>">
                </div>

                <div class="form-group">
                    <label for="date_to">To Date</label>
                    <input type="date" name="date_to" id="date_to" value="<?= htmlspecialchars($date_to) ?>">
                </div>

                <div class="form-group">
                    <label for="q">Student / Receipt / Ref</label>
                    <input type="text" name="q" id="q" value="<?= htmlspecialchars($search_student) ?>" placeholder="Name, code, receipt...">
                </div>

                <div class="form-group" style="flex-direction: row; gap: 6px;">
                    <button type="submit" class="btn btn-primary" style="flex: 1;">Filter</button>
                    <a href="fee_reports.php" class="btn btn-secondary">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="kpi-grid">
        <div class="kpi-box">
            <div class="kpi-label">Total Billed / Expected</div>
            <div class="kpi-value"><?= number_format($total_expected, 2) ?> ETB</div>
        </div>
        <div class="kpi-box green">
            <div class="kpi-label">Total Collected</div>
            <div class="kpi-value"><?= number_format($total_collected, 2) ?> ETB</div>
        </div>
        <div class="kpi-box amber">
            <div class="kpi-label">Outstanding Balance</div>
            <div class="kpi-value"><?= number_format($total_balance, 2) ?> ETB</div>
        </div>
        <div class="kpi-box slate">
            <div class="kpi-label">Transactions Count</div>
            <div class="kpi-value"><?= count($records) ?></div>
        </div>
    </div>

    <!-- Breakdown Summaries by Payment Method and Class -->
    <div class="split-grid">
        <div class="card">
            <h3 style="margin-top: 0;">Collection by Payment Method</h3>
            <table>
                <thead>
                    <tr>
                        <th>Payment Method</th>
                        <th class="num">Transactions</th>
                        <th class="num">Amount Collected (ETB)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($method_totals)): ?>
                        <tr><td colspan="3" style="text-align: center; color: #777;">No payment data available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($method_totals as $method_name => $mt): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($method_name) ?></strong></td>
                                <td class="num"><?= (int)$mt['count'] ?></td>
                                <td class="num"><strong><?= number_format($mt['collected'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3 style="margin-top: 0;">Summary by Class / Grade</h3>
            <table>
                <thead>
                    <tr>
                        <th>Class</th>
                        <th class="num">Expected</th>
                        <th class="num">Collected</th>
                        <th class="num">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($class_totals)): ?>
                        <tr><td colspan="4" style="text-align: center; color: #777;">No class fee data available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($class_totals as $cls_name => $ct): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($cls_name) ?></strong></td>
                                <td class="num"><?= number_format($ct['due'], 2) ?></td>
                                <td class="num"><?= number_format($ct['paid'], 2) ?></td>
                                <td class="num"><?= number_format($ct['balance'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Detailed Fee Transactions Ledger -->
    <div class="card" style="overflow-x: auto;">
        <h3 style="margin-top: 0;">Detailed Fee Payment Ledger</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Receipt No</th>
                    <th>Date</th>
                    <th>Student Code</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th>Fee Type</th>
                    <th class="num">Due (ETB)</th>
                    <th class="num">Paid (ETB)</th>
                    <th class="num">Balance (ETB)</th>
                    <th>Method</th>
                    <th>Tx Ref</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr>
                        <td colspan="13" style="text-align: center; color: #777;">No fee payment records found matching the selected filters.</td>
                    </tr>
                <?php else: ?>
                    <?php $i = 1; foreach ($records as $r):
                        $due = (float)($r['amount_due'] ?? 0);
                        $paid = (float)($r['amount_paid'] ?? 0);
                        $bal = max(0, $due - $paid);
                        $st_raw = $r['payment_status'] ?? 'Paid';
                        $st_lower = strtolower($st_raw);
                        $badge_cls = 'st-paid';
                        if ($st_lower === 'partial') $badge_cls = 'st-partial';
                        elseif ($st_lower === 'pending') $badge_cls = 'st-pending';
                        elseif ($st_lower === 'failed') $badge_cls = 'st-failed';
                    ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><code><?= htmlspecialchars($r['receipt_no'] ?? '-') ?></code></td>
                            <td><?= !empty($r['paid_at']) ? htmlspecialchars(date('M d, Y', strtotime($r['paid_at']))) : '-' ?></td>
                            <td><?= htmlspecialchars($r['student_code'] ?? '-') ?></td>
                            <td><strong><?= htmlspecialchars(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Unknown') ?></strong></td>
                            <td><?= htmlspecialchars(trim(($r['class_name'] ?? '-') . (!empty($r['section']) ? ' - Sec ' . $r['section'] : ''))) ?></td>
                            <td><?= htmlspecialchars($r['fee_type'] ?? '-') ?></td>
                            <td class="num"><?= number_format($due, 2) ?></td>
                            <td class="num"><strong><?= number_format($paid, 2) ?></strong></td>
                            <td class="num"><?= number_format($bal, 2) ?></td>
                            <td><?= htmlspecialchars($r['payment_method'] ?? '-') ?></td>
                            <td><code><?= htmlspecialchars($r['transaction_ref'] ?: '-') ?></code></td>
                            <td><span class="badge <?= $badge_cls ?>"><?= htmlspecialchars(ucfirst($st_raw)) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>