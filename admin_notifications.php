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
   SEND NOTIFICATION
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_notification"])) {

    $recipient = trim($_POST["recipient"] ?? "");
    $title = trim($_POST["title"] ?? "");
    $notification_message = trim($_POST["message"] ?? "");
    $notification_type = trim($_POST["notification_type"] ?? "info");

    if ($title === "" || $notification_message === "") {
        $error = "Please enter notification title and message.";
    } else {

        $allowed_types = ["info", "success", "warning", "danger"];

        if (!in_array($notification_type, $allowed_types)) {
            $notification_type = "info";
        }

        /* Send to specific user */
        if ($recipient !== "all_students" &&
            $recipient !== "all_teachers" &&
            $recipient !== "all_users") {

            $user_id = intval($recipient);

            $stmt = $conn->prepare("
                INSERT INTO notifications
                (user_id, title, message, notification_type)
                VALUES (?, ?, ?, ?)
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "isss",
                    $user_id,
                    $title,
                    $notification_message,
                    $notification_type
                );

                if ($stmt->execute()) {
                    $message = "Notification sent successfully.";
                } else {
                    $error = "Failed to send notification.";
                }

                $stmt->close();

            } else {
                $error = "Database error: " . $conn->error;
            }

        } else {

            /* Determine recipients */
            if ($recipient === "all_students") {

                $role = "Student";

                $stmt = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE role = ?
                    AND status = 'Active'
                ");

            } elseif ($recipient === "all_teachers") {

                $role = "Teacher";

                $stmt = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE role = ?
                    AND status = 'Active'
                ");

            } else {

                $stmt = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE status = 'Active'
                ");
            }

            if ($stmt) {

                if ($recipient !== "all_users") {
                    $stmt->bind_param("s", $role);
                }

                $stmt->execute();
                $result = $stmt->get_result();

                $insert_stmt = $conn->prepare("
                    INSERT INTO notifications
                    (user_id, title, message, notification_type)
                    VALUES (?, ?, ?, ?)
                ");

                $count = 0;

                if ($insert_stmt) {

                    while ($row = $result->fetch_assoc()) {

                        $user_id = intval($row["user_id"]);

                        $insert_stmt->bind_param(
                            "isss",
                            $user_id,
                            $title,
                            $notification_message,
                            $notification_type
                        );

                        if ($insert_stmt->execute()) {
                            $count++;
                        }
                    }

                    $insert_stmt->close();
                }

                $stmt->close();

                $message = "Notification sent to {$count} active users.";

            } else {
                $error = "Unable to find users.";
            }
        }
    }
}


/* =========================
   DELETE NOTIFICATION
========================= */

if (isset($_GET["delete"])) {

    $notification_id = intval($_GET["delete"]);

    $stmt = $conn->prepare("
        DELETE FROM notifications
        WHERE notification_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param("i", $notification_id);

        if ($stmt->execute()) {
            $message = "Notification deleted successfully.";
        }

        $stmt->close();
    }
}


/* =========================
   SEARCH
========================= */

$search = trim($_GET["search"] ?? "");

if ($search !== "") {

    $search_like = "%" . $search . "%";

    $stmt = $conn->prepare("
        SELECT
            n.notification_id,
            n.title,
            n.message,
            n.notification_type,
            n.is_read,
            n.created_at,
            u.full_name,
            u.username,
            u.role
        FROM notifications n
        INNER JOIN users u
            ON n.user_id = u.user_id
        WHERE
            n.title LIKE ?
            OR n.message LIKE ?
            OR u.full_name LIKE ?
            OR u.username LIKE ?
        ORDER BY n.created_at DESC
    ");

    $stmt->bind_param(
        "ssss",
        $search_like,
        $search_like,
        $search_like,
        $search_like
    );

} else {

    $stmt = $conn->prepare("
        SELECT
            n.notification_id,
            n.title,
            n.message,
            n.notification_type,
            n.is_read,
            n.created_at,
            u.full_name,
            u.username,
            u.role
        FROM notifications n
        INNER JOIN users u
            ON n.user_id = u.user_id
        ORDER BY n.created_at DESC
        LIMIT 100
    ");
}

$stmt->execute();
$notifications = $stmt->get_result();


/* =========================
   USERS FOR DROPDOWN
========================= */

$users_result = $conn->query("
    SELECT user_id, full_name, username, role
    FROM users
    WHERE status = 'Active'
    ORDER BY full_name ASC
");


/* =========================
   STATISTICS
========================= */

$total_notifications = 0;
$unread_notifications = 0;
$student_notifications = 0;
$teacher_notifications = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM notifications
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_notifications = intval($row["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM notifications
    WHERE is_read = 0
");

if ($result) {
    $row = $result->fetch_assoc();
    $unread_notifications = intval($row["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM notifications n
    INNER JOIN users u
        ON n.user_id = u.user_id
    WHERE u.role = 'Student'
");

if ($result) {
    $row = $result->fetch_assoc();
    $student_notifications = intval($row["total"]);
}


$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM notifications n
    INNER JOIN users u
        ON n.user_id = u.user_id
    WHERE u.role = 'Teacher'
");

if ($result) {
    $row = $result->fetch_assoc();
    $teacher_notifications = intval($row["total"]);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Notifications | LearnHub Admin</title>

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
    font-size: 14px;
    color: #64748b;
    margin-bottom: 10px;
}

.stat-card .number {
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

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 7px;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #dbe3ef;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
}

textarea {
    min-height: 110px;
    resize: vertical;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #38bdf8;
}

.btn {
    border: none;
    padding: 12px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

.btn-primary {
    background: #0284c7;
    color: white;
}

.btn-primary:hover {
    background: #0369a1;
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

.search-box {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search-box input {
    max-width: 400px;
}

.btn-search {
    background: #334155;
    color: white;
}

.btn-clear {
    background: #e2e8f0;
    color: #334155;
    text-decoration: none;
    padding: 12px 18px;
    border-radius: 8px;
    font-size: 14px;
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
    text-align: left;
    padding: 14px;
    font-size: 13px;
    color: #64748b;
}

td {
    padding: 14px;
    border-top: 1px solid #eef2f7;
    font-size: 13px;
    vertical-align: top;
}

.type {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 15px;
    font-size: 11px;
    font-weight: bold;
}

.type-info {
    background: #dbeafe;
    color: #1d4ed8;
}

.type-success {
    background: #dcfce7;
    color: #15803d;
}

.type-warning {
    background: #fef3c7;
    color: #b45309;
}

.type-danger {
    background: #fee2e2;
    color: #dc2626;
}

.read {
    color: #16a34a;
    font-weight: bold;
}

.unread {
    color: #dc2626;
    font-weight: bold;
}

.delete {
    color: #dc2626;
    text-decoration: none;
    font-weight: bold;
}

.delete:hover {
    text-decoration: underline;
}

.message-cell {
    max-width: 280px;
    color: #64748b;
    line-height: 1.5;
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

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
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

<!-- SIDEBAR -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="nav">

        <a href="admin_dashboard.php">
            🏠 Dashboard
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

        <a href="admin_notifications.php" class="active">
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
            <h1>Notifications</h1>
            <p>Manage and send notifications to LearnHub users.</p>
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


    <!-- STATS -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Notifications</h3>
            <div class="number">
                <?= $total_notifications ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Unread Notifications</h3>
            <div class="number">
                <?= $unread_notifications ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Student Notifications</h3>
            <div class="number">
                <?= $student_notifications ?>
            </div>
        </div>

        <div class="stat-card">
            <h3>Teacher Notifications</h3>
            <div class="number">
                <?= $teacher_notifications ?>
            </div>
        </div>

    </div>


    <!-- SEND NOTIFICATION -->

    <div class="card">

        <h2>🔔 Send New Notification</h2>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">

                    <label>Recipient</label>

                    <select name="recipient" required>

                        <option value="">
                            Select Recipient
                        </option>

                        <option value="all_students">
                            👨‍🎓 All Students
                        </option>

                        <option value="all_teachers">
                            👨‍🏫 All Teachers
                        </option>

                        <option value="all_users">
                            👥 All Active Users
                        </option>

                        <?php while ($user = $users_result->fetch_assoc()): ?>

                            <option value="<?= $user["user_id"] ?>">

                                <?= htmlspecialchars($user["full_name"]) ?>

                                (<?= htmlspecialchars($user["role"]) ?>)

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Notification Type</label>

                    <select name="notification_type">

                        <option value="info">
                            🔵 Information
                        </option>

                        <option value="success">
                            🟢 Success
                        </option>

                        <option value="warning">
                            🟡 Warning
                        </option>

                        <option value="danger">
                            🔴 Important
                        </option>

                    </select>

                </div>


                <div class="form-group full">

                    <label>Title</label>

                    <input
                        type="text"
                        name="title"
                        placeholder="Enter notification title"
                        required
                    >

                </div>


                <div class="form-group full">

                    <label>Message</label>

                    <textarea
                        name="message"
                        placeholder="Write your notification message..."
                        required
                    ></textarea>

                </div>

            </div>


            <button
                type="submit"
                name="send_notification"
                class="btn btn-primary"
            >
                📤 Send Notification
            </button>

        </form>

    </div>


    <!-- SEARCH -->

    <div class="card">

        <h2>📋 Notification History</h2>

        <form method="GET" class="search-box">

            <input
                type="text"
                name="search"
                value="<?= htmlspecialchars($search) ?>"
                placeholder="Search notification, user or message..."
            >

            <button
                type="submit"
                class="btn btn-search"
            >
                🔍 Search
            </button>

            <?php if ($search !== ""): ?>

                <a
                    href="admin_notifications.php"
                    class="btn-clear"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>Recipient</th>

                        <th>Title</th>

                        <th>Message</th>

                        <th>Type</th>

                        <th>Status</th>

                        <th>Date</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                <?php if ($notifications->num_rows > 0): ?>

                    <?php while ($notification = $notifications->fetch_assoc()): ?>

                        <tr>

                            <td>

                                <strong>
                                    <?= htmlspecialchars($notification["full_name"]) ?>
                                </strong>

                                <br>

                                <small>
                                    @<?= htmlspecialchars($notification["username"]) ?>
                                </small>

                                <br>

                                <small>
                                    <?= htmlspecialchars($notification["role"]) ?>
                                </small>

                            </td>


                            <td>

                                <strong>
                                    <?= htmlspecialchars($notification["title"]) ?>
                                </strong>

                            </td>


                            <td class="message-cell">

                                <?= htmlspecialchars($notification["message"]) ?>

                            </td>


                            <td>

                                <span class="type type-<?= htmlspecialchars($notification["notification_type"]) ?>">

                                    <?= ucfirst(htmlspecialchars($notification["notification_type"])) ?>

                                </span>

                            </td>


                            <td>

                                <?php if ($notification["is_read"] == 1): ?>

                                    <span class="read">
                                        ✓ Read
                                    </span>

                                <?php else: ?>

                                    <span class="unread">
                                        ● Unread
                                    </span>

                                <?php endif; ?>

                            </td>


                            <td>

                                <?= date(
                                    "d M Y",
                                    strtotime($notification["created_at"])
                                ) ?>

                                <br>

                                <small>
                                    <?= date(
                                        "h:i A",
                                        strtotime($notification["created_at"])
                                    ) ?>
                                </small>

                            </td>


                            <td>

                                <a
                                    href="admin_notifications.php?delete=<?= $notification["notification_id"] ?>"
                                    class="delete"
                                    onclick="return confirm('Delete this notification?')"
                                >
                                    Delete
                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7" style="text-align:center;padding:30px;">

                            🔔 No notifications found.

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