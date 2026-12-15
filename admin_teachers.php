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
// DELETE TEACHER
// ----------------------------------------------------

if (
    isset($_GET["delete"]) &&
    is_numeric($_GET["delete"])
) {

    $teacher_id = (int) $_GET["delete"];

    $stmt = $conn->prepare("
        DELETE FROM users
        WHERE user_id = ?
          AND role = 'Teacher'
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $teacher_id
        );

        if ($stmt->execute()) {

            if ($stmt->affected_rows > 0) {

                $message =
                    "Teacher deleted successfully.";

            } else {

                $message =
                    "Teacher not found.";

                $message_type =
                    "error";
            }

        } else {

            $message =
                "Unable to delete teacher.";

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
// TOGGLE TEACHER STATUS
// ----------------------------------------------------

if (
    isset($_GET["toggle"]) &&
    is_numeric($_GET["toggle"])
) {

    $teacher_id = (int) $_GET["toggle"];

    $stmt = $conn->prepare("
        SELECT status
        FROM users
        WHERE user_id = ?
          AND role = 'Teacher'
    ");

    $current_status = "";

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $teacher_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $teacher =
            $result->fetch_assoc();

        if ($teacher) {

            $current_status =
                $teacher["status"];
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
              AND role = 'Teacher'
        ");

        if ($stmt) {

            $stmt->bind_param(
                "si",
                $new_status,
                $teacher_id
            );

            if ($stmt->execute()) {

                $message =
                    "Teacher status changed to "
                    . $new_status
                    . ".";

            } else {

                $message =
                    "Unable to update teacher status.";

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
            "Teacher not found.";

        $message_type =
            "error";
    }
}


// ----------------------------------------------------
// EDIT TEACHER
// ----------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_teacher"])
) {

    $teacher_id =
        (int) (
            $_POST["teacher_id"] ?? 0
        );

    $full_name =
        trim(
            $_POST["full_name"] ?? ""
        );

    $username =
        trim(
            $_POST["username"] ?? ""
        );

    $email =
        trim(
            $_POST["email"] ?? ""
        );


    if (
        $teacher_id <= 0 ||
        $full_name === "" ||
        $username === "" ||
        $email === ""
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
            WHERE
                (username = ? OR email = ?)
                AND user_id != ?
        ");

        $duplicate = false;

        if ($stmt) {

            $stmt->bind_param(
                "ssi",
                $username,
                $email,
                $teacher_id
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
                SET
                    full_name = ?,
                    username = ?,
                    email = ?
                WHERE user_id = ?
                  AND role = 'Teacher'
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "sssi",
                    $full_name,
                    $username,
                    $email,
                    $teacher_id
                );

                if ($stmt->execute()) {

                    $message =
                        "Teacher details updated successfully.";

                } else {

                    $message =
                        "Unable to update teacher.";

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
// GET TEACHERS
// ----------------------------------------------------

$teachers = [];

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
            COUNT(c.course_id) AS course_count
        FROM users u

        LEFT JOIN courses c
            ON u.user_id = c.teacher_id

        WHERE u.role = 'Teacher'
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

        while (
            $row =
            $result->fetch_assoc()
        ) {

            $teachers[] =
                $row;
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
            COUNT(c.course_id) AS course_count
        FROM users u

        LEFT JOIN courses c
            ON u.user_id = c.teacher_id

        WHERE u.role = 'Teacher'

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

        while (
            $row =
            $result->fetch_assoc()
        ) {

            $teachers[] =
                $row;
        }

        $stmt->close();
    }
}


// ----------------------------------------------------
// EDIT TEACHER DATA
// ----------------------------------------------------

$edit_teacher = null;

if (
    isset($_GET["edit"]) &&
    is_numeric($_GET["edit"])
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
          AND role = 'Teacher'
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $edit_id
        );

        $stmt->execute();

        $result =
            $stmt->get_result();

        $edit_teacher =
            $result->fetch_assoc();

        $stmt->close();
    }
}


// ----------------------------------------------------
// TOTAL TEACHERS
// ----------------------------------------------------

$total_teachers = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Teacher'
");

if ($result) {

    $row =
        $result->fetch_assoc();

    $total_teachers =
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
    Manage Teachers - LearnHub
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


/* SUMMARY */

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

    min-width: 900px;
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

.teacher-name {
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

    margin-bottom: 5px;
}

.edit-card p {
    color: #9ca3af;

    font-size: 12px;

    margin-bottom: 20px;
}

.form-grid {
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

.form-group input {
    width: 100%;

    padding: 11px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    outline: none;

    font-size: 13px;
}

.form-group input:focus {
    border-color: #6366f1;
}

.form-actions {
    margin-top: 18px;

    display: flex;

    gap: 8px;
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

    .toolbar {
        flex-direction: column;

        align-items: stretch;
    }

    .search-form {
        max-width: none;
    }

    .form-grid {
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


    <a href="admin_teachers.php"
       class="active">
        👨‍🏫 Teachers
    </a>


    <a href="admin_courses.php">
        📚 Courses
    </a>


    <a href="admin_enrollments.php">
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
                👨‍🏫 Manage Teachers
            </h1>

            <p>
                View and manage all teacher accounts.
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


    <!-- MESSAGE -->

    <?php if (
        $message !== ""
    ): ?>

        <div class="message <?= $message_type ?>">

            <?= htmlspecialchars(
                $message
            ) ?>

        </div>

    <?php endif; ?>


    <!-- SUMMARY -->

    <div class="summary-card">

        <div class="summary-icon">
            👨‍🏫
        </div>

        <div>

            <span>
                Total Teachers
            </span>

            <strong>
                <?= $total_teachers ?>
            </strong>

        </div>

    </div>


    <!-- EDIT TEACHER -->

    <?php if (
        $edit_teacher
    ): ?>

        <div class="edit-card">

            <h2>
                ✏️ Edit Teacher
            </h2>

            <p>
                Update the teacher's account information.
            </p>


            <form method="POST">

                <input
                    type="hidden"
                    name="teacher_id"
                    value="<?= (int)
                        $edit_teacher[
                            "user_id"
                        ] ?>"
                >


                <div class="form-grid">


                    <div class="form-group">

                        <label>
                            Full Name
                        </label>

                        <input
                            type="text"
                            name="full_name"
                            value="<?= htmlspecialchars(
                                $edit_teacher[
                                    "full_name"
                                ]
                            ) ?>"
                            maxlength="100"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Username
                        </label>

                        <input
                            type="text"
                            name="username"
                            value="<?= htmlspecialchars(
                                $edit_teacher[
                                    "username"
                                ]
                            ) ?>"
                            maxlength="50"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Email
                        </label>

                        <input
                            type="email"
                            name="email"
                            value="<?= htmlspecialchars(
                                $edit_teacher[
                                    "email"
                                ]
                            ) ?>"
                            maxlength="100"
                            required
                        >

                    </div>

                </div>


                <div class="form-actions">

                    <button
                        type="submit"
                        name="update_teacher"
                        class="btn btn-primary"
                    >
                        💾 Save Changes
                    </button>


                    <a
                        href="admin_teachers.php"
                        class="btn btn-secondary"
                    >
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    <?php endif; ?>


    <!-- SEARCH -->

    <div class="toolbar">

        <form
            method="GET"
            class="search-form"
        >

            <input
                type="text"
                name="search"
                placeholder="Search by name, username or email..."
                value="<?= htmlspecialchars(
                    $search
                ) ?>"
            >


            <button
                type="submit"
                class="btn btn-primary"
            >
                🔍 Search
            </button>


            <?php if (
                $search !== ""
            ): ?>

                <a
                    href="admin_teachers.php"
                    class="btn btn-secondary"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- TEACHER TABLE -->

    <div class="table-card">

        <?php if (
            count($teachers) > 0
        ): ?>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>
                                Teacher
                            </th>

                            <th>
                                Email
                            </th>

                            <th>
                                Courses
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Joined
                            </th>

                            <th>
                                Actions
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $teachers
                            as $teacher
                        ): ?>

                            <tr>


                                <td>

                                    <div class="teacher-name">

                                        <?= htmlspecialchars(
                                            $teacher[
                                                "full_name"
                                            ]
                                        ) ?>

                                    </div>

                                    <div class="username">

                                        @<?= htmlspecialchars(
                                            $teacher[
                                                "username"
                                            ]
                                        ) ?>

                                    </div>

                                </td>


                                <td>

                                    <span class="email">

                                        <?= htmlspecialchars(
                                            $teacher[
                                                "email"
                                            ]
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <span class="badge course-badge">

                                        <?= (int)
                                            $teacher[
                                                "course_count"
                                            ] ?>

                                        Course(s)

                                    </span>

                                </td>


                                <td>

                                    <?php if (
                                        $teacher[
                                            "status"
                                        ]
                                        ===
                                        "Active"
                                    ): ?>

                                        <span
                                            class="badge active-badge"
                                        >
                                            ● Active
                                        </span>

                                    <?php else: ?>

                                        <span
                                            class="badge inactive-badge"
                                        >
                                            ● Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?= date(
                                        "d M Y",
                                        strtotime(
                                            $teacher[
                                                "created_at"
                                            ]
                                        )
                                    ) ?>

                                </td>


                                <td>

                                    <div class="actions">


                                        <a
                                            href="admin_teachers.php?edit=<?= (int)
                                                $teacher[
                                                    "user_id"
                                                ] ?>"
                                            class="action-btn edit"
                                        >
                                            ✏️ Edit
                                        </a>


                                        <a
                                            href="admin_teachers.php?toggle=<?= (int)
                                                $teacher[
                                                    "user_id"
                                                ] ?>"
                                            class="action-btn toggle"
                                            onclick="
                                                return confirm(
                                                    'Change this teacher account status?'
                                                );
                                            "
                                        >

                                            <?= (
                                                $teacher[
                                                    "status"
                                                ]
                                                ===
                                                "Active"
                                            )
                                            ? "🔴 Disable"
                                            : "🟢 Activate"
                                            ?>

                                        </a>


                                        <a
                                            href="admin_teachers.php?delete=<?= (int)
                                                $teacher[
                                                    "user_id"
                                                ] ?>"
                                            class="action-btn delete"
                                            onclick="
                                                return confirm(
                                                    'Delete this teacher permanently? Courses assigned to this teacher will remain, but their teacher assignment will be removed.'
                                                );
                                            "
                                        >
                                            🗑️ Delete
                                        </a>


                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>


        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    👨‍🏫
                </div>

                <h3>
                    No teachers found
                </h3>

                <p>

                    <?= $search !== ""
                    ? "Try a different search."
                    : "There are no teacher accounts yet."
                    ?>

                </p>

            </div>

        <?php endif; ?>

    </div>


</div>


</body>

</html>
```