<?php
// transcript.php
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['super_admin', 'admin', 'school_principal', 'vice_principal', 'record_office', 'student', 'parent']);

$current_role = $_SESSION['role'];
$user_id      = $_SESSION['user_id'];
$student_id   = $_GET['student_id'] ?? 0;

// Automatic self-lookup for student/parent roles
if (in_array($current_role, ['student', 'parent'], true)) {
    if ($current_role === 'student') {
        $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->prepare("SELECT id FROM students WHERE parent_user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);
    }
    $res = $stmt->fetch();
    $student_id = $res['id'] ?? 0;
}

// Fetch Student Profile
$stmt = $pdo->prepare("
    SELECT s.id, s.student_code, u.first_name, u.last_name, c.class_name, c.section 
    FROM students s
    JOIN users u ON s.user_id = u.id
    JOIN classes c ON s.class_id = c.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

$structured_data = [];

if ($student) {
    // Fetch and structure marks by Year and Semester Code
    $transcript_query = "
        SELECT t.year_code, t.semester_code, m.assessment_type, m.score
        FROM marks m
        JOIN academic_terms t ON m.term_id = t.id
        WHERE m.student_id = ?
        ORDER BY t.year_code ASC, t.semester_code ASC
    ";
    $t_stmt = $pdo->prepare($transcript_query);
    $t_stmt->execute([$student_id]);
    $records = $t_stmt->fetchAll();

    foreach ($records as $rec) {
        $structured_data[$rec['year_code']][$rec['semester_code']][] = $rec;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Official Academic Transcript</title>
    <style>
        body { font-family: 'Times New Roman', Times, serif; margin: 40px; color: #000; }
        .no-print { margin-bottom: 20px; }
        .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; }
        .details { margin: 20px 0; display: flex; justify-content: space-between; font-size: 1.1rem; }
        .term-block { margin-bottom: 30px; }
        .term-title { background: #f0f0f0; padding: 6px; border-left: 4px solid #000; font-weight: bold; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 8px; text-align: left; }
        th { background: #fafafa; }
        .search-box { background: #f8f9fa; padding: 15px; border-radius: 5px; border: 1px solid #ccc; font-family: sans-serif; }
        @media print {
            .no-print { display: none; }
            body { margin: 0; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <a href="dashboard.php" style="font-family: sans-serif; text-decoration: none; font-weight: bold;">&larr; Back to Dashboard</a>
        <br><br>
        <?php if (in_array($current_role, ['super_admin', 'admin', 'school_principal', 'vice_principal', 'record_office'])): ?>
            <div class="search-box">
                <form method="GET">
                    <label>Enter Student ID: </label>
                    <input type="number" name="student_id" value="<?= htmlspecialchars($student_id) ?>" required>
                    <button type="submit">Search Transcript</button>
                </form>
            </div>
            <br>
        <?php endif; ?>
        <?php if ($student): ?>
            <button onclick="window.print()" style="padding: 10px 20px; font-size: 1rem; cursor: pointer;">Print Transcript</button>
        <?php endif; ?>
    </div>

    <?php if ($student): ?>
        <div class="header">
            <h1 style="margin: 0;">OFFICIAL ACADEMIC TRANSCRIPT</h1>
            <p style="margin: 5px 0 0 0;">Institutional Cumulative Mark Record</p>
        </div>

        <div class="details">
            <div>
                <strong>Student Name:</strong> <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?><br>
                <strong>Student Code:</strong> <?= htmlspecialchars($student['student_code']) ?>
            </div>
            <div>
                <strong>Class Assigned:</strong> <?= htmlspecialchars($student['class_name'] . ' (' . $student['section'] . ')') ?><br>
                <strong>Date Printed:</strong> <?= date('Y-m-d') ?>
            </div>
        </div>

        <?php if (empty($structured_data)): ?>
            <p><em>No academic results found for this student.</em></p>
        <?php else: ?>
            <?php foreach ($structured_data as $year_code => $semesters): ?>
                <?php foreach ($semesters as $semester_code => $marks_list): ?>
                    <div class="term-block">
                        <div class="term-title">
                            Academic Session: <?= htmlspecialchars($year_code) ?> | Semester Code: <?= htmlspecialchars($semester_code) ?>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Assessment Component</th>
                                    <th>Score Attained</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total = 0; 
                                $count = count($marks_list);
                                foreach ($marks_list as $entry): 
                                    $total += $entry['score'];
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($entry['assessment_type']) ?></td>
                                    <td><?= number_format($entry['score'], 2) ?>%</td>
                                </tr>
                                <?php endforeach; ?>
                                <tr>
                                    <td><strong>Semester Average</strong></td>
                                    <td><strong><?= $count > 0 ? number_format($total / $count, 2) : '0.00' ?>%</strong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php elseif ($student_id > 0): ?>
        <p style="color: red; font-family: sans-serif;">Student record ID #<?= htmlspecialchars($student_id) ?> was not found.</p>
    <?php endif; ?>

</body>
</html>