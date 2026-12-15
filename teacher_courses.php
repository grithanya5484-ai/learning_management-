<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

if ($_SESSION["role"] !== "Teacher") {
    header("Location: index.php");
    exit;
}

$teacher_id = $_SESSION["user_id"];
$full_name = $_SESSION["full_name"];

$message = "";
$error = "";

/* -------------------------------------------------
   DELETE COURSE
------------------------------------------------- */

if (isset($_GET["delete"]) && is_numeric($_GET["delete"])) {

    $course_id = (int)$_GET["delete"];

    $sql = "DELETE FROM courses
            WHERE course_id = ?
            AND teacher_id = ?";

    $stmt = $conn->prepare($sql);

    if ($stmt) {

        $stmt->bind_param("ii", $course_id, $teacher_id);

        if ($stmt->execute()) {
            $message = "Course deleted successfully.";
        } else {
            $error = "Unable to delete course.";
        }

        $stmt->close();

    } else {
        $error = "Database error: " . $conn->error;
    }
}


/* -------------------------------------------------
   ADD COURSE
------------------------------------------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["action"])
    && $_POST["action"] === "add") {

    $course_name = trim($_POST["course_name"] ?? "");
    $course_code = trim($_POST["course_code"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $duration = trim($_POST["duration"] ?? "");
    $level = $_POST["level"] ?? "Beginner";

    if ($course_name === "" || $course_code === "") {

        $error = "Course name and course code are required.";

    } else {

        /* Check duplicate course code */

        $check = $conn->prepare(
            "SELECT course_id
             FROM courses
             WHERE course_code = ?
             LIMIT 1"
        );

        if ($check) {

            $check->bind_param("s", $course_code);
            $check->execute();

            $check_result = $check->get_result();

            if ($check_result->num_rows > 0) {

                $error = "Course code already exists.";

            } else {

                $sql = "INSERT INTO courses
                        (
                            course_name,
                            course_code,
                            description,
                            category,
                            teacher_id,
                            duration,
                            level
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)";

                $stmt = $conn->prepare($sql);

                if ($stmt) {

                    $stmt->bind_param(
                        "ssssiss",
                        $course_name,
                        $course_code,
                        $description,
                        $category,
                        $teacher_id,
                        $duration,
                        $level
                    );

                    if ($stmt->execute()) {
                        $message = "Course created successfully.";
                    } else {
                        $error = "Unable to create course.";
                    }

                    $stmt->close();

                } else {
                    $error = "Database error: " . $conn->error;
                }
            }

            $check->close();

        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}


/* -------------------------------------------------
   UPDATE COURSE
------------------------------------------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["action"])
    && $_POST["action"] === "update") {

    $course_id = (int)($_POST["course_id"] ?? 0);

    $course_name = trim($_POST["course_name"] ?? "");
    $course_code = trim($_POST["course_code"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $duration = trim($_POST["duration"] ?? "");
    $level = $_POST["level"] ?? "Beginner";
    $status = $_POST["status"] ?? "Active";

    if ($course_id <= 0 || $course_name === "" || $course_code === "") {

        $error = "Please enter all required course details.";

    } else {

        $sql = "UPDATE courses
                SET
                    course_name = ?,
                    course_code = ?,
                    description = ?,
                    category = ?,
                    duration = ?,
                    level = ?,
                    status = ?
                WHERE course_id = ?
                AND teacher_id = ?";

        $stmt = $conn->prepare($sql);

        if ($stmt) {

            $stmt->bind_param(
                "sssssssii",
                $course_name,
                $course_code,
                $description,
                $category,
                $duration,
                $level,
                $status,
                $course_id,
                $teacher_id
            );

            if ($stmt->execute()) {
                $message = "Course updated successfully.";
            } else {
                $error = "Unable to update course.";
            }

            $stmt->close();

        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}


/* -------------------------------------------------
   EDIT COURSE
------------------------------------------------- */

$edit_course = null;

if (isset($_GET["edit"]) && is_numeric($_GET["edit"])) {

    $edit_id = (int)$_GET["edit"];

    $sql = "SELECT *
            FROM courses
            WHERE course_id = ?
            AND teacher_id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);

    if ($stmt) {

        $stmt->bind_param("ii", $edit_id, $teacher_id);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $edit_course = $result->fetch_assoc();
        }

        $stmt->close();
    }
}


/* -------------------------------------------------
   FETCH COURSES
------------------------------------------------- */

$sql = "SELECT
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.duration,
            c.level,
            c.status,
            c.created_at,
            COUNT(DISTINCT e.student_id) AS student_count
        FROM courses c
        LEFT JOIN enrollments e
            ON c.course_id = e.course_id
        WHERE c.teacher_id = ?
        GROUP BY
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.duration,
            c.level,
            c.status,
            c.created_at
        ORDER BY c.created_at DESC";

$stmt = $conn->prepare($sql);

$courses = [];

if ($stmt) {

    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $courses[] = $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Courses - LearnHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, Helvetica, sans-serif;
}

body {
    background: #f4f7fb;
    color: #1e293b;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: #172554;
    color: white;
    padding: 25px 18px;
}

.logo {
    font-size: 28px;
    font-weight: bold;
    padding: 0 12px 30px;
}

.logo span {
    color: #818cf8;
}

.menu-title {
    color: #94a3b8;
    font-size: 12px;
    text-transform: uppercase;
    margin: 15px 12px 10px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    margin: 5px 0;
    border-radius: 10px;
    color: #cbd5e1;
    text-decoration: none;
    font-size: 14px;
}

.menu a:hover,
.menu a.active {
    background: #4f46e5;
    color: white;
}

.logout {
    position: absolute;
    bottom: 25px;
    left: 18px;
    right: 18px;
}

.logout a {
    display: block;
    text-align: center;
    padding: 12px;
    background: #dc2626;
    color: white;
    border-radius: 10px;
    text-decoration: none;
    font-weight: bold;
}

/* MAIN */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

.topbar {
    height: 75px;
    background: white;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 35px;
}

.topbar h2 {
    color: #172554;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: #4f46e5;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.profile-info strong {
    display: block;
    font-size: 14px;
}

.profile-info small {
    color: #64748b;
}

/* CONTENT */

.content {
    padding: 30px 35px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.page-header h1 {
    color: #172554;
    margin-bottom: 6px;
}

.page-header p {
    color: #64748b;
}

.add-btn {
    background: #4f46e5;
    color: white;
    padding: 12px 18px;
    border-radius: 9px;
    text-decoration: none;
    font-weight: bold;
    border: none;
    cursor: pointer;
}

/* MESSAGE */

.message {
    padding: 13px 16px;
    border-radius: 9px;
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

/* FORM */

.form-card {
    background: white;
    border-radius: 16px;
    padding: 25px;
    border: 1px solid #e2e8f0;
    margin-bottom: 30px;
}

.form-card h2 {
    color: #172554;
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-weight: bold;
    font-size: 13px;
    color: #334155;
    margin-bottom: 7px;
}

.form-group input,
.form-group textarea,
.form-group select {
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
}

.form-group textarea {
    min-height: 100px;
    resize: vertical;
}

.form-group input:focus,
.form-group textarea:focus,
.form-group select:focus {
    border-color: #4f46e5;
}

.form-actions {
    margin-top: 20px;
    display: flex;
    gap: 10px;
}

.cancel-btn {
    padding: 12px 18px;
    background: #e2e8f0;
    color: #334155;
    border-radius: 8px;
    text-decoration: none;
    font-weight: bold;
}

/* TABLE */

.table-card {
    background: white;
    border-radius: 16px;
    border: 1px solid #e2e8f0;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f8fafc;
    color: #475569;
    text-align: left;
    padding: 15px;
    font-size: 13px;
}

td {
    padding: 15px;
    border-top: 1px solid #e2e8f0;
    font-size: 13px;
}

.course-name {
    font-weight: bold;
    color: #172554;
}

.code {
    color: #64748b;
    font-size: 12px;
    margin-top: 4px;
}

.status {
    padding: 5px 9px;
    border-radius: 6px;
    font-size: 11px;
    background: #dcfce7;
    color: #166534;
}

.actions {
    display: flex;
    gap: 7px;
}

.edit-btn {
    background: #eef2ff;
    color: #4338ca;
    padding: 7px 10px;
    border-radius: 6px;
    text-decoration: none;
}

.delete-btn {
    background: #fee2e2;
    color: #b91c1c;
    padding: 7px 10px;
    border-radius: 6px;
    text-decoration: none;
}

.empty {
    text-align: center;
    padding: 50px;
    color: #64748b;
}

@media (max-width: 800px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .logout {
        position: relative;
        left: auto;
        right: auto;
        bottom: auto;
        margin-top: 20px;
    }

    .main {
        margin-left: 0;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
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
        Teacher Menu
    </div>

    <div class="menu">

        <a href="teacher_dashboard.php">
            🏠 Dashboard
        </a>

        <a href="teacher_courses.php" class="active">
            📚 My Courses
        </a>

        <a href="teacher_students.php">
            👥 Students
        </a>

        <a href="teacher_materials.php">
            📄 Materials
        </a>

        <a href="teacher_assignments.php">
            📝 Assignments
        </a>

        <a href="teacher_quizzes.php">
            🧠 Quizzes
        </a>

        <a href="teacher_results.php">
            📊 Results
        </a>

    </div>

    <div class="menu-title">
        Account
    </div>

    <div class="menu">

        <a href="notifications.php">
            🔔 Notifications
        </a>

    </div>

    <div class="logout">

        <a href="logout.php">
            🚪 Logout
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="main">


    <div class="topbar">

        <h2>My Courses</h2>

        <div class="profile">

            <div class="avatar">
                <?php echo strtoupper(substr($full_name, 0, 1)); ?>
            </div>

            <div class="profile-info">

                <strong>
                    <?php echo htmlspecialchars($full_name); ?>
                </strong>

                <small>
                    Teacher
                </small>

            </div>

        </div>

    </div>


    <div class="content">


        <div class="page-header">

            <div>

                <h1>
                    My Courses 📚
                </h1>

                <p>
                    Create and manage your courses.
                </p>

            </div>

            <?php if (!$edit_course): ?>

                <a
                    href="?add=1"
                    class="add-btn"
                >
                    + Create Course
                </a>

            <?php endif; ?>

        </div>


        <!-- MESSAGES -->

        <?php if ($message !== ""): ?>

            <div class="message success">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <?php if ($error !== ""): ?>

            <div class="message error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <!-- ADD FORM -->

        <?php if (isset($_GET["add"]) && !$edit_course): ?>

            <div class="form-card">

                <h2>
                    Create New Course
                </h2>

                <form method="POST">

                    <input
                        type="hidden"
                        name="action"
                        value="add"
                    >

                    <div class="form-grid">

                        <div class="form-group">

                            <label>
                                Course Name *
                            </label>

                            <input
                                type="text"
                                name="course_name"
                                placeholder="Example: Python Programming"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Course Code *
                            </label>

                            <input
                                type="text"
                                name="course_code"
                                placeholder="Example: PY101"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Category
                            </label>

                            <input
                                type="text"
                                name="category"
                                placeholder="Example: Programming"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Duration
                            </label>

                            <input
                                type="text"
                                name="duration"
                                placeholder="Example: 8 Weeks"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Level
                            </label>

                            <select name="level">

                                <option value="Beginner">
                                    Beginner
                                </option>

                                <option value="Intermediate">
                                    Intermediate
                                </option>

                                <option value="Advanced">
                                    Advanced
                                </option>

                            </select>

                        </div>


                        <div class="form-group full">

                            <label>
                                Description
                            </label>

                            <textarea
                                name="description"
                                placeholder="Enter course description..."
                            ></textarea>

                        </div>

                    </div>


                    <div class="form-actions">

                        <button
                            type="submit"
                            class="add-btn"
                        >
                            Create Course
                        </button>

                        <a
                            href="teacher_courses.php"
                            class="cancel-btn"
                        >
                            Cancel
                        </a>

                    </div>

                </form>

            </div>

        <?php endif; ?>


        <!-- EDIT FORM -->

        <?php if ($edit_course): ?>

            <div class="form-card">

                <h2>
                    Edit Course ✏️
                </h2>

                <form method="POST">

                    <input
                        type="hidden"
                        name="action"
                        value="update"
                    >

                    <input
                        type="hidden"
                        name="course_id"
                        value="<?php echo (int)$edit_course["course_id"]; ?>"
                    >

                    <div class="form-grid">


                        <div class="form-group">

                            <label>
                                Course Name *
                            </label>

                            <input
                                type="text"
                                name="course_name"
                                value="<?php echo htmlspecialchars($edit_course["course_name"]); ?>"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Course Code *
                            </label>

                            <input
                                type="text"
                                name="course_code"
                                value="<?php echo htmlspecialchars($edit_course["course_code"]); ?>"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Category
                            </label>

                            <input
                                type="text"
                                name="category"
                                value="<?php echo htmlspecialchars($edit_course["category"]); ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Duration
                            </label>

                            <input
                                type="text"
                                name="duration"
                                value="<?php echo htmlspecialchars($edit_course["duration"]); ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Level
                            </label>

                            <select name="level">

                                <option value="Beginner"
                                    <?php echo $edit_course["level"] === "Beginner" ? "selected" : ""; ?>>
                                    Beginner
                                </option>

                                <option value="Intermediate"
                                    <?php echo $edit_course["level"] === "Intermediate" ? "selected" : ""; ?>>
                                    Intermediate
                                </option>

                                <option value="Advanced"
                                    <?php echo $edit_course["level"] === "Advanced" ? "selected" : ""; ?>>
                                    Advanced
                                </option>

                            </select>

                        </div>


                        <div class="form-group">

                            <label>
                                Status
                            </label>

                            <select name="status">

                                <option value="Active"
                                    <?php echo $edit_course["status"] === "Active" ? "selected" : ""; ?>>
                                    Active
                                </option>

                                <option value="Inactive"
                                    <?php echo $edit_course["status"] === "Inactive" ? "selected" : ""; ?>>
                                    Inactive
                                </option>

                            </select>

                        </div>


                        <div class="form-group full">

                            <label>
                                Description
                            </label>

                            <textarea
                                name="description"
                            ><?php echo htmlspecialchars($edit_course["description"]); ?></textarea>

                        </div>

                    </div>


                    <div class="form-actions">

                        <button
                            type="submit"
                            class="add-btn"
                        >
                            Save Changes
                        </button>

                        <a
                            href="teacher_courses.php"
                            class="cancel-btn"
                        >
                            Cancel
                        </a>

                    </div>

                </form>

            </div>

        <?php endif; ?>


        <!-- COURSE TABLE -->

        <div class="table-card">

            <?php if (count($courses) > 0): ?>

                <table>

                    <thead>

                        <tr>

                            <th>Course</th>

                            <th>Category</th>

                            <th>Level</th>

                            <th>Students</th>

                            <th>Status</th>

                            <th>Actions</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($courses as $course): ?>

                        <tr>

                            <td>

                                <div class="course-name">
                                    <?php echo htmlspecialchars($course["course_name"]); ?>
                                </div>

                                <div class="code">
                                    <?php echo htmlspecialchars($course["course_code"]); ?>
                                </div>

                            </td>


                            <td>
                                <?php echo htmlspecialchars($course["category"] ?: "-"); ?>
                            </td>


                            <td>
                                <?php echo htmlspecialchars($course["level"]); ?>
                            </td>


                            <td>
                                👥 <?php echo (int)$course["student_count"]; ?>
                            </td>


                            <td>

                                <span class="status">

                                    <?php
                                    echo htmlspecialchars($course["status"]);
                                    ?>

                                </span>

                            </td>


                            <td>

                                <div class="actions">

                                    <a
                                        href="?edit=<?php echo (int)$course["course_id"]; ?>"
                                        class="edit-btn"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        href="?delete=<?php echo (int)$course["course_id"]; ?>"
                                        class="delete-btn"
                                        onclick="return confirm('Are you sure you want to delete this course?');"
                                    >
                                        Delete
                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    <h2>
                        📚 No Courses Created
                    </h2>

                    <p style="margin-top:10px;">
                        Create your first course using the button above.
                    </p>

                </div>

            <?php endif; ?>

        </div>


    </div>

</div>

</body>

</html>