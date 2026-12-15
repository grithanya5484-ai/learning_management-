<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Admin") {
    header("Location: index.php");
    exit;
}

$admin_id = intval($_SESSION["user_id"]);

$message = "";
$error = "";


/* =========================
   UPDATE PROFILE
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_profile"])) {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");

    if ($full_name === "" || $email === "") {

        $error = "Please fill all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        /* Check duplicate email */

        $check = $conn->prepare("
            SELECT user_id
            FROM users
            WHERE email = ?
            AND user_id != ?
        ");

        if ($check) {

            $check->bind_param("si", $email, $admin_id);
            $check->execute();

            $result = $check->get_result();

            if ($result->num_rows > 0) {

                $error = "This email is already used by another account.";

            } else {

                $stmt = $conn->prepare("
                    UPDATE users
                    SET full_name = ?,
                        email = ?
                    WHERE user_id = ?
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        "ssi",
                        $full_name,
                        $email,
                        $admin_id
                    );

                    if ($stmt->execute()) {

                        $_SESSION["full_name"] = $full_name;
                        $_SESSION["email"] = $email;

                        $message = "Profile updated successfully.";

                    } else {

                        $error = "Unable to update profile.";
                    }

                    $stmt->close();

                } else {

                    $error = "Database error.";
                }
            }

            $check->close();

        } else {

            $error = "Database error.";
        }
    }
}


/* =========================
   CHANGE PASSWORD
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["change_password"])) {

    $current_password = $_POST["current_password"] ?? "";
    $new_password = $_POST["new_password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($current_password === "" ||
        $new_password === "" ||
        $confirm_password === "") {

        $error = "Please fill all password fields.";

    } elseif (strlen($new_password) < 6) {

        $error = "New password must contain at least 6 characters.";

    } elseif ($new_password !== $confirm_password) {

        $error = "New passwords do not match.";

    } else {

        $stmt = $conn->prepare("
            SELECT password
            FROM users
            WHERE user_id = ?
        ");

        if ($stmt) {

            $stmt->bind_param("i", $admin_id);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result->num_rows === 1) {

                $user = $result->fetch_assoc();

                if (!password_verify($current_password, $user["password"])) {

                    $error = "Current password is incorrect.";

                } else {

                    $hashed_password = password_hash(
                        $new_password,
                        PASSWORD_DEFAULT
                    );

                    $update = $conn->prepare("
                        UPDATE users
                        SET password = ?
                        WHERE user_id = ?
                    ");

                    if ($update) {

                        $update->bind_param(
                            "si",
                            $hashed_password,
                            $admin_id
                        );

                        if ($update->execute()) {
                            $message = "Password changed successfully.";
                        } else {
                            $error = "Unable to change password.";
                        }

                        $update->close();
                    }
                }

            } else {

                $error = "Admin account not found.";
            }

            $stmt->close();

        } else {

            $error = "Database error.";
        }
    }
}


/* =========================
   LOAD ADMIN DATA
========================= */

$admin = null;

$stmt = $conn->prepare("
    SELECT
        user_id,
        username,
        email,
        full_name,
        role,
        status,
        created_at
    FROM users
    WHERE user_id = ?
");

if ($stmt) {

    $stmt->bind_param("i", $admin_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $admin = $result->fetch_assoc();
    }

    $stmt->close();
}


/* =========================
   SYSTEM STATISTICS
========================= */

$total_users = 0;
$total_students = 0;
$total_teachers = 0;
$total_courses = 0;
$total_enrollments = 0;
$total_notifications = 0;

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
    WHERE role = 'Student'
");

if ($result) {
    $total_students = intval($result->fetch_assoc()["total"]);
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
    FROM courses
");

if ($result) {
    $total_courses = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM enrollments
");

if ($result) {
    $total_enrollments = intval($result->fetch_assoc()["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM notifications
");

if ($result) {
    $total_notifications = intval($result->fetch_assoc()["total"]);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Admin Settings | LearnHub</title>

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

.alert {
    padding: 14px 18px;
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

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    margin-bottom: 22px;
}

.card h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.card-description {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 20px;
    line-height: 1.6;
}

.form-group {
    margin-bottom: 17px;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 7px;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #dbe3ef;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
}

input:focus {
    border-color: #38bdf8;
}

input[readonly] {
    background: #f8fafc;
    color: #64748b;
}

.btn {
    border: none;
    padding: 12px 18px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
    font-size: 13px;
}

.btn-primary {
    background: #0284c7;
    color: white;
}

.btn-primary:hover {
    background: #0369a1;
}

.profile-header {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-bottom: 22px;
}

.avatar {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    background: #0284c7;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    font-weight: bold;
}

.profile-header h3 {
    font-size: 19px;
}

.profile-header p {
    color: #64748b;
    font-size: 13px;
    margin-top: 4px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    padding: 13px 0;
    border-bottom: 1px solid #eef2f7;
    font-size: 14px;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    color: #64748b;
}

.info-value {
    font-weight: bold;
}

.status {
    color: #16a34a;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
}

.stat {
    background: #f8fafc;
    padding: 18px;
    border-radius: 10px;
}

.stat h4 {
    font-size: 12px;
    color: #64748b;
    margin-bottom: 7px;
}

.stat-number {
    font-size: 24px;
    font-weight: bold;
}

.quick-links {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.quick-links a {
    text-decoration: none;
    background: #f8fafc;
    color: #334155;
    padding: 13px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: bold;
}

.quick-links a:hover {
    background: #e0f2fe;
    color: #0369a1;
}

.security-note {
    background: #eff6ff;
    border-left: 4px solid #0284c7;
    padding: 13px;
    border-radius: 6px;
    color: #1e40af;
    font-size: 12px;
    line-height: 1.5;
    margin-top: 15px;
}

@media(max-width: 900px) {

    .grid {
        grid-template-columns: 1fr;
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

    .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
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

        <a href="admin_users.php">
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

        <a href="admin_settings.php" class="active">
            ⚙️ Settings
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

            <h1>Admin Settings</h1>

            <p>
                Manage your account and LearnHub system information.
            </p>

        </div>

        <div class="admin-badge">
            👑 Administrator
        </div>

    </div>


    <?php if ($message !== ""): ?>

        <div class="alert success">
            ✓ <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ""): ?>

        <div class="alert error">
            ⚠ <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <div class="grid">

        <!-- PROFILE -->

        <div class="card">

            <h2>👤 Admin Profile</h2>

            <p class="card-description">
                Update the administrator account information.
            </p>

            <?php if ($admin): ?>

                <div class="profile-header">

                    <div class="avatar">

                        <?= strtoupper(
                            substr($admin["full_name"], 0, 1)
                        ) ?>

                    </div>

                    <div>

                        <h3>
                            <?= htmlspecialchars($admin["full_name"]) ?>
                        </h3>

                        <p>
                            @<?= htmlspecialchars($admin["username"]) ?>
                        </p>

                    </div>

                </div>


                <form method="POST">

                    <div class="form-group">

                        <label>Username</label>

                        <input
                            type="text"
                            value="<?= htmlspecialchars($admin["username"]) ?>"
                            readonly
                        >

                    </div>


                    <div class="form-group">

                        <label>Full Name</label>

                        <input
                            type="text"
                            name="full_name"
                            value="<?= htmlspecialchars($admin["full_name"]) ?>"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>Email Address</label>

                        <input
                            type="email"
                            name="email"
                            value="<?= htmlspecialchars($admin["email"]) ?>"
                            required
                        >

                    </div>


                    <button
                        type="submit"
                        name="update_profile"
                        class="btn btn-primary"
                    >
                        💾 Update Profile
                    </button>

                </form>

            <?php endif; ?>

        </div>


        <!-- ACCOUNT INFORMATION -->

        <div class="card">

            <h2>🔐 Account Information</h2>

            <p class="card-description">
                Current administrator account details.
            </p>

            <?php if ($admin): ?>

                <div class="info-row">

                    <span class="info-label">
                        User ID
                    </span>

                    <span class="info-value">
                        #<?= $admin["user_id"] ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Username
                    </span>

                    <span class="info-value">
                        <?= htmlspecialchars($admin["username"]) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Role
                    </span>

                    <span class="info-value">
                        👑 <?= htmlspecialchars($admin["role"]) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Status
                    </span>

                    <span class="info-value status">
                        ● <?= htmlspecialchars($admin["status"]) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Account Created
                    </span>

                    <span class="info-value">

                        <?= date(
                            "d M Y",
                            strtotime($admin["created_at"])
                        ) ?>

                    </span>

                </div>

            <?php endif; ?>

        </div>


        <!-- CHANGE PASSWORD -->

        <div class="card">

            <h2>🔑 Change Password</h2>

            <p class="card-description">
                Change your administrator password regularly
                to keep the system secure.
            </p>

            <form method="POST">

                <div class="form-group">

                    <label>Current Password</label>

                    <input
                        type="password"
                        name="current_password"
                        placeholder="Enter current password"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>New Password</label>

                    <input
                        type="password"
                        name="new_password"
                        placeholder="Minimum 6 characters"
                        minlength="6"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Confirm New Password</label>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Confirm new password"
                        minlength="6"
                        required
                    >

                </div>


                <button
                    type="submit"
                    name="change_password"
                    class="btn btn-primary"
                >
                    🔒 Change Password
                </button>

            </form>


            <div class="security-note">

                🔒 Your password is stored securely using
                PHP password hashing. Never share your password
                with other users.

            </div>

        </div>


        <!-- SYSTEM INFORMATION -->

        <div class="card">

            <h2>📊 System Information</h2>

            <p class="card-description">
                Current LearnHub platform statistics.
            </p>


            <div class="stats">

                <div class="stat">

                    <h4>Total Users</h4>

                    <div class="stat-number">
                        <?= $total_users ?>
                    </div>

                </div>


                <div class="stat">

                    <h4>Students</h4>

                    <div class="stat-number">
                        <?= $total_students ?>
                    </div>

                </div>


                <div class="stat">

                    <h4>Teachers</h4>

                    <div class="stat-number">
                        <?= $total_teachers ?>
                    </div>

                </div>


                <div class="stat">

                    <h4>Courses</h4>

                    <div class="stat-number">
                        <?= $total_courses ?>
                    </div>

                </div>


                <div class="stat">

                    <h4>Enrollments</h4>

                    <div class="stat-number">
                        <?= $total_enrollments ?>
                    </div>

                </div>


                <div class="stat">

                    <h4>Notifications</h4>

                    <div class="stat-number">
                        <?= $total_notifications ?>
                    </div>

                </div>

            </div>

        </div>

    </div>


    <!-- QUICK LINKS -->

    <div class="card">

        <h2>⚡ Quick Administration</h2>

        <p class="card-description">
            Quickly access the most important LearnHub management modules.
        </p>

        <div class="quick-links">

            <a href="admin_users.php">
                👥 Manage Users
            </a>

            <a href="admin_students.php">
                👨‍🎓 Manage Students
            </a>

            <a href="admin_teachers.php">
                👨‍🏫 Manage Teachers
            </a>

            <a href="admin_courses.php">
                📚 Manage Courses
            </a>

            <a href="admin_enrollments.php">
                📝 Manage Enrollments
            </a>

            <a href="admin_reports.php">
                📊 View Reports
            </a>

            <a href="admin_notifications.php">
                🔔 Notifications
            </a>

            <a href="admin_dashboard.php">
                🏠 Admin Dashboard
            </a>

        </div>

    </div>

</div>

</body>

</html>