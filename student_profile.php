<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();
require_once "db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}

$student_id = (int)$_SESSION['user_id'];

$success = "";
$error = "";

/* =========================
   UPDATE PROFILE
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($full_name === '' || $email === '') {

        $error = "Full name and email are required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        /* Check email already used by another user */

        $stmt = $conn->prepare("
            SELECT user_id
            FROM users
            WHERE email = ?
              AND user_id != ?
        ");

        $stmt->bind_param("si", $email, $student_id);
        $stmt->execute();

        $existing = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if ($existing) {

            $error = "This email address is already being used.";

        } else {

            $stmt = $conn->prepare("
                UPDATE users
                SET full_name = ?, email = ?
                WHERE user_id = ?
            ");

            $stmt->bind_param(
                "ssi",
                $full_name,
                $email,
                $student_id
            );

            $stmt->execute();
            $stmt->close();

            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;

            $success = "Profile updated successfully.";
        }
    }
}


/* =========================
   CHANGE PASSWORD
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {

    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($current_password === '' || $new_password === '' || $confirm_password === '') {

        $error = "Please fill all password fields.";

    } elseif ($new_password !== $confirm_password) {

        $error = "New passwords do not match.";

    } elseif (strlen($new_password) < 6) {

        $error = "New password must contain at least 6 characters.";

    } else {

        $stmt = $conn->prepare("
            SELECT password
            FROM users
            WHERE user_id = ?
        ");

        $stmt->bind_param("i", $student_id);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$user || !password_verify($current_password, $user['password'])) {

            $error = "Current password is incorrect.";

        } else {

            $hashed_password = password_hash(
                $new_password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare("
                UPDATE users
                SET password = ?
                WHERE user_id = ?
            ");

            $stmt->bind_param(
                "si",
                $hashed_password,
                $student_id
            );

            $stmt->execute();
            $stmt->close();

            $success = "Password changed successfully.";
        }
    }
}


/* =========================
   PROFILE IMAGE
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_image'])) {

    if (
        !isset($_FILES['profile_image']) ||
        $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK
    ) {

        $error = "Please select a profile image.";

    } else {

        $file = $_FILES['profile_image'];

        $allowed_extensions = [
            'jpg',
            'jpeg',
            'png',
            'webp'
        ];

        $extension = strtolower(
            pathinfo($file['name'], PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowed_extensions, true)) {

            $error = "Only JPG, JPEG, PNG and WEBP images are allowed.";

        } elseif ($file['size'] > 5 * 1024 * 1024) {

            $error = "Image size must be less than 5 MB.";

        } else {

            $upload_dir = __DIR__ . "/uploads/profiles/";

            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            $file_name =
                "profile_" .
                $student_id .
                "_" .
                time() .
                "." .
                $extension;

            $target = $upload_dir . $file_name;

            if (move_uploaded_file($file['tmp_name'], $target)) {

                $relative_path =
                    "uploads/profiles/" . $file_name;

                $stmt = $conn->prepare("
                    UPDATE users
                    SET profile_image = ?
                    WHERE user_id = ?
                ");

                $stmt->bind_param(
                    "si",
                    $relative_path,
                    $student_id
                );

                $stmt->execute();
                $stmt->close();

                $success = "Profile image updated successfully.";

            } else {

                $error = "Unable to upload the image.";
            }
        }
    }
}


/* =========================
   GET USER DATA
========================= */

$stmt = $conn->prepare("
    SELECT
        user_id,
        username,
        email,
        full_name,
        role,
        profile_image,
        status,
        created_at
    FROM users
    WHERE user_id = ?
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: index.php");
    exit;
}


/* =========================
   STUDENT STATISTICS
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM enrollments
    WHERE student_id = ?
      AND status != 'Dropped'
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$total_courses = (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();


$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM enrollments
    WHERE student_id = ?
      AND status = 'Completed'
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$completed_courses = (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();


$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM certificates
    WHERE student_id = ?
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$total_certificates = (int)$stmt->get_result()->fetch_assoc()['total'];

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>My Profile - LearnHub</title>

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

    overflow-y: auto;
}

.logo {
    font-size: 25px;
    font-weight: bold;

    padding: 0 15px 30px;
}

.logo span {
    color: #6366f1;
}

.nav-title {
    font-size: 11px;
    color: #9ca3af;

    padding: 10px 15px;

    text-transform: uppercase;

    letter-spacing: 1px;
}

.sidebar a {
    display: block;

    text-decoration: none;

    color: #d1d5db;

    padding: 13px 15px;

    border-radius: 10px;

    margin: 4px 0;
}

.sidebar a:hover,
.sidebar a.active {
    background: #6366f1;
    color: white;
}

.logout {
    margin-top: 20px;
}


/* MAIN */

.main {
    margin-left: 250px;
    padding: 30px;
}

.topbar {
    display: flex;

    justify-content: space-between;
    align-items: center;

    margin-bottom: 30px;
}

.topbar h1 {
    font-size: 30px;
    color: #111827;
}

.topbar p {
    color: #6b7280;
    margin-top: 5px;
}

.profile-mini {
    background: white;

    padding: 10px 16px;

    border-radius: 12px;

    box-shadow:
        0 2px 10px rgba(0,0,0,0.05);
}


/* ALERTS */

.alert {
    padding: 14px 18px;

    border-radius: 10px;

    margin-bottom: 20px;

    font-weight: 600;
}

.alert-success {
    background: #ecfdf5;
    color: #047857;
}

.alert-error {
    background: #fef2f2;
    color: #b91c1c;
}


/* PROFILE HEADER */

.profile-header {
    background: white;

    border-radius: 18px;

    padding: 30px;

    margin-bottom: 25px;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.06);

    display: flex;

    align-items: center;

    gap: 25px;
}

.avatar {
    width: 105px;
    height: 105px;

    border-radius: 50%;

    background: #eef2ff;

    display: flex;

    align-items: center;
    justify-content: center;

    font-size: 42px;

    overflow: hidden;

    flex-shrink: 0;
}

.avatar img {
    width: 100%;
    height: 100%;

    object-fit: cover;
}

.profile-header h2 {
    font-size: 26px;

    margin-bottom: 6px;
}

.username {
    color: #6366f1;

    font-weight: bold;

    margin-bottom: 8px;
}

.email {
    color: #6b7280;
}


/* GRID */

.grid {
    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 25px;
}


/* CARD */

.card {
    background: white;

    padding: 25px;

    border-radius: 16px;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.06);

    margin-bottom: 25px;
}

.card h2 {
    font-size: 20px;

    margin-bottom: 20px;
}

.card-subtitle {
    color: #6b7280;

    font-size: 14px;

    margin-top: -12px;

    margin-bottom: 20px;
}


/* FORM */

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;

    font-weight: 600;

    font-size: 14px;

    margin-bottom: 7px;
}

input {
    width: 100%;

    padding: 12px 13px;

    border: 1px solid #d1d5db;

    border-radius: 9px;

    font-size: 14px;

    outline: none;
}

input:focus {
    border-color: #6366f1;
}

input:disabled {
    background: #f3f4f6;

    color: #6b7280;
}


/* BUTTON */

.btn {
    border: none;

    padding: 12px 18px;

    border-radius: 9px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}

.btn-primary {
    background: #6366f1;

    color: white;
}

.btn-primary:hover {
    background: #4f46e5;
}

.btn-success {
    background: #059669;

    color: white;
}

.btn-success:hover {
    background: #047857;
}


/* IMAGE UPLOAD */

.image-upload {
    display: flex;

    gap: 20px;

    align-items: center;
}

.image-upload input {
    flex: 1;
}


/* STATS */

.stats {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;

    margin-bottom: 25px;
}

.stat-card {
    background: white;

    padding: 20px;

    border-radius: 14px;

    box-shadow:
        0 3px 12px rgba(0,0,0,0.05);
}

.stat-card .icon {
    font-size: 28px;

    margin-bottom: 8px;
}

.stat-card h3 {
    font-size: 27px;

    margin-bottom: 5px;
}

.stat-card p {
    color: #6b7280;

    font-size: 14px;
}


/* ACCOUNT INFO */

.info-row {
    display: flex;

    justify-content: space-between;

    padding: 13px 0;

    border-bottom: 1px solid #e5e7eb;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    color: #6b7280;
}

.info-value {
    font-weight: 600;
}


/* RESPONSIVE */

@media (max-width: 1000px) {

    .grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 750px) {

    .sidebar {
        position: relative;

        width: 100%;

        height: auto;
    }

    .main {
        margin-left: 0;

        padding: 20px;
    }

    .topbar {
        flex-direction: column;

        align-items: flex-start;

        gap: 15px;
    }

    .profile-header {
        flex-direction: column;

        text-align: center;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .image-upload {
        flex-direction: column;

        align-items: stretch;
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

    <div class="nav-title">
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
        ❓ Quizzes
    </a>

    <a href="student_certificates.php">
        🏆 Certificates
    </a>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="student_profile.php"
       class="active">
        👤 My Profile
    </a>

    <a href="logout.php"
       class="logout">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">


    <!-- TOPBAR -->

    <div class="topbar">

        <div>

            <h1>
                My Profile 👤
            </h1>

            <p>
                Manage your LearnHub account.
            </p>

        </div>

        <div class="profile-mini">

            👤
            <?= htmlspecialchars($user['full_name']) ?>

        </div>

    </div>


    <!-- ALERT -->

    <?php if ($success !== ""): ?>

        <div class="alert alert-success">
            ✅ <?= htmlspecialchars($success) ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ""): ?>

        <div class="alert alert-error">
            ❌ <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <!-- PROFILE HEADER -->

    <div class="profile-header">

        <div class="avatar">

            <?php if (!empty($user['profile_image'])): ?>

                <img
                    src="<?= htmlspecialchars($user['profile_image']) ?>"
                    alt="Profile"
                >

            <?php else: ?>

                👤

            <?php endif; ?>

        </div>


        <div>

            <h2>
                <?= htmlspecialchars($user['full_name']) ?>
            </h2>

            <div class="username">
                @<?= htmlspecialchars($user['username']) ?>
            </div>

            <div class="email">
                <?= htmlspecialchars($user['email']) ?>
            </div>

        </div>

    </div>


    <!-- STATS -->

    <div class="stats">

        <div class="stat-card">

            <div class="icon">
                📚
            </div>

            <h3>
                <?= $total_courses ?>
            </h3>

            <p>
                Enrolled Courses
            </p>

        </div>


        <div class="stat-card">

            <div class="icon">
                🎓
            </div>

            <h3>
                <?= $completed_courses ?>
            </h3>

            <p>
                Completed Courses
            </p>

        </div>


        <div class="stat-card">

            <div class="icon">
                🏆
            </div>

            <h3>
                <?= $total_certificates ?>
            </h3>

            <p>
                Certificates
            </p>

        </div>

    </div>


    <div class="grid">


        <!-- LEFT -->

        <div>


            <!-- UPDATE PROFILE -->

            <div class="card">

                <h2>
                    ✏️ Personal Information
                </h2>

                <p class="card-subtitle">
                    Update your name and email address.
                </p>


                <form method="POST">

                    <div class="form-group">

                        <label>
                            Full Name
                        </label>

                        <input
                            type="text"
                            name="full_name"
                            value="<?= htmlspecialchars($user['full_name']) ?>"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Username
                        </label>

                        <input
                            type="text"
                            value="<?= htmlspecialchars($user['username']) ?>"
                            disabled
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Email Address
                        </label>

                        <input
                            type="email"
                            name="email"
                            value="<?= htmlspecialchars($user['email']) ?>"
                            required
                        >

                    </div>


                    <button
                        type="submit"
                        name="update_profile"
                        class="btn btn-primary"
                    >
                        💾 Save Changes
                    </button>

                </form>

            </div>


            <!-- CHANGE PASSWORD -->

            <div class="card">

                <h2>
                    🔐 Change Password
                </h2>

                <p class="card-subtitle">
                    Keep your account secure with a strong password.
                </p>


                <form method="POST">

                    <div class="form-group">

                        <label>
                            Current Password
                        </label>

                        <input
                            type="password"
                            name="current_password"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            New Password
                        </label>

                        <input
                            type="password"
                            name="new_password"
                            minlength="6"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Confirm New Password
                        </label>

                        <input
                            type="password"
                            name="confirm_password"
                            minlength="6"
                            required
                        >

                    </div>


                    <button
                        type="submit"
                        name="change_password"
                        class="btn btn-success"
                    >
                        🔐 Change Password
                    </button>

                </form>

            </div>

        </div>


        <!-- RIGHT -->

        <div>


            <!-- PROFILE IMAGE -->

            <div class="card">

                <h2>
                    🖼️ Profile Picture
                </h2>

                <p class="card-subtitle">
                    Upload a JPG, PNG or WEBP image.
                </p>


                <form
                    method="POST"
                    enctype="multipart/form-data"
                >

                    <div class="image-upload">

                        <input
                            type="file"
                            name="profile_image"
                            accept=".jpg,.jpeg,.png,.webp"
                            required
                        >

                        <button
                            type="submit"
                            name="upload_image"
                            class="btn btn-primary"
                        >
                            Upload
                        </button>

                    </div>

                </form>

            </div>


            <!-- ACCOUNT INFORMATION -->

            <div class="card">

                <h2>
                    ℹ️ Account Information
                </h2>


                <div class="info-row">

                    <span class="info-label">
                        User ID
                    </span>

                    <span class="info-value">
                        #<?= (int)$user['user_id'] ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Username
                    </span>

                    <span class="info-value">
                        <?= htmlspecialchars($user['username']) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Role
                    </span>

                    <span class="info-value">
                        <?= htmlspecialchars($user['role']) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Status
                    </span>

                    <span class="info-value">
                        <?= htmlspecialchars($user['status']) ?>
                    </span>

                </div>


                <div class="info-row">

                    <span class="info-label">
                        Joined
                    </span>

                    <span class="info-value">

                        <?= date(
                            "d M Y",
                            strtotime($user['created_at'])
                        ) ?>

                    </span>

                </div>

            </div>

        </div>

    </div>

</div>

</body>

</html>