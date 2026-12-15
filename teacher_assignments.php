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
   DELETE ASSIGNMENT
========================= */

if (isset($_GET["delete"])) {

    $assignment_id = (int)$_GET["delete"];

    $stmt = $conn->prepare("
        DELETE a
        FROM assignments a
        INNER JOIN courses c ON a.course_id = c.course_id
        WHERE a.assignment_id = ?
        AND c.teacher_id = ?
    ");

    $stmt->bind_param("ii", $assignment_id, $teacher_id);

    if ($stmt->execute()) {
        $message = "Assignment deleted successfully.";
    } else {
        $error = "Unable to delete assignment.";
    }

    $stmt->close();
}

/* =========================
   ADD ASSIGNMENT
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["add_assignment"])) {

    $course_id = (int)($_POST["course_id"] ?? 0);
    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $due_date = $_POST["due_date"] ?? "";
    $max_marks = (int)($_POST["max_marks"] ?? 100);

    if ($course_id <= 0 || $title === "") {

        $error = "Please fill all required fields.";

    } elseif ($max_marks <= 0) {

        $error = "Maximum marks must be greater than zero.";

    } else {

        /* Verify teacher owns course */

        $check = $conn->prepare("
            SELECT course_id
            FROM courses
            WHERE course_id = ?
            AND teacher_id = ?
        ");

        $check->bind_param("ii", $course_id, $teacher_id);
        $check->execute();

        $course_result = $check->get_result();

        if ($course_result->num_rows === 0) {

            $error = "Invalid course selected.";

        } else {

            $stmt = $conn->prepare("
                INSERT INTO assignments
                (
                    course_id,
                    title,
                    description,
                    due_date,
                    max_marks,
                    created_by
                )
                VALUES (?, ?, ?, NULLIF(?, ''), ?, ?)
            ");

            $stmt->bind_param(
                "isssii",
                $course_id,
                $title,
                $description,
                $due_date,
                $max_marks,
                $teacher_id
            );

            if ($stmt->execute()) {
                $message = "Assignment created successfully.";
            } else {
                $error = "Database error: " . $stmt->error;
            }

            $stmt->close();
        }

        $check->close();
    }
}

/* =========================
   COURSES
========================= */

$courses = [];

$stmt = $conn->prepare("
    SELECT course_id, course_name, course_code
    FROM courses
    WHERE teacher_id = ?
    ORDER BY course_name
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

$stmt->close();

/* =========================
   ASSIGNMENTS
========================= */

$assignments = [];

$stmt = $conn->prepare("
    SELECT
        a.assignment_id,
        a.title,
        a.description,
        a.due_date,
        a.max_marks,
        a.created_at,
        c.course_name,
        c.course_code,
        COUNT(s.submission_id) AS submission_count
    FROM assignments a
    INNER JOIN courses c
        ON a.course_id = c.course_id
    LEFT JOIN assignment_submissions s
        ON a.assignment_id = s.assignment_id
    WHERE c.teacher_id = ?
    GROUP BY
        a.assignment_id,
        a.title,
        a.description,
        a.due_date,
        a.max_marks,
        a.created_at,
        c.course_name,
        c.course_code
    ORDER BY a.created_at DESC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $assignments[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Assignments | LearnHub</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f7fb;
    color: #1f2937;
}

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: #111827;
    padding: 25px 18px;
    color: white;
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
    color: #9ca3af;
    font-size: 11px;
    margin: 20px 10px 10px;
    text-transform: uppercase;
}

.sidebar a {
    display: block;
    text-decoration: none;
    color: #d1d5db;
    padding: 12px 14px;
    border-radius: 10px;
    margin-bottom: 5px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #2563eb;
    color: white;
}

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

.card {
    background: white;
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.06);
}

.card h2 {
    margin-bottom: 8px;
}

.card-subtitle {
    color: #6b7280;
    margin-bottom: 20px;
}

.alert {
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.full {
    grid-column: 1 / -1;
}

label {
    font-weight: 600;
    margin-bottom: 7px;
    display: block;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: 9px;
    font-size: 14px;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

.btn {
    display: inline-block;
    border: none;
    padding: 11px 17px;
    border-radius: 9px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-danger {
    background: #fee2e2;
    color: #b91c1c;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    text-align: left;
    background: #f9fafb;
    padding: 14px;
    font-size: 13px;
}

td {
    padding: 15px 14px;
    border-top: 1px solid #e5e7eb;
}

.badge {
    padding: 5px 9px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 12px;
}

.empty {
    text-align: center;
    padding: 45px;
    color: #6b7280;
}

@media(max-width:800px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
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

    <a href="teacher_assignments.php" class="active">
        📝 Assignments
    </a>

    <a href="teacher_quizzes.php">
        🧠 Quizzes
    </a>

    <a href="teacher_results.php">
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

        <div>

            <h1>📝 Assignments</h1>

            <p>
                Create and manage assignments for your courses.
            </p>

        </div>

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


    <div class="card">

        <h2>➕ Create Assignment</h2>

        <p class="card-subtitle">
            Add a new assignment for your students.
        </p>

        <?php if (count($courses) === 0): ?>

            <div class="empty">

                <h3>No courses available</h3>

                <p style="margin:10px 0;">
                    Create a course first.
                </p>

                <a href="teacher_courses.php"
                   class="btn btn-primary">
                    Create Course
                </a>

            </div>

        <?php else: ?>

        <form method="POST">

            <div class="form-grid">

                <div>

                    <label>Course</label>

                    <select name="course_id" required>

                        <option value="">
                            Select Course
                        </option>

                        <?php foreach ($courses as $course): ?>

                            <option value="<?= $course["course_id"] ?>">

                                <?= htmlspecialchars($course["course_name"]) ?>
                                -
                                <?= htmlspecialchars($course["course_code"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div>

                    <label>Assignment Title</label>

                    <input
                        type="text"
                        name="title"
                        placeholder="Example: Python Basics Assignment"
                        required
                    >

                </div>


                <div class="full">

                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Enter assignment instructions..."
                    ></textarea>

                </div>


                <div>

                    <label>Due Date</label>

                    <input
                        type="date"
                        name="due_date"
                    >

                </div>


                <div>

                    <label>Maximum Marks</label>

                    <input
                        type="number"
                        name="max_marks"
                        value="100"
                        min="1"
                        required
                    >

                </div>

            </div>


            <div style="margin-top:20px;">

                <button
                    type="submit"
                    name="add_assignment"
                    class="btn btn-primary">

                    ➕ Create Assignment

                </button>

            </div>

        </form>

        <?php endif; ?>

    </div>


    <div class="card">

        <h2>📋 My Assignments</h2>

        <p class="card-subtitle">
            Assignments created for your courses.
        </p>


        <?php if (count($assignments) === 0): ?>

            <div class="empty">

                <h3>No assignments yet</h3>

                <p style="margin-top:8px;">
                    Create your first assignment above.
                </p>

            </div>

        <?php else: ?>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>Assignment</th>
                        <th>Course</th>
                        <th>Due Date</th>
                        <th>Marks</th>
                        <th>Submissions</th>
                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($assignments as $assignment): ?>

                    <tr>

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $assignment["title"]
                                ) ?>
                            </strong>

                            <?php if (!empty($assignment["description"])): ?>

                                <div style="
                                    color:#6b7280;
                                    font-size:12px;
                                    margin-top:5px;
                                ">

                                    <?= htmlspecialchars(
                                        $assignment["description"]
                                    ) ?>

                                </div>

                            <?php endif; ?>

                        </td>


                        <td>

                            <?= htmlspecialchars(
                                $assignment["course_name"]
                            ) ?>

                            <div style="
                                color:#6b7280;
                                font-size:12px;
                            ">

                                <?= htmlspecialchars(
                                    $assignment["course_code"]
                                ) ?>

                            </div>

                        </td>


                        <td>

                            <?php if ($assignment["due_date"]): ?>

                                <?= date(
                                    "d M Y",
                                    strtotime(
                                        $assignment["due_date"]
                                    )
                                ) ?>

                            <?php else: ?>

                                <span style="color:#6b7280;">
                                    No deadline
                                </span>

                            <?php endif; ?>

                        </td>


                        <td>

                            <span class="badge">

                                <?= (int)$assignment["max_marks"] ?>

                                marks

                            </span>

                        </td>


                        <td>

                            <?= (int)$assignment["submission_count"] ?>

                        </td>


                        <td>

                            <a
                                href="teacher_assignments.php?delete=<?= $assignment["assignment_id"] ?>"
                                class="btn btn-danger"
                                onclick="return confirm('Delete this assignment?');">

                                🗑 Delete

                            </a>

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