```php
<?php

session_start();

require_once "db.php";

// ----------------------------------------------------
// ADMIN CHECK
// ----------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

if ($_SESSION["role"] !== "Admin") {
    header("Location: index.php");
    exit;
}


// ----------------------------------------------------
// BASIC COUNTS
// ----------------------------------------------------

$total_students = 0;
$total_teachers = 0;
$total_courses = 0;
$total_enrollments = 0;
$total_assignments = 0;
$total_quizzes = 0;


// Students

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Student'
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_students =
        (int) $row["total"];
}


// Teachers

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Teacher'
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_teachers =
        (int) $row["total"];
}


// Courses

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM courses
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_courses =
        (int) $row["total"];
}


// Enrollments

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM enrollments
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_enrollments =
        (int) $row["total"];
}


// Assignments

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM assignments
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_assignments =
        (int) $row["total"];
}


// Quizzes

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM quizzes
");

if ($result) {

    $row = $result->fetch_assoc();

    $total_quizzes =
        (int) $row["total"];
}


// ----------------------------------------------------
// ENROLLMENT STATUS
// ----------------------------------------------------

$active_enrollments = 0;
$completed_enrollments = 0;
$dropped_enrollments = 0;

$result = $conn->query("
    SELECT
        SUM(status = 'Active') AS active_count,
        SUM(status = 'Completed') AS completed_count,
        SUM(status = 'Dropped') AS dropped_count
    FROM enrollments
");

if ($result) {

    $row = $result->fetch_assoc();

    $active_enrollments =
        (int) ($row["active_count"] ?? 0);

    $completed_enrollments =
        (int) ($row["completed_count"] ?? 0);

    $dropped_enrollments =
        (int) ($row["dropped_count"] ?? 0);
}


// Completion rate

$completion_rate = 0;

if ($total_enrollments > 0) {

    $completion_rate =
        round(
            (
                $completed_enrollments /
                $total_enrollments
            ) * 100,
            1
        );
}


// ----------------------------------------------------
// ACTIVE / INACTIVE COUNTS
// ----------------------------------------------------

$active_students = 0;
$inactive_students = 0;

$result = $conn->query("
    SELECT
        SUM(status = 'Active') AS active_count,
        SUM(status = 'Inactive') AS inactive_count
    FROM users
    WHERE role = 'Student'
");

if ($result) {

    $row = $result->fetch_assoc();

    $active_students =
        (int) ($row["active_count"] ?? 0);

    $inactive_students =
        (int) ($row["inactive_count"] ?? 0);
}


$active_teachers = 0;
$inactive_teachers = 0;

$result = $conn->query("
    SELECT
        SUM(status = 'Active') AS active_count,
        SUM(status = 'Inactive') AS inactive_count
    FROM users
    WHERE role = 'Teacher'
");

if ($result) {

    $row = $result->fetch_assoc();

    $active_teachers =
        (int) ($row["active_count"] ?? 0);

    $inactive_teachers =
        (int) ($row["inactive_count"] ?? 0);
}


// ----------------------------------------------------
// COURSE STATUS
// ----------------------------------------------------

$active_courses = 0;
$inactive_courses = 0;

$result = $conn->query("
    SELECT
        SUM(status = 'Active') AS active_count,
        SUM(status = 'Inactive') AS inactive_count
    FROM courses
");

if ($result) {

    $row = $result->fetch_assoc();

    $active_courses =
        (int) ($row["active_count"] ?? 0);

    $inactive_courses =
        (int) ($row["inactive_count"] ?? 0);
}


// ----------------------------------------------------
// TOP COURSES BY ENROLLMENT
// ----------------------------------------------------

$top_courses = [];

$stmt = $conn->prepare("
    SELECT
        c.course_name,
        c.course_code,
        c.category,
        c.level,

        COUNT(e.enrollment_id)
            AS enrollment_count

    FROM courses c

    LEFT JOIN enrollments e
        ON c.course_id = e.course_id

    GROUP BY
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level

    ORDER BY enrollment_count DESC,
             c.course_name ASC

    LIMIT 8
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $top_courses[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// COURSE COMPLETION REPORT
// ----------------------------------------------------

$course_completion = [];

$stmt = $conn->prepare("
    SELECT
        c.course_name,
        c.course_code,

        COUNT(e.enrollment_id)
            AS total_students,

        SUM(
            e.status = 'Completed'
        ) AS completed_students,

        ROUND(
            AVG(e.progress),
            1
        ) AS average_progress

    FROM courses c

    LEFT JOIN enrollments e
        ON c.course_id = e.course_id

    GROUP BY
        c.course_id,
        c.course_name,
        c.course_code

    ORDER BY average_progress DESC

    LIMIT 10
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $course_completion[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// RECENT USERS
// ----------------------------------------------------

$recent_users = [];

$stmt = $conn->prepare("
    SELECT
        user_id,
        full_name,
        username,
        email,
        role,
        status,
        created_at

    FROM users

    WHERE role != 'Admin'

    ORDER BY created_at DESC

    LIMIT 8
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $recent_users[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// RECENT ENROLLMENTS
// ----------------------------------------------------

$recent_enrollments = [];

$stmt = $conn->prepare("
    SELECT
        s.full_name AS student_name,
        c.course_name,
        e.progress,
        e.status,
        e.enrollment_date

    FROM enrollments e

    INNER JOIN users s
        ON e.student_id = s.user_id

    INNER JOIN courses c
        ON e.course_id = c.course_id

    ORDER BY e.enrollment_date DESC

    LIMIT 8
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $recent_enrollments[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// ASSIGNMENT SUBMISSION STATS
// ----------------------------------------------------

$total_submissions = 0;
$graded_submissions = 0;
$pending_submissions = 0;

$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Graded') AS graded,
        SUM(status = 'Submitted') AS pending
    FROM assignment_submissions
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_submissions =
        (int) ($row["total"] ?? 0);

    $graded_submissions =
        (int) ($row["graded"] ?? 0);

    $pending_submissions =
        (int) ($row["pending"] ?? 0);
}


// ----------------------------------------------------
// QUIZ ATTEMPTS
// ----------------------------------------------------

$total_quiz_attempts = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM quiz_results
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_quiz_attempts =
        (int) $row["total"];
}


// ----------------------------------------------------
// AVERAGE QUIZ SCORE
// ----------------------------------------------------

$average_quiz_percentage = 0;

$result = $conn->query("
    SELECT
        AVG(
            CASE
                WHEN total_marks > 0
                THEN
                    (score / total_marks) * 100
                ELSE 0
            END
        ) AS average_percentage

    FROM quiz_results
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $average_quiz_percentage =
        round(
            (float)
            ($row["average_percentage"] ?? 0),
            1
        );
}


// ----------------------------------------------------
// CATEGORY REPORT
// ----------------------------------------------------

$categories = [];

$stmt = $conn->prepare("
    SELECT
        COALESCE(
            NULLIF(category, ''),
            'Uncategorized'
        ) AS category_name,

        COUNT(*) AS course_count

    FROM courses

    GROUP BY
        COALESCE(
            NULLIF(category, ''),
            'Uncategorized'
        )

    ORDER BY course_count DESC

    LIMIT 8
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $categories[] =
            $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Reports - LearnHub
</title>


<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f5f7fb;
    color: #1f2937;
}


/* SIDEBAR */

.sidebar {
    position: fixed;

    left: 0;
    top: 0;

    width: 250px;
    height: 100vh;

    background: #111827;

    color: white;

    padding: 25px 15px;

    overflow-y: auto;
}

.logo {
    font-size: 25px;

    font-weight: bold;

    margin-bottom: 35px;

    padding-left: 12px;
}

.logo span {
    color: #6366f1;
}

.menu-title {
    color: #9ca3af;

    font-size: 12px;

    text-transform: uppercase;

    padding: 10px 12px;
}

.sidebar a {
    display: block;

    text-decoration: none;

    color: #d1d5db;

    padding: 12px 14px;

    border-radius: 8px;

    margin-bottom: 5px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #6366f1;

    color: white;
}


/* MAIN */

.main {
    margin-left: 250px;

    padding: 30px;
}


/* TOPBAR */

.topbar {
    background: white;

    padding: 18px 25px;

    border-radius: 12px;

    margin-bottom: 25px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    box-shadow:
        0 3px 12px rgba(0,0,0,0.05);
}

.topbar h1 {
    font-size: 25px;
}

.topbar p {
    color: #6b7280;

    font-size: 13px;

    margin-top: 5px;
}

.admin-info {
    color: #6b7280;

    font-size: 13px;

    text-align: right;
}


/* KPI GRID */

.kpi-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;

    margin-bottom: 20px;
}

.kpi {
    background: white;

    padding: 20px;

    border-radius: 14px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.kpi-top {
    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 12px;
}

.kpi-icon {
    width: 42px;
    height: 42px;

    border-radius: 10px;

    background: #eef2ff;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 20px;
}

.kpi-label {
    color: #9ca3af;

    font-size: 11px;
}

.kpi-value {
    font-size: 27px;

    font-weight: bold;
}

.kpi-sub {
    color: #6b7280;

    font-size: 10px;

    margin-top: 5px;
}


/* PANELS */

.panel-grid {
    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 20px;

    margin-bottom: 20px;
}

.panel {
    background: white;

    border-radius: 14px;

    padding: 20px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.panel h2 {
    font-size: 17px;

    margin-bottom: 5px;
}

.panel-description {
    color: #9ca3af;

    font-size: 11px;

    margin-bottom: 18px;
}


/* PROGRESS */

.progress-row {
    margin-bottom: 17px;
}

.progress-header {
    display: flex;

    justify-content: space-between;

    margin-bottom: 6px;
}

.progress-name {
    font-size: 12px;

    font-weight: bold;
}

.progress-count {
    font-size: 10px;

    color: #6b7280;
}

.progress-track {
    height: 8px;

    background: #e5e7eb;

    border-radius: 10px;

    overflow: hidden;
}

.progress-fill {
    height: 100%;

    background: #6366f1;

    border-radius: 10px;
}


/* COMPLETION */

.completion-row {
    margin-bottom: 17px;
}

.completion-header {
    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 6px;
}

.completion-name {
    font-size: 12px;

    font-weight: bold;
}

.completion-percent {
    font-size: 11px;

    font-weight: bold;

    color: #4f46e5;
}

.completion-track {
    height: 8px;

    background: #e5e7eb;

    border-radius: 10px;

    overflow: hidden;
}

.completion-fill {
    height: 100%;

    background: #10b981;

    border-radius: 10px;
}


/* SUMMARY */

.summary-grid {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 12px;

    margin-bottom: 18px;
}

.summary-item {
    background: #f8fafc;

    padding: 14px;

    border-radius: 10px;
}

.summary-item span {
    display: block;

    color: #9ca3af;

    font-size: 9px;

    margin-bottom: 5px;
}

.summary-item strong {
    font-size: 20px;
}


/* TABLE */

.table-panel {
    background: white;

    border-radius: 14px;

    padding