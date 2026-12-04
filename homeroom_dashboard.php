<?php
// homeroom_dashboard.php - Reorganized with Tabbed Navigation & Term-Specific Ranking Logic
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

// 1. Role Authorization Check: Flexible check supporting multiple role formats
$allowed_roles = ['teacher', 'department_head', 'dept_head', 'homeroom_teacher', 'head', 'school_principal', 'vice_principal', 'admin', 'super_admin'];
$user_role = $_SESSION['user']['role'] ?? ($_SESSION['user_role'] ?? $_SESSION['role'] ?? '');

$is_authorized = false;
if (function_exists('has_role')) {
    $is_authorized = has_role($allowed_roles);
} 
if (!$is_authorized && !empty($user_role)) {
    $is_authorized = in_array(strtolower($user_role), $allowed_roles, true);
}

if (!$is_authorized) {
    die("
        <div style='font-family: Arial, sans-serif; margin: 50px auto; max-width: 600px; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; color: #721c24; border-radius: 6px;'>
            <h2>Access Denied</h2>
            <p>You must be a registered teacher or Homeroom Teacher to access this portal.</p>
            <p><small>Logged in role: <strong>" . htmlspecialchars($user_role ?: 'None') . "</strong></small></p>
            <a href='dashboard.php' style='color: #721c24; font-weight: bold;'>&larr; Return to Dashboard</a>
        </div>
    ");
}

$current_user_id = $_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0);

// 2. Fetch Current Active Academic Term
$current_term = null;
try {
    $term_stmt = $pdo->query("SELECT `id` AS `term_id`, `year_code`, `semester_code`, `is_current`, `year_name`, `term_name`, `start_date`, `end_date`, `is_active`, `created_at` FROM `academic_terms` WHERE `is_current` = 1 OR `is_active` = 1 ORDER BY id DESC LIMIT 1");
    $current_term = $term_stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Fallback if query encounters an issue
}

// 3. Resolve Assigned Class using `homeroom_teachers` and `classes` tables
$assigned_class = null;

try {
    $ht_stmt = $pdo->prepare("SELECT `id`, `teacher_id`, `grade_section`, `assigned_at` FROM `homeroom_teachers` WHERE `teacher_id` = ?");
    $ht_stmt->execute([$current_user_id]);
    $homeroom_records = $ht_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($homeroom_records)) {
        foreach ($homeroom_records as $rec) {
            $g_sec = trim($rec['grade_section']);
            
            $class_stmt = $pdo->prepare("SELECT `id`, `class_name`, `section` FROM `classes` WHERE CONCAT(class_name, ' ', section) = ? OR CONCAT(class_name, ' - ', section) = ? OR class_name = ? LIMIT 1");
            $class_stmt->execute([$g_sec, $g_sec, $g_sec]);
            $found = $class_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($found) {
                $assigned_class = $found;
                break;
            }
        }
    }

    if (!$assigned_class && in_array(strtolower($user_role), ['admin', 'super_admin', 'school_principal', 'vice_principal'], true)) {
        $fallback_stmt = $pdo->query("SELECT `id`, `class_name`, `section` FROM `classes` ORDER BY id ASC LIMIT 1");
        $assigned_class = $fallback_stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    // Handle query exception gracefully
}

if (!$assigned_class) {
    die("
        <div style='font-family: Arial, sans-serif; margin: 50px auto; max-width: 600px; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; color: #721c24; border-radius: 6px;'>
            <h2>Unauthorized Access / No Class Assigned</h2>
            <p>Access restricted: You are not assigned as a Homeroom Teacher in the system to any active class roster.</p>
            <p><small>User ID: {$current_user_id} | Role: " . htmlspecialchars($user_role) . "</small></p>
            <a href='dashboard.php' style='color: #721c24; font-weight: bold;'>&larr; Return to Dashboard</a>
        </div>
    ");
}

$class_id = $assigned_class['id'];

$msg = '';
$error = '';

// 4. Attendance Action Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_attendance') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF validation failed.");
    }

    $session_type = $_POST['session_type'] ?? 'morning';
    $attendances  = $_POST['attendance'] ?? [];
    $today        = date('Y-m-d');
    $term_id      = $current_term['term_id'] ?? null;

    if (!$term_id) {
        $error = "Failed to update attendance: No active academic term found in the system.";
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO attendance (student_id, term_id, attendance_date, session, status, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status)
            ");

            foreach ($attendances as $student_id => $status) {
                $stmt->execute([(int)$student_id, $term_id, $today, $session_type, $status, $current_user_id]);
            }

            $pdo->commit();
            $msg = ucfirst($session_type) . " attendance saved for " . $today;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Failed to update attendance: " . $e->getMessage();
        }
    }
}

// 5. Conduct & Remark Action Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_conduct') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF validation failed.");
    }

    $student_id           = (int)($_POST['student_id'] ?? 0);
    $conduct_rating       = $_POST['conduct_rating'] ?? 'A';
    $behavior_notes       = trim($_POST['behavior_notes'] ?? '');
    $achievement_remark   = trim($_POST['achievement_remark'] ?? '');
    $conduct_score        = (float)($_POST['conduct_score'] ?? 0.00);
    $incident_description = trim($_POST['incident_description'] ?? '');

    if ($student_id > 0) {
        try {
            $term_check_stmt = $pdo->query("SELECT `id` AS `term_id`, `year_code`, `semester_code`, `is_current`, `year_name`, `term_name`, `start_date`, `end_date`, `is_active`, `created_at` FROM `academic_terms` WHERE `is_current` = 1 OR `is_active` = 1 ORDER BY id DESC LIMIT 1");
            $active_term_data = $term_check_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$active_term_data || empty($active_term_data['term_id'])) {
                throw new Exception("No active academic term found in academic_terms table.");
            }

            $term_id = $active_term_data['term_id'];

            $check_stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND class_id = ?");
            $check_stmt->execute([$student_id, $class_id]);
            
            if ($check_stmt->fetch()) {
                $stmt = $pdo->prepare("
                    INSERT INTO student_conduct (`id`, `term_id`, `student_id`, `conduct_rating`, `behavior_notes`, `achievement_remark`, `conduct_score`, `incident_description`, `recorded_by`, `created_at`, `updated_at`)
                    VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE 
                        `conduct_rating` = VALUES(`conduct_rating`),
                        `behavior_notes` = VALUES(`behavior_notes`),
                        `achievement_remark` = VALUES(`achievement_remark`),
                        `conduct_score` = VALUES(`conduct_score`),
                        `incident_description` = VALUES(`incident_description`),
                        `recorded_by` = VALUES(`recorded_by`),
                        `updated_at` = NOW()
                ");
                $stmt->execute([$term_id, $student_id, $conduct_rating, $behavior_notes, $achievement_remark, $conduct_score, $incident_description, $current_user_id]);
                $msg = "Behavioral notes and conduct rating updated.";
            } else {
                $error = "Invalid student selection for your class.";
            }
        } catch (Exception $e) {
            $error = "Failed to update conduct records: " . $e->getMessage();
        }
    } else {
        $error = "Failed to update conduct records: Invalid student ID.";
    }
}

// 6. Notification Dispatcher Action (Email)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_notification') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF validation failed.");
    }

    $student_id = (int)($_POST['student_id'] ?? 0);
    $channels   = $_POST['channels'] ?? [];
    $message    = trim($_POST['message'] ?? '');

    if ($student_id > 0 && !empty($message) && !empty($channels)) {
        $stmt = $pdo->prepare("
            SELECT s.*, 
                   u.first_name AS student_first_name, u.last_name AS student_last_name, u.username AS student_username,
                   p.email AS parent_email, p.first_name AS parent_first_name, p.last_name AS parent_last_name
            FROM students s
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN users p ON s.parent_user_id = p.id
            WHERE s.id = ? AND s.class_id = ?
        ");
        $stmt->execute([$student_id, $class_id]);
        $student = $stmt->fetch();

        if ($student) {
            $logs = [];
            $student_name_val = trim(($student['student_first_name'] ?? '') . ' ' . ($student['student_last_name'] ?? ''));
            if ($student_name_val === '') {
                $student_name_val = $student['student_username'] ?? ('Student #' . $student['id']);
            }

            if (in_array('email', $channels) && !empty($student['parent_email'])) {
                $headers = "From: no-reply@jucss.edu.et\r\nContent-Type: text/plain; charset=UTF-8";
                @mail($student['parent_email'], "Homeroom Notice: " . $student_name_val, $message, $headers);
                $logs[] = "Email sent to " . htmlspecialchars($student['parent_email']);
            }

            $msg = "Notifications processed: " . implode(', ', $logs);
        } else {
            $error = "Student does not belong to your assigned class.";
        }
    } else {
        $error = "Select at least one notification channel and write a message.";
    }
}

// 7. Fetch Subjects List for the school/class
try {
    $subj_stmt = $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY id ASC");
    $subjects = $subj_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $subjects = [];
}

if (empty($subjects)) {
    $subjects = [
        ['id' => 1, 'subject_code' => 'Amh', 'subject_name' => 'Amharic'],
        ['id' => 2, 'subject_code' => 'A/Oro', 'subject_name' => 'Afaan Oromoo'],
        ['id' => 3, 'subject_code' => 'Eng', 'subject_name' => 'English'],
        ['id' => 4, 'subject_code' => 'Math', 'subject_name' => 'Mathematics'],
        ['id' => 5, 'subject_code' => 'ICT', 'subject_name' => 'Information Communication Technology'],
        ['id' => 6, 'subject_code' => 'Phys', 'subject_name' => 'Physics'],
        ['id' => 7, 'subject_code' => 'Chem', 'subject_name' => 'Chemistry'],
        ['id' => 8, 'subject_code' => 'Bio', 'subject_name' => 'Biology'],
        ['id' => 9, 'subject_code' => 'Agr', 'subject_name' => 'Agriculture'],
        ['id' => 10, 'subject_code' => 'Care', 'subject_name' => 'Career']
    ];
}

// 8. Fetch Promotion Policy for the Assigned Class
$active_term_id = $current_term['term_id'] ?? 0;
$policy_stmt = $pdo->prepare("SELECT * FROM promotion_policy WHERE class_name = ? OR id = ? LIMIT 1");
$policy_stmt->execute([$assigned_class['class_name'], $class_id]);
$policy = $policy_stmt->fetch(PDO::FETCH_ASSOC);

// 9. Fetch Students and Compute Official Class Roster Data joined with marks and academic_terms
$students_stmt = $pdo->prepare("
    SELECT s.id AS student_id, s.roll_number, s.student_code, s.gender, s.class_id,
           u.first_name AS student_first_name, u.last_name AS student_last_name, u.username AS student_username, u.email AS student_email,
           p.first_name AS parent_first_name, p.last_name AS parent_last_name, p.email AS parent_email,
           am.status AS morning_status,
           aa.status AS afternoon_status
    FROM students s
    LEFT JOIN users u ON s.user_id = u.id
    LEFT JOIN users p ON s.parent_user_id = p.id
    LEFT JOIN attendance am ON s.id = am.student_id AND am.attendance_date = CURRENT_DATE() AND am.session = 'morning'
    LEFT JOIN attendance aa ON s.id = aa.student_id AND aa.attendance_date = CURRENT_DATE() AND aa.session = 'afternoon'
    WHERE s.class_id = ?
    ORDER BY s.roll_number ASC
");
$students_stmt->execute([$class_id]);
$raw_students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

$roster = [];
foreach ($raw_students as $s) {
    $student_id = $s['student_id'];
    $student_name = trim(($s['student_first_name'] ?? '') . ' ' . ($s['student_last_name'] ?? ''));
    if ($student_name === '') {
        $student_name = $s['student_username'] ?? ('Student #' . $student_id);
    }

    $age = '-';
    $sem1_scores = [];
    $sem2_scores = [];

    // Fetch marks joined with academic_terms table
    try {
        $m_stmt = $pdo->prepare("
            SELECT m.subject_id, m.score, t.id AS term_id, t.year_code, t.semester_code, t.term_name 
            FROM marks m 
            JOIN academic_terms t ON m.term_id = t.id 
            WHERE m.student_id = ?
        ");
        $m_stmt->execute([$student_id]);
        $all_marks = $m_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($all_marks as $m) {
            $s_id = $m['subject_id'];
            $score = (float)$m['score'];
            $sem = strtolower($m['semester_code'] ?? $m['term_name']);
            if (strpos($sem, '1') !== false || strpos($sem, 'first') !== false) {
                $sem1_scores[$s_id] = $score;
            } else {
                $sem2_scores[$s_id] = $score;
            }
        }
    } catch (Exception $e) {
        // Fallback if schema differs
    }

    // Fetch term-specific conduct ratings from student_conduct and academic_terms
    $sem1_conduct = 'A';
    $sem2_conduct = 'A';
    $latest_behavior_notes = '';
    $latest_achievement_remark = '';
    $latest_conduct_score = 0.00;
    $latest_incident_description = '';

    try {
        $conduct_stmt = $pdo->prepare("
            SELECT sc.conduct_rating, sc.behavior_notes, sc.achievement_remark, sc.conduct_score, sc.incident_description, t.semester_code, t.term_name 
            FROM student_conduct sc 
            JOIN academic_terms t ON sc.term_id = t.id 
            WHERE sc.student_id = ?
        ");
        $conduct_stmt->execute([$student_id]);
        $all_conducts = $conduct_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($all_conducts as $c) {
            $sem = strtolower($c['semester_code'] ?? $c['term_name']);
            if (strpos($sem, '1') !== false || strpos($sem, 'first') !== false) {
                $sem1_conduct = $c['conduct_rating'];
            } elseif (strpos($sem, '2') !== false || strpos($sem, 'second') !== false) {
                $sem2_conduct = $c['conduct_rating'];
            }
            $latest_behavior_notes = $c['behavior_notes'] ?? '';
            $latest_achievement_remark = $c['achievement_remark'] ?? '';
            $latest_conduct_score = $c['conduct_score'] ?? 0.00;
            $latest_incident_description = $c['incident_description'] ?? '';
        }
    } catch (Exception $e) {
        // Fallback
    }

    // Fetch term-specific absences from attendance and academic_terms
    $sem1_absent = 0;
    $sem2_absent = 0;

    try {
        $abs_stmt = $pdo->prepare("
            SELECT COUNT(*) as absent_count, t.semester_code, t.term_name 
            FROM attendance a 
            JOIN academic_terms t ON a.term_id = t.id 
            WHERE a.student_id = ? AND a.status = 'Absent'
            GROUP BY t.id, t.semester_code, t.term_name
        ");
        $abs_stmt->execute([$student_id]);
        $all_absences = $abs_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($all_absences as $ab) {
            $sem = strtolower($ab['semester_code'] ?? $ab['term_name']);
            $count = (int)$ab['absent_count'];
            
            if (strpos($sem, '1') !== false || strpos($sem, 'first') !== false) {
                $sem1_absent += $count;
            } elseif (strpos($sem, '2') !== false || strpos($sem, 'second') !== false) {
                $sem2_absent += $count;
            }
        }
    } catch (Exception $e) {
        // Fallback if query fails
    }

    $ave_scores = [];
    $sem1_total = 0;
    $sem2_total = 0;
    $ave_total = 0;

    $subject_count = count($subjects);

    foreach ($subjects as $subj) {
        $sub_id = $subj['id'];
        $s1 = $sem1_scores[$sub_id] ?? null;
        $s2 = $sem2_scores[$sub_id] ?? null;

        if ($s1 !== null) $sem1_total += $s1;
        if ($s2 !== null) $sem2_total += $s2;

        if ($s1 !== null && $s2 !== null) {
            $ave_scores[$sub_id] = round(($s1 + $s2) / 2, 1);
            $ave_total += $ave_scores[$sub_id];
        } elseif ($s1 !== null) {
            $ave_scores[$sub_id] = $s1;
            $ave_total += $s1;
        } elseif ($s2 !== null) {
            $ave_scores[$sub_id] = $s2;
            $ave_total += $s2;
        }
    }

    $sem1_avg = $subject_count > 0 ? round($sem1_total / $subject_count, 1) : 0;
    $sem2_avg = $subject_count > 0 ? round($sem2_total / $subject_count, 1) : 0;
    $overall_avg = $subject_count > 0 ? round($ave_total / $subject_count, 1) : 0;

    // Promotion Policy Evaluation Logic based on promotion_policy table
    $remark = 'INCOMPLETE';
    $min_passing = 50;
    $failed_subjects = 0;
    $all_results_recorded = true;

    foreach ($subjects as $subj) {
        $sub_id = $subj['id'];
        $s1 = $sem1_scores[$sub_id] ?? null;
        $s2 = $sem2_scores[$sub_id] ?? null;

        if ($s1 === null || $s2 === null) {
            $all_results_recorded = false;
        }
    }

    foreach ($ave_scores as $score) {
        if (is_numeric($score) && $score < $min_passing) {
            $failed_subjects++;
        }
    }

    if ($policy) {
        $no_subject_allowed = (int)($policy['no_subject'] ?? 0);
        $limit_1 = (float)($policy['1_subject'] ?? 0);
        $limit_2 = (float)($policy['2_subject'] ?? 0);
        $limit_3 = (float)($policy['3_subject'] ?? 0);

        if ($failed_subjects <= $no_subject_allowed) {
            $remark = 'Promoted';
        } elseif ($failed_subjects == 1 && $overall_avg >= $limit_1) {
            $remark = 'Promoted';
        } elseif ($failed_subjects == 2 && $overall_avg >= $limit_2) {
            $remark = 'Promoted';
        } elseif ($failed_subjects == 3 && $overall_avg >= $limit_3) {
            $remark = 'Promoted';
        } else {
            $remark = 'Detained';
        }
    } else {
        if ($all_results_recorded) {
            $remark = 'Completed';
        } else {
            $remark = 'INCOMPLETE/WITHDROW';
        }

    }

    $roster[] = [
        'student_id'           => $student_id,
        'student_code'         => $s['student_code'] ?? ('12A' . str_pad($s['roll_number'], 3, '0', STR_PAD_LEFT)),
        'student_roll_number'  => $s['roll_number'] ?? '-',
        'student_fullName'     => $student_name,
        'gender'               => $s['gender'] ?? '-',
        'age'                  => $age,
        'grade'                => $assigned_class['class_name'],
        'section'              => $assigned_class['section'],
        'class_id'             => $s['class_id'],
        'sem1_scores'          => $sem1_scores,
        'sem2_scores'          => $sem2_scores,
        'ave_scores'           => $ave_scores,
        'sem1_total'           => $sem1_total,
        'sem2_total'           => $sem2_total,
        'ave_total'            => $ave_total,
        'sem1_avg'             => $sem1_avg,
        'sem2_avg'             => $sem2_avg,
        'overall_avg'          => $overall_avg,
        'sem1_rank'            => '-',
        'sem2_rank'            => '-',
        'overall_rank'         => '-',
        'sem1_absent'          => $sem1_absent,
        'sem2_absent'          => $sem2_absent,
        'Remark'               => $remark,
        'parent_email'         => $s['parent_email'] ?? '',
        'sem1_conduct'         => $sem1_conduct,
        'sem2_conduct'         => $sem2_conduct,
        'behavior_notes'       => $latest_behavior_notes,
        'achievement_remark'   => $latest_achievement_remark,
        'conduct_score'        => $latest_conduct_score,
        'incident_description' => $latest_incident_description,
        'morning_status'       => $s['morning_status'] ?? 'Pending',
        'afternoon_status'     => $s['afternoon_status'] ?? 'Pending'
    ];
}

// Calculate Term-Specific Ranks (Sem 1, Sem 2, and Overall Ranks) from Marks and Academic Terms Data
usort($roster, function($a, $b) {
    return $b['sem1_avg'] <=> $a['sem1_avg'];
});
$r1 = 1;
foreach ($roster as &$student_ref) {
    if ($student_ref['sem1_total'] > 0) {
        $student_ref['sem1_rank'] = $r1++;
    }
}
unset($student_ref);

usort($roster, function($a, $b) {
    return $b['sem2_avg'] <=> $a['sem2_avg'];
});
$r2 = 1;
foreach ($roster as &$student_ref) {
    if ($student_ref['sem2_total'] > 0) {
        $student_ref['sem2_rank'] = $r2++;
    }
}
unset($student_ref);

usort($roster, function($a, $b) {
    return $b['overall_avg'] <=> $a['overall_avg'];
});
$r_overall = 1;
foreach ($roster as &$student_ref) {
    if ($student_ref['ave_total'] > 0) {
        $student_ref['overall_rank'] = $r_overall++;
    }
}
unset($student_ref);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JIMMA UNIVERSITY COMMUNITY SECONDARY SCHOOL - Homeroom Workspace</title>
    
    <!-- DataTables CSS & Buttons CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">

    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 20px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; overflow-x: auto; }
        
        /* Official Roster Table Styling */
        .roster-container { width: 100%; overflow-x: auto; background: white; border: 1px solid #ccc; padding: 10px; }
        .roster-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; text-align: center; }
        .roster-table th, .roster-table td { border: 1px solid #bbb; padding: 6px 4px; vertical-align: middle; }
        .roster-table th { background: #00b050; color: white; font-weight: bold; font-size: 0.85rem; }
        .roster-table td.student-name { text-align: left; padding-left: 8px; font-weight: 500; }
        .roster-table tr:nth-child(even) { background: #fdfdfd; }
        
        .score-fail { color: red; font-weight: bold; }
        
        .header-title { text-align: center; font-weight: bold; font-size: 1.1rem; margin-bottom: 5px; color: #000; }
        .header-subtitle { text-align: center; font-weight: bold; font-size: 1rem; margin-bottom: 15px; color: #000; }

        .btn { padding: 6px 12px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.8rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .btn-warning { background: #ff9800; }
        .btn-sm { padding: 3px 6px; font-size: 0.75rem; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 1000; }
        .modal-content { background: white; padding: 25px; border-radius: 8px; width: 480px; max-width: 90%; }
        select, textarea, input[type="number"], input[type="text"] { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; margin-top: 5px; margin-bottom: 10px; }
        
        /* Tab Navigation Styling */
        .nav-tabs { display: flex; gap: 8px; border-bottom: 1px solid #dee2e6; margin-bottom: 20px; padding-bottom: 0; }
        .tab-btn { background: #e9ecef; border: 1px solid #ced4da; border-bottom: none; padding: 10px 18px; border-top-left-radius: 6px; border-top-right-radius: 6px; cursor: pointer; font-weight: 600; color: #495057; font-size: 0.95rem; text-decoration: none; display: inline-block; }
        .tab-btn.active { background: #0066cc; color: white; border-color: #0066cc; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        /* Session Header Styling */
        .session-header-box { background: #fff; border: 1px solid #dee2e6; border-radius: 6px; padding: 15px 20px; margin-bottom: 20px; display: flex; align-items: center; gap: 15px; }
        .session-header-box label { font-weight: bold; color: #333; margin: 0; }
        .session-header-box select { max-width: 280px; margin: 0; display: inline-block; }

        /* DataTable Customizations */
        .dt-buttons { margin-bottom: 10px; }
        .dt-button { background: #0066cc !important; color: white !important; border: none !important; border-radius: 4px !important; padding: 5px 10px !important; font-weight: bold !important; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 10px; margin-bottom: 15px; color: #212529;">Homeroom Workspace & Management</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Academic Session Banner -->
    <div class="session-header-box">
        <label>Academic Session:</label>
        <select disabled>
            <option>Year: <?= htmlspecialchars($current_term['year_name'] ?? '2019E.c.') ?> | Term: <?= htmlspecialchars($current_term['term_name'] ?? 'Semester 1') ?></option>
        </select>
        <span style="font-size: 0.85rem; color: #6c757d; margin-left: auto;">Assigned Class: <strong><?= htmlspecialchars($assigned_class['class_name'] . ' ' . $assigned_class['section']) ?></strong></span>
    </div>

    <!-- Tabbed Navigation Bar -->
    <div class="nav-tabs">
        <button type="button" class="tab-btn active" onclick="switchTab('roster', event)">Official Results Roster</button>
        <button type="button" class="tab-btn" onclick="switchTab('attendance', event)">Daily Attendance Tracker</button>
        <button type="button" class="tab-btn" onclick="switchTab('conduct', event)">Student Conduct & Remarks</button>
        <button type="button" class="tab-btn" onclick="switchTab('notifications', event)">Parent Notification Dispatcher</button>
    </div>

    <!-- TAB 1: Official Class Roster & Results Record View -->
    <div id="tab-roster" class="tab-content active">
        <div class="card" style="border-top: 3px solid #0066cc;">
            <div class="header-title">JIMMA UNIVERSITY COMMUNITY SECONDARY SCHOOL STUDENTS' RESULTS RECORD (ROSTER) FOR <?= htmlspecialchars($assigned_class['class_name'] . ' ' . $assigned_class['section']) ?></div>
            <div class="header-subtitle">ACADEMIC YEAR <?= htmlspecialchars($current_term['year_name'] ?? '2018 E.C') ?></div>

            <div class="roster-container">
                <table id="rosterTable" class="roster-table display nowrap" style="width:100%">
                    <thead>
                        <tr>
                            <th rowspan="2">Student ID</th>
                            <th rowspan="2">Student Name</th>
                            <th rowspan="2">Sex</th>
                            <th rowspan="2">Age</th>
                            <th rowspan="2">Grade</th>
                            <th rowspan="2">Sect</th>
                            <th rowspan="2">Sem</th>
                            <?php foreach ($subjects as $subj): ?>
                                <th><?= htmlspecialchars($subj['subject_name']) ?></th>
                            <?php endforeach; ?>
                            <th rowspan="2">Sum</th>
                            <th rowspan="2">Ave</th>
                            <th rowspan="2">Rank</th>
                            <th rowspan="2">Conduct</th>
                            <th rowspan="2">Absent</th>
                            <th rowspan="2">Remark</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($roster)): ?>
                            <tr><td colspan="<?= 14 + count($subjects) ?>" style="text-align: center; padding: 20px;">No students registered in this class roster.</td></tr>
                        <?php else: ?>
                            <?php foreach ($roster as $s): ?>
                                <!-- Semester 1 Row -->
                                <tr>
                                    <td rowspan="3"><strong><?= htmlspecialchars($s['student_code']) ?></strong></td>
                                    <td rowspan="3" class="student-name"><strong><?= htmlspecialchars($s['student_fullName']) ?></strong></td>
                                    <td rowspan="3"><?= htmlspecialchars($s['gender']) ?></td>
                                    <td rowspan="3"><?= htmlspecialchars($s['age']) ?></td>
                                    <td rowspan="3"><?= htmlspecialchars($s['grade']) ?></td>
                                    <td rowspan="3"><?= htmlspecialchars($s['section']) ?></td>
                                    <td>1St</td>
                                    <?php foreach ($subjects as $subj): 
                                        $score = $s['sem1_scores'][$subj['id']] ?? '-';
                                        $is_fail = is_numeric($score) && $score < 50;
                                    ?>
                                        <td class="<?= $is_fail ? 'score-fail' : '' ?>"><?= htmlspecialchars($score) ?></td>
                                    <?php endforeach; ?>
                                    <td><strong><?= htmlspecialchars($s['sem1_total']) ?></strong></td>
                                    <td><?= htmlspecialchars($s['sem1_avg']) ?></td>
                                    <td><?= htmlspecialchars($s['sem1_rank']) ?></td>
                                    <td><strong><?= htmlspecialchars($s['sem1_conduct']) ?></strong></td>
                                    <td><span style="color: <?= $s['sem1_absent'] > 3 ? 'red' : 'inherit'; ?>; font-weight: bold;"><?= htmlspecialchars(round($s['sem1_absent'] / 2)) ?></span></td>
                                    <td rowspan="3"><strong><?= htmlspecialchars($s['Remark']) ?></strong></td>
                                </tr>
                                <!-- Semester 2 Row -->
                                <tr>
                                    <td>2nd</td>
                                    <?php foreach ($subjects as $subj): 
                                        $score = $s['sem2_scores'][$subj['id']] ?? '-';
                                        $is_fail = is_numeric($score) && $score < 50;
                                    ?>
                                        <td class="<?= $is_fail ? 'score-fail' : '' ?>"><?= htmlspecialchars($score) ?></td>
                                    <?php endforeach; ?>
                                    <td><strong><?= htmlspecialchars($s['sem2_total']) ?></strong></td>
                                    <td><?= htmlspecialchars($s['sem2_avg']) ?></td>
                                    <td><?= htmlspecialchars($s['sem2_rank']) ?></td>
                                    <td><strong><?= htmlspecialchars($s['sem2_conduct']) ?></strong></td>
                                    <td><span style="color: <?= $s['sem2_absent'] > 3 ? 'red' : 'inherit'; ?>; font-weight: bold;"><?= htmlspecialchars(round($s['sem2_absent'] / 2)) ?></span></td>
                                </tr>
                                <!-- Average Row -->
                                <tr style="background: #f1f5f9; font-weight: bold;">
                                    <td>Ave</td>
                                    <?php foreach ($subjects as $subj): 
                                        $score = $s['ave_scores'][$subj['id']] ?? '-';
                                        $is_fail = is_numeric($score) && $score < 50;
                                    ?>
                                        <td class="<?= $is_fail ? 'score-fail' : '' ?>"><?= htmlspecialchars($score) ?></td>
                                    <?php endforeach; ?>
                                    <td><?= htmlspecialchars($s['ave_total']) ?></td>
                                    <td><?= htmlspecialchars($s['overall_avg']) ?></td>
                                    <td><?= htmlspecialchars($s['overall_rank']) ?></td>
                                    <td>-</td>
                                    <td>-</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
                 
    <!-- TAB 2: Attendance Tracking Card -->
    <div id="tab-attendance" class="tab-content">
        <div class="card" style="border-top: 3px solid #0066cc;">
            <h3>Daily Attendance Tracker (<?= date('Y-m-d') ?>)</h3>
            <form method="POST" action="homeroom_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="save_attendance">
                
                <div style="margin-bottom: 15px; max-width: 250px;">
                    <label><strong>Select Session:</strong></label>
                    <select name="session_type" style="margin-top: 5px;">
                        <option value="morning">Morning Session</option>
                        <option value="afternoon">Afternoon Session</option>
                    </select>
                </div>

                <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
                    <thead>
                        <tr style="background: #0066cc; color: white;">
                            <th style="padding: 8px; border: 1px solid #ddd;">Roll #</th>
                            <th style="padding: 8px; border: 1px solid #ddd;">Student Name</th>
                            <th style="padding: 8px; border: 1px solid #ddd;">Morning Status</th>
                            <th style="padding: 8px; border: 1px solid #ddd;">Afternoon Status</th>
                            <th style="padding: 8px; border: 1px solid #ddd;">Set Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roster as $s): ?>
                        <tr>
                            <td style="padding: 8px; border: 1px solid #ddd;"><?= htmlspecialchars($s['student_roll_number']) ?></td>
                            <td style="padding: 8px; border: 1px solid #ddd;"><strong><?= htmlspecialchars($s['student_fullName']) ?></strong></td>
                            <td style="padding: 8px; border: 1px solid #ddd;"><code><?= htmlspecialchars($s['morning_status']) ?></code></td>
                            <td style="padding: 8px; border: 1px solid #ddd;"><code><?= htmlspecialchars($s['afternoon_status']) ?></code></td>
                            <td style="padding: 8px; border: 1px solid #ddd;">
                                <select name="attendance[<?= $s['student_id'] ?>]" style="width: auto; margin: 0;">
                                    <option value="Present" <?= ($s['morning_status'] === 'Present') ? 'selected' : '' ?>>Present</option>
                                    <option value="Absent" <?= ($s['morning_status'] === 'Absent') ? 'selected' : '' ?>>Absent</option>
                                    <option value="Late" <?= ($s['morning_status'] === 'Late') ? 'selected' : '' ?>>Late</option>
                                    <option value="Excused" <?= ($s['morning_status'] === 'Excused') ? 'selected' : '' ?>>Excused</option>
                                </select>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="margin-top: 15px;">
                    <button type="submit" class="btn btn-primary">Save Attendance</button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB 3: Student Conduct & Behavioral Remarks Card -->
    <div id="tab-conduct" class="tab-content">
        <div class="card" style="border-top: 3px solid #28a745;">
            <h3>Student Conduct & Behavioral Remarks</h3>
            <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
                <thead>
                    <tr style="background: #28a745; color: white;">
                        <th style="padding: 8px; border: 1px solid #ddd;">Roll #</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Student Name</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Sem 1 Conduct</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Sem 2 Conduct</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Conduct Score</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Behavior Notes</th>
                        <th style="padding: 8px; border: 1px solid #ddd;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roster as $s): ?>
                    <tr>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;"><?= htmlspecialchars($s['student_roll_number']) ?></td>
                        <td style="padding: 8px; border: 1px solid #ddd;"><strong><?= htmlspecialchars($s['student_fullName']) ?></strong></td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;"><code><?= htmlspecialchars($s['sem1_conduct']) ?></code></td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;"><code><?= htmlspecialchars($s['sem2_conduct']) ?></code></td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;"><?= htmlspecialchars($s['conduct_score']) ?></td>
                        <td style="padding: 8px; border: 1px solid #ddd;"><?= htmlspecialchars($s['behavior_notes'] ?: '-') ?></td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;">
                            <button type="button" class="btn btn-sm btn-success" onclick="openConductModal(<?= $s['student_id'] ?>, '<?= htmlspecialchars($s['student_fullName'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['sem1_conduct'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['conduct_score'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['behavior_notes'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['achievement_remark'], ENT_QUOTES) ?>', '<?= htmlspecialchars($s['incident_description'], ENT_QUOTES) ?>')">Edit Conduct</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Conduct Edit Modal -->
    <div id="conductModal" class="modal">
        <div class="modal-content">
            <h3 id="modalStudentTitle" style="margin-top: 0;">Update Student Conduct</h3>
            <form method="POST" action="homeroom_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="save_conduct">
                <input type="hidden" name="student_id" id="modal_student_id">

                <label><strong>Conduct Rating:</strong></label>
                <select name="conduct_rating" id="modal_conduct_rating">
                    <option value="A">A - Excellent</option>
                    <option value="B">B - Very Good</option>
                    <option value="C">C - Satisfactory</option>
                    <option value="D">D - Needs Improvement</option>
                    <option value="F">F - Unsatisfactory</option>
                </select>

                <label><strong>Conduct Score (e.g., 0-100):</strong></label>
                <input type="number" step="0.01" name="conduct_score" id="modal_conduct_score" min="0" max="100">

                <label><strong>Behavior Notes:</strong></label>
                <textarea name="behavior_notes" id="modal_behavior_notes" rows="3"></textarea>

                <label><strong>Achievement Remark:</strong></label>
                <input type="text" name="achievement_remark" id="modal_achievement_remark">

                <label><strong>Incident Description (if any):</strong></label>
                <textarea name="incident_description" id="modal_incident_description" rows="2"></textarea>

                <div style="text-align: right; margin-top: 15px;">
                    <button type="button" class="btn" style="background: #6c757d;" onclick="closeConductModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB 4: Notification Dispatcher Card -->
    <div id="tab-notifications" class="tab-content">
        <div class="card" style="border-top: 3px solid #ff9800;">
            <h3>Parent Notification Dispatcher</h3>
            <form method="POST" action="homeroom_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="send_notification">

                <div style="margin-bottom: 10px;">
                    <label><strong>Select Student:</strong></label>
                    <select name="student_id" required>
                        <option value="">-- Choose Student --</option>
                        <?php foreach ($roster as $s): ?>
                            <option value="<?= $s['student_id'] ?>"><?= htmlspecialchars($s['student_fullName']) ?> (Roll: <?= htmlspecialchars($s['student_roll_number']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 10px;">
                    <label><strong>Notification Channels:</strong></label><br>
                    <label><input type="checkbox" name="channels[]" value="email" checked> Parent Email</label>
                </div>

                <div style="margin-bottom: 10px;">
                    <label><strong>Message:</strong></label>
                    <textarea name="message" rows="4" placeholder="Write message to parent regarding academic performance or attendance..." required></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Send Notification</button>
            </form>
        </div>
    </div>

    <!-- jQuery & DataTables JS -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

    <script>
        $(document).ready(function() {
            $('#rosterTable').DataTable({
                dom: 'Bfrtip',
                buttons: [
                    'copy', 'csv', 'excel', 'pdf', 'print'
                ],
                scrollX: true,
                pageLength: 25,
                language: {
                    search: "Filter records:"
                }
            });
        });

        function switchTab(tabId, evt) {
            $('.tab-content').removeClass('active');
            $('.tab-btn').removeClass('active');
            $('#tab-' + tabId).addClass('active');
            $(evt.currentTarget).addClass('active');
        }

        function openConductModal(studentId, studentName, rating, score, notes, achievement, incident) {
            document.getElementById('modal_student_id').value = studentId;
            document.getElementById('modalStudentTitle').innerText = 'Update Conduct: ' + studentName;
            document.getElementById('modal_conduct_rating').value = rating || 'A';
            document.getElementById('modal_conduct_score').value = score || 0;
            document.getElementById('modal_behavior_notes').value = notes || '';
            document.getElementById('modal_achievement_remark').value = achievement || '';
            document.getElementById('modal_incident_description').value = incident || '';
            document.getElementById('conductModal').style.display = 'flex';
        }

        function closeConductModal() {
            document.getElementById('conductModal').style.display = 'none';
        }
    </script>
</body>
</html>