```php
<?php

session_start();

require_once "db.php";

// ----------------------------------------------------
// ADMIN LOGIN CHECK
// ----------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

if ($_SESSION["role"] !== "Admin") {
    header("Location: index.php");
    exit;
}

$admin_id = (int) $_SESSION["user_id"];


// ----------------------------------------------------
// STATISTICS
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
      AND status = 'Active'
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_students = (int) $row["total"];
}


// Teachers

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Teacher'
      AND status = 'Active'
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_teachers = (int) $row["total"];
}


// Courses

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM courses
    WHERE status = 'Active'
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_courses = (int) $row["total"];
}


// Enrollments

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM enrollments
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_enrollments = (int) $row["total"];
}


// Assignments

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM assignments
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_assignments = (int) $row["total"];
}


// Quizzes

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM quizzes
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_quizzes = (int) $row["total"];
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
    ORDER BY created_at DESC
    LIMIT 8
");

if ($stmt) {

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recent_users[] = $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// RECENT COURSES
// ----------------------------------------------------

$recent_courses = [];

$stmt = $conn->prepare("
    SELECT
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        c.status,
        u.full_name AS teacher_name
    FROM courses c
    LEFT JOIN users u
        ON c.teacher_id = u.user_id
    ORDER BY c.created_at DESC
    LIMIT 6
");

if ($stmt) {

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recent_courses[] = $row;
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
    Admin Dashboard - LearnHub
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
    text-align: right;

    color: #6b7280;

    font-size: 13px;
}


/* STATISTICS */

.stats-grid {
    display: grid;

    grid-template-columns:
        repeat(3, minmax(0, 1fr));

    gap: 18px;

    margin-bottom: 25px;
}

.stat-card {
    background: white;

    border-radius: 14px;

    padding: 22px;

    display: flex;

    align-items: center;

    gap: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.stat-icon {
    width: 52px;
    height: 52px;

    border-radius: 12px;

    display: flex;

    align-items: center;
    justify-content: center;

    font-size: 25px;

    background: #eef2ff;
}

.stat-info span {
    display: block;

    color: #9ca3af;

    font-size: 12px;

    margin-bottom: 5px;
}

.stat-info strong {
    font-size: 25px;
}


/* QUICK ACTIONS */

.quick-actions {
    background: white;

    border-radius: 14px;

    padding: 22px;

    margin-bottom: 25px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.section-title {
    margin-bottom: 17px;
}

.section-title h2 {
    font-size: 19px;
}

.section-title p {
    color: #9ca3af;

    font-size: 12px;

    margin-top: 5px;
}

.action-grid {
    display: grid;

    grid-template-columns:
        repeat(4, minmax(0, 1fr));

    gap: 12px;
}

.action {
    text-decoration: none;

    padding: 15px;

    border-radius: 10px;

    background: #f8f9ff;

    border: 1px solid #eef0ff;

    color: #374151;

    transition: 0.2s;
}

.action:hover {
    background: #eef2ff;

    border-color: #c7d2fe;

    transform: translateY(-2px);
}

.action-icon {
    font-size: 23px;

    margin-bottom: 8px;
}

.action strong {
    display: block;

    font-size: 13px;

    margin-bottom: 3px;
}

.action span {
    color: #9ca3af;

    font-size: 10px;
}


/* CONTENT GRID */

.content-grid {
    display: grid;

    grid-template-columns:
        1.2fr 1fr;

    gap: 20px;
}


/* TABLE CARD */

.table-card {
    background: white;

    border-radius: 14px;

    padding: 22px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);

    overflow: hidden;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;

    border-collapse: collapse;

    min-width: 500px;
}

th {
    text-align: left;

    font-size: 11px;

    color: #9ca3af;

    padding: 12px 8px;

    border-bottom: 1px solid #eef0f4;
}

td {
    padding: 13px 8px;

    font-size: 12px;

    border-bottom: 1px solid #f3f4f6;
}

td strong {
    display: block;

    margin-bottom: 3px;
}

.small-text {
    color: #9ca3af;

    font-size: 10px;
}


/* BADGES */

.badge {
    display: inline-block;

    padding: 5px 8px;

    border-radius: 20px;

    font-size: 9px;

    font-weight: bold;
}

.badge-student {
    background: #dbeafe;

    color: #1d4ed8;
}

.badge-teacher {
    background: #ede9fe;

    color: #6d28d9;
}

.badge-admin {
    background: #fee2e2;

    color: #b91c1c;
}

.badge-active {
    background: #dcfce7;

    color: #166534;
}

.badge-inactive {
    background: #f3f4f6;

    color: #6b7280;
}


/* COURSE CARDS */

.course-list {
    display: flex;

    flex-direction: column;

    gap: 12px;
}

.course-card {
    border: 1px solid #eef0f4;

    border-radius: 10px;

    padding: 15px;
}

.course-top {
    display: flex;

    justify-content: space-between;

    gap: 10px;

    margin-bottom: 7px;
}

.course-top h3 {
    font-size: 14px;
}

.course-code {
    color: #6366f1;

    font-size: 10px;

    font-weight: bold;

    margin-bottom: 7px;
}

.course-teacher {
    color: #9ca3af;

    font-size: 11px;
}


/* EMPTY */

.empty {
    text-align: center;

    padding: 30px;

    color: #9ca3af;

    font-size: 13px;
}


/* RESPONSIVE */

@media (max-width: 1100px) {

    .stats-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .action-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 800px) {

    .sidebar {
        position: relative;

        width: 100%;

        height: auto;
    }

    .main {
        margin-left: 0;

        padding: 15px;
    }

    .topbar {
        flex-direction: column;

        align-items: flex-start;

        gap: 10px;
    }

    .admin-info {
        text-align: left;
    }
}

@media (max-width: 550px) {

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .action-grid {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>


<!-- SIDEBAR -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="menu-title">
        Admin Menu
    </div>


    <a href="admin_dashboard.php"
       class="active">
        📊 Dashboard
    </a>


    <a href="admin_students.php">
        👨‍🎓 Students
    </a>


    <a href="admin_teachers.php">
        👨‍🏫 Teachers
    </a>


    <a href="admin_courses.php">
        📚 Courses
    </a>


    <a href="admin_enrollments.php">
        🎓 Enrollments
    </a>


    <a href="admin_reports.php">
        📈 Reports
    </a>


    <a href="notifications.php">
        🔔 Notifications
    </a>


    <div style="margin-top:30px;"></div>


    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">


    <!-- TOPBAR -->

    <div class="topbar">

        <div>

            <h1>
                Admin Dashboard
            </h1>

            <p>
                Manage and monitor your LearnHub platform.
            </p>

        </div>


        <div class="admin-info">

            👑

            <?= htmlspecialchars(
                $_SESSION["full_name"]
            ) ?>

            <br>

            Administrator

        </div>

    </div>


    <!-- STATISTICS -->

    <div class="stats-grid">


        <div class="stat-card">

            <div class="stat-icon">
                👨‍🎓
            </div>

            <div class="stat-info">

                <span>
                    Active Students
                </span>

                <strong>
                    <?= $total_students ?>
                </strong>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                👨‍🏫
            </div>

            <div class="stat-info">

                <span>
                    Active Teachers
                </span>

                <strong>
                    <?= $total_teachers ?>
                </strong>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                📚
            </div>

            <div class="stat-info">

                <span>
                    Active Courses
                </span>

                <strong>
                    <?= $total_courses ?>
                </strong>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                🎓
            </div>

            <div class="stat-info">

                <span>
                    Enrollments
                </span>

                <strong>
                    <?= $total_enrollments ?>
                </strong>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                📝
            </div>

            <div class="stat-info">

                <span>
                    Assignments
                </span>

                <strong>
                    <?= $total_assignments ?>
                </strong>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                ❓
            </div>

            <div class="stat-info">

                <span>
                    Quizzes
                </span>

                <strong>
                    <?= $total_quizzes ?>
                </strong>

            </div>

        </div>

    </div>


    <!-- QUICK ACTIONS -->

    <div class="quick-actions">

        <div class="section-title">

            <h2>
                ⚡ Quick Actions
            </h2>

            <p>
                Quickly access the main administration modules.
            </p>

        </div>


        <div class="action-grid">


            <a
                href="admin_students.php"
                class="action"
            >

                <div class="action-icon">
                    👨‍🎓
                </div>

                <strong>
                    Manage Students
                </strong>

                <span>
                    View and manage student accounts
                </span>

            </a>


            <a
                href="admin_teachers.php"
                class="action"
            >

                <div class="action-icon">
                    👨‍🏫
                </div>

                <strong>
                    Manage Teachers
                </strong>

                <span>
                    Manage teaching accounts
                </span>

            </a>


            <a
                href="admin_courses.php"
                class="action"
            >

                <div class="action-icon">
                    📚
                </div>

                <strong>
                    Manage Courses
                </strong>

                <span>
                    Add and manage courses
                </span>

            </a>


            <a
                href="admin_reports.php