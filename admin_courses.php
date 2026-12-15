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
// DELETE COURSE
// ----------------------------------------------------

if (
    isset($_GET["delete"]) &&
    is_numeric($_GET["delete"])
) {

    $course_id = (int) $_GET["delete"];

    $stmt = $conn->prepare("
        DELETE FROM courses
        WHERE course_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $course_id
        );

        if ($stmt->execute()) {

            if ($stmt->affected_rows > 0) {

                $message =
                    "Course deleted successfully.";

            } else {

                $message =
                    "Course not found.";

                $message_type =
                    "error";
            }

        } else {

            $message =
                "Unable to delete course.";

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
// TOGGLE COURSE STATUS
// ----------------------------------------------------

if (
    isset($_GET["toggle"]) &&
    is_numeric($_GET["toggle"])
) {

    $course_id = (int) $_GET["toggle"];

    $stmt = $conn->prepare("
        SELECT status
        FROM courses
        WHERE course_id = ?
    ");

    $current_status = "";

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $course_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $course =
            $result->fetch_assoc();

        if ($course) {

            $current_status =
                $course["status"];
        }

        $stmt->close();
    }


    if ($current_status !== "") {

        $new_status =
            ($current_status === "Active")
            ? "Inactive"
            : "Active";


        $stmt = $conn->prepare("
            UPDATE courses
            SET status = ?
            WHERE course_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param(
                "si",
                $new_status,
                $course_id
            );

            if ($stmt->execute()) {

                $message =
                    "Course status changed to "
                    . $new_status
                    . ".";

            } else {

                $message =
                    "Unable to update course status.";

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

    } else {

        $message =
            "Course not found.";

        $message_type =
            "error";
    }
}


// ----------------------------------------------------
// UPDATE COURSE
// ----------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_course"])
) {

    $course_id =
        (int) (
            $_POST["course_id"] ?? 0
        );

    $course_name =
        trim(
            $_POST["course_name"] ?? ""
        );

    $course_code =
        trim(
            $_POST["course_code"] ?? ""
        );

    $description =
        trim(
            $_POST["description"] ?? ""
        );

    $category =
        trim(
            $_POST["category"] ?? ""
        );

    $teacher_id =
        (int) (
            $_POST["teacher_id"] ?? 0
        );

    $duration =
        trim(
            $_POST["duration"] ?? ""
        );

    $level =
        $_POST["level"] ?? "Beginner";


    $allowed_levels = [
        "Beginner",
        "Intermediate",
        "Advanced"
    ];


    if (
        $course_id <= 0 ||
        $course_name === "" ||
        $course_code === ""
    ) {

        $message =
            "Course name and course code are required.";

        $message_type =
            "error";

    } elseif (
        !in_array(
            $level,
            $allowed_levels,
            true
        )
    ) {

        $message =
            "Invalid course level.";

        $message_type =
            "error";

    } else {

        // Check duplicate course code

        $stmt = $conn->prepare("
            SELECT course_id
            FROM courses
            WHERE course_code = ?
              AND course_id != ?
        ");

        $duplicate = false;

        if ($stmt) {

            $stmt->bind_param(
                "si",
                $course_code,
                $course_id
            );

            $stmt->execute();

            $result =
                $stmt->get_result();

            $duplicate =
                $result->num_rows > 0;

            $stmt->close();
        }


        if ($duplicate) {

            $message =
                "Course code already exists.";

            $message_type =
                "error";

        } else {

            // Validate teacher if selected

            $valid_teacher = true;

            if ($teacher_id > 0) {

                $stmt = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE user_id = ?
                      AND role = 'Teacher'
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        "i",
                        $teacher_id
                    );

                    $stmt->execute();

                    $result =
                        $stmt->get_result();

                    $valid_teacher =
                        $result->num_rows > 0;

                    $stmt->close();

                } else {

                    $valid_teacher = false;
                }
            }


            if (!$valid_teacher) {

                $message =
                    "Selected teacher is invalid.";

                $message_type =
                    "error";

            } else {

                $teacher_value =
                    $teacher_id > 0
                    ? $teacher_id
                    : null;


                $stmt = $conn->prepare("
                    UPDATE courses
                    SET
                        course_name = ?,
                        course_code = ?,
                        description = ?,
                        category = ?,
                        teacher_id = ?,
                        duration = ?,
                        level = ?
                    WHERE course_id = ?
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        "ssssissi",
                        $course_name,
                        $course_code,
                        $description,
                        $category,
                        $teacher_value,
                        $duration,
                        $level,
                        $course_id
                    );

                    if ($stmt->execute()) {

                        $message =
                            "Course updated successfully.";

                    } else {

                        $message =
                            "Unable to update course.";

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
// GET COURSES
// ----------------------------------------------------

$courses = [];

if ($search !== "") {

    $search_value =
        "%" . $search . "%";

    $stmt = $conn->prepare("
        SELECT
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.teacher_id,
            c.duration,
            c.level,
            c.status,
            c.created_at,

            u.full_name AS teacher_name,

            COUNT(DISTINCT e.enrollment_id)
                AS student_count

        FROM courses c

        LEFT JOIN users u
            ON c.teacher_id = u.user_id

        LEFT JOIN enrollments e
            ON c.course_id = e.course_id

        WHERE
            c.course_name LIKE ?
            OR c.course_code LIKE ?
            OR c.category LIKE ?

        GROUP BY
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.teacher_id,
            c.duration,
            c.level,
            c.status,
            c.created_at,
            u.full_name

        ORDER BY c.created_at DESC
    ");

    if ($stmt) {

        $stmt->bind_param(
            "sss",
            $search_value,
            $search_value,
            $search_value
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        while (
            $row =
            $result->fetch_assoc()
        ) {

            $courses[] =
                $row;
        }

        $stmt->close();
    }

} else {

    $stmt = $conn->prepare("
        SELECT
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.teacher_id,
            c.duration,
            c.level,
            c.status,
            c.created_at,

            u.full_name AS teacher_name,

            COUNT(DISTINCT e.enrollment_id)
                AS student_count

        FROM courses c

        LEFT JOIN users u
            ON c.teacher_id = u.user_id

        LEFT JOIN enrollments e
            ON c.course_id = e.course_id

        GROUP BY
            c.course_id,
            c.course_name,
            c.course_code,
            c.description,
            c.category,
            c.teacher_id,
            c.duration,
            c.level,
            c.status,
            c.created_at,
            u.full_name

        ORDER BY c.created_at DESC
    ");

    if ($stmt) {

        $stmt->execute();

        $result =
            $stmt->get_result();

        while (
            $row =
            $result->fetch_assoc()
        ) {

            $courses[] =
                $row;
        }

        $stmt->close();
    }
}


// ----------------------------------------------------
// GET TEACHERS
// ----------------------------------------------------

$teachers = [];

$stmt = $conn->prepare("
    SELECT
        user_id,
        full_name,
        username
    FROM users
    WHERE role = 'Teacher'
      AND status = 'Active'
    ORDER BY full_name ASC
");

if ($stmt) {

    $stmt->execute();

    $result =
        $stmt->get_result();

    while (
        $row =
        $result->fetch_assoc()
    ) {

        $teachers[] =
            $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// GET EDIT COURSE
// ----------------------------------------------------

$edit_course = null;

if (
    isset($_GET["edit"]) &&
    is_numeric($_GET["edit"])
) {

    $edit_id =
        (int) $_GET["edit"];

    $stmt = $conn->prepare("
        SELECT
            course_id,
            course_name,
            course_code,
            description,
            category,
            teacher_id,
            duration,
            level,
            status
        FROM courses
        WHERE course_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $edit_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $edit_course =
            $result->fetch_assoc();

        $stmt->close();
    }
}


// ----------------------------------------------------
// TOTAL COURSES
// ----------------------------------------------------

$total_courses = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM courses
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_courses =
        (int) $row["total"];
}


// ----------------------------------------------------
// ACTIVE COURSES
// ----------------------------------------------------

$active_courses = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM courses
    WHERE status = 'Active'
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $active_courses =
        (int) $row["total"];
}


// ----------------------------------------------------
// TOTAL ENROLLMENTS
// ----------------------------------------------------

$total_enrollments = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM enrollments
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_enrollments =
        (int) $row["total"];
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Manage Courses - LearnHub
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


/* STAT CARDS */

.stats {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;

    margin-bottom: 20px;
}

.stat-card {
    background: white;

    border-radius: 14px;

    padding: 20px;

    display: flex;

    align-items: center;

    gap: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.stat-icon {
    width: 50px;
    height: 50px;

    border-radius: 12px;

    background: #eef2ff;

    display: flex;

    align-items: center;
    justify-content: center;

    font-size: 24px;
}

.stat-card span {
    display: block;

    color: #9ca3af;

    font-size: 11px;

    margin-bottom: 4px;
}

.stat-card strong {
    font-size: 24px;
}


/* TOOLBAR */

.toolbar {
    background: white