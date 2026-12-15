```php
<?php

session_start();

require_once "db.php";

// ----------------------------------------------------
// LOGIN CHECK
// ----------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

$message = "";
$message_type = "";

// ----------------------------------------------------
// MARK ONE NOTIFICATION AS READ
// ----------------------------------------------------

if (isset($_GET["read"])) {

    $notification_id = (int) $_GET["read"];

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE notification_id = ?
        AND user_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "ii",
            $notification_id,
            $user_id
        );

        if ($stmt->execute()) {
            $message = "Notification marked as read.";
            $message_type = "success";
        }

        $stmt->close();
    }
}

// ----------------------------------------------------
// MARK ALL AS READ
// ----------------------------------------------------

if (isset($_GET["read_all"])) {

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $user_id
        );

        if ($stmt->execute()) {

            $message =
                "All notifications marked as read.";

            $message_type =
                "success";
        }

        $stmt->close();
    }
}

// ----------------------------------------------------
// DELETE NOTIFICATION
// ----------------------------------------------------

if (isset($_GET["delete"])) {

    $notification_id = (int) $_GET["delete"];

    $stmt = $conn->prepare("
        DELETE FROM notifications
        WHERE notification_id = ?
        AND user_id = ?
    ");

    if ($stmt) {

        $stmt->bind_param(
            "ii",
            $notification_id,
            $user_id
        );

        if ($stmt->execute()) {

            $message =
                "Notification deleted.";

            $message_type =
                "success";
        }

        $stmt->close();
    }
}

// ----------------------------------------------------
// GET NOTIFICATIONS
// ----------------------------------------------------

$notifications = [];

$stmt = $conn->prepare("
    SELECT
        notification_id,
        title,
        message,
        notification_type,
        is_read,
        created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
");

if ($stmt) {

    $stmt->bind_param(
        "i",
        $user_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }

    $stmt->close();
}

// ----------------------------------------------------
// UNREAD COUNT
// ----------------------------------------------------

$unread_count = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM notifications
    WHERE user_id = ?
    AND is_read = 0
");

if ($stmt) {

    $stmt->bind_param(
        "i",
        $user_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    $row = $result->fetch_assoc();

    $unread_count = (int) $row["total"];

    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Notifications - LearnHub</title>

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

.topbar {
    background: white;
    padding: 18px 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.topbar h1 {
    font-size: 25px;
}

.user-info {
    color: #6b7280;
    font-size: 14px;
}

/* MESSAGE */

.message {
    padding: 14px 18px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

/* HEADER */

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    gap: 15px;
}

.page-header h2 {
    font-size: 21px;
}

.unread-badge {
    background: #fee2e2;
    color: #dc2626;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

/* BUTTON */

.btn {
    display: inline-block;
    text-decoration: none;
    padding: 9px 13px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: bold;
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

.btn-danger {
    background: #fee2e2;
    color: #dc2626;
}

/* NOTIFICATION */

.notification {
    background: white;
    border-radius: 12px;
    padding: 19px;
    margin-bottom: 13px;
    display: flex;
    gap: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
    border-left: 4px solid transparent;
}

.notification.unread {
    border-left-color: #6366f1;
    background: #fafaff;
}

.notification-icon {
    min-width: 45px;
    height: 45px;
    border-radius: 50%;
    background: #eef2ff;
    color: #4f46e5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.notification-content {
    flex: 1;
}

.notification-title {
    font-weight: bold;
    font-size: 15px;
    margin-bottom: 5px;
}

.notification-message {
    color: #6b7280;
    font-size: 14px;
    line-height: 1.5;
}

.notification-time {
    color: #9ca3af;
    font-size: 11px;
    margin-top: 8px;
}

.notification-actions {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

/* TYPE COLORS */

.type-success .notification-icon {
    background: #dcfce7;
    color: #16a34a;
}

.type-warning .notification-icon {
    background: #fef3c7;
    color: #d97706;
}

.type-danger .notification-icon {
    background: #fee2e2;
    color: #dc2626;
}

.type-info .notification-icon {
    background: #dbeafe;
    color: #2563eb;
}

/* EMPTY */

.empty {
    background: white;
    border-radius: 14px;
    padding: 70px 20px;
    text-align: center;
    color: #9ca3af;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 15px;
}

.empty h3 {
    color: #4b5563;
    margin-bottom: 7px;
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
    }

    .topbar {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }

    .notification {
        flex-direction: column;
    }

    .notification-actions {
        flex-direction: row;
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

    <?php if (
        $_SESSION["role"] === "Teacher"
    ): ?>

        <div class="menu-title">
            Teacher Menu
        </div>

        <a href="teacher_dashboard.php">
            📊 Dashboard
        </a>

        <a href="teacher_courses.php">
            📚 My Courses
        </a>

        <a href="teacher_students.php">
            👨‍🎓 Students
        </a>

        <a href="teacher_materials.php">
            📁 Materials
        </a>

        <a href="teacher_assignments.php">
            📝 Assignments
        </a>

        <a href="teacher_quizzes.php">
            ❓ Quizzes
        </a>

        <a href="teacher_results.php">
            📈 Results
        </a>

        <a href="notifications.php"
           class="active">
            🔔 Notifications

            <?php if ($unread_count > 0): ?>

                <span style="
                    background:#ef4444;
                    color:white;
                    padding:2px 6px;
                    border-radius:10px;
                    font-size:10px;
                    margin-left:4px;
                ">

                    <?= $unread_count ?>

                </span>

            <?php endif; ?>

        </a>

    <?php elseif (
        $_SESSION["role"] === "Student"
    ): ?>

        <div class="menu-title">
            Student Menu
        </div>

        <a href="student_dashboard.php">
            📊 Dashboard
        </a>

        <a href="courses.php">
            📚 My Courses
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

        <a href="notifications.php"
           class="active">
            🔔 Notifications

            <?php if ($unread_count > 0): ?>

                <span style="
                    background:#ef4444;
                    color:white;
                    padding:2px 6px;
                    border-radius:10px;
                    font-size:10px;
                    margin-left:4px;
                ">

                    <?= $unread_count ?>

                </span>

            <?php endif; ?>

        </a>

    <?php endif; ?>


    <div style="margin-top:30px;"></div>

    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">

    <div class="topbar">

        <h1>
            Notifications
        </h1>

        <div class="user-info">

            <?= htmlspecialchars(
                $_SESSION["full_name"]
            ) ?>

            ·

            <?= htmlspecialchars(
                $_SESSION["role"]
            ) ?>

        </div>

    </div>


    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type ?>">

            <?= htmlspecialchars($message) ?>

        </div>

    <?php endif; ?>


    <div class="page-header">

        <div>

            <h2>
                🔔 Your Notifications

                <?php if (
                    $unread_count > 0
                ): ?>

                    <span class="unread-badge">

                        <?= $unread_count ?>
                        unread

                    </span>

                <?php endif; ?>

            </h2>

        </div>


        <?php if (
            $unread_count > 0
        ): ?>

            <a
                href="notifications.php?read_all=1"
                class="btn btn-primary"
            >
                ✓ Mark All as Read
            </a>

        <?php endif; ?>

    </div>


    <?php if (
        count($notifications) > 0
    ): ?>


        <?php foreach (
            $notifications
            as $notification
        ): ?>

            <?php

            $type =
                strtolower(
                    $notification[
                        "notification_type"
                    ] ?? "info"
                );

            if (
                !in_array(
                    $type,
                    [
                        "success",
                        "warning",
                        "danger",
                        "info"
                    ],
                    true
                )
            ) {
                $type = "info";
            }

            $icon = "🔔";

            if ($type === "success") {
                $icon = "✅";
            }

            if ($type === "warning") {
                $icon = "⚠️";
            }

            if ($type === "danger") {
                $icon = "🚨";
            }

            if ($type === "info") {
                $icon = "ℹ️";
            }

            ?>

            <div
                class="notification
                <?= $notification["is_read"]
                    ? ""
                    : "unread" ?>
                type-<?= $type ?>"
            >

                <div class="notification-icon">

                    <?= $icon ?>

                </div>


                <div class="notification-content">

                    <div class="notification-title">

                        <?= htmlspecialchars(
                            $notification[
                                "title"
                            ]
                        ) ?>

                        <?php if (
                            !$notification[
                                "is_read"
                            ]
                        ): ?>

                            <span
                                style="
                                color:#6366f1;
                                font-size:10px;
                                margin-left:5px;
                                "
                            >
                                ● NEW
                            </span>

                        <?php endif; ?>

                    </div>


                    <div class="notification-message">

                        <?= nl2br(
                            htmlspecialchars(
                                $notification[
                                    "message"
                                ] ?? ""
                            )
                        ) ?>

                    </div>


                    <div class="notification-time">

                        🕒

                        <?= date(
                            "d M Y, h:i A",
                            strtotime(
                                $notification[
                                    "created_at"
                                ]
                            )
                        ) ?>

                    </div>

                </div>


                <div class="notification-actions">

                    <?php if (
                        !$notification[
                            "is_read"
                        ]
                    ): ?>

                        <a
                            href="notifications.php?read=<?= $notification[
                                "notification_id"
                            ] ?>"
                            class="btn btn-secondary"
                        >
                            ✓ Read
                        </a>

                    <?php endif; ?>


                    <a
                        href="notifications.php?delete=<?= $notification[
                            "notification_id"
                        ] ?>"
                        class="btn btn-danger"
                        onclick="return confirm('Delete this notification?');"
                    >
                        🗑 Delete
                    </a>

                </div>

            </div>

        <?php endforeach; ?>


    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">
                🔔
            </div>

            <h3>
                No notifications
            </h3>

            <p>
                You're all caught up!
            </p>

        </div>

    <?php endif; ?>

</div>

</body>

</html>
```