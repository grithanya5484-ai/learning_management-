<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();

require_once "db.php";


/* =========================
   LOGIN CHECK
========================= */

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}


$student_id = (int) $_SESSION['user_id'];

$course_id = isset($_GET['course_id'])
    ? (int) $_GET['course_id']
    : 0;


if ($course_id <= 0) {
    die("Invalid course ID.");
}


/* =========================
   CHECK ENROLLMENT
========================= */

$stmt = $conn->prepare("
    SELECT
        e.enrollment_id,
        e.progress,
        e.status,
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
      AND e.course_id = ?

    LIMIT 1
");

$stmt->bind_param(
    "ii",
    $student_id,
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$course = $result->fetch_assoc();

$stmt->close();


if (!$course) {

    die("
        <div style='font-family:Arial;padding:40px;text-align:center'>
            <h2>Course Not Found</h2>
            <p>You are not enrolled in this course.</p>
            <a href='student_browse_courses.php'>
                Browse Courses
            </a>
        </div>
    ");

}


/* =========================
   MATERIAL COUNT
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM materials
    WHERE course_id = ?
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();

$material_count = (int)$row['total'];

$stmt->close();


/* =========================
   ASSIGNMENT COUNT
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM assignments
    WHERE course_id = ?
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();

$assignment_count = (int)$row['total'];

$stmt->close();


/* =========================
   QUIZ COUNT
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM quizzes
    WHERE course_id = ?
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();

$quiz_count = (int)$row['total'];

$stmt->close();


/* =========================
   MATERIALS
========================= */

$materials = [];

$stmt = $conn->prepare("
    SELECT
        material_id,
        title,
        description,
        file_name,
        file_path,
        material_type,
        uploaded_at

    FROM materials

    WHERE course_id = ?

    ORDER BY uploaded_at DESC
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

$stmt->close();


/* =========================
   ASSIGNMENTS
========================= */

$assignments = [];

$stmt = $conn->prepare("
    SELECT
        assignment_id,
        title,
        description,
        due_date,
        max_marks

    FROM assignments

    WHERE course_id = ?

    ORDER BY due_date ASC
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $assignments[] = $row;
}

$stmt->close();


/* =========================
   QUIZZES
========================= */

$quizzes = [];

$stmt = $conn->prepare("
    SELECT
        quiz_id,
        title,
        description,
        total_marks,
        duration_minutes

    FROM quizzes

    WHERE course_id = ?

    ORDER BY created_at DESC
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $quizzes[] = $row;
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

<title>
    <?= e($course['course_name']) ?> - LearnHub
</title>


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


/* COURSE HEADER */

.course-header {

    background: white;

    padding: 30px;

    border-radius: 16px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);

    margin-bottom: 25px;
}

.course-header h1 {

    font-size: 32px;

    margin-bottom: 8px;
}

.course-code {

    color: #6b7280;

    margin-bottom: 20px;
}

.course-description {

    color: #6b7280;

    line-height: 1.6;

    margin-bottom: 20px;
}


/* INFO */

.course-info {

    display: flex;

    gap: 25px;

    flex-wrap: wrap;

    color: #4b5563;

    font-size: 14px;
}


/* PROGRESS */

.progress-section {

    background: white;

    padding: 25px;

    border-radius: 16px;

    margin-bottom: 25px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.progress-title {

    display: flex;

    justify-content: space-between;

    margin-bottom: 10px;

    font-weight: bold;
}

.progress-bar {

    width: 100%;

    height: 12px;

    background: #e5e7eb;

    border-radius: 20px;

    overflow: hidden;
}

.progress-fill {

    height: 100%;

    background: #2563eb;

    border-radius: 20px;

    width: <?= (int)$course['progress'] ?>%;
}


/* STATS */

.stats {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 20px;

    margin-bottom: 25px;
}

.stat {

    background: white;

    padding: 22px;

    border-radius: 14px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);

    text-align: center;
}

.stat h2 {

    font-size: 30px;

    margin-bottom: 5px;
}

.stat p {

    color: #6b7280;
}


/* SECTION */

.section {

    background: white;

    padding: 25px;

    border-radius: 16px;

    margin-bottom: 25px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.section h2 {

    margin-bottom: 20px;
}


/* ITEM */

.item {

    border: 1px solid #e5e7eb;

    padding: 18px;

    border-radius: 10px;

    margin-bottom: 12px;
}

.item h3 {

    margin-bottom: 7px;
}

.item p {

    color: #6b7280;

    margin-bottom: 10px;

    line-height: 1.5;
}

.item-meta {

    color: #6b7280;

    font-size: 13px;

    margin-bottom: 12px;
}


/* BUTTON */

.btn {

    display: inline-block;

    padding: 10px 16px;

    background: #2563eb;

    color: white;

    text-decoration: none;

    border-radius: 8px;

    font-weight: 600;
}

.btn:hover {

    background: #1d4ed8;
}


/* EMPTY */

.empty {

    padding: 30px;

    text-align: center;

    color: #6b7280;

    background: #f9fafb;

    border-radius: 10px;
}


/* MOBILE */

@media(max-width:900px) {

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


    <a href="student_dashboard.php">
        🏠 Dashboard
    </a>


    <a href="courses.php">
        📚 My Courses
    </a>


    <a href="student_browse_courses.php">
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


    <div class="menu-title">
        Account
    </div>


    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">


    <!-- COURSE HEADER -->

    <div class="course-header">

        <h1>
            <?= e($course['course_name']) ?>
        </h1>


        <div class="course-code">

            Course Code:
            <?= e($course['course_code']) ?>

        </div>


        <div class="course-description">

            <?= e(
                $course['description']
                ?: 'No course description available.'
            ) ?>

        </div>


        <div class="course-info">

            <span>
                👨‍🏫
                Teacher:
                <?= e(
                    $course['teacher_name']
                    ?: 'Not assigned'
                ) ?>
            </span>


            <span>
                📂
                Category:
                <?= e(
                    $course['category']
                    ?: 'General'
                ) ?>
            </span>


            <span>
                📊
                Level:
                <?= e($course['level']) ?>
            </span>


            <span>
                ⏱️
                Duration:
                <?= e(
                    $course['duration']
                    ?: 'Not specified'
                ) ?>
            </span>

        </div>

    </div>


    <!-- PROGRESS -->

    <div class="progress-section">

        <div class="progress-title">

            <span>
                Course Progress
            </span>

            <span>
                <?= (int)$course['progress'] ?>%
            </span>

        </div>


        <div class="progress-bar">

            <div class="progress-fill"></div>

        </div>

    </div>


    <!-- STATS -->

    <div class="stats">

        <div class="stat">

            <h2>
                <?= $material_count ?>
            </h2>

            <p>
                Learning Materials
            </p>

        </div>


        <div class="stat">

            <h2>
                <?= $assignment_count ?>
            </h2>

            <p>
                Assignments
            </p>

        </div>


        <div class="stat">

            <h2>
                <?= $quiz_count ?>
            </h2>

            <p>
                Quizzes
            </p>

        </div>

    </div>


    <!-- MATERIALS -->

    <div class="section">

        <h2>
            📖 Learning Materials
        </h2>


        <?php if (count($materials) > 0): ?>


            <?php foreach ($materials as $material): ?>

                <div class="item">

                    <h3>
                        <?= e($material['title']) ?>
                    </h3>


                    <p>

                        <?= e(
                            $material['description']
                            ?: 'No description available.'
                        ) ?>

                    </p>


                    <div class="item-meta">

                        Type:
                        <?= e($material['material_type']) ?>

                        &nbsp; | &nbsp;

                        Uploaded:
                        <?= e($material['uploaded_at']) ?>

                    </div>


                    <?php if (
                        !empty($material['file_path'])
                    ): ?>

                        <a
                            href="<?= e($material['file_path']) ?>"
                            target="_blank"
                            class="btn"
                        >
                            📂 Open Material
                        </a>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>


        <?php else: ?>

            <div class="empty">

                No learning materials have been added yet.

            </div>

        <?php endif; ?>

    </div>


    <!-- ASSIGNMENTS -->

    <div class="section">

        <h2>
            📝 Assignments
        </h2>


        <?php if (count($assignments) > 0): ?>


            <?php foreach ($assignments as $assignment): ?>

                <div class="item">

                    <h3>
                        <?= e($assignment['title']) ?>
                    </h3>


                    <p>

                        <?= e(
                            $assignment['description']
                            ?: 'No description available.'
                        ) ?>

                    </p>


                    <div class="item-meta">

                        Due Date:
                        <?= e(
                            $assignment['due_date']
                            ?: 'No due date'
                        ) ?>

                        &nbsp; | &nbsp;

                        Maximum Marks:
                        <?= (int)$assignment['max_marks'] ?>

                    </div>


                    <a
                        href="student_assignments.php"
                        class="btn"
                    >
                        📝 View Assignment
                    </a>

                </div>

            <?php endforeach; ?>


        <?php else: ?>

            <div class="empty">

                No assignments available.

            </div>

        <?php endif; ?>

    </div>


    <!-- QUIZZES -->

    <div class="section">

        <h2>
            🧠 Quizzes
        </h2>


        <?php if (count($quizzes) > 0): ?>


            <?php foreach ($quizzes as $quiz): ?>

                <div class="item">

                    <h3>
                        <?= e($quiz['title']) ?>
                    </h3>


                    <p>

                        <?= e(
                            $quiz['description']
                            ?: 'No description available.'
                        ) ?>

                    </p>


                    <div class="item-meta">

                        Total Marks:
                        <?= (int)$quiz['total_marks'] ?>

                        &nbsp; | &nbsp;

                        Duration:
                        <?= (int)$quiz['duration_minutes'] ?>
                        minutes

                    </div>


                    <a
                        href="take_quiz.php?quiz_id=<?= (int)$quiz['quiz_id'] ?>"
                        class="btn"
                    >
                        🧠 Take Quiz
                    </a>

                </div>

            <?php endforeach; ?>


        <?php else: ?>

            <div class="empty">

                No quizzes available.

            </div>

        <?php endif; ?>

    </div>


</div>

</body>

</html>