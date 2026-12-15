<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

/* =========================
   TEACHER LOGIN CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Teacher') {
    header("Location: index.php");
    exit;
}

$teacher_id = (int)$_SESSION['user_id'];

/* =========================
   SEARCH
========================= */
$search = trim($_GET['search'] ?? '');

/* =========================
   GET TEACHER NAME
========================= */
$teacher_name = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Teacher';

/* =========================
   STUDENT STATISTICS
========================= */

/* Total students */
$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT e.student_id) AS total_students
    FROM enrollments e
    INNER JOIN courses c ON e.course_id = c.course_id
    WHERE c.teacher_id = ?
      AND e.status != 'Dropped'
");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$total_students = (int)$stmt->get_result()->fetch_assoc()['total_students'];
$stmt->close();

/* Active students */
$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT e.student_id) AS active_students
    FROM enrollments e
    INNER JOIN courses c ON e.course_id = c.course_id
    INNER JOIN users u ON e.student_id = u.user_id
    WHERE c.teacher_id = ?
      AND e.status = 'Active'
      AND u.status = 'Active'
");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$active_students = (int)$stmt->get_result()->fetch_assoc()['active_students'];
$stmt->close();

/* Average progress */
$stmt = $conn->prepare("
    SELECT COALESCE(ROUND(AVG(e.progress)), 0) AS average_progress
    FROM enrollments e
    INNER JOIN courses c ON e.course_id = c.course_id
    WHERE c.teacher_id = ?
      AND e.status != 'Dropped'
");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$average_progress = (int)$stmt->get_result()->fetch_assoc()['average_progress'];
$stmt->close();

/* =========================
   GET STUDENTS
========================= */

$sql = "
    SELECT
        u.user_id,
        u.full_name,
        u.username,
        u.email,
        u.status,
        COUNT(DISTINCT e.course_id) AS course_count,
        COALESCE(ROUND(AVG(e.progress)), 0) AS average_progress
    FROM users u
    INNER JOIN enrollments e
        ON u.user_id = e.student_id
    INNER JOIN courses c
        ON e.course_id = c.course_id
    WHERE u.role = 'Student'
      AND c.teacher_id = ?
      AND e.status != 'Dropped'
";

$params = [$teacher_id];
$types = "i";

/* Search by name, username or email */
if ($search !== '') {

    $sql .= "
        AND (
            u.full_name LIKE ?
            OR u.username LIKE ?
            OR u.email LIKE ?
        )
    ";

    $search_param = "%" . $search . "%";

    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;

    $types .= "sss";
}

$sql .= "
    GROUP BY
        u.user_id,
        u.full_name,
        u.username,
        u.email,
        u.status
    ORDER BY u.full_name ASC
";

$stmt = $conn->prepare($sql);

$stmt->bind_param($types, ...$params);

$stmt->execute();

$students = $stmt->get_result();

$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Students | LearnHub</title>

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

/* =========================
   SIDEBAR
========================= */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;
    background: linear-gradient(180deg, #111827, #172554);
    color: white;
    padding: 28px 18px;
    overflow-y: auto;
}

.logo {
    font-size: 28px;
    font-weight: 800;
    margin-bottom: 40px;
    padding-left: 10px;
}

.logo span {
    color: #38bdf8;
}

.menu-title {
    font-size: 12px;
    color: #9ca3af;
    font-weight: 700;
    margin: 20px 12px 10px;
    letter-spacing: 1px;
}

.menu {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.menu a {
    text-decoration: none;
    color: #d1d5db;
    padding: 13px 14px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 15px;
    transition: 0.2s;
}

.menu a:hover {
    background: rgba(255,255,255,0.10);
    color: white;
}

.menu a.active {
    background: linear-gradient(90deg, #3b82f6, #0ea5e9);
    color: white;
}

/* =========================
   MAIN
========================= */

.main {
    margin-left: 250px;
    padding: 35px;
}

/* =========================
   HEADER
========================= */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
}

.header h1 {
    font-size: 32px;
    margin-bottom: 7px;
}

.header p {
    color: #6b7280;
    font-size: 15px;
}

.teacher-badge {
    background: white;
    border: 1px solid #e5e7eb;
    padding: 10px 16px;
    border-radius: 12px;
    font-weight: 600;
}

/* =========================
   STAT CARDS
========================= */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 28px;
    margin-bottom: 12px;
}

.stat-card h3 {
    font-size: 30px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #6b7280;
    font-size: 14px;
}

/* =========================
   SEARCH SECTION
========================= */

.section {
    background: white;
    border-radius: 16px;
    border: 1px solid #e5e7eb;
    padding: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.section-header h2 {
    font-size: 22px;
}

.section-header p {
    color: #6b7280;
    margin-top: 5px;
    font-size: 14px;
}

/* Search form */

.search-form {
    display: flex;
    gap: 12px;
    align-items: center;
    margin-bottom: 25px;
}

.search-box {
    flex: 1;
    max-width: 520px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: #ffffff;
    border: 1px solid #dbe3ef;
    border-radius: 12px;
    padding: 13px 16px;
}

.search-box span {
    font-size: 18px;
}

.search-box input {
    width: 100%;
    border: none;
    outline: none;
    font-size: 15px;
    color: #1f2937;
}

.search-box input::placeholder {
    color: #9ca3af;
}

.search-btn {
    background: #1683e8;
    color: white;
    border: none;
    padding: 14px 25px;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}

.search-btn:hover {
    background: #0f6fc7;
}

.clear-btn {
    background: #eef2f7;
    color: #374151;
    padding: 14px 20px;
    border-radius: 10px;
    text-decoration: none;
    font-weight: 600;
}

.clear-btn:hover {
    background: #e5e7eb;
}

/* =========================
   SEARCH RESULT MESSAGE
========================= */

.search-result {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1e40af;
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

/* =========================
   TABLE
========================= */

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

thead {
    background: #f8fafc;
}

th {
    text-align: left;
    padding: 15px;
    font-size: 13px;
    color: #64748b;
    border-bottom: 1px solid #e5e7eb;
}

td {
    padding: 16px 15px;
    border-bottom: 1px solid #eef2f7;
    font-size: 14px;
}

tbody tr:hover {
    background: #f8fafc;
}

/* Student */

.student-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6, #06b6d4);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 16px;
}

.student-name {
    font-weight: 700;
    color: #111827;
}

.username {
    color: #9ca3af;
    font-size: 12px;
    margin-top: 3px;
}

.email {
    color: #475569;
}

/* Progress */

.progress-wrapper {
    width: 150px;
}

.progress-top {
    display: flex;
    justify-content: space-between;
    margin-bottom: 6px;
}

.progress-value {
    font-weight: 700;
}

.progress-bar {
    height: 8px;
    background: #e5e7eb;
    border-radius: 20px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #3b82f6, #06b6d4);
    border-radius: 20px;
}

/* Status */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.status-active {
    background: #dcfce7;
    color: #166534;
}

.status-inactive {
    background: #fee2e2;
    color: #991b1b;
}

/* =========================
   EMPTY STATE
========================= */

.empty {
    text-align: center;
    padding: 60px 20px;
}

.empty-icon {
    font-size: 48px;
    margin-bottom: 15px;
}

.empty h3 {
    font-size: 20px;
    margin-bottom: 8px;
}

.empty p {
    color: #6b7280;
    margin-bottom: 20px;
}

.browse-btn {
    display: inline-block;
    text-decoration: none;
    background: #1683e8;
    color: white;
    padding: 12px 22px;
    border-radius: 9px;
    font-weight: 600;
}

.browse-btn:hover {
    background: #0f6fc7;
}

/* =========================
   MOBILE
========================= */

@media (max-width: 900px) {

    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
        padding: 25px;
    }

    .stats {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {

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

    .search-form {
        flex-direction: column;
        align-items: stretch;
    }

    .search-box {
        max-width: none;
    }

    .search-btn,
    .clear-btn {
        text-align: center;
    }
}

</style>

</head>

<body>

<!-- =========================
     SIDEBAR
========================= -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="menu-title">MAIN</div>

    <div class="menu">

        <a href="teacher_dashboard.php">
            📊
            <span>Dashboard</span>
        </a>

        <a href="teacher_courses.php">
            📚
            <span>My Courses</span>
        </a>

        <a href="teacher_materials.php">
            📁
            <span>Materials</span>
        </a>

        <a href="teacher_assignments.php">
            📄
            <span>Assignments</span>
        </a>

        <a href="teacher_quizzes.php">
            🧠
            <span>Quizzes</span>
        </a>

        <a href="teacher_results.php">
            📈
            <span>Results</span>
        </a>

    </div>

    <div class="menu-title">STUDENTS</div>

    <div class="menu">

        <a href="teacher_students.php" class="active">
            👨‍🎓
            <span>Students</span>
        </a>

    </div>

    <div class="menu-title">ACCOUNT</div>

    <div class="menu">

        <a href="notifications.php">
            🔔
            <span>Notifications</span>
        </a>

        <a href="logout.php">
            🚪
            <span>Logout</span>
        </a>

    </div>

</div>


<!-- =========================
     MAIN CONTENT
========================= -->

<div class="main">

    <!-- Header -->

    <div class="header">

        <div>
            <h1>Students</h1>
            <p>View and manage students enrolled in your courses.</p>
        </div>

        <div class="teacher-badge">
            👨‍🏫 <?php echo htmlspecialchars($teacher_name); ?>
        </div>

    </div>


    <!-- =========================
         STATISTICS
    ========================= -->

    <div class="stats">

        <div class="stat-card">

            <div class="icon">👨‍🎓</div>

            <h3>
                <?php echo $total_students; ?>
            </h3>

            <p>Total Students</p>

        </div>


        <div class="stat-card">

            <div class="icon">🟢</div>

            <h3>
                <?php echo $active_students; ?>
            </h3>

            <p>Active Students</p>

        </div>


        <div class="stat-card">

            <div class="icon">📊</div>

            <h3>
                <?php echo $average_progress; ?>%
            </h3>

            <p>Average Progress</p>

        </div>

    </div>


    <!-- =========================
         STUDENTS SECTION
    ========================= -->

    <div class="section">

        <div class="section-header">

            <div>

                <h2>👨‍🎓 My Students</h2>

                <p>
                    Search students enrolled in your courses.
                </p>

            </div>

        </div>


        <!-- =========================
             SEARCH
        ========================= -->

        <form method="GET" class="search-form">

            <div class="search-box">

                <span>🔍</span>

                <input
                    type="text"
                    name="search"
                    placeholder="Enter student name..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

            </div>

            <button type="submit" class="search-btn">
                Search
            </button>

            <?php if ($search !== ''): ?>

                <a
                    href="teacher_students.php"
                    class="clear-btn"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>


        <!-- Search message -->

        <?php if ($search !== ''): ?>

            <div class="search-result">

                🔍 Showing results for:
                <strong>
                    "<?php echo htmlspecialchars($search); ?>"
                </strong>

            </div>

        <?php endif; ?>


        <!-- =========================
             STUDENT TABLE
        ========================= -->

        <?php if ($students->num_rows > 0): ?>

            <div class="table-container">

                <table>

                    <thead>

                        <tr>

                            <th>Student</th>

                            <th>Email</th>

                            <th>Courses</th>

                            <th>Average Progress</th>

                            <th>Status</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php while ($student = $students->fetch_assoc()): ?>

                        <?php

                        $initial = strtoupper(
                            substr(
                                trim($student['full_name']),
                                0,
                                1
                            )
                        );

                        $progress = max(
                            0,
                            min(
                                100,
                                (int)$student['average_progress']
                            )
                        );

                        ?>

                        <tr>

                            <!-- Student -->

                            <td>

                                <div class="student-info">

                                    <div class="avatar">
                                        <?php echo htmlspecialchars($initial); ?>
                                    </div>

                                    <div>

                                        <div class="student-name">
                                            <?php
                                            echo htmlspecialchars(
                                                $student['full_name']
                                            );
                                            ?>
                                        </div>

                                        <div class="username">
                                            @<?php
                                            echo htmlspecialchars(
                                                $student['username']
                                            );
                                            ?>
                                        </div>

                                    </div>

                                </div>

                            </td>


                            <!-- Email -->

                            <td>

                                <div class="email">

                                    <?php
                                    echo htmlspecialchars(
                                        $student['email']
                                    );
                                    ?>

                                </div>

                            </td>


                            <!-- Courses -->

                            <td>

                                <strong>
                                    <?php
                                    echo (int)$student['course_count'];
                                    ?>
                                </strong>

                                course<?php
                                echo ((int)$student['course_count'] == 1)
                                    ? ''
                                    : 's';
                                ?>

                            </td>


                            <!-- Progress -->

                            <td>

                                <div class="progress-wrapper">

                                    <div class="progress-top">

                                        <span class="progress-value">
                                            <?php echo $progress; ?>%
                                        </span>

                                    </div>

                                    <div class="progress-bar">

                                        <div
                                            class="progress-fill"
                                            style="width: <?php echo $progress; ?>%;"
                                        ></div>

                                    </div>

                                </div>

                            </td>


                            <!-- Status -->

                            <td>

                                <?php if ($student['status'] === 'Active'): ?>

                                    <span class="status status-active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="status status-inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                    </tbody>

                </table>

            </div>


        <?php else: ?>

            <!-- =========================
                 EMPTY STATE
            ========================= -->

            <div class="empty">

                <div class="empty-icon">
                    👨‍🎓
                </div>

                <?php if ($search !== ''): ?>

                    <h3>
                        No Student Found
                    </h3>

                    <p>
                        No student matches
                        "<strong><?php echo htmlspecialchars($search); ?></strong>".
                    </p>

                    <a
                        href="teacher_students.php"
                        class="browse-btn"
                    >
                        Show All Students
                    </a>

                <?php else: ?>

                    <h3>
                        No Students Found
                    </h3>

                    <p>
                        Students who enroll in your courses
                        will appear here.
                    </p>

                    <a
                        href="teacher_courses.php"
                        class="browse-btn"
                    >
                        View My Courses
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>