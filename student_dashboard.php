<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

/* =========================
   STUDENT LOGIN CHECK
========================= */

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}

$student_id = (int)$_SESSION['user_id'];

$student_name = $_SESSION['full_name']
    ?? $_SESSION['username']
    ?? 'Student';


/* =========================
   COURSE STATISTICS
========================= */

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_courses,
        COALESCE(ROUND(AVG(progress)), 0) AS average_progress,
        SUM(status = 'Completed') AS completed_courses
    FROM enrollments
    WHERE student_id = ?
      AND status != 'Dropped'
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$stats = $stmt->get_result()->fetch_assoc();

$stmt->close();

$total_courses = (int)($stats['total_courses'] ?? 0);
$average_progress = (int)($stats['average_progress'] ?? 0);
$completed_courses = (int)($stats['completed_courses'] ?? 0);


/* =========================
   ASSIGNMENT COUNT
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM assignments a
    INNER JOIN enrollments e
        ON a.course_id = e.course_id
    LEFT JOIN assignment_submissions s
        ON s.assignment_id = a.assignment_id
        AND s.student_id = ?
    WHERE e.student_id = ?
      AND e.status = 'Active'
      AND s.submission_id IS NULL
");

$stmt->bind_param(
    "ii",
    $student_id,
    $student_id
);

$stmt->execute();

$pending_assignments =
    (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();


/* =========================
   QUIZ COUNT
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM quizzes q
    INNER JOIN enrollments e
        ON q.course_id = e.course_id
    LEFT JOIN quiz_results r
        ON r.quiz_id = q.quiz_id
        AND r.student_id = ?
    WHERE e.student_id = ?
      AND e.status = 'Active'
      AND r.result_id IS NULL
");

$stmt->bind_param(
    "ii",
    $student_id,
    $student_id
);

$stmt->execute();

$pending_quizzes =
    (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();


/* =========================
   NOTIFICATIONS
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM notifications
    WHERE user_id = ?
      AND is_read = 0
");

$stmt->bind_param("i", $student_id);

$stmt->execute();

$unread_notifications =
    (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();


/* =========================
   RECENT COURSES
========================= */

$stmt = $conn->prepare("
    SELECT
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        c.duration,
        e.progress,
        e.status,
        u.full_name AS teacher_name
    FROM enrollments e

    INNER JOIN courses c
        ON e.course_id = c.course_id

    LEFT JOIN users u
        ON c.teacher_id = u.user_id

    WHERE e.student_id = ?
      AND e.status != 'Dropped'

    ORDER BY e.enrollment_date DESC

    LIMIT 6
");

$stmt->bind_param("i", $student_id);

$stmt->execute();

$recent_courses = $stmt->get_result();

$stmt->close();


/* =========================
   RECENT NOTIFICATIONS
========================= */

$stmt = $conn->prepare("
    SELECT
        notification_id,
        title,
        message,
        notification_type,
        is_read,
        created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");

$stmt->bind_param("i", $student_id);

$stmt->execute();

$notifications = $stmt->get_result();

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Student Dashboard | LearnHub</title>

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


/* =========================
   SIDEBAR
========================= */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;

    width: 250px;
    height: 100vh;

    background:
        linear-gradient(
            180deg,
            #111827,
            #172554
        );

    color: white;

    padding: 28px 18px;

    overflow-y: auto;
}

.logo {
    font-size: 28px;
    font-weight: 800;

    margin-bottom: 38px;

    padding-left: 10px;
}

.logo span {
    color: #38bdf8;
}

.menu-title {
    font-size: 12px;

    color: #9ca3af;

    font-weight: 700;

    margin: 20px 12px 10px;

    letter-spacing: 1px;
}

.menu {
    display: flex;
    flex-direction: column;

    gap: 6px;
}

.menu a {
    text-decoration: none;

    color: #d1d5db;

    padding: 13px 14px;

    border-radius: 10px;

    display: flex;
    align-items: center;

    gap: 12px;

    font-size: 15px;

    transition: 0.2s;
}

.menu a:hover {
    background: rgba(255,255,255,0.10);

    color: white;
}

.menu a.active {
    background:
        linear-gradient(
            90deg,
            #3b82f6,
            #0ea5e9
        );

    color: white;
}


/* =========================
   MAIN
========================= */

.main {
    margin-left: 250px;

    padding: 35px;
}


/* =========================
   HEADER
========================= */

.header {
    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 30px;
}

.header h1 {
    font-size: 32px;

    margin-bottom: 7px;
}

.header p {
    color: #6b7280;

    font-size: 15px;
}

.profile-badge {
    background: white;

    border: 1px solid #e5e7eb;

    padding: 11px 16px;

    border-radius: 12px;

    font-weight: 600;
}


/* =========================
   STATS
========================= */

.stats {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 18px;

    margin-bottom: 28px;
}

.stat {
    background: white;

    border: 1px solid #e5e7eb;

    border-radius: 16px;

    padding: 22px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.04);
}

.stat-icon {
    font-size: 27px;

    margin-bottom: 10px;
}

.stat h2 {
    font-size: 28px;

    margin-bottom: 5px;
}

.stat p {
    color: #6b7280;

    font-size: 13px;
}


/* =========================
   SECTION
========================= */

.section {
    background: white;

    border: 1px solid #e5e7eb;

    border-radius: 16px;

    padding: 24px;

    margin-bottom: 25px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.04);
}

.section-header {
    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 20px;
}

.section-header h2 {
    font-size: 21px;
}

.view-link {
    text-decoration: none;

    color: #1683e8;

    font-weight: 700;

    font-size: 14px;
}


/* =========================
   COURSE GRID
========================= */

.course-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;
}

.course-card {
    border: 1px solid #e5e7eb;

    border-radius: 14px;

    overflow: hidden;

    background: white;

    transition: 0.2s;
}

.course-card:hover {
    transform: translateY(-3px);

    box-shadow:
        0 8px 22px rgba(0,0,0,0.07);
}

.course-top {
    padding: 20px;

    background:
        linear-gradient(
            135deg,
            #eff6ff,
            #e0f2fe
        );
}

.course-code {
    display: inline-block;

    background: #dbeafe;

    color: #1d4ed8;

    padding: 5px 8px;

    border-radius: 6px;

    font-size: 11px;

    font-weight: 800;

    margin-bottom: 10px;
}

.course-top h3 {
    font-size: 18px;

    margin-bottom: 6px;
}

.course-teacher {
    font-size: 12px;

    color: #64748b;
}

.course-body {
    padding: 18px;
}

.course-info {
    display: flex;

    justify-content: space-between;

    font-size: 12px;

    color: #64748b;

    margin-bottom: 13px;
}

.progress-label {
    display: flex;

    justify-content: space-between;

    font-size: 12px;

    margin-bottom: 6px;
}

.progress-bar {
    height: 8px;

    background: #e5e7eb;

    border-radius: 20px;

    overflow: hidden;
}

.progress-fill {
    height: 100%;

    background:
        linear-gradient(
            90deg,
            #3b82f6,
            #06b6d4
        );

    border-radius: 20px;
}

.continue-btn {
    display: block;

    text-align: center;

    text-decoration: none;

    margin-top: 15px;

    background: #1683e8;

    color: white;

    padding: 11px;

    border-radius: 9px;

    font-size: 13px;

    font-weight: 700;
}

.continue-btn:hover {
    background: #0f6fc7;
}


/* =========================
   EMPTY COURSES
========================= */

.empty {
    text-align: center;

    padding: 45px 20px;
}

.empty-icon {
    font-size: 45px;

    margin-bottom: 12px;
}

.empty h3 {
    margin-bottom: 7px;
}

.empty p {
    color: #6b7280;

    margin-bottom: 18px;

    font-size: 14px;
}

.browse-btn {
    display: inline-block;

    text-decoration: none;

    background: #1683e8;

    color: white;

    padding: 11px 20px;

    border-radius: 9px;

    font-weight: 700;

    font-size: 14px;
}


/* =========================
   LOWER GRID
========================= */

.lower-grid {
    display: grid;

    grid-template-columns:
        1.4fr 1fr;

    gap: 22px;
}


/* =========================
   NOTIFICATIONS
========================= */

.notification {
    display: flex;

    gap: 13px;

    padding: 14px 0;

    border-bottom: 1px solid #eef2f7;
}

.notification:last-child {
    border-bottom: none;
}

.notification-icon {
    width: 38px;

    height: 38px;

    border-radius: 10px;

    background: #eff6ff;

    display: flex;

    align-items: center;

    justify-content: center;

    flex-shrink: 0;
}

.notification h4 {
    font-size: 14px;

    margin-bottom: 4px;
}

.notification p {
    font-size: 12px;

    color: #6b7280;

    line-height: 1.4;
}

.unread {
    font-weight: 700;
}


/* =========================
   QUICK ACTIONS
========================= */

.quick-actions {
    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 12px;
}

.quick-action {
    text-decoration: none;

    padding: 18px;

    border: 1px solid #e5e7eb;

    border-radius: 12px;

    color: #1f2937;

    transition: 0.2s;
}

.quick-action:hover {
    border-color: #93c5fd;

    background: #eff6ff;
}

.quick-action-icon {
    font-size: 25px;

    margin-bottom: 8px;
}

.quick-action strong {
    display: block;

    font-size: 14px;

    margin-bottom: 4px;
}

.quick-action span {
    font-size: 12px;

    color: #6b7280;
}


/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {

    .stats {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .course-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }
}

@media (max-width: 850px) {

    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;

        padding: 25px;
    }

    .lower-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {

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

    .stats,
    .course-grid {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>


<!-- =========================
     SIDEBAR
========================= -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>


    <div class="menu-title">
        MAIN
    </div>


    <div class="menu">

        <a
            href="student_dashboard.php"
            class="active"
        >
            📊
            <span>Dashboard</span>
        </a>


        <a href="courses.php">
            📚
            <span>My Courses</span>
        </a>


        <a href="student_browse_courses.php">
            🔎
            <span>Browse Courses</span>
        </a>


        <a href="student_materials.php">
            📁
            <span>Materials</span>
        </a>


        <a href="student_assignments.php">
            📄
            <span>Assignments</span>
        </a>


        <a href="student_quizzes.php">
            🧠
            <span>Quizzes</span>
        </a>


        <a href="student_certificates.php">
            🏆
            <span>Certificates</span>
        </a>

    </div>


    <div class="menu-title">
        ACCOUNT
    </div>


    <div class="menu">

        <a href="notifications.php">
            🔔
            <span>Notifications</span>
        </a>


        <a href="student_profile.php">
            👤
            <span>Profile</span>
        </a>


        <a href="logout.php">
            🚪
            <span>Logout</span>
        </a>

    </div>

</div>


<!-- =========================
     MAIN
========================= -->

<div class="main">


    <!-- HEADER -->

    <div class="header">

        <div>

            <h1>
                Welcome, <?php
                echo htmlspecialchars($student_name);
                ?> 👋
            </h1>

            <p>
                Continue your learning journey with LearnHub.
            </p>

        </div>


        <div class="profile-badge">

            🎓 Student

        </div>

    </div>


    <!-- =========================
         STATISTICS
    ========================= -->

    <div class="stats">


        <div class="stat">

            <div class="stat-icon">
                📚
            </div>

            <h2>
                <?php echo $total_courses; ?>
            </h2>

            <p>
                Enrolled Courses
            </p>

        </div>


        <div class="stat">

            <div class="stat-icon">
                📈
            </div>

            <h2>
                <?php echo $average_progress; ?>%
            </h2>

            <p>
                Average Progress
            </p>

        </div>


        <div class="stat">

            <div class="stat-icon">
                🏆
            </div>

            <h2>
                <?php echo $completed_courses; ?>
            </h2>

            <p>
                Completed Courses
            </p>

        </div>


        <div class="stat">

            <div class="stat-icon">
                📝
            </div>

            <h2>
                <?php echo $pending_assignments; ?>
            </h2>

            <p>
                Pending Assignments
            </p>

        </div>

    </div>


    <!-- =========================
         MY COURSES
    ========================= -->

    <div class="section">

        <div class="section-header">

            <div>

                <h2>
                    My Courses
                </h2>

            </div>

            <a
                href="courses.php"
                class="view-link"
            >
                View All →
            </a>

        </div>


        <?php if ($recent_courses->num_rows > 0): ?>


            <div class="course-grid">


                <?php while (
                    $course = $recent_courses->fetch_assoc()
                ): ?>


                    <?php

                    $progress =
                        max(
                            0,
                            min(
                                100,
                                (int)$course['progress']
                            )
                        );

                    ?>


                    <div class="course-card">


                        <div class="course-top">

                            <span class="course-code">

                                <?php
                                echo htmlspecialchars(
                                    $course['course_code']
                                );
                                ?>

                            </span>


                            <h3>

                                <?php
                                echo htmlspecialchars(
                                    $course['course_name']
                                );
                                ?>

                            </h3>


                            <div class="course-teacher">

                                👨‍🏫

                                <?php
                                echo htmlspecialchars(
                                    $course['teacher_name']
                                    ?? 'Teacher'
                                );
                                ?>

                            </div>

                        </div>


                        <div class="course-body">


                            <div class="course-info">

                                <span>
                                    📊
                                    <?php
                                    echo htmlspecialchars(
                                        $course['level']
                                    );
                                    ?>
                                </span>


                                <span>
                                    ⏱
                                    <?php
                                    echo htmlspecialchars(
                                        $course['duration']
                                        ?? 'N/A'
                                    );
                                    ?>
                                </span>

                            </div>


                            <div class="progress-label">

                                <span>
                                    Progress
                                </span>

                                <strong>
                                    <?php
                                    echo $progress;
                                    ?>%
                                </strong>

                            </div>


                            <div class="progress-bar">

                                <div
                                    class="progress-fill"
                                    style="
                                        width:
                                        <?php
                                        echo $progress;
                                        ?>%;
                                    "
                                ></div>

                            </div>


                            <a
                                href="student_course_details.php?course_id=<?php
                                    echo (int)$course['course_id'];
                                ?>"
                                class="continue-btn"
                            >

                                <?php
                                echo (
                                    $course['status']
                                    === 'Completed'
                                )
                                    ? 'View Course'
                                    : 'Continue Learning';
                                ?>

                            </a>


                        </div>

                    </div>


                <?php endwhile; ?>


            </div>


        <?php else: ?>


            <div class="empty">

                <div class="empty-icon">
                    📚
                </div>

                <h3>
                    You haven't enrolled in any course yet
                </h3>

                <p>
                    Browse available courses and start learning.
                </p>

                <a
                    href="student_browse_courses.php"
                    class="browse-btn"
                >
                    Browse Courses
                </a>

            </div>


        <?php endif; ?>

    </div>


    <!-- =========================
         LOWER SECTION
    ========================= -->

    <div class="lower-grid">


        <!-- NOTIFICATIONS -->

        <div class="section">

            <div class="section-header">

                <h2>
                    🔔 Recent Notifications
                </h2>

                <a
                    href="notifications.php"
                    class="view-link"
                >
                    View All →
                </a>

            </div>


            <?php if ($notifications->num_rows > 0): ?>


                <?php while (
                    $notification =
                    $notifications->fetch_assoc()
                ): ?>


                    <div class="notification">

                        <div class="notification-icon">

                            🔔

                        </div>


                        <div>

                            <h4
                                class="<?php
                                echo !$notification['is_read']
                                    ? 'unread'
                                    : '';
                                ?>"
                            >

                                <?php
                                echo htmlspecialchars(
                                    $notification['title']
                                );
                                ?>

                            </h4>


                            <p>

                                <?php
                                echo htmlspecialchars(
                                    $notification['message']
                                    ?? ''
                                );
                                ?>

                            </p>

                        </div>

                    </div>


                <?php endwhile; ?>


            <?php else: ?>


                <div class="empty">

                    <div class="empty-icon">
                        🔔
                    </div>

                    <p>
                        No notifications yet.
                    </p>

                </div>


            <?php endif; ?>

        </div>


        <!-- QUICK ACTIONS -->

        <div class="section">

            <div class="section-header">

                <h2>
                    ⚡ Quick Actions
                </h2>

            </div>


            <div class="quick-actions">


                <a
                    href="student_browse_courses.php"
                    class="quick-action"
                >

                    <div class="quick-action-icon">
                        🔎
                    </div>

                    <strong>
                        Browse Courses
                    </strong>

                    <span>
                        Find new courses
                    </span>

                </a>


                <a
                    href="student_assignments.php"
                    class="quick-action"
                >

                    <div class="quick-action-icon">
                        📝
                    </div>

                    <strong>
                        Assignments
                    </strong>

                    <span>
                        <?php
                        echo $pending_assignments;
                        ?>
                        pending
                    </span>

                </a>


                <a
                    href="student_quizzes.php"
                    class="quick-action"
                >

                    <div class="quick-action-icon">
                        🧠
                    </div>

                    <strong>
                        Quizzes
                    </strong>

                    <span>
                        <?php
                        echo $pending_quizzes;
                        ?>
                        available
                    </span>

                </a>


                <a
                    href="student_certificates.php"
                    class="quick-action"
                >

                    <div class="quick-action-icon">
                        🏆
                    </div>

                    <strong>
                        Certificates
                    </strong>

                    <span>
                        View achievements
                    </span>

                </a>


            </div>

        </div>


    </div>


</div>

</body>

</html>