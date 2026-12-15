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

/* Generate certificate */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_certificate'])) {

    $course_id = (int)($_POST['course_id'] ?? 0);

    if ($course_id > 0) {

        /* Check completed enrollment */
        $stmt = $conn->prepare("
            SELECT c.course_id, c.course_name
            FROM enrollments e
            INNER JOIN courses c ON c.course_id = e.course_id
            WHERE e.student_id = ?
              AND e.course_id = ?
              AND e.status = 'Completed'
        ");

        $stmt->bind_param("ii", $student_id, $course_id);
        $stmt->execute();

        $course_result = $stmt->get_result();
        $course = $course_result->fetch_assoc();

        $stmt->close();

        if ($course) {

            /* Check whether certificate already exists */
            $stmt = $conn->prepare("
                SELECT certificate_id
                FROM certificates
                WHERE student_id = ?
                  AND course_id = ?
            ");

            $stmt->bind_param("ii", $student_id, $course_id);
            $stmt->execute();

            $existing = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$existing) {

                $certificate_code =
                    "LH-" .
                    date("Y") .
                    "-" .
                    strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));

                $issue_date = date("Y-m-d");

                $stmt = $conn->prepare("
                    INSERT INTO certificates
                    (
                        student_id,
                        course_id,
                        certificate_code,
                        issue_date
                    )
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "iiss",
                    $student_id,
                    $course_id,
                    $certificate_code,
                    $issue_date
                );

                $stmt->execute();
                $stmt->close();
            }
        }
    }

    header("Location: student_certificates.php");
    exit;
}


/* Get certificates */
$certificates = [];

$stmt = $conn->prepare("
    SELECT
        cert.certificate_id,
        cert.certificate_code,
        cert.issue_date,
        cert.certificate_file,
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        u.full_name AS teacher_name
    FROM certificates cert
    INNER JOIN courses c
        ON c.course_id = cert.course_id
    LEFT JOIN users u
        ON u.user_id = c.teacher_id
    WHERE cert.student_id = ?
    ORDER BY cert.issue_date DESC
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $certificates[] = $row;
}

$stmt->close();


/* Get completed courses without certificates */
$eligible_courses = [];

$stmt = $conn->prepare("
    SELECT
        c.course_id,
        c.course_name,
        c.course_code,
        c.category,
        c.level,
        c.duration
    FROM enrollments e
    INNER JOIN courses c
        ON c.course_id = e.course_id
    LEFT JOIN certificates cert
        ON cert.course_id = c.course_id
        AND cert.student_id = e.student_id
    WHERE e.student_id = ?
      AND e.status = 'Completed'
      AND cert.certificate_id IS NULL
    ORDER BY c.course_name
");

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $eligible_courses[] = $row;
}

$stmt->close();


$total_certificates = count($certificates);
$eligible_count = count($eligible_courses);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Certificates - LearnHub</title>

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
    transition: 0.2s;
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

.profile {
    background: white;
    padding: 10px 16px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}


/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.stat-card .icon {
    font-size: 28px;
    margin-bottom: 10px;
}

.stat-card h3 {
    font-size: 28px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #6b7280;
    font-size: 14px;
}


/* SECTION */

.section {
    margin-bottom: 35px;
}

.section-title {
    font-size: 22px;
    margin-bottom: 18px;
}


/* CERTIFICATE GRID */

.certificate-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 22px;
}

.certificate-card {
    background: white;
    border-radius: 18px;
    padding: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.06);
    border-top: 5px solid #6366f1;
    transition: 0.2s;
}

.certificate-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 22px rgba(0,0,0,0.09);
}

.certificate-icon {
    font-size: 45px;
    margin-bottom: 12px;
}

.certificate-card h2 {
    font-size: 21px;
    margin-bottom: 8px;
}

.course-code {
    display: inline-block;
    background: #eef2ff;
    color: #4f46e5;
    padding: 6px 10px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 12px;
}

.course-info {
    color: #6b7280;
    margin-bottom: 15px;
}

.certificate-details {
    background: #f9fafb;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 15px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    padding: 6px 0;
    font-size: 14px;
}

.detail-row span:first-child {
    color: #6b7280;
}

.detail-row strong {
    color: #111827;
}

.certificate-code {
    font-family: monospace;
    color: #4f46e5;
}


/* BUTTONS */

.btn {
    display: inline-block;
    text-align: center;
    text-decoration: none;
    padding: 11px 18px;
    border-radius: 9px;
    font-weight: bold;
    border: none;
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


/* ELIGIBLE */

.eligible-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.eligible-card {
    background: white;
    padding: 20px;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.eligible-card h3 {
    margin-bottom: 7px;
}

.eligible-card p {
    color: #6b7280;
    font-size: 14px;
    margin-bottom: 15px;
}


/* EMPTY */

.empty {
    background: white;
    padding: 60px 30px;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 15px;
}

.empty h2 {
    margin-bottom: 10px;
}

.empty p {
    color: #6b7280;
    margin-bottom: 20px;
}

.empty a {
    display: inline-block;
    background: #6366f1;
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    border-radius: 9px;
    font-weight: bold;
}


/* RESPONSIVE */

@media (max-width: 1000px) {

    .certificate-grid,
    .eligible-grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 700px) {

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

    .topbar {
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

    <a href="student_certificates.php" class="active">
        🏆 Certificates
    </a>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="student_profile.php">
        👤 My Profile
    </a>

    <a href="logout.php" class="logout">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">

    <div class="topbar">

        <div>

            <h1>My Certificates 🏆</h1>

            <p>
                View and manage your LearnHub course certificates.
            </p>

        </div>

        <div class="profile">
            👤 <?= htmlspecialchars($_SESSION['full_name']) ?>
        </div>

    </div>


    <!-- STATS -->

    <div class="stats">

        <div class="stat-card">

            <div class="icon">
                🏆
            </div>

            <h3>
                <?= $total_certificates ?>
            </h3>

            <p>
                Certificates Earned
            </p>

        </div>


        <div class="stat-card">

            <div class="icon">
                🎓
            </div>

            <h3>
                <?= $eligible_count ?>
            </h3>

            <p>
                Courses Eligible
            </p>

        </div>

    </div>


    <!-- CERTIFICATES -->

    <div class="section">

        <h2 class="section-title">
            Earned Certificates
        </h2>


        <?php if (empty($certificates)): ?>

            <div class="empty">

                <div class="empty-icon">
                    🏆
                </div>

                <h2>
                    No Certificates Yet
                </h2>

                <p>
                    Complete a course to earn your first certificate.
                </p>

                <a href="courses.php">
                    View My Courses
                </a>

            </div>

        <?php else: ?>

            <div class="certificate-grid">

                <?php foreach ($certificates as $certificate): ?>

                    <div class="certificate-card">

                        <div class="certificate-icon">
                            🏆
                        </div>

                        <span class="course-code">
                            <?= htmlspecialchars($certificate['course_code']) ?>
                        </span>

                        <h2>
                            <?= htmlspecialchars($certificate['course_name']) ?>
                        </h2>

                        <p class="course-info">

                            <?= !empty($certificate['category'])
                                ? htmlspecialchars($certificate['category'])
                                : 'Online Course'
                            ?>

                            •

                            <?= htmlspecialchars($certificate['level']) ?>

                        </p>


                        <div class="certificate-details">

                            <div class="detail-row">

                                <span>
                                    Certificate Code
                                </span>

                                <strong class="certificate-code">
                                    <?= htmlspecialchars($certificate['certificate_code']) ?>
                                </strong>

                            </div>


                            <div class="detail-row">

                                <span>
                                    Issue Date
                                </span>

                                <strong>
                                    <?= date(
                                        "d M Y",
                                        strtotime($certificate['issue_date'])
                                    ) ?>
                                </strong>

                            </div>


                            <div class="detail-row">

                                <span>
                                    Instructor
                                </span>

                                <strong>
                                    <?= !empty($certificate['teacher_name'])
                                        ? htmlspecialchars($certificate['teacher_name'])
                                        : 'LearnHub'
                                    ?>
                                </strong>

                            </div>

                        </div>


                        <?php if (!empty($certificate['certificate_file'])): ?>

                            <a
                                href="<?= htmlspecialchars($certificate['certificate_file']) ?>"
                                target="_blank"
                                class="btn btn-primary"
                            >
                                📄 View Certificate
                            </a>

                        <?php else: ?>

                            <button
                                type="button"
                                class="btn btn-success"
                                onclick="window.print()"
                            >
                                🖨️ Print Certificate
                            </button>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>


    <!-- ELIGIBLE COURSES -->

    <?php if (!empty($eligible_courses)): ?>

        <div class="section">

            <h2 class="section-title">
                🎓 Eligible for Certificate
            </h2>

            <div class="eligible-grid">

                <?php foreach ($eligible_courses as $course): ?>

                    <div class="eligible-card">

                        <span class="course-code">
                            <?= htmlspecialchars($course['course_code']) ?>
                        </span>

                        <h3>
                            <?= htmlspecialchars($course['course_name']) ?>
                        </h3>

                        <p>

                            <?= !empty($course['category'])
                                ? htmlspecialchars($course['category'])
                                : 'Course'
                            ?>

                            •

                            <?= htmlspecialchars($course['level']) ?>

                            <?php if (!empty($course['duration'])): ?>

                                •
                                <?= htmlspecialchars($course['duration']) ?>

                            <?php endif; ?>

                        </p>


                        <form
                            method="POST"
                            onsubmit="return confirm('Generate certificate for this completed course?');"
                        >

                            <input
                                type="hidden"
                                name="course_id"
                                value="<?= (int)$course['course_id'] ?>"
                            >

                            <button
                                type="submit"
                                name="generate_certificate"
                                class="btn btn-primary"
                            >
                                🏆 Generate Certificate
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    <?php endif; ?>


</div>

</body>

</html>