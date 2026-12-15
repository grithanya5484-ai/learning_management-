<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();
require_once "db.php";


/* =========================
   STUDENT CHECK
========================= */

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}

$student_id = (int) $_SESSION['user_id'];


/* =========================
   GET ENROLLED COURSES
========================= */

$courses = [];

$stmt = $conn->prepare("
    SELECT
        e.enrollment_id,
        e.progress,
        e.status,
        e.enrollment_date,

        c.course_id,
        c.course_name,
        c.course_code,
        c.description,
        c.category,
        c.duration,
        c.level,

        u.full_name AS teacher_name

    FROM enrollments e

    INNER JOIN courses c
        ON e.course_id = c.course_id

    LEFT JOIN users u
        ON c.teacher_id = u.user_id

    WHERE e.student_id = ?

    ORDER BY e.enrollment_date DESC
");

$stmt->bind_param("i", $student_id);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

$stmt->close();


/* =========================
   HELPER
========================= */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>My Courses - LearnHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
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
    padding: 25px 15px;
}

.logo {
    color: white;
    font-size: 26px;
    font-weight: bold;
    padding-left: 15px;
    margin-bottom: 30px;
}

.logo span {
    color: #60a5fa;
}

.menu-title {
    color: #9ca3af;
    font-size: 12px;
    margin: 20px 15px 10px;
    text-transform: uppercase;
}

.sidebar a {
    display: block;
    color: #d1d5db;
    text-decoration: none;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 5px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #2563eb;
    color: white;
}


/* MAIN */

.main {
    margin-left: 250px;
    padding: 30px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    font-size: 32px;
    margin-bottom: 8px;
}

.header p {
    color: #6b7280;
}


/* COURSE GRID */

.course-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}


/* CARD */

.course-card {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.icon {
    width: 55px;
    height: 55px;
    border-radius: 12px;
    background: #dbeafe;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    margin-bottom: 15px;
}

.course-card h2 {
    font-size: 20px;
    margin-bottom: 7px;
}

.code {
    color: #6b7280;
    font-size: 13px;
    margin-bottom: 12px;
}

.description {
    color: #6b7280;
    line-height: 1.5;
    min-height: 60px;
}

.info {
    margin-top: 15px;
    line-height: 1.8;
    color: #4b5563;
    font-size: 14px;
}


/* PROGRESS */

.progress-area {
    margin-top: 18px;
}

.progress-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: bold;
}

.progress {
    width: 100%;
    height: 9px;
    background: #e5e7eb;
    border-radius: 20px;
    overflow: hidden;
}

.progress-bar {
    height: 100%;
    background: #2563eb;
}


/* BUTTON */

.btn {
    display: block;
    text-align: center;
    margin-top: 18px;
    padding: 12px;
    border-radius: 8px;
    background: #2563eb;
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.btn:hover {
    background: #1d4ed8;
}


/* STATUS */

.status {
    display: inline-block;
    margin-top: 12px;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.active {
    background: #dcfce7;
    color: #166534;
}

.completed {
    background: #dbeafe;
    color: #1e40af;
}

.dropped {
    background: #fee2e2;
    color: #991b1b;
}


/* EMPTY */

.empty {
    background: white;
    padding: 70px 20px;
    border-radius: 15px;
    text-align: center;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 15px;
}

.empty h2 {
    margin-bottom: 10px;
}

.empty p {
    color: #6b7280;
    margin-bottom: 20px;
}

.empty .btn {
    display: inline-block;
}


/* RESPONSIVE */

@media(max-width:1000px) {

    .course-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:750px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
    }

    .course-grid {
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
        Student
    </div>


    <a
        href="student_dashboard.php"
    >
        🏠 Dashboard
    </a>


    <a
        href="courses.php"
        class="active"
    >
        📚 My Courses
    </a>


    <a
        href="student_browse_courses.php"
    >
        🔍 Browse Courses
    </a>


    <a
        href="student_materials.php"
    >
        📖 Materials
    </a>


    <a
        href="student_assignments.php"
    >
        📝 Assignments
    </a>


    <a
        href="student_quizzes.php"
    >
        🧠 Quizzes
    </a>


    <a
        href="student_certificates.php"
    >
        🏆 Certificates
    </a>


    <a
        href="notifications.php"
    >
        🔔 Notifications
    </a>


    <a
        href="student_profile.php"
    >
        👤 Profile
    </a>


    <div class="menu-title">
        Account
    </div>


    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">

    <div class="header">

        <h1>
            My Courses
        </h1>

        <p>
            Continue learning from your enrolled courses.
        </p>

    </div>


    <?php if (count($courses) > 0): ?>


        <div class="course-grid">


            <?php foreach ($courses as $course): ?>


                <div class="course-card">


                    <div class="icon">
                        📚
                    </div>


                    <h2>
                        <?= e($course['course_name']) ?>
                    </h2>


                    <div class="code">
                        <?= e($course['course_code']) ?>
                    </div>


                    <div class="description">

                        <?= e(
                            $course['description']
                            ?: 'No description available.'
                        ) ?>

                    </div>


                    <div class="info">

                        👨‍🏫
                        <strong>Teacher:</strong>
                        <?= e(
                            $course['teacher_name']
                            ?: 'Not assigned'
                        ) ?>

                        <br>

                        📊
                        <strong>Level:</strong>
                        <?= e($course['level']) ?>

                        <br>

                        ⏱️
                        <strong>Duration:</strong>
                        <?= e(
                            $course['duration']
                            ?: 'Not specified'
                        ) ?>

                    </div>


                    <!-- STATUS -->

                    <?php

                    $status = $course['status'];

                    $status_class = strtolower($status);

                    ?>


                    <span
                        class="status <?= e($status_class) ?>"
                    >
                        <?= e($status) ?>
                    </span>


                    <!-- PROGRESS -->

                    <div class="progress-area">

                        <div class="progress-header">

                            <span>
                                Progress
                            </span>

                            <span>
                                <?= (int)$course['progress'] ?>%
                            </span>

                        </div>


                        <div class="progress">

                            <div
                                class="progress-bar"
                                style="width: <?= max(0, min(100, (int)$course['progress'])) ?>%;"
                            ></div>

                        </div>

                    </div>


                    <a
                        href="student_course_details.php?course_id=<?= (int)$course['course_id'] ?>"
                        class="btn"
                    >
                        Continue Learning →
                    </a>


                </div>


            <?php endforeach; ?>


        </div>


    <?php else: ?>


        <div class="empty">

            <div class="empty-icon">
                📚
            </div>


            <h2>
                No Courses Yet
            </h2>


            <p>
                You haven't enrolled in any course yet.
            </p>


            <a
                href="student_browse_courses.php"
                class="btn"
            >
                Browse Courses
            </a>

        </div>


    <?php endif; ?>


</div>

</body>

</html>