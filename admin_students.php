```php
<?php

session_start();

require_once "db.php";

// ----------------------------------------------------
// ADMIN LOGIN CHECK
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
// DELETE STUDENT
// ----------------------------------------------------

if (
    isset($_GET["delete"])
    && is_numeric($_GET["delete"])
) {

    $student_id = (int) $_GET["delete"];

    // Make sure selected user is a Student

    $stmt = $conn->prepare("
        DELETE FROM users
        WHERE user_id = ?
          AND role = 'Student'
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $student_id
        );

        if ($stmt->execute()) {

            if ($stmt->affected_rows > 0) {

                $message =
                    "Student deleted successfully.";

            } else {

                $message =
                    "Student not found.";

                $message_type =
                    "error";
            }

        } else {

            $message =
                "Unable to delete student.";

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
// TOGGLE STUDENT STATUS
// ----------------------------------------------------

if (
    isset($_GET["toggle"])
    && is_numeric($_GET["toggle"])
) {

    $student_id = (int) $_GET["toggle"];

    $stmt = $conn->prepare("
        SELECT status
        FROM users
        WHERE user_id = ?
          AND role = 'Student'
    ");

    $current_status = "";

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $student_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $student =
            $result->fetch_assoc();

        if ($student) {

            $current_status =
                $student["status"];
        }

        $stmt->close();
    }


    if ($current_status !== "") {

        $new_status =
            ($current_status === "Active")
            ? "Inactive"
            : "Active";


        $stmt = $conn->prepare("
            UPDATE users
            SET status = ?
            WHERE user_id = ?
              AND role = 'Student'
        ");

        if ($stmt) {

            $stmt->bind_param(
                "si",
                $new_status,
                $student_id
            );

            if ($stmt->execute()) {

                $message =
                    "Student status changed to "
                    . $new_status
                    . ".";

            } else {

                $message =
                    "Unable to update student status.";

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
            "Student not found.";

        $message_type =
            "error";
    }
}


// ----------------------------------------------------
// EDIT STUDENT
// ----------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    &&
    isset($_POST["update_student"])
) {

    $student_id =
        (int) (
            $_POST["student_id"] ?? 0
        );

    $full_name =
        trim(
            $_POST["full_name"] ?? ""
        );

    $email =
        trim(
            $_POST["email"] ?? ""
        );

    $username =
        trim(
            $_POST["username"] ?? ""
        );


    if (
        $student_id <= 0
        ||
        $full_name === ""
        ||
        $email === ""
        ||
        $username === ""
    ) {

        $message =
            "All fields are required.";

        $message_type =
            "error";

    } elseif (
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        $message =
            "Please enter a valid email address.";

        $message_type =
            "error";

    } else {

        // Check duplicate username/email

        $stmt = $conn->prepare("
            SELECT user_id
            FROM users
            WHERE (username = ? OR email = ?)
              AND user_id != ?
        ");

        $duplicate = false;

        if ($stmt) {

            $stmt->bind_param(
                "ssi",
                $username,
                $email,
                $student_id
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
                "Username or email is already used.";

            $message_type =
                "error";

        } else {

            $stmt = $conn->prepare("
                UPDATE users
                SET full_name = ?,
                    username = ?,
                    email = ?
                WHERE user_id = ?
                  AND role = 'Student'
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "sssi",
                    $full_name,
                    $username,
                    $email,
                    $student_id
                );

                if ($stmt->execute()) {

                    $message =
                        "Student details updated successfully.";

                } else {

                    $message =
                        "Unable to update student.";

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


// ----------------------------------------------------
// SEARCH
// ----------------------------------------------------

$search =
    trim(
        $_GET["search"] ?? ""
    );


// ----------------------------------------------------
// GET STUDENTS
// ----------------------------------------------------

$students = [];

if ($search !== "") {

    $search_value =
        "%" . $search . "%";

    $stmt = $conn->prepare("
        SELECT
            u.user_id,
            u.full_name,
            u.username,
            u.email,
            u.status,
            u.created_at,
            COUNT(e.enrollment_id) AS course_count
        FROM users u

        LEFT JOIN enrollments e
            ON u.user_id = e.student_id

        WHERE u.role = 'Student'
          AND (
              u.full_name LIKE ?
              OR u.username LIKE ?
              OR u.email LIKE ?
          )

        GROUP BY
            u.user_id,
            u.full_name,
            u.username,
            u.email,
            u.status,
            u.created_at

        ORDER BY u.created_at DESC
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

        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }

        $stmt->close();
    }

} else {

    $stmt = $conn->prepare("
        SELECT
            u.user_id,
            u.full_name,
            u.username,
            u.email,
            u.status,
            u.created_at,
            COUNT(e.enrollment_id) AS course_count
        FROM users u

        LEFT JOIN enrollments e
            ON u.user_id = e.student_id

        WHERE u.role = 'Student'

        GROUP BY
            u.user_id,
            u.full_name,
            u.username,
            u.email,
            u.status,
            u.created_at

        ORDER BY u.created_at DESC
    ");

    if ($stmt) {

        $stmt->execute();

        $result =
            $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }

        $stmt->close();
    }
}


// ----------------------------------------------------
// EDIT STUDENT DATA
// ----------------------------------------------------

$edit_student = null;

if (
    isset($_GET["edit"])
    && is_numeric($_GET["edit"])
) {

    $edit_id =
        (int) $_GET["edit"];

    $stmt = $conn->prepare("
        SELECT
            user_id,
            full_name,
            username,
            email,
            status,
            created_at
        FROM users
        WHERE user_id = ?
          AND role = 'Student'
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $edit_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $edit_student =
            $result->fetch_assoc();

        $stmt->close();
    }
}


// ----------------------------------------------------
// TOTAL STUDENTS
// ----------------------------------------------------

$total_students = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Student'
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_students =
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
    Manage Students - LearnHub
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


/* HEADER CARDS */

.summary-card {
    background: white;

    border-radius: 14px;

    padding: 20px;

    margin-bottom: 20px;

    display: flex;

    align-items: center;

    gap: 15px;

    width: fit-content;

    min-width: 220px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.summary-icon {
    width: 50px;
    height: 50px;

    border-radius: 12px;

    background: #eef2ff;

    display: flex;

    align-items: center;
    justify-content: center;

    font-size: 24px;
}

.summary-card span {
    display: block;

    color: #9ca3af;

    font-size: 11px;

    margin-bottom: 4px;
}

.summary-card strong {
    font-size: 24px;
}


/* TOOLBAR */

.toolbar {
    background: white;

    border-radius: 14px;

    padding: 18px;

    margin-bottom: 20px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.search-form {
    display: flex;

    gap: 8px;

    width: 100%;

    max-width: 500px;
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

    min-width: 850px;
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

.username {
    color: #9ca3af;

    font-size: 10px;
}

.email {
    color: #6b7280;

    font-size: 11px;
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

.inactive-badge {
    background: #f3f4f6;

    color: #6b7280;
}

.course-badge {
    background: #eef2ff;

    color: #4f46e5;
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

.toggle {
    background: #fef3c7;

    color: #92400e;
}

.delete {
    background: #fee2e2;

    color: #b91c1c;
}


/* EDIT CARD */

.edit-card {
    background: white;

    border-radius: 14px;

    padding: 25px;

    margin-bottom: 20px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.edit-card h2 {
    font-size: 19px;

    margin-bottom: 5px