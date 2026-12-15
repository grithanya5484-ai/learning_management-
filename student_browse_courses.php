<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();
require_once "db.php";

/* =========================
   STUDENT LOGIN CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}

$student_id = (int) $_SESSION['user_id'];

$message = "";
$message_type = "";

/* =========================
   ENROLL IN COURSE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enroll_course'])) {

    $course_id = isset($_POST['course_id']) ? (int) $_POST['course_id'] : 0;

    if ($course_id <= 0) {
        $message = "Invalid course selected.";
        $message_type = "error";
    } else {

        /* Check course exists and is active */
        $stmt = $conn->prepare("
            SELECT course_id, course_name
            FROM courses
            WHERE course_id = ?
              AND status = 'Active'
            LIMIT 1
        ");

        $stmt->bind_param("i", $course_id);
        $stmt->execute();

        $course_result = $stmt->get_result();
        $course = $course_result->fetch_assoc();

        $stmt->close();

        if (!$course) {

            $message = "Course not found or inactive.";
            $message_type = "error";

        } else {

            /* Check existing enrollment */
            $stmt = $conn->prepare("
                SELECT enrollment_id, status
                FROM enrollments
                WHERE student_id = ?
                  AND course_id = ?
                LIMIT 1
            ");

            $stmt->bind_param("ii", $student_id, $course_id);
            $stmt->execute();

            $existing_result = $stmt->get_result();
            $existing = $existing_result->fetch_assoc();

            $stmt->close();

            if ($existing) {

                if ($existing['status'] === 'Dropped') {

                    /* Re-enroll */
                    $stmt = $conn->prepare("
                        UPDATE enrollments
                        SET status = 'Active',
                            progress = 0,
                            enrollment_date = CURRENT_TIMESTAMP
                        WHERE enrollment_id = ?
                    ");

                    $stmt->bind_param("i", $existing['enrollment_id']);
                    $stmt->execute();
                    $stmt->close();

                    $message = "You have successfully re-enrolled in " . $course['course_name'] . ".";
                    $message_type = "success";

                } else {

                    $message = "You are already enrolled in this course.";
                    $message_type = "info";
                }

            } else {

                /* New enrollment */
                $stmt = $conn->prepare("
                    INSERT INTO enrollments
                    (student_id, course_id, progress, status)
                    VALUES (?, ?, 0, 'Active')
                ");

                $stmt->bind_param("ii", $student_id, $course_id);
                $stmt->execute();
                $stmt->close();

                /* Create notification */
                $title = "Course Enrolled";
                $notification_message =
                    "You have successfully enrolled in " .
                    $course['course_name'] . ".";

                $notification_type = "success";

                $stmt = $conn->prepare("
                    INSERT INTO notifications
                    (user_id, title, message, notification_type)
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isss",
                    $student_id,
                    $title,
                    $notification_message,
                    $notification_type
                );

                $stmt->execute();
                $stmt->close();

                $message = "Successfully enrolled in " . $course['course_name'] . "!";
                $message_type = "success";
            }
        }
    }
}


/* =========================
   SEARCH / FILTER
========================= */

$search = isset($_GET['search'])
    ? trim($_GET['search'])
    : "";

$category = isset($_GET['category'])
    ? trim($_GET['category'])
    : "";

$level = isset($_GET['level'])
    ? trim($_GET['level'])
    : "";


/* =========================
   AVAILABLE CATEGORIES
========================= */

$categories = [];

$result = $conn->query("
    SELECT DISTINCT category
    FROM courses
    WHERE status = 'Active'
      AND category IS NOT NULL
      AND category <> ''
    ORDER BY category ASC
");

while ($row = $result->fetch_assoc()) {
    $categories[] = $row['category'];
}


/* =========================
   COURSE QUERY
========================= */

$sql = "
    SELECT
        c.course_id,
        c.course_name,
        c.course_code,
        c.description,
        c.category,
        c.duration,
        c.level,
        c.status,
        c.created_at,

        u.full_name AS teacher_name,

        COUNT(DISTINCT e.enrollment_id) AS student_count,

        COUNT(DISTINCT m.material_id) AS material_count,

        COUNT(DISTINCT a.assignment_id) AS assignment_count

    FROM courses c

    LEFT JOIN users u
        ON c.teacher_id = u.user_id

    LEFT JOIN enrollments e
        ON c.course_id = e.course_id
       AND e.status <> 'Dropped'

    LEFT JOIN materials m
        ON c.course_id = m.course_id

    LEFT JOIN assignments a
        ON c.course_id = a.course_id

    WHERE c.status = 'Active'
";


$params = [];
$types = "";


/* Search */
if ($search !== "") {

    $sql .= "
        AND (
            c.course_name LIKE ?
            OR c.course_code LIKE ?
            OR c.description LIKE ?
        )
    ";

    $search_value = "%" . $search . "%";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;

    $types .= "sss";
}


/* Category */
if ($category !== "") {

    $sql .= " AND c.category = ? ";

    $params[] = $category;
    $types .= "s";
}


/* Level */
if ($level !== "") {

    $sql .= " AND c.level = ? ";

    $params[] = $level;
    $types .= "s";
}


$sql .= "
    GROUP BY
        c.course_id,
        c.course_name,
        c.course_code,
        c.description,
        c.category,
        c.duration,
        c.level,
        c.status,
        c.created_at,
        u.full_name

    ORDER BY c.created_at DESC
";


$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$courses_result = $stmt->get_result();

$courses = [];

while ($row = $courses_result->fetch_assoc()) {
    $courses[] = $row;
}

$stmt->close();


/* =========================
   GET STUDENT ENROLLMENTS
========================= */

$enrolled_courses = [];

$stmt = $conn->prepare("
    SELECT course_id, status, progress
    FROM enrollments
    WHERE student_id = ?
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $enrolled_courses[(int)$row['course_id']] = $row;
}

$stmt->close();


/* =========================
   STATISTICS
========================= */

$total_available = count($courses);

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM enrollments
    WHERE student_id = ?
      AND status = 'Active'
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$my_courses = (int) $row['total'];

$stmt->close();


$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM enrollments
    WHERE student_id = ?
      AND status = 'Completed'
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$completed_courses = (int) $row['total'];

$stmt->close();


/* =========================
   HELPER
========================= */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Browse Courses - LearnHub</title>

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
    background: #111827;
    color: white;
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    font-size: 26px;
    font-weight: bold;
    margin-bottom: 30px;
    padding-left: 15px;
}

.logo span {
    color: #60a5fa;
}

.menu-title {
    color: #9ca3af;
    font-size: 12px;
    text-transform: uppercase;
    margin: 20px 15px 10px;
}

.sidebar a {
    display: block;
    color: #d1d5db;
    text-decoration: none;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 5px;
    transition: 0.2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #2563eb;
    color: white;
}


/* =========================
   MAIN
========================= */

.main {
    margin-left: 250px;
    padding: 30px;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.header h1 {
    font-size: 30px;
}

.header p {
    color: #6b7280;
    margin-top: 5px;
}


/* =========================
   ALERT
========================= */

.alert {
    padding: 14px 18px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-weight: 500;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
}

.alert.info {
    background: #dbeafe;
    color: #1e40af;
}


/* =========================
   STATS
========================= */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.stat-card h3 {
    font-size: 30px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #6b7280;
}


/* =========================
   SEARCH
========================= */

.search-box {
    background: white;
    padding: 20px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.search-form {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto auto;
    gap: 10px;
}

input,
select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    outline: none;
}

input:focus,
select:focus {
    border-color: #2563eb;
}

button,
.btn {
    border: none;
    padding: 12px 18px;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-weight: 600;
}

.search-btn {
    background: #2563eb;
    color: white;
}

.clear-btn {
    background: #e5e7eb;
    color: #374151;
}


/* =========================
   COURSE GRID
========================= */

.course-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.course-card {
    background: white;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    transition: 0.2s;
}

.course-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
}

.course-icon {
    width: 55px;
    height: 55px;
    background: #dbeafe;
    color: #2563eb;
    border-radius: 12px;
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

.course-code {
    color: #6b7280;
    font-size: 13px;
    margin-bottom: 12px;
}

.description {
    color: #6b7280;
    line-height: 1.5;
    min-height: 65px;
}

.badges {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    margin: 15px 0;
}

.badge {
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    background: #eef2ff;
    color: #4338ca;
}

.course-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin: 15px 0;
    font-size: 13px;
    color: #6b7280;
}

.teacher {
    margin-bottom: 15px;
    font-size: 14px;
}

.enroll-form {
    width: 100%;
}

.enroll-btn {
    width: 100%;
    background: #2563eb;
    color: white;
}

.enrolled-btn {
    width: 100%;
    background: #dcfce7;
    color: #166534;
    cursor: default;
}

.completed-btn {
    width: 100%;
    background: #e0e7ff;
    color: #3730a3;
    cursor: default;
}

.dropped-btn {
    width: 100%;
    background: #fef3c7;
    color: #92400e;
}


/* =========================
   EMPTY
========================= */

.empty {
    background: white;
    padding: 60px 20px;
    border-radius: 15px;
    text-align: center;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 50px;
    margin-bottom: 15px;
}

.empty h2 {
    margin-bottom: 8px;
}

.empty p {
    color: #6b7280;
}


/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {

    .course-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .search-form {
        grid-template-columns: 1fr 1fr;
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
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .course-grid {
        grid-template-columns: 1fr;
    }

    .search-form {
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

    <div class="menu-title">Student</div>

    <a href="student_dashboard.php">
        🏠 Dashboard
    </a>

    <a href="courses.php">
        📚 My Courses
    </a>

    <a href="student_browse_courses.php" class="active">
        🔍 Browse Courses
    </a>

    <a href="student_materials.php">
        📖 Materials
    </a>

    <a href="student_assignments.php">
        📝 Assignments
    </a>

    <a href="student_quizzes.php">
        🧠 Quizzes
    </a>

    <a href="student_certificates.php">
        🏆 Certificates
    </a>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="student_profile.php">
        👤 Profile
    </a>

    <div class="menu-title">Account</div>

    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- =========================
     MAIN CONTENT
========================= -->

<div class="main">

    <div class="header">

        <div>
            <h1>Browse Courses</h1>

            <p>
                Discover courses and start learning with LearnHub.
            </p>
        </div>

    </div>


    <!-- ALERT -->

    <?php if ($message !== ""): ?>

        <div class="alert <?= e($message_type) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <!-- STATS -->

    <div class="stats">

        <div class="stat-card">
            <h3><?= $total_available ?></h3>
            <p>Available Courses</p>
        </div>

        <div class="stat-card">
            <h3><?= $my_courses ?></h3>
            <p>My Active Courses</p>
        </div>

        <div class="stat-card">
            <h3><?= $completed_courses ?></h3>
            <p>Completed Courses</p>
        </div>

    </div>


    <!-- SEARCH -->

    <div class="search-box">

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search course name, code or description..."
                value="<?= e($search) ?>"
            >

            <select name="category">

                <option value="">
                    All Categories
                </option>

                <?php foreach ($categories as $cat): ?>

                    <option
                        value="<?= e($cat) ?>"
                        <?= $category === $cat ? 'selected' : '' ?>
                    >
                        <?= e($cat) ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <select name="level">

                <option value="">
                    All Levels
                </option>

                <option
                    value="Beginner"
                    <?= $level === 'Beginner' ? 'selected' : '' ?>
                >
                    Beginner
                </option>

                <option
                    value="Intermediate"
                    <?= $level === 'Intermediate' ? 'selected' : '' ?>
                >
                    Intermediate
                </option>

                <option
                    value="Advanced"
                    <?= $level === 'Advanced' ? 'selected' : '' ?>
                >
                    Advanced
                </option>

            </select>


            <button type="submit" class="search-btn">
                Search
            </button>


            <a
                href="student_browse_courses.php"
                class="clear-btn"
            >
                Clear
            </a>

        </form>

    </div>


    <!-- COURSES -->

    <?php if (count($courses) > 0): ?>

        <div class="course-grid">

            <?php foreach ($courses as $course): ?>

                <?php

                $course_id = (int) $course['course_id'];

                $enrollment = $enrolled_courses[$course_id] ?? null;

                ?>

                <div class="course-card">

                    <div class="course-icon">
                        📚
                    </div>


                    <h2>
                        <?= e($course['course_name']) ?>
                    </h2>


                    <div class="course-code">
                        <?= e($course['course_code']) ?>
                    </div>


                    <div class="description">

                        <?php

                        $description = trim(
                            (string)$course['description']
                        );

                        if ($description === "") {
                            echo "No course description available.";
                        } else {

                            echo e(
                                strlen($description) > 130
                                ? substr($description, 0, 130) . "..."
                                : $description
                            );

                        }

                        ?>

                    </div>


                    <div class="badges">

                        <?php if (!empty($course['category'])): ?>

                            <span class="badge">
                                <?= e($course['category']) ?>
                            </span>

                        <?php endif; ?>


                        <span class="badge">
                            <?= e($course['level']) ?>
                        </span>

                    </div>


                    <div class="teacher">

                        👨‍🏫

                        <strong>Teacher:</strong>

                        <?= e(
                            $course['teacher_name']
                            ?: 'Not assigned'
                        ) ?>

                    </div>


                    <div class="course-info">

                        <div>
                            ⏱️
                            <?= e(
                                $course['duration']
                                ?: 'Not specified'
                            ) ?>
                        </div>

                        <div>
                            👥
                            <?= (int)$course['student_count'] ?>
                            students
                        </div>

                        <div>
                            📖
                            <?= (int)$course['material_count'] ?>
                            materials
                        </div>

                        <div>
                            📝
                            <?= (int)$course['assignment_count'] ?>
                            assignments
                        </div>

                    </div>


                    <!-- ENROLLMENT STATUS -->

                    <?php if ($enrollment): ?>


                        <?php if ($enrollment['status'] === 'Active'): ?>

                            <a
                                href="student_course_details.php?course_id=<?= $course_id ?>"
                                class="btn enrolled-btn"
                            >
                                ✓ Enrolled -
                                <?= (int)$enrollment['progress'] ?>%
                            </a>


                        <?php elseif ($enrollment['status'] === 'Completed'): ?>

                            <a
                                href="student_course_details.php?course_id=<?= $course_id ?>"
                                class="btn completed-btn"
                            >
                                🏆 Completed
                            </a>


                        <?php elseif ($enrollment['status'] === 'Dropped'): ?>

                            <form method="POST" class="enroll-form">

                                <input
                                    type="hidden"
                                    name="course_id"
                                    value="<?= $course_id ?>"
                                >

                                <button
                                    type="submit"
                                    name="enroll_course"
                                    class="enroll-btn"
                                >
                                    🔄 Re-enroll
                                </button>

                            </form>

                        <?php endif; ?>


                    <?php else: ?>


                        <form
                            method="POST"
                            class="enroll-form"
                        >

                            <input
                                type="hidden"
                                name="course_id"
                                value="<?= $course_id ?>"
                            >

                            <button
                                type="submit"
                                name="enroll_course"
                                class="enroll-btn"
                            >
                                🚀 Enroll Now
                            </button>

                        </form>


                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>


    <?php else: ?>


        <div class="empty">

            <div class="empty-icon">
                🔍
            </div>

            <h2>
                No Courses Found
            </h2>

            <p>
                No active courses match your search or filter.
            </p>

            <br>

            <a
                href="student_browse_courses.php"
                class="btn search-btn"
            >
                View All Courses
            </a>

        </div>


    <?php endif; ?>

</div>


</body>

</html>