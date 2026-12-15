<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

// Teacher only
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Teacher") {
    header("Location: index.php");
    exit;
}

$teacher_id = (int)$_SESSION["user_id"];

/* =========================================================
   TEACHER INFORMATION
========================================================= */

$teacher_name = $_SESSION["full_name"] ?? "Teacher";

/* =========================================================
   TOTAL COURSES
========================================================= */

$total_courses = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM courses
    WHERE teacher_id = ?
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $total_courses = (int)$row["total"];
}

$stmt->close();

/* =========================================================
   TOTAL STUDENTS
========================================================= */

$total_students = 0;

$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT e.student_id) AS total
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.course_id
    WHERE c.teacher_id = ?
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $total_students = (int)$row["total"];
}

$stmt->close();

/* =========================================================
   TOTAL ASSIGNMENTS
========================================================= */

$total_assignments = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM assignments a
    INNER JOIN courses c
        ON a.course_id = c.course_id
    WHERE c.teacher_id = ?
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $total_assignments = (int)$row["total"];
}

$stmt->close();

/* =========================================================
   TOTAL QUIZZES
========================================================= */

$total_quizzes = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM quizzes q
    INNER JOIN courses c
        ON q.course_id = c.course_id
    WHERE c.teacher_id = ?
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $total_quizzes = (int)$row["total"];
}

$stmt->close();

/* =========================================================
   TOTAL MATERIALS
========================================================= */

$total_materials = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM materials m
    INNER JOIN courses c
        ON m.course_id = c.course_id
    WHERE c.teacher_id = ?
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $total_materials = (int)$row["total"];
}

$stmt->close();

/* =========================================================
   COURSE LIST
========================================================= */

$courses = [];

$stmt = $conn->prepare("
    SELECT
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        c.duration,
        c.status,
        COUNT(DISTINCT e.student_id) AS student_count
    FROM courses c
    LEFT JOIN enrollments e
        ON c.course_id = e.course_id
    WHERE c.teacher_id = ?
    GROUP BY
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        c.duration,
        c.status
    ORDER BY c.created_at DESC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

$stmt->close();

/* =========================================================
   RECENT ASSIGNMENTS
========================================================= */

$recent_assignments = [];

$stmt = $conn->prepare("
    SELECT
        a.assignment_id,
        a.title,
        a.due_date,
        a.max_marks,
        c.course_name
    FROM assignments a
    INNER JOIN courses c
        ON a.course_id = c.course_id
    WHERE c.teacher_id = ?
    ORDER BY a.created_at DESC
    LIMIT 5
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $recent_assignments[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Teacher Dashboard | LearnHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f5f7fb;
    color: #1f2937;
}

/* =====================================================
   SIDEBAR
===================================================== */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: #111827;
    color: white;
    padding: 25px 18px;
    overflow-y: auto;
}

.logo {
    font-size: 26px;
    font-weight: bold;
    margin-bottom: 35px;
    padding-left: 10px;
}

.logo span {
    color: #60a5fa;
}

.menu-title {
    font-size: 11px;
    color: #9ca3af;
    margin: 22px 10px 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #d1d5db;
    text-decoration: none;
    padding: 12px 14px;
    border-radius: 10px;
    margin-bottom: 5px;
    transition: 0.2s;
}

.sidebar a:hover {
    background: #1f2937;
    color: white;
}

.sidebar a.active {
    background: #2563eb;
    color: white;
}

/* =====================================================
   MAIN
===================================================== */

.main {
    margin-left: 250px;
    padding: 30px;
}

/* =====================================================
   HEADER
===================================================== */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
}

.header h1 {
    font-size: 30px;
}

.header p {
    color: #6b7280;
    margin-top: 6px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    background: #2563eb;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 18px;
}

/* =====================================================
   STATS
===================================================== */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.stat-icon {
    font-size: 25px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 28px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #6b7280;
}

/* =====================================================
   CONTENT GRID
===================================================== */

.content-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 22px;
    margin-bottom: 25px;
}

.card {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.card-header h2 {
    font-size: 20px;
}

.view-all {
    color: #2563eb;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
}

/* =====================================================
   COURSE CARDS
===================================================== */

.course {
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 12px;
}

.course:last-child {
    margin-bottom: 0;
}

.course-top {
    display: flex;
    justify-content: space-between;
    gap: 15px;
}

.course h3 {
    font-size: 16px;
    margin-bottom: 6px;
}

.course-code {
    color: #6b7280;
    font-size: 13px;
}

.badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.badge-active {
    background: #dcfce7;
    color: #15803d;
}

.badge-inactive {
    background: #fee2e2;
    color: #b91c1c;
}

.course-info {
    display: flex;
    gap: 20px;
    margin-top: 13px;
    color: #6b7280;
    font-size: 13px;
}

/* =====================================================
   ASSIGNMENTS
===================================================== */

.assignment {
    padding: 14px 0;
    border-bottom: 1px solid #e5e7eb;
}

.assignment:last-child {
    border-bottom: none;
}

.assignment h4 {
    font-size: 15px;
    margin-bottom: 5px;
}

.assignment p {
    color: #6b7280;
    font-size: 13px;
}

.assignment-date {
    color: #2563eb;
    font-size: 12px;
    margin-top: 5px;
}

/* =====================================================
   QUICK ACTIONS
===================================================== */

.quick-actions {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.action {
    background: white;
    padding: 22px;
    border-radius: 15px;
    text-decoration: none;
    color: #1f2937;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
    transition: 0.2s;
}

.action:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.1);
}

.action-icon {
    font-size: 27px;
    margin-bottom: 12px;
}

.action h3 {
    font-size: 16px;
    margin-bottom: 5px;
}

.action p {
    color: #6b7280;
    font-size: 13px;
}

/* =====================================================
   EMPTY
===================================================== */

.empty {
    text-align: center;
    padding: 30px;
    color: #6b7280;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 1100px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .quick-actions {
        grid-template-columns: repeat(2, 1fr);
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
        padding: 20px;
    }

    .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .quick-actions {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<!-- =====================================================
     SIDEBAR
===================================================== -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="menu-title">
        Main
    </div>

    <a href="teacher_dashboard.php" class="active">
        📊 Dashboard
    </a>

    <a href="teacher_courses.php">
        📚 My Courses
    </a>

    <a href="teacher_materials.php">
        📁 Materials
    </a>

    <a href="teacher_assignments.php">
        📝 Assignments
    </a>

    <a href="teacher_quizzes.php">
        🧠 Quizzes
    </a>

    <a href="teacher_results.php">
        📈 Results
    </a>

    <div class="menu-title">
        Students
    </div>

    <a href="teacher_students.php">
        👨‍🎓 Students
    </a>

    <div class="menu-title">
        Account
    </div>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- =====================================================
     MAIN CONTENT
===================================================== -->

<div class="main">

    <!-- HEADER -->

    <div class="header">

        <div>

            <h1>
                Welcome, <?= htmlspecialchars($teacher_name) ?> 👋
            </h1>

            <p>
                Manage your courses, students and learning activities.
            </p>

        </div>

        <div class="profile">

            <div>

                <strong>
                    <?= htmlspecialchars($teacher_name) ?>
                </strong>

                <div style="font-size:13px;color:#6b7280;">
                    Teacher
                </div>

            </div>

            <div class="avatar">

                <?= strtoupper(
                    substr($teacher_name, 0, 1)
                ) ?>

            </div>

        </div>

    </div>


    <!-- =================================================
         STATISTICS
    ================================================= -->

    <div class="stats">

        <div class="stat-card">

            <div class="stat-icon">
                📚
            </div>

            <h2>
                <?= $total_courses ?>
            </h2>

            <p>
                My Courses
            </p>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                👨‍🎓
            </div>

            <h2>
                <?= $total_students ?>
            </h2>

            <p>
                Students
            </p>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                📝
            </div>

            <h2>
                <?= $total_assignments ?>
            </h2>

            <p>
                Assignments
            </p>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                🧠
            </div>

            <h2>
                <?= $total_quizzes ?>
            </h2>

            <p>
                Quizzes
            </p>

        </div>

    </div>


    <!-- =================================================
         CONTENT
    ================================================= -->

    <div class="content-grid">

        <!-- COURSES -->

        <div class="card">

            <div class="card-header">

                <h2>
                    📚 My Courses
                </h2>

                <a href="teacher_courses.php"
                   class="view-all">
                    View All →
                </a>

            </div>


            <?php if (count($courses) === 0): ?>

                <div class="empty">

                    <p>
                        You haven't created any courses yet.
                    </p>

                    <br>

                    <a href="teacher_courses.php"
                       class="view-all">
                        Create your first course →
                    </a>

                </div>

            <?php else: ?>

                <?php foreach ($courses as $course): ?>

                    <div class="course">

                        <div class="course-top">

                            <div>

                                <h3>
                                    <?= htmlspecialchars(
                                        $course["course_name"]
                                    ) ?>
                                </h3>

                                <div class="course-code">

                                    <?= htmlspecialchars(
                                        $course["course_code"]
                                    ) ?>

                                </div>

                            </div>


                            <?php if ($course["status"] === "Active"): ?>

                                <span class="badge badge-active">
                                    Active
                                </span>

                            <?php else: ?>

                                <span class="badge badge-inactive">
                                    Inactive
                                </span>

                            <?php endif; ?>

                        </div>


                        <div class="course-info">

                            <span>
                                👨‍🎓
                                <?= (int)$course["student_count"] ?>
                                Students
                            </span>

                            <span>
                                📊
                                <?= htmlspecialchars(
                                    $course["level"]
                                ) ?>
                            </span>

                            <span>
                                ⏱
                                <?= htmlspecialchars(
                                    $course["duration"] ?: "N/A"
                                ) ?>
                            </span>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <!-- RECENT ASSIGNMENTS -->

        <div class="card">

            <div class="card-header">

                <h2>
                    📝 Recent Assignments
                </h2>

                <a href="teacher_assignments.php"
                   class="view-all">
                    View All →
                </a>

            </div>


            <?php if (count($recent_assignments) === 0): ?>

                <div class="empty">

                    No assignments created yet.

                </div>

            <?php else: ?>

                <?php foreach ($recent_assignments as $assignment): ?>

                    <div class="assignment">

                        <h4>

                            <?= htmlspecialchars(
                                $assignment["title"]
                            ) ?>

                        </h4>

                        <p>

                            <?= htmlspecialchars(
                                $assignment["course_name"]
                            ) ?>

                        </p>

                        <?php if (!empty($assignment["due_date"])): ?>

                            <div class="assignment-date">

                                Due:
                                <?= date(
                                    "d M Y",
                                    strtotime(
                                        $assignment["due_date"]
                                    )
                                ) ?>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>


    <!-- =================================================
         QUICK ACTIONS
    ================================================= -->

    <div class="card" style="margin-bottom:25px;">

        <div class="card-header">

            <h2>
                ⚡ Quick Actions
            </h2>

        </div>


        <div class="quick-actions">

            <a href="teacher_courses.php"
               class="action">

                <div class="action-icon">
                    📚
                </div>

                <h3>
                    Manage Courses
                </h3>

                <p>
                    Create and manage courses
                </p>

            </a>


            <a href="teacher_materials.php"
               class="action">

                <div class="action-icon">
                    📁
                </div>

                <h3>
                    Upload Materials
                </h3>

                <p>
                    Add PDFs, videos and documents
                </p>

            </a>


            <a href="teacher_assignments.php"
               class="action">

                <div class="action-icon">
                    📝
                </div>

                <h3>
                    Assignments
                </h3>

                <p>
                    Create and manage assignments
                </p>

            </a>


            <a href="teacher_quizzes.php"
               class="action">

                <div class="action-icon">
                    🧠
                </div>

                <h3>
                    Create Quiz
                </h3>

                <p>
                    Add MCQ quizzes and questions
                </p>

            </a>

        </div>

    </div>


    <!-- =================================================
         STUDENT / RESULTS ACTIONS
    ================================================= -->

    <div class="quick-actions">

        <a href="teacher_students.php"
           class="action">

            <div class="action-icon">
                👨‍🎓
            </div>

            <h3>
                Students
            </h3>

            <p>
                View students enrolled in your courses
            </p>

        </a>


        <a href="teacher_results.php"
           class="action">

            <div class="action-icon">
                📈
            </div>

            <h3>
                Results
            </h3>

            <p>
                View quiz and assignment results
            </p>

        </a>


        <a href="notifications.php"
           class="action">

            <div class="action-icon">
                🔔
            </div>

            <h3>
                Notifications
            </h3>

            <p>
                View your notifications
            </p>

        </a>


        <a href="logout.php"
           class="action">

            <div class="action-icon">
                🚪
            </div>

            <h3>
                Logout
            </h3>

            <p>
                Sign out of LearnHub
            </p>

        </a>

    </div>

</div>

</body>

</html>