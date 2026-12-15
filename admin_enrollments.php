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

$message = "";
$message_type = "success";


// ----------------------------------------------------
// DELETE ENROLLMENT
// ----------------------------------------------------

if (
    isset($_GET["delete"]) &&
    is_numeric($_GET["delete"])
) {

    $enrollment_id = (int) $_GET["delete"];

    $stmt = $conn->prepare("
        DELETE FROM enrollments
        WHERE enrollment_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $enrollment_id
        );

        if ($stmt->execute()) {

            if ($stmt->affected_rows > 0) {

                $message =
                    "Enrollment deleted successfully.";

            } else {

                $message =
                    "Enrollment not found.";

                $message_type =
                    "error";
            }

        } else {

            $message =
                "Unable to delete enrollment.";

            $message_type =
                "error";
        }

        $stmt->close();

    } else {

        $message =
            "Database error.";

        $message_type =
            "error";
    }
}


// ----------------------------------------------------
// UPDATE ENROLLMENT STATUS
// ----------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_status"])
) {

    $enrollment_id =
        (int) (
            $_POST["enrollment_id"] ?? 0
        );

    $status =
        $_POST["status"] ?? "Active";

    $allowed_statuses = [
        "Active",
        "Completed",
        "Dropped"
    ];


    if (
        $enrollment_id <= 0 ||
        !in_array(
            $status,
            $allowed_statuses,
            true
        )
    ) {

        $message =
            "Invalid enrollment information.";

        $message_type =
            "error";

    } else {

        $stmt = $conn->prepare("
            UPDATE enrollments
            SET status = ?
            WHERE enrollment_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param(
                "si",
                $status,
                $enrollment_id
            );

            if ($stmt->execute()) {

                $message =
                    "Enrollment status updated successfully.";

            } else {

                $message =
                    "Unable to update enrollment.";

                $message_type =
                    "error";
            }

            $stmt->close();

        } else {

            $message =
                "Database error.";

            $message_type =
                "error";
        }
    }
}


// ----------------------------------------------------
// UPDATE PROGRESS
// ----------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_progress"])
) {

    $enrollment_id =
        (int) (
            $_POST["enrollment_id"] ?? 0
        );

    $progress =
        (int) (
            $_POST["progress"] ?? 0
        );


    if ($enrollment_id <= 0) {

        $message =
            "Invalid enrollment.";

        $message_type =
            "error";

    } elseif (
        $progress < 0 ||
        $progress > 100
    ) {

        $message =
            "Progress must be between 0 and 100.";

        $message_type =
            "error";

    } else {

        // Automatically mark completed when progress reaches 100

        if ($progress >= 100) {

            $stmt = $conn->prepare("
                UPDATE enrollments
                SET
                    progress = ?,
                    status = 'Completed'
                WHERE enrollment_id = ?
            ");

        } else {

            $stmt = $conn->prepare("
                UPDATE enrollments
                SET progress = ?
                WHERE enrollment_id = ?
            ");
        }


        if ($stmt) {

            $stmt->bind_param(
                "ii",
                $progress,
                $enrollment_id
            );

            if ($stmt->execute()) {

                $message =
                    "Course progress updated successfully.";

            } else {

                $message =
                    "Unable to update progress.";

                $message_type =
                    "error";
            }

            $stmt->close();

        } else {

            $message =
                "Database error.";

            $message_type =
                "error";
        }
    }
}


// ----------------------------------------------------
// SEARCH
// ----------------------------------------------------

$search =
    trim(
        $_GET["search"] ?? ""
    );


// ----------------------------------------------------
// STATUS FILTER
// ----------------------------------------------------

$status_filter =
    $_GET["status"] ?? "";

$allowed_filters = [
    "Active",
    "Completed",
    "Dropped"
];

if (
    $status_filter !== "" &&
    !in_array(
        $status_filter,
        $allowed_filters,
        true
    )
) {

    $status_filter = "";
}


// ----------------------------------------------------
// GET ENROLLMENTS
// ----------------------------------------------------

$enrollments = [];

$conditions = [];

$params = [];

$types = "";


if ($search !== "") {

    $conditions[] = "
        (
            s.full_name LIKE ?
            OR s.username LIKE ?
            OR c.course_name LIKE ?
            OR c.course_code LIKE ?
        )
    ";

    $search_value =
        "%" . $search . "%";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;

    $types .= "ssss";
}


if ($status_filter !== "") {

    $conditions[] =
        "e.status = ?";

    $params[] =
        $status_filter;

    $types .= "s";
}


$where_sql = "";

if (count($conditions) > 0) {

    $where_sql =
        "WHERE " .
        implode(
            " AND ",
            $conditions
        );
}


$sql = "
    SELECT
        e.enrollment_id,
        e.student_id,
        e.course_id,
        e.enrollment_date,
        e.progress,
        e.status,

        s.full_name AS student_name,
        s.username AS student_username,
        s.email AS student_email,

        c.course_name,
        c.course_code,
        c.category,
        c.level,

        t.full_name AS teacher_name

    FROM enrollments e

    INNER JOIN users s
        ON e.student_id = s.user_id

    INNER JOIN courses c
        ON e.course_id = c.course_id

    LEFT JOIN users t
        ON c.teacher_id = t.user_id

    $where_sql

    ORDER BY e.enrollment_date DESC
";


$stmt = $conn->prepare($sql);

if ($stmt) {

    if (
        count($params) > 0
    ) {

        $stmt->bind_param(
            $types,
            ...$params
        );
    }

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $enrollments[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// STATISTICS
// ----------------------------------------------------

$total_enrollments = 0;
$active_enrollments = 0;
$completed_enrollments = 0;
$dropped_enrollments = 0;


$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Active') AS active_count,
        SUM(status = 'Completed') AS completed_count,
        SUM(status = 'Dropped') AS dropped_count
    FROM enrollments
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_enrollments =
        (int) ($row["total"] ?? 0);

    $active_enrollments =
        (int) ($row["active_count"] ?? 0);

    $completed_enrollments =
        (int) ($row["completed_count"] ?? 0);

    $dropped_enrollments =
        (int) ($row["dropped_count"] ?? 0);
}


// ----------------------------------------------------
// GET ENROLLMENT FOR QUICK EDIT
// ----------------------------------------------------

$edit_enrollment = null;

if (
    isset($_GET["edit"]) &&
    is_numeric($_GET["edit"])
) {

    $edit_id =
        (int) $_GET["edit"];

    $stmt = $conn->prepare("
        SELECT
            e.enrollment_id,
            e.progress,
            e.status,

            s.full_name AS student_name,

            c.course_name,
            c.course_code

        FROM enrollments e

        INNER JOIN users s
            ON e.student_id = s.user_id

        INNER JOIN courses c
            ON e.course_id = c.course_id

        WHERE e.enrollment_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $edit_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $edit_enrollment =
            $result->fetch_assoc();

        $stmt->close();
    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Manage Enrollments - LearnHub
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


/* MESSAGE */

.message {
    padding: 14px 18px;

    border-radius: 8px;

    margin-bottom: 20px;

    font-size: 13px;
}

.message.success {
    background: #dcfce7;

    color: #166534;
}

.message.error {
    background: #fee2e2;

    color: #991b1b;
}


/* STATS */

.stats {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 16px;

    margin-bottom: 20px;
}

.stat-card {
    background: white;

    border-radius: 14px;

    padding: 18px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.stat-top {
    display: flex;

    align-items: center;

    gap: 10px;

    margin-bottom: 10px;
}

.stat-icon {
    width: 40px;
    height: 40px;

    border-radius: 10px;

    background: #eef2ff;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 19px;
}

.stat-card span {
    color: #9ca3af;

    font-size: 10px;
}

.stat-card strong {
    font-size: 23px;
}


/* TOOLBAR */

.toolbar {
    background: white;

    border-radius: 14px;

    padding: 18px;

    margin-bottom: 20px;

    display: flex;

    align-items: center;

    gap: 12px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.search-form {
    display: flex;

    gap: 8px;

    flex: 1;
}

.search-form input {
    flex: 1;

    padding: 11px 13px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    outline: none;

    font-size: 13px;
}

.search-form input:focus {
    border-color: #6366f1;
}

.filter-form {
    display: flex;

    gap: 8px;
}

.filter-form select {
    padding: 10px 12px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    outline: none;

    font-size: 12px;

    background: white;
}


/* BUTTON */

.btn {
    border: none;

    cursor: pointer;

    padding: 10px 14px;

    border-radius: 8px;

    font-size: 12px;

    font-weight: bold;

    text-decoration: none;

    display: inline-block;
}

.btn-primary {
    background: #6366f1;

    color: white;
}

.btn-primary:hover {
    background: #4f46e5;
}

.btn-secondary {
    background: #e5e7eb;

    color: #374151;
}


/* EDIT CARD */

.edit-card {
    background: white;

    border-radius: 14px;

    padding: 22px;

    margin-bottom: 20px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.edit-card h2 {
    font-size: 18px;

    margin-bottom: 5px;
}

.edit-card p {
    color: #9ca3af;

    font-size: 12px;

    margin-bottom: 20px;
}

.edit-grid {
    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 15px;
}

.form-group label {
    display: block;

    font-size: 11px;

    font-weight: bold;

    margin-bottom: 6px;
}

.form-group input,
.form-group select {
    width: 100%;

    padding: 11px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    outline: none;

    font-size: 13px;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #6366f1;
}

.form-actions {
    margin-top: 18px;

    display: flex;

    gap: 8px;
}


/* TABLE */

.table-card {
    background: white;

    border-radius: 14px;

    padding: 20px;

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

    min-width: 1050px;
}

th {
    text-align: left;

    color: #9ca3af;

    font-size: 10px;

    text-transform: uppercase;

    padding: 12px 10px;

    border-bottom: 1px solid #eef0f4;
}

td {
    padding: 14px 10px;

    font-size: 12px;

    border-bottom: 1px solid #f3f4f6;

    vertical-align: middle;
}

.student-name {
    font-weight: bold;

    margin-bottom: 3px;
}

.student-email {
    color: #9ca3af;

    font-size: 10px;
}

.course-name {
    font-weight: bold;

    margin-bottom: 3px;
}

.course-code {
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

.active-badge {
    background: #dcfce7;

    color: #166534;
}

.completed-badge {
    background: #dbeafe;

    color: #1d4ed8;
}

.dropped-badge {
    background: #fee2e2;

    color: #b91c1c;
}


/* PROGRESS */

.progress-box {
    min-width: 120px;
}

.progress-info {
    display: flex;

    justify-content: space-between;

    margin-bottom: 5px;

    font-size: 10px;

    color: #6b7280;
}

.progress-bar {
    height: 7px;

    background: #e5e7eb;

    border-radius: 10px;

    overflow: hidden;
}

.progress-fill {
    height: 100%;

    background: #6366f1;

    border-radius: 10px;
}


/* ACTIONS */

.actions {
    display: flex;

    gap: 6px;

    flex-wrap: wrap;
}

.action-btn {
    padding: 7px 9px;

    border-radius: 6px;

    text-decoration: none;

    font-size: 10px;

    font-weight: bold;
}

.edit {
    background: #eef2ff;

    color: #4f46e5;
}

.delete {
    background: #fee2e2;

    color: #b91c1b;
}


/* EMPTY */

.empty {
    text-align: center;

    padding: 50px 20px;

    color: #9ca3af;
}

.empty-icon {
    font-size: 45px;

    margin-bottom: 10px;
}


/* RESPONSIVE */

@media (max-width: 1100px) {

    .stats {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .toolbar {
        flex-direction: column;

        align-items: stretch;
    }

    .filter-form {
        width: 100%;
    }

    .filter-form select {
        width: 100%;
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

    .stats {
        grid-template-columns: 1fr;
    }

    .edit-grid {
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


    <a href="admin_dashboard.php">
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


    <a href="admin_enrollments.php"
       class="active">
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
                🎓 Manage Enrollments
            </h1>

            <p>
                Monitor student course enrollments and progress.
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


    <!-- MESSAGE