-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 04:05 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `jucs_school_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `academic_terms`
--

CREATE TABLE `academic_terms` (
  `id` int(11) NOT NULL,
  `year_code` varchar(20) NOT NULL,
  `semester_code` varchar(10) NOT NULL,
  `is_current` tinyint(1) DEFAULT 0,
  `year_name` varchar(50) NOT NULL,
  `term_name` varchar(50) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `result_start_date` date DEFAULT NULL,
  `result_end_date` date DEFAULT NULL,
  `results_active` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `academic_terms`
--

INSERT INTO `academic_terms` (`id`, `year_code`, `semester_code`, `is_current`, `year_name`, `term_name`, `start_date`, `end_date`, `is_active`, `created_at`, `result_start_date`, `result_end_date`, `results_active`) VALUES
(1, '2019', '1st', 1, '2019E.c.', 'Semester 1', '2019-01-01', '2019-10-30', 1, '2026-09-09 16:43:39', NULL, NULL, 0),
(2, '2019', '2st', 1, '2019E.c.', 'Semester 2', '2019-01-06', '2019-10-30', 1, '2026-09-13 07:56:48', NULL, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `session` varchar(20) DEFAULT 'morning',
  `status` enum('Present','Absent','Late','Excused') NOT NULL,
  `recorded_by` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `student_id`, `term_id`, `attendance_date`, `session`, `status`, `recorded_by`) VALUES
(8, 2, 1, '2026-09-11', 'morning', 'Present', 4),
(9, 1, 1, '2026-09-11', 'morning', 'Absent', 4);

-- --------------------------------------------------------

--
-- Table structure for table `attendance_subject`
--

CREATE TABLE `attendance_subject` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `Period` varchar(50) NOT NULL,
  `status` varchar(20) NOT NULL,
  `recorded_by` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance_subject`
--

INSERT INTO `attendance_subject` (`id`, `student_id`, `class_id`, `term_id`, `teacher_id`, `attendance_date`, `Period`, `status`, `recorded_by`) VALUES
(23, 1, 1, 1, 4, '2026-09-11', '1', 'present', 4),
(24, 2, 1, 1, 4, '2026-09-11', '1', 'absent', 4),
(35, 1, 1, 1, 4, '2026-09-11', '2', 'present', 4),
(36, 2, 1, 1, 4, '2026-09-11', '2', 'present', 4);

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(10) NOT NULL,
  `homeroom_teacher_id` int(11) DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `classes`
--

INSERT INTO `classes` (`id`, `class_name`, `section`, `homeroom_teacher_id`, `teacher_id`) VALUES
(1, 'Grade 9', 'A', NULL, NULL),
(2, 'Grade 9', 'B', NULL, NULL),
(4, 'Grade 9', 'C', NULL, NULL),
(5, 'Grade 9', 'D', NULL, NULL),
(6, 'Grade 10', 'A', NULL, NULL),
(7, 'Grade 10', 'B', NULL, NULL),
(8, 'Grade 10', 'C', NULL, NULL),
(9, 'Grade 11', 'A', NULL, NULL),
(10, 'Grade 11', 'B', NULL, NULL),
(12, 'Grade 12', 'A', NULL, NULL),
(13, 'Grade 12', 'B', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `club_attendance`
--

CREATE TABLE `club_attendance` (
  `id` int(10) UNSIGNED NOT NULL,
  `club_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `member_role` enum('teacher','student') NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Late','Excused') NOT NULL DEFAULT 'Present',
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `club_final_reports`
--

CREATE TABLE `club_final_reports` (
  `id` int(10) UNSIGNED NOT NULL,
  `club_id` int(10) UNSIGNED NOT NULL,
  `prepared_by` int(10) UNSIGNED NOT NULL,
  `report_title` varchar(200) NOT NULL,
  `summary` longtext NOT NULL,
  `highlights` text DEFAULT NULL,
  `challenges` text DEFAULT NULL,
  `status` enum('Draft','Submitted to School') NOT NULL DEFAULT 'Submitted to School',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `club_leaders`
--

CREATE TABLE `club_leaders` (
  `id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `club_name` varchar(150) NOT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `club_leaders`
--

INSERT INTO `club_leaders` (`id`, `teacher_id`, `club_name`, `assigned_at`) VALUES
(1, 4, 'Science and Creativity Club', '2026-11-24 20:03:12');

-- --------------------------------------------------------

--
-- Table structure for table `club_members`
--

CREATE TABLE `club_members` (
  `id` int(10) UNSIGNED NOT NULL,
  `club_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `member_role` enum('leader','teacher','student') NOT NULL DEFAULT 'student',
  `joined_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `club_members`
--

INSERT INTO `club_members` (`id`, `club_id`, `user_id`, `member_role`, `joined_at`) VALUES
(1, 1, 34, 'student', '2026-11-24 20:27:10');

-- --------------------------------------------------------

--
-- Table structure for table `club_submissions`
--

CREATE TABLE `club_submissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `club_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `author_role` varchar(30) NOT NULL,
  `submission_type` enum('report','project') NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `culbe`
--

CREATE TABLE `culbe` (
  `id` int(10) NOT NULL,
  `clube_name` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `culbe`
--

INSERT INTO `culbe` (`id`, `clube_name`) VALUES
(1, 'Science and Creativity Club'),
(2, 'Sport Clube'),
(3, 'Mini-media');

-- --------------------------------------------------------

--
-- Table structure for table `department_heads`
--

CREATE TABLE `department_heads` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `department_heads`
--

INSERT INTO `department_heads` (`id`, `teacher_id`, `department_name`, `assigned_at`) VALUES
(1, 4, 'Physics', '2026-09-11 09:21:50'),
(2, 32, 'English', '2026-09-11 14:02:42');

-- --------------------------------------------------------

--
-- Table structure for table `fees`
--

CREATE TABLE `fees` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `amount_due` decimal(10,2) NOT NULL,
  `amount_paid` decimal(10,2) DEFAULT 0.00,
  `status` enum('Pending','Partial','Paid') DEFAULT 'Pending',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_categories`
--

CREATE TABLE `fee_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `category_name` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_payments`
--

CREATE TABLE `fee_payments` (
  `id` int(10) UNSIGNED NOT NULL,
  `receipt_no` varchar(60) DEFAULT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `term_id` int(10) UNSIGNED DEFAULT NULL,
  `fee_category_id` int(10) UNSIGNED DEFAULT NULL,
  `fee_type` varchar(120) NOT NULL DEFAULT 'Tuition Fee',
  `amount_due` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(50) NOT NULL DEFAULT 'Cash',
  `transaction_ref` varchar(120) DEFAULT NULL,
  `payment_status` enum('Paid','Partial','Pending','Failed') NOT NULL DEFAULT 'Paid',
  `paid_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by` int(10) UNSIGNED DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `homeroom_teachers`
--

CREATE TABLE `homeroom_teachers` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `grade_section` varchar(50) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `homeroom_teachers`
--

INSERT INTO `homeroom_teachers` (`id`, `teacher_id`, `grade_section`, `assigned_at`) VALUES
(1, 4, 'Grade 9 - A', '2026-09-11 09:22:21'),
(3, 32, 'Grade -9B', '2026-09-11 11:58:46');

-- --------------------------------------------------------

--
-- Table structure for table `marks`
--

CREATE TABLE `marks` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `assessment_type` varchar(50) NOT NULL,
  `score` decimal(5,2) NOT NULL,
  `max_score` decimal(5,2) DEFAULT 100.00,
  `teacher_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `result_start_date` date DEFAULT NULL,
  `result_end_date` date DEFAULT NULL,
  `results_active` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `marks`
--

INSERT INTO `marks` (`id`, `student_id`, `subject_id`, `term_id`, `assessment_type`, `score`, `max_score`, `teacher_id`, `created_at`, `result_start_date`, `result_end_date`, `results_active`) VALUES
(30, 2, 1, 2, 'Test1', 8.00, 10.00, 4, '2026-11-24 19:05:20', NULL, NULL, 1),
(31, 1, 1, 2, 'quze1', 10.00, 10.00, 4, '2026-11-24 19:06:39', NULL, NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `mark_edit_requests`
--

CREATE TABLE `mark_edit_requests` (
  `id` int(11) NOT NULL,
  `mark_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `old_score` decimal(6,2) DEFAULT NULL,
  `new_score` decimal(6,2) NOT NULL DEFAULT 0.00,
  `reason` text DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `term_id` int(11) NOT NULL,
  `assessment_type` varchar(100) NOT NULL,
  `score` decimal(5,2) NOT NULL,
  `max_score` decimal(5,2) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `action_type` enum('create','update','delete') NOT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `principal_approval` enum('pending','approved','rejected') DEFAULT 'pending',
  `vice_principal_approval` enum('pending','approved','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mark_edit_requests`
--

INSERT INTO `mark_edit_requests` (`id`, `mark_id`, `student_id`, `subject_id`, `teacher_id`, `old_score`, `new_score`, `reason`, `review_note`, `reviewed_by`, `reviewed_at`, `term_id`, `assessment_type`, `score`, `max_score`, `requested_by`, `action_type`, `status`, `principal_approval`, `vice_principal_approval`, `created_at`) VALUES
(1, 30, 2, 1, 0, NULL, 0.00, NULL, NULL, NULL, NULL, 2, 'Test1', 10.00, 10.00, 4, 'update', 'approved', 'pending', 'pending', '2026-12-02 20:44:31'),
(2, 30, 2, 1, 0, NULL, 0.00, NULL, NULL, NULL, NULL, 2, 'Test1', 10.00, 10.00, 4, 'update', 'approved', 'pending', 'pending', '2026-12-02 20:46:53'),
(3, 28, 2, 1, 0, NULL, 0.00, NULL, NULL, NULL, NULL, 2, 'quize1', 10.00, 100.00, 4, 'update', 'approved', 'pending', 'pending', '2026-12-02 20:58:29'),
(4, 31, 1, 1, 0, NULL, 0.00, NULL, NULL, NULL, NULL, 2, 'quze1', 10.00, 10.00, 4, 'update', 'approved', 'pending', 'pending', '2026-12-02 21:06:32'),
(5, 30, 2, 1, 0, NULL, 0.00, NULL, NULL, NULL, NULL, 2, 'Test1', 8.00, 10.00, 4, 'update', 'approved', 'pending', 'pending', '2026-12-02 21:41:03'),
(6, 30, 2, 1, 4, 8.00, 9.00, 'mistake', NULL, NULL, NULL, 2, 'Test1', 0.00, 10.00, 0, 'update', 'pending', 'pending', 'pending', '2026-12-03 11:38:09'),
(7, 28, 2, 1, 4, 10.00, 0.00, '[DELETE REQUEST] hiden', NULL, 2, '2026-12-03 17:05:10', 2, 'quize1', 0.00, 100.00, 0, 'delete', 'approved', 'pending', 'pending', '2026-12-03 12:04:40');

-- --------------------------------------------------------

--
-- Table structure for table `parents`
--

CREATE TABLE `parents` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `promotion_policy`
--

CREATE TABLE `promotion_policy` (
  `id` int(11) NOT NULL,
  `class_name` varchar(100) NOT NULL,
  `no_subject` int(11) DEFAULT 1,
  `1_subject` int(11) DEFAULT NULL,
  `2_subject` int(11) DEFAULT NULL,
  `3_subject` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `promotion_policy`
--

INSERT INTO `promotion_policy` (`id`, `class_name`, `no_subject`, `1_subject`, `2_subject`, `3_subject`, `created_at`) VALUES
(1, 'Grade 9', 50, 51, 52, 53, '2026-09-13 10:30:37');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `role_name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `role_name`) VALUES
(2, 'admin'),
(6, 'department_head'),
(10, 'finance'),
(7, 'homeroom_teacher'),
(12, 'parent'),
(9, 'record_office'),
(3, 'school_principal'),
(11, 'student'),
(1, 'super_admin'),
(8, 'teacher'),
(5, 'unit_leader'),
(4, 'vice_principal');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `roll_number` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `student_code` varchar(30) NOT NULL,
  `class_id` int(11) NOT NULL,
  `gender` enum('male','female','other') DEFAULT 'male',
  `parent_user_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `roll_number`, `user_id`, `student_code`, `class_id`, `gender`, `parent_user_id`) VALUES
(1, 2, 22, '0101', 1, 'female', NULL),
(2, 1, 23, 'STU/2026/01', 1, 'male', NULL),
(3, 1, 34, '03', 2, 'male', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `student_conduct`
--

CREATE TABLE `student_conduct` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `conduct_rating` varchar(20) DEFAULT NULL,
  `behavior_notes` text DEFAULT NULL,
  `achievement_remark` text DEFAULT NULL,
  `conduct_score` varchar(10) DEFAULT NULL,
  `incident_description` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_conduct`
--

INSERT INTO `student_conduct` (`id`, `student_id`, `term_id`, `conduct_rating`, `behavior_notes`, `achievement_remark`, `conduct_score`, `incident_description`, `recorded_by`, `created_at`, `updated_at`) VALUES
(1, 2, 1, 'C', '', '', NULL, NULL, NULL, '2026-09-12 09:07:43', '2026-09-13 09:27:33');

-- --------------------------------------------------------

--
-- Table structure for table `student_parent`
--

CREATE TABLE `student_parent` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `parent_id` int(10) UNSIGNED NOT NULL,
  `relationship` varchar(50) NOT NULL DEFAULT 'Parent',
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_parent`
--

INSERT INTO `student_parent` (`id`, `student_id`, `parent_id`, `relationship`, `assigned_at`) VALUES
(1, 22, 29, 'Father', '2026-11-24 20:51:51');

-- --------------------------------------------------------

--
-- Table structure for table `subject`
--

CREATE TABLE `subject` (
  `id` int(11) NOT NULL,
  `subject_name` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subject`
--

INSERT INTO `subject` (`id`, `subject_name`) VALUES
(1, 'Physics'),
(2, 'English'),
(3, 'Information Technology'),
(4, 'Mathematics'),
(5, 'Biology'),
(6, 'Chemistry'),
(7, 'Amharic 1st Lan'),
(8, 'Amharic 2nd Lan'),
(9, 'Afan Oromo 1st Lan'),
(10, 'Afan Oromo 2nd Lan'),
(11, 'Agriculture'),
(12, 'Economics'),
(13, 'History'),
(14, 'Geography'),
(15, 'Citizen'),
(16, 'Social Science'),
(17, 'General Science'),
(18, 'Civics/Lemuma'),
(19, 'Geda'),
(20, 'Art'),
(21, 'Technical Art'),
(22, 'Carrier');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `subject_name`, `subject_code`, `subject_id`, `department_name`, `created_at`) VALUES
(1, 'Physics', 'PHY9', 1, 'Physics', '2026-09-11 09:33:42'),
(3, 'English', 'ENGLI-9', 0, 'English', '2026-09-13 18:33:21'),
(5, 'Physics', 'PHY11', 0, 'Physics', '2026-09-25 17:23:27');

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `qualification` varchar(100) DEFAULT NULL,
  `specialization` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teacher_profiles`
--

CREATE TABLE `teacher_profiles` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `qualification` varchar(255) DEFAULT NULL,
  `specialization` varchar(255) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher_profiles`
--

INSERT INTO `teacher_profiles` (`id`, `user_id`, `qualification`, `specialization`, `phone`, `created_at`) VALUES
(1, 32, 'MSc', 'English', '0917631225', '2026-09-12 00:57:52');

-- --------------------------------------------------------

--
-- Table structure for table `teacher_subjects`
--

CREATE TABLE `teacher_subjects` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `subject_name` varchar(30) NOT NULL,
  `subject_code` varchar(30) NOT NULL,
  `grade_level` varchar(20) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher_subjects`
--

INSERT INTO `teacher_subjects` (`id`, `teacher_id`, `subject_id`, `subject_name`, `subject_code`, `grade_level`, `assigned_at`) VALUES
(1, 4, 1, 'Physics', 'PHY9', 'Grade 9 A', '2026-09-11 09:34:05'),
(6, 32, 3, 'English', 'Engl9', 'Grade 9 A', '2026-09-13 18:38:55'),
(7, 4, 1, 'Physics', 'PHY9', 'Grade 9 B', '2026-09-25 17:23:44');

-- --------------------------------------------------------

--
-- Table structure for table `unit_leaders`
--

CREATE TABLE `unit_leaders` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `unit_name` varchar(100) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'student',
  `password_hash` varchar(255) NOT NULL,
  `role_id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `gender` varchar(12) NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `email`, `role`, `password_hash`, `role_id`, `first_name`, `last_name`, `gender`, `status`, `created_at`) VALUES
(1, 'dwudu', '', 'demeke1981@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 1, 'Demeke', 'Zegeye', '', 'active', '2026-09-07 18:15:56'),
(2, 'dwudu1', '', 'demeke1973@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 2, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:20:10'),
(3, 'dwudu2', '', 'demekezegeye1981@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 3, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:20:10'),
(4, 'dwudu3', '', 'demeke1980@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 8, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:26:51'),
(5, 'dwudu4', '', 'demeke1982@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 11, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:26:51'),
(6, 'dwudu5', '', 'demeke1975@gamil.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 9, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:29:17'),
(7, 'dwudu6', '', 'demeke1976@gmail.com', 'student', '$2y$10$o/eosfQN3GHEnw8MF60JveqEOdAzQktyYoBG/Ub4G1O95a9.TdI2C', 4, 'demeke', 'zegeye', '', 'active', '2026-09-07 18:29:17'),
(8, 'dwudu8', '', 'dwudu804@gmail.com', 'student', '$2y$10$vjQ6j5vYElcgQzY2wH0lwutq.caF5vj9yZjzdiNYBdRAqQxRH9/pK', 5, 'demeke', 'wudu', '', 'active', '2026-09-09 16:50:11'),
(9, 'dwudu9', '', 'dwudu805@gmail.com', 'student', '$2y$10$Sg7PrM2L1nJHpu8yr.J97uIszrYBataNJrDDHqelPI85F037s5G1G', 6, 'demeke', 'wudu', '', 'active', '2026-09-09 16:50:36'),
(10, 'dwudu10', '', 'dwudu806@gmail.com', 'student', '$2y$10$phSm.fGeabP5TzP9NhT4pOnGz8TzTHsVDzlYcC58AsaM/K40iHIK.', 7, 'demeke', 'wudu', '', 'active', '2026-09-09 16:51:00'),
(22, 'lina', '$2y$10$kHrGMKkBMaNp6lgYf0nLsO7uqHEmia6ZCKGC9kxfD/fa4RPrhwDeW', 'dwudu8011@gmail.com', 'student', '$2y$10$kHrGMKkBMaNp6lgYf0nLsO7uqHEmia6ZCKGC9kxfD/fa4RPrhwDeW', 11, 'lina', 'demeke', 'female', 'active', '2026-09-10 20:05:40'),
(23, 'buze', '$2y$10$aiLIJAqIZSTvurxdEg2HCewhoYiUGrJ.qnnDWeUjEC4yOqxtXzEzK', 'Buze1234@gmail.com', 'student', '$2y$10$aiLIJAqIZSTvurxdEg2HCewhoYiUGrJ.qnnDWeUjEC4yOqxtXzEzK', 11, 'Bizuayehu', 'Girmaye', 'male', 'active', '2026-09-10 20:06:15'),
(29, 'dwudu12', '$2y$10$Uti.3qlM62DtXCmbx0aGzOAt.maHAw6mPEdgD0ExVlzM2BXZ8XSwS', 'Buze1294@gmail.com', 'student', '$2y$10$Uti.3qlM62DtXCmbx0aGzOAt.maHAw6mPEdgD0ExVlzM2BXZ8XSwS', 12, 'DEMEKE', 'ZEGEYE', 'male', 'active', '2026-09-11 09:09:53'),
(32, 'yidne', '$2y$10$9GMnwcrUEDhvqeD1UHBRBeBOmQSjeJORysqBA.U8imYzdbAy3v0Ma', 'Yidne1294@gmail.com', 'student', '$2y$10$9GMnwcrUEDhvqeD1UHBRBeBOmQSjeJORysqBA.U8imYzdbAy3v0Ma', 8, 'Yidnekachew', 'Kebede horro', 'male', 'active', '2026-09-11 09:42:24'),
(34, 'abebe', '$2y$10$Ys2ubUWeSfIZtewSZr3Lj.0693GCJIWQ7/r48B9DqWLcjiW2SiarC', 'dwudu8012@gmail.com', 'student', '$2y$10$Ys2ubUWeSfIZtewSZr3Lj.0693GCJIWQ7/r48B9DqWLcjiW2SiarC', 11, 'abebe', 'debela', 'male', 'active', '2026-09-11 15:06:28'),
(36, 'dwudu11', '$2y$10$aNiUz2usiTWXddZZyZCstOWjSTePfcLLcyeQ1KTxGyr9koirnuxYS', 'deme1216@gmail.com', 'finance', '$2y$10$aNiUz2usiTWXddZZyZCstOWjSTePfcLLcyeQ1KTxGyr9koirnuxYS', 10, 'Demeke', 'Wudu', 'male', 'active', '2026-11-24 18:54:10');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `academic_terms`
--
ALTER TABLE `academic_terms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `term_idx` (`year_code`,`semester_code`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `att_idx` (`student_id`,`attendance_date`),
  ADD KEY `term_id` (`term_id`),
  ADD KEY `recorded_by` (`recorded_by`);

--
-- Indexes for table `attendance_subject`
--
ALTER TABLE `attendance_subject`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_attendance` (`student_id`,`term_id`,`attendance_date`,`Period`,`class_id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `club_attendance`
--
ALTER TABLE `club_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_club_att` (`club_id`,`user_id`,`attendance_date`);

--
-- Indexes for table `club_final_reports`
--
ALTER TABLE `club_final_reports`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_club_final_report` (`club_id`);

--
-- Indexes for table `club_leaders`
--
ALTER TABLE `club_leaders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_club_name` (`club_name`),
  ADD KEY `idx_club_teacher` (`teacher_id`);

--
-- Indexes for table `club_members`
--
ALTER TABLE `club_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_club_user` (`club_id`,`user_id`),
  ADD KEY `idx_cm_user` (`user_id`);

--
-- Indexes for table `club_submissions`
--
ALTER TABLE `club_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cs_club` (`club_id`,`created_at`);

--
-- Indexes for table `culbe`
--
ALTER TABLE `culbe`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `department_heads`
--
ALTER TABLE `department_heads`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_dept` (`department_name`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `fees`
--
ALTER TABLE `fees`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `term_id` (`term_id`);

--
-- Indexes for table `fee_categories`
--
ALTER TABLE `fee_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_fee_cat_name` (`category_name`);

--
-- Indexes for table `fee_payments`
--
ALTER TABLE `fee_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_fp_student` (`student_id`),
  ADD KEY `idx_fp_term` (`term_id`),
  ADD KEY `idx_fp_paid_at` (`paid_at`);

--
-- Indexes for table `homeroom_teachers`
--
ALTER TABLE `homeroom_teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_section` (`grade_section`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `marks`
--
ALTER TABLE `marks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_assessment_teacher` (`student_id`,`subject_id`,`term_id`,`assessment_type`,`teacher_id`),
  ADD KEY `term_id` (`term_id`),
  ADD KEY `recorded_by` (`teacher_id`);

--
-- Indexes for table `mark_edit_requests`
--
ALTER TABLE `mark_edit_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `term_id` (`term_id`);

--
-- Indexes for table `parents`
--
ALTER TABLE `parents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `promotion_policy`
--
ALTER TABLE `promotion_policy`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `role_name` (`role_name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `student_code` (`student_code`),
  ADD KEY `class_id` (`class_id`),
  ADD KEY `parent_user_id` (`parent_user_id`);

--
-- Indexes for table `student_conduct`
--
ALTER TABLE `student_conduct`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `student_parent`
--
ALTER TABLE `student_parent`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_student_parent` (`student_id`,`parent_id`),
  ADD KEY `idx_sp_student` (`student_id`),
  ADD KEY `idx_sp_parent` (`parent_id`);

--
-- Indexes for table `subject`
--
ALTER TABLE `subject`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `subject_code` (`subject_code`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `teacher_profiles`
--
ALTER TABLE `teacher_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_teacher_subject` (`teacher_id`,`subject_id`,`grade_level`),
  ADD KEY `subject_id` (`subject_id`);

--
-- Indexes for table `unit_leaders`
--
ALTER TABLE `unit_leaders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_unit` (`unit_name`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role_id` (`role_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `academic_terms`
--
ALTER TABLE `academic_terms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `attendance_subject`
--
ALTER TABLE `attendance_subject`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `club_attendance`
--
ALTER TABLE `club_attendance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `club_final_reports`
--
ALTER TABLE `club_final_reports`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `club_leaders`
--
ALTER TABLE `club_leaders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `club_members`
--
ALTER TABLE `club_members`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `club_submissions`
--
ALTER TABLE `club_submissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `culbe`
--
ALTER TABLE `culbe`
  MODIFY `id` int(10) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `department_heads`
--
ALTER TABLE `department_heads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `fees`
--
ALTER TABLE `fees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_categories`
--
ALTER TABLE `fee_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_payments`
--
ALTER TABLE `fee_payments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `homeroom_teachers`
--
ALTER TABLE `homeroom_teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `marks`
--
ALTER TABLE `marks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT for table `mark_edit_requests`
--
ALTER TABLE `mark_edit_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `parents`
--
ALTER TABLE `parents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `promotion_policy`
--
ALTER TABLE `promotion_policy`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `student_conduct`
--
ALTER TABLE `student_conduct`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `student_parent`
--
ALTER TABLE `student_parent`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `subject`
--
ALTER TABLE `subject`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `teacher_profiles`
--
ALTER TABLE `teacher_profiles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `unit_leaders`
--
ALTER TABLE `unit_leaders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`term_id`) REFERENCES `academic_terms` (`id`),
  ADD CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `department_heads`
--
ALTER TABLE `department_heads`
  ADD CONSTRAINT `department_heads_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fees`
--
ALTER TABLE `fees`
  ADD CONSTRAINT `fees_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fees_ibfk_2` FOREIGN KEY (`term_id`) REFERENCES `academic_terms` (`id`);

--
-- Constraints for table `homeroom_teachers`
--
ALTER TABLE `homeroom_teachers`
  ADD CONSTRAINT `homeroom_teachers_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `marks`
--
ALTER TABLE `marks`
  ADD CONSTRAINT `marks_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `marks_ibfk_2` FOREIGN KEY (`term_id`) REFERENCES `academic_terms` (`id`),
  ADD CONSTRAINT `marks_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `mark_edit_requests`
--
ALTER TABLE `mark_edit_requests`
  ADD CONSTRAINT `mark_edit_requests_ibfk_1` FOREIGN KEY (`term_id`) REFERENCES `academic_terms` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `parents`
--
ALTER TABLE `parents`
  ADD CONSTRAINT `parents_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `students_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  ADD CONSTRAINT `students_ibfk_3` FOREIGN KEY (`parent_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `student_conduct`
--
ALTER TABLE `student_conduct`
  ADD CONSTRAINT `fk_student_conduct_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `teachers`
--
ALTER TABLE `teachers`
  ADD CONSTRAINT `teachers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `teacher_profiles`
--
ALTER TABLE `teacher_profiles`
  ADD CONSTRAINT `teacher_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD CONSTRAINT `teacher_subjects_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `unit_leaders`
--
ALTER TABLE `unit_leaders`
  ADD CONSTRAINT `unit_leaders_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
