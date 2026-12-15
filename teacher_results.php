<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Teacher") {
    header("Location: index.php");
    exit;
}

$teacher_id = (int)$_SESSION["user_id"];

$message = "";
$error = "";

/* =========================
   GRADE ASSIGNMENT
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["grade_assignment"])) {

    $submission_id = (int)($_POST["submission_id"] ?? 0);
    $marks = (int)($_POST["marks"] ?? 0);
    $feedback = trim($_POST["feedback"] ?? "");

    $stmt = $conn->prepare("
        SELECT
            s.submission_id,
            a.max_marks
        FROM assignment_submissions s
        INNER JOIN assignments a
            ON s.assignment_id = a.assignment_id
        INNER JOIN courses c
            ON a.course_id = c.course_id
        WHERE s.submission_id = ?
        AND c.teacher_id = ?
    ");

    $stmt->bind_param("ii", $submission_id, $teacher_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        $error = "Invalid submission.";

    } else {

        $submission = $result->fetch_assoc();

        if ($marks < 0 || $marks > (int)$submission["max_marks"]) {

            $error = "Marks must be between 0 and maximum marks.";

        } else {

            $update = $conn->prepare("
                UPDATE assignment_submissions
                SET
                    marks = ?,
                    feedback = ?,
                    status = 'Graded'
                WHERE submission_id = ?
            ");

            $update->bind_param(
                "isi",
                $marks,
                $feedback,
                $submission_id
            );

            if ($update->execute()) {
                $message = "Assignment graded successfully.";
            } else {
                $error = "Unable to grade assignment.";
            }

            $update->close();
        }
    }

    $stmt->close();
}

/* =========================
   QUIZ RESULTS
========================= */

$quiz_results = [];

$stmt = $conn->prepare("
    SELECT
        qr.result_id,
        qr.score,
        qr.total_marks,
        qr.attempted_at,
        u.full_name AS student_name,
        u.email,
        q.title AS quiz_title,
        c.course_name
    FROM quiz_results qr
    INNER JOIN users u
        ON qr.student_id = u.user_id
    INNER JOIN quizzes q
        ON qr.quiz_id = q.quiz_id
    INNER JOIN courses c
        ON q.course_id = c.course_id
    WHERE c.teacher_id = ?
    ORDER BY qr.attempted_at DESC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $quiz_results[] = $row;
}

$stmt->close();

/* =========================
   ASSIGNMENT SUBMISSIONS
========================= */

$submissions = [];

$stmt = $conn->prepare("
    SELECT
        s.submission_id,
        s.submission_file,
        s.submission_text,
        s.submitted_at,
        s.marks,
        s.feedback,
        s.status,
        u.full_name AS student_name,
        u.email,
        a.title AS assignment_title,
        a.max_marks,
        c.course_name
    FROM assignment_submissions s
    INNER JOIN users u
        ON s.student_id = u.user_id
    INNER JOIN assignments a
        ON s.assignment_id = a.assignment_id
    INNER JOIN courses c
        ON a.course_id = c.course_id
    WHERE c.teacher_id = ?
    ORDER BY s.submitted_at DESC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $submissions[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Results | LearnHub</title>

<style>

* {
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body {
    font-family:Arial,sans-serif;
    background:#f5f7fb;
    color:#1f2937;
}

.sidebar {
    position:fixed;
    left:0;
    top:0;
    width:250px;
    height:100vh;
    background:#111827;
    padding:25px 18px;
}

.logo {
    color:white;
    font-size:26px;
    font-weight:bold;
    margin-bottom:35px;
}

.logo span {
    color:#60a5fa;
}

.menu-title {
    color:#9ca3af;
    font-size:11px;
    margin:20px 10px 10px;
    text-transform:uppercase;
}

.sidebar a {
    display:block;
    color:#d1d5db;
    text-decoration:none;
    padding:12px 14px;
    border-radius:10px;
    margin-bottom:5px;
}

.sidebar a:hover,
.sidebar a.active {
    background:#2563eb;
    color:white;
}

.main {
    margin-left:250px;
    padding:30px;
}

.header {
    margin-bottom:25px;
}

.header h1 {
    font-size:30px;
}

.header p {
    color:#6b7280;
    margin-top:5px;
}

.card {
    background:white;
    border-radius:16px;
    padding:25px;
    margin-bottom:25px;
    box-shadow:0 3px 12px rgba(0,0,0,.06);
}

.card h2 {
    margin-bottom:8px;
}

.subtitle {
    color:#6b7280;
    margin-bottom:20px;
}

.alert {
    padding:14px;
    border-radius:10px;
    margin-bottom:20px;
}

.success {
    background:#dcfce7;
    color:#166534;
}

.error {
    background:#fee2e2;
    color:#991b1b;
}

.table-wrap {
    overflow-x:auto;
}

table {
    width:100%;
    border-collapse:collapse;
}

th {
    text-align:left;
    background:#f9fafb;
    padding:14px;
    font-size:13px;
}

td {
    padding:15px;
    border-top:1px solid #e5e7eb;
}

.badge {
    display:inline-block;
    padding:5px 9px;
    border-radius:20px;
    font-size:12px;
}

.graded {
    background:#dcfce7;
    color:#15803d;
}

.submitted {
    background:#dbeafe;
    color:#1d4ed8;
}

.empty {
    text-align:center;
    padding:45px;
    color:#6b7280;
}

.grade-form {
    display:flex;
    flex-direction:column;
    gap:7px;
}

.grade-form input,
.grade-form textarea {
    padding:8px;
    border:1px solid #d1d5db;
    border-radius:7px;
}

.grade-form textarea {
    min-height:60px;
}

.btn {
    border:none;
    padding:9px 12px;
    border-radius:7px;
    cursor:pointer;
    font-weight:600;
}

.primary {
    background:#2563eb;
    color:white;
}

@media(max-width:800px) {

    .sidebar {
        position:relative;
        width:100%;
        height:auto;
    }

    .main {
        margin-left:0;
        padding:20px;
    }
}

</style>

</head>

<body>

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="menu-title">Main</div>

    <a href="teacher_dashboard.php">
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

    <a href="teacher_results.php" class="active">
        📈 Results
    </a>

    <div class="menu-title">Students</div>

    <a href="teacher_students.php">
        👨‍🎓 Students
    </a>

    <div class="menu-title">Account</div>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<div class="main">

    <div class="header">

        <h1>📈 Results</h1>

        <p>
            View quiz results and grade student assignments.
        </p>

    </div>


    <?php if ($message): ?>

        <div class="alert success">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="alert error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <!-- QUIZ RESULTS -->

    <div class="card">

        <h2>
            🧠 Quiz Results
        </h2>

        <p class="subtitle">
            Student scores from your quizzes.
        </p>


        <?php if (count($quiz_results) === 0): ?>

            <div class="empty">

                <h3>
                    No quiz results yet
                </h3>

                <p style="margin-top:8px;">
                    Results will appear after students attempt your quizzes.
                </p>

            </div>

        <?php else: ?>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>Student</th>
                        <th>Course</th>
                        <th>Quiz</th>
                        <th>Score</th>
                        <th>Percentage</th>
                        <th>Date</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($quiz_results as $result): ?>

                    <?php

                    $total = (int)$result["total_marks"];

                    $score = (int)$result["score"];

                    $percentage = $total > 0
                        ? round(($score / $total) * 100)
                        : 0;

                    ?>

                    <tr>

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $result["student_name"]
                                ) ?>
                            </strong>

                            <div style="
                                color:#6b7280;
                                font-size:12px;
                            ">

                                <?= htmlspecialchars(
                                    $result["email"]
                                ) ?>

                            </div>

                        </td>


                        <td>

                            <?= htmlspecialchars(
                                $result["course_name"]
                            ) ?>

                        </td>


                        <td>

                            <?= htmlspecialchars(
                                $result["quiz_title"]
                            ) ?>

                        </td>


                        <td>

                            <?= $score ?>
                            /
                            <?= $total ?>

                        </td>


                        <td>

                            <strong>
                                <?= $percentage ?>%
                            </strong>

                        </td>


                        <td>

                            <?= date(
                                "d M Y",
                                strtotime(
                                    $result["attempted_at"]
                                )
                            ) ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <?php endif; ?>

    </div>


    <!-- ASSIGNMENT SUBMISSIONS -->

    <div class="card">

        <h2>
            📝 Assignment Submissions
        </h2>

        <p class="subtitle">
            Review and grade student assignments.
        </p>


        <?php if (count($submissions) === 0): ?>

            <div class="empty">

                <h3>
                    No assignment submissions yet
                </h3>

                <p style="margin-top:8px;">
                    Student submissions will appear here.
                </p>

            </div>

        <?php else: ?>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>Student</th>
                        <th>Course</th>
                        <th>Assignment</th>
                        <th>Submission</th>
                        <th>Grade</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($submissions as $submission): ?>

                    <tr>

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $submission["student_name"]
                                ) ?>
                            </strong>

                            <div style="
                                color:#6b7280;
                                font-size:12px;
                            ">

                                <?= htmlspecialchars(
                                    $submission["email"]
                                ) ?>

                            </div>

                        </td>


                        <td>

                            <?= htmlspecialchars(
                                $submission["course_name"]
                            ) ?>

                        </td>


                        <td>

                            <?= htmlspecialchars(
                                $submission["assignment_title"]
                            ) ?>

                        </td>


                        <td>

                            <?php if (
                                !empty(
                                    $submission["submission_file"]
                                )
                            ): ?>

                                <a
                                    href="uploads/assignments/<?= htmlspecialchars(
                                        $submission["submission_file"]
                                    ) ?>"
                                    target="_blank">

                                    📎 View File

                                </a>

                            <?php endif; ?>


                            <?php if (
                                !empty(
                                    $submission["submission_text"]
                                )
                            ): ?>

                                <div style="
                                    margin-top:8px;
                                    color:#6b7280;
                                    font-size:12px;
                                ">

                                    <?= nl2br(
                                        htmlspecialchars(
                                            $submission["submission_text"]
                                        )
                                    ) ?>

                                </div>

                            <?php endif; ?>

                            <div style="
                                margin-top:7px;
                                font-size:12px;
                                color:#6b7280;
                            ">

                                Submitted:
                                <?= date(
                                    "d M Y H:i",
                                    strtotime(
                                        $submission["submitted_at"]
                                    )
                                ) ?>

                            </div>

                        </td>


                        <td>

                            <form
                                method="POST"
                                class="grade-form">

                                <input
                                    type="hidden"
                                    name="submission_id"
                                    value="<?= $submission["submission_id"] ?>"
                                >

                                <input
                                    type="number"
                                    name="marks"
                                    min="0"
                                    max="<?= $submission["max_marks"] ?>"
                                    value="<?= $submission["marks"] !== null
                                        ? (int)$submission["marks"]
                                        : "" ?>"
                                    placeholder="Marks"
                                    required
                                >

                                <textarea
                                    name="feedback"
                                    placeholder="Feedback..."><?= htmlspecialchars(
                                        $submission["feedback"] ?? ""
                                    ) ?></textarea>

                                <button
                                    type="submit"
                                    name="grade_assignment"
                                    class="btn primary">

                                    💾 Save Grade

                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <?php endif; ?>

    </div>

</div>

</body>

</html>