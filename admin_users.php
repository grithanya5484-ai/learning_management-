<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Admin") {
    header("Location: index.php");
    exit;
}

$message = "";
$error = "";

/* =========================
   EDIT USER
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_user"])) {

    $user_id = intval($_POST["user_id"] ?? 0);
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $role = trim($_POST["role"] ?? "");
    $status = trim($_POST["status"] ?? "");

    $allowed_roles = ["Admin", "Teacher", "Student"];
    $allowed_status = ["Active", "Inactive"];

    if ($user_id <= 0 || $full_name === "" || $email === "") {
        $error = "Please fill all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!in_array($role, $allowed_roles)) {
        $error = "Invalid role selected.";
    } elseif (!in_array($status, $allowed_status)) {
        $error = "Invalid status selected.";
    } else {

        /* Check duplicate email */
        $check = $conn->prepare("
            SELECT user_id
            FROM users
            WHERE email = ?
            AND user_id != ?
        ");

        if ($check) {

            $check->bind_param("si", $email, $user_id);
            $check->execute();

            $duplicate = $check->get_result();

            if ($duplicate->num_rows > 0) {

                $error = "This email address is already used by another user.";

            } else {

                $stmt = $conn->prepare("
                    UPDATE users
                    SET full_name = ?,
                        email = ?,
                        role = ?,
                        status = ?
                    WHERE user_id = ?
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        "ssssi",
                        $full_name,
                        $email,
                        $role,
                        $status,
                        $user_id
                    );

                    if ($stmt->execute()) {
                        $message = "User updated successfully.";
                    } else {
                        $error = "Unable to update user.";
                    }

                    $stmt->close();

                } else {
                    $error = "Database error: " . $conn->error;
                }
            }

            $check->close();

        } else {
            $error = "Database error.";
        }
    }
}


/* =========================
   TOGGLE STATUS
========================= */

if (isset($_GET["toggle"])) {

    $user_id = intval($_GET["toggle"]);

    if ($user_id == $_SESSION["user_id"]) {

        $error = "You cannot deactivate your own admin account.";

    } else {

        $stmt = $conn->prepare("
            UPDATE users
            SET status =
                CASE
                    WHEN status = 'Active' THEN 'Inactive'
                    ELSE 'Active'
                END
            WHERE user_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param("i", $user_id);

            if ($stmt->execute()) {
                $message = "User status updated successfully.";
            }

            $stmt->close();
        }
    }
}


/* =========================
   DELETE USER
========================= */

if (isset($_GET["delete"])) {

    $user_id = intval($_GET["delete"]);

    if ($user_id == $_SESSION["user_id"]) {

        $error = "You cannot delete your own admin account.";

    } else {

        $stmt = $conn->prepare("
            DELETE FROM users
            WHERE user_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param("i", $user_id);

            if ($stmt->execute()) {
                $message = "User deleted successfully.";
            } else {
                $error = "Unable to delete user.";
            }

            $stmt->close();
        }
    }
}


/* =========================
   EDIT USER DATA
========================= */

$edit_user = null;

if (isset($_GET["edit"])) {

    $edit_id = intval($_GET["edit"]);

    $stmt = $conn->prepare("
        SELECT
            user_id,
            username,
            email,
            full_name,
            role,
            status
        FROM users
        WHERE user_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $edit_user = $result->fetch_assoc();
        }

        $stmt->close();
    }
}


/* =========================
   SEARCH / FILTER
========================= */

$search = trim($_GET["search"] ?? "");
$role_filter = trim($_GET["role"] ?? "");

$query = "
    SELECT
        u.user_id,
        u.username,
        u.email,
        u.full_name,
        u.role,
        u.status,
        u.created_at,
        COUNT(DISTINCT e.enrollment_id) AS enrollment_count,
        COUNT(DISTINCT c.course_id) AS course_count
    FROM users u
    LEFT JOIN enrollments e
        ON u.user_id = e.student_id
    LEFT JOIN courses c
        ON u.user_id = c.teacher_id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {

    $query .= "
        AND (
            u.full_name LIKE ?
            OR u.username LIKE ?
            OR u.email LIKE ?
        )
    ";

    $search_like = "%" . $search . "%";

    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;

    $types .= "sss";
}

if ($role_filter !== "" && in_array($role_filter, ["Admin", "Teacher", "Student"])) {

    $query .= " AND u.role = ? ";

    $params[] = $role_filter;
    $types .= "s";
}

$query .= "
    GROUP BY
        u.user_id,
        u.username,
        u.email,
        u.full_name,
        u.role,
        u.status,
        u.created_at
    ORDER BY u.created_at DESC
";

$stmt = $conn->prepare($query);

if ($stmt) {

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    $users = $stmt->get_result();

} else {

    $users = false;
    $error = "Unable to load users.";
}


/* =========================
   STATISTICS
========================= */

$total_users = 0;
$total_admins = 0;
$total_teachers = 0;
$total_students = 0;
$active_users = 0;
$inactive_users = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
");

if ($result) {
    $total_users = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Admin'
");

if ($result) {
    $total_admins = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Teacher'
");

if ($result) {
    $total_teachers = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'Student'
");

if ($result) {
    $total_students = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE status = 'Active'
");

if ($result) {
    $active_users = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE status = 'Inactive'
");

if ($result) {
    $inactive_users = intval($result->fetch_assoc()["total"]);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>User Management | LearnHub Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f4f7fb;
    color: #1e293b;
}

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: #111827;
    color: white;
    padding: 25px 18px;
}

.logo {
    font-size: 24px;
    font-weight: bold;
    margin-bottom: 35px;
    padding-left: 12px;
}

.logo span {
    color: #38bdf8;
}

.nav a {
    display: block;
    color: #cbd5e1;
    text-decoration: none;
    padding: 13px 14px;
    margin-bottom: 6px;
    border-radius: 8px;
    font-size: 14px;
}

.nav a:hover,
.nav a.active {
    background: #1e293b;
    color: white;
}

.logout {
    color: #fca5a5 !important;
    margin-top: 20px;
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
    font-size: 28px;
}

.header p {
    color: #64748b;
    margin-top: 5px;
}

.admin-badge {
    background: #e0f2fe;
    color: #0369a1;
    padding: 10px 15px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: bold;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}

.stat-card h3 {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 10px;
}

.number {
    font-size: 28px;
    font-weight: bold;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    margin-bottom: 25px;
}

.card h2 {
    font-size: 20px;
    margin-bottom: 20px;
}

.alert {
    padding: 13px 16px;
    border-radius: 8px;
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

.search-row {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.search-row input,
.search-row select {
    padding: 12px;
    border: 1px solid #dbe3ef;
    border-radius: 8px;
    outline: none;
}

.search-row input {
    min-width: 300px;
}

.search-row select {
    min-width: 160px;
}

.btn {
    padding: 11px 17px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 13px;
    font-weight: bold;
}

.btn-primary {
    background: #0284c7;
    color: white;
}

.btn-dark {
    background: #334155;
    color: white;
}

.btn-light {
    background: #e2e8f0;
    color: #334155;
}

.btn-warning {
    background: #f59e0b;
    color: white;
}

.btn-danger {
    background: #dc2626;
    color: white;
}

.btn-success {
    background: #16a34a;
    color: white;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f8fafc;
    color: #64748b;
    text-align: left;
    padding: 14px;
    font-size: 12px;
}

td {
    padding: 14px;
    border-top: 1px solid #eef2f7;
    font-size: 13px;
}

.role {
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 11px;
    font-weight: bold;
}

.role-admin {
    background: #ede9fe;
    color: #6d28d9;
}

.role-teacher {
    background: #dbeafe;
    color: #1d4ed8;
}

.role-student {
    background: #dcfce7;
    color: #15803d;
}

.status {
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 11px;
    font-weight: bold;
}

.status-active {
    background: #dcfce7;
    color: #15803d;
}

.status-inactive {
    background: #fee2e2;
    color: #dc2626;
}

.actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.edit-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.edit-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 6px;
    font-size: 13px;
    font-weight: bold;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 11px;
    border: 1px solid #dbe3ef;
    border-radius: 8px;
}

.form-buttons {
    margin-top: 18px;
    display: flex;
    gap: 10px;
}

@media(max-width: 1000px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 700px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .edit-grid {
        grid-template-columns: 1fr;
    }

    .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }

    .search-row input {
        min-width: 100%;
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

    <div class="nav">

        <a href="admin_dashboard.php">
            🏠 Dashboard
        </a>

        <a href="admin_users.php" class="active">
            👥 Users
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

        <a href="admin_enrollments.php">
            📝 Enrollments
        </a>

        <a href="admin_reports.php">
            📊 Reports
        </a>

        <a href="admin_notifications.php">
            🔔 Notifications
        </a>

        <a href="logout.php" class="logout">
            🚪 Logout
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="main">

    <div class="header">

        <div>
            <h1>User Management</h1>
            <p>Manage all LearnHub accounts and access roles.</p>
        </div>

        <div class="admin-badge">
            👑 Administrator
        </div>

    </div>


    <?php if ($message !== ""): ?>

        <div class="alert success">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ""): ?>

        <div class="alert error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <!-- STATISTICS -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Users</h3>
            <div class="number">
                <?= $total_users ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Students</h3>
            <div class="number">
                <?= $total_students ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Teachers</h3>
            <div class="number">
                <?= $total_teachers ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Admins</h3>
            <div class="number">
                <?= $total_admins ?>
            </div>
        </div>

    </div>


    <!-- STATUS STATS -->

    <div class="stats">

        <div class="stat-card">

            <h3>Active Users</h3>

            <div class="number">
                <?= $active_users ?>
            </div>

        </div>

        <div class="stat-card">

            <h3>Inactive Users</h3>

            <div class="number">
                <?= $inactive_users ?>
            </div>

        </div>

    </div>


    <!-- EDIT USER -->

    <?php if ($edit_user): ?>

        <div class="card">

            <h2>✏️ Edit User</h2>

            <div class="edit-box">

                <form method="POST">

                    <input
                        type="hidden"
                        name="user_id"
                        value="<?= $edit_user["user_id"] ?>"
                    >

                    <div class="edit-grid">

                        <div class="form-group">

                            <label>Username</label>

                            <input
                                type="text"
                                value="<?= htmlspecialchars($edit_user["username"]) ?>"
                                disabled
                            >

                        </div>


                        <div class="form-group">

                            <label>Full Name</label>

                            <input
                                type="text"
                                name="full_name"
                                value="<?= htmlspecialchars($edit_user["full_name"]) ?>"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>Email</label>

                            <input
                                type="email"
                                name="email"
                                value="<?= htmlspecialchars($edit_user["email"]) ?>"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label>Role</label>

                            <select name="role" required>

                                <option
                                    value="Admin"
                                    <?= $edit_user["role"] === "Admin" ? "selected" : "" ?>
                                >
                                    Admin
                                </option>

                                <option
                                    value="Teacher"
                                    <?= $edit_user["role"] === "Teacher" ? "selected" : "" ?>
                                >
                                    Teacher
                                </option>

                                <option
                                    value="Student"
                                    <?= $edit_user["role"] === "Student" ? "selected" : "" ?>
                                >
                                    Student
                                </option>

                            </select>

                        </div>


                        <div class="form-group">

                            <label>Status</label>

                            <select name="status" required>

                                <option
                                    value="Active"
                                    <?= $edit_user["status"] === "Active" ? "selected" : "" ?>
                                >
                                    Active
                                </option>

                                <option
                                    value="Inactive"
                                    <?= $edit_user["status"] === "Inactive" ? "selected" : "" ?>
                                >
                                    Inactive
                                </option>

                            </select>

                        </div>

                    </div>


                    <div class="form-buttons">

                        <button
                            type="submit"
                            name="update_user"
                            class="btn btn-primary"
                        >
                            💾 Save Changes
                        </button>

                        <a
                            href="admin_users.php"
                            class="btn btn-light"
                        >
                            Cancel
                        </a>

                    </div>

                </form>

            </div>

        </div>

    <?php endif; ?>


    <!-- USERS TABLE -->

    <div class="card">

        <h2>👥 All Users</h2>

        <form method="GET" class="search-row">

            <input
                type="text"
                name="search"
                value="<?= htmlspecialchars($search) ?>"
                placeholder="Search name, username or email..."
            >

            <select name="role">

                <option value="">
                    All Roles
                </option>

                <option
                    value="Admin"
                    <?= $role_filter === "Admin" ? "selected" : "" ?>
                >
                    Admin
                </option>

                <option
                    value="Teacher"
                    <?= $role_filter === "Teacher" ? "selected" : "" ?>
                >
                    Teacher
                </option>

                <option
                    value="Student"
                    <?= $role_filter === "Student" ? "selected" : "" ?>
                >
                    Student
                </option>

            </select>

            <button
                type="submit"
                class="btn btn-dark"
            >
                🔍 Search
            </button>

            <a
                href="admin_users.php"
                class="btn btn-light"
            >
                Clear
            </a>

        </form>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>User</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Activity</th>
                        <th>Joined</th>
                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                <?php if ($users && $users->num_rows > 0): ?>

                    <?php while ($user = $users->fetch_assoc()): ?>

                        <tr>

                            <td>

                                <strong>
                                    <?= htmlspecialchars($user["full_name"]) ?>
                                </strong>

                            </td>


                            <td>

                                @<?= htmlspecialchars($user["username"]) ?>

                            </td>


                            <td>

                                <?= htmlspecialchars($user["email"]) ?>

                            </td>


                            <td>

                                <span class="role role-<?= strtolower($user["role"]) ?>">

                                    <?= htmlspecialchars($user["role"]) ?>

                                </span>

                            </td>


                            <td>

                                <span class="status status-<?= strtolower($user["status"]) ?>">

                                    <?= htmlspecialchars($user["status"]) ?>

                                </span>

                            </td>


                            <td>

                                <?php if ($user["role"] === "Student"): ?>

                                    <?= intval($user["enrollment_count"]) ?> enrollments

                                <?php elseif ($user["role"] === "Teacher"): ?>

                                    <?= intval($user["course_count"]) ?> courses

                                <?php else: ?>

                                    Admin account

                                <?php endif; ?>

                            </td>


                            <td>

                                <?= date(
                                    "d M Y",
                                    strtotime($user["created_at"])
                                ) ?>

                            </td>


                            <td>

                                <div class="actions">

                                    <a
                                        href="admin_users.php?edit=<?= $user["user_id"] ?>"
                                        class="btn btn-primary"
                                    >
                                        Edit
                                    </a>


                                    <?php if ($user["user_id"] != $_SESSION["user_id"]): ?>

                                        <a
                                            href="admin_users.php?toggle=<?= $user["user_id"] ?>"
                                            class="btn <?= $user["status"] === "Active" ? "btn-warning" : "btn-success" ?>"
                                        >
                                            <?= $user["status"] === "Active" ? "Deactivate" : "Activate" ?>
                                        </a>


                                        <a
                                            href="admin_users.php?delete=<?= $user["user_id"] ?>"
                                            class="btn btn-danger"
                                            onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.')"
                                        >
                                            Delete
                                        </a>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td
                            colspan="8"
                            style="text-align:center;padding:35px;"
                        >

                            👥 No users found.

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>

</html>