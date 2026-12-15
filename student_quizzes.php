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

$quizzes = [];

$sql = "
    SELECT
        q.quiz_id,
        q.title,
        q.description,
        q.total_marks,
        q.duration_minutes,
        q.created_at,
        c.course_id,
        c.course_name,
        c.course_code,
        COUNT(qq.question_id) AS question_count,
        qr.result_id,
        qr.score,
        qr.total_marks AS result_total,
        qr.attempted_at
    FROM quizzes q
    INNER JOIN courses c
        ON q.course_id = c.course_id
    INNER JOIN enrollments e
        ON e.course_id = c.course_id
        AND e.student_id = ?
        AND e.status != 'Dropped'
    LEFT JOIN quiz_questions qq
        ON q.quiz_id = qq.quiz_id
    LEFT JOIN quiz_results qr
        ON q.quiz_id = qr.quiz_id
        AND qr.student_id = ?
    GROUP BY
        q.quiz_id,
        q.title,
        q.description,
        q.total_marks,
        q.duration_minutes,
        q.created_at,
        c.course_id,
        c.course_name,
        c.course_code,
        qr.result_id,
        qr.score,
        qr.total_marks,
        qr.attempted_at
    ORDER BY q.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $quizzes[] = $row;
}

$stmt->close();

/* Statistics */
$total_quizzes = count($quizzes);
$attempted = 0;
$not_attempted = 0;
$total_score = 0;
$total_possible = 0;

foreach ($quizzes as $quiz) {
    if ($quiz['result_id']) {
        $attempted++;
        $total_score += (int)$quiz['score'];
        $total_possible += (int)$quiz['result_total'];
    } else {
        $not_attempted++;
    }
}

$average_percentage = $total_possible > 0
    ? round(($total_score / $total_possible) * 100)
    : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Quizzes - LearnHub</title>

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

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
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

.section-title {
    font-size: 22px;
    margin-bottom: 18px;
}

.quiz-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.quiz-card {
    background: white;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.06);
    transition: 0.2s;
}

.quiz-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 22px rgba(0,0,0,0.09);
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

.quiz-card h2 {
    font-size: 19px;
    margin-bottom: 8px;
}

.course-name {
    color: #6366f1;
    font-weight: 600;
    margin-bottom: 10px;
}

.description {
    color: #6b7280;
    font-size: 14px;
    line-height: 1.5;
    min-height: 42px;
    margin-bottom: 15px;
}

.details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 18px;
}

.detail {
    background: #f9fafb;
    padding: 10px;
    border-radius: 8px;
    font-size: 13px;
}

.detail strong {
    display: block;
    color: #111827;
    margin-bottom: 3px;
}

.status {
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 13px;
    margin-bottom: 15px;
}

.status.pending {
    background: #fff7ed;
    color: #c2410c;
}

.status.completed {
    background: #ecfdf5;
    color: #047857;
}

.status.failed {
    background: #fef2f2;
    color: #b91c1c;
}

.btn {
    display: block;
    text-align: center;
    text-decoration: none;
    padding: 12px;
    border-radius: 9px;
    font-weight: bold;
    transition: 0.2s;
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
    cursor: default;
}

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

@media (max-width: 1100px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .quiz-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 750px) {
    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
        padding: 20px;
    }

    .quiz-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
    }

    .stats {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="nav-title">Student</div>

    <a href="student_dashboard.php">🏠 Dashboard</a>

    <a href="courses.php">📚 My Courses</a>

    <a href="student_browse_courses.php">🔍 Browse Courses</a>

    <a href="student_materials.php">📖 Materials</a>

    <a href="student_assignments.php">📝 Assignments</a>

    <a href="student_quizzes.php" class="active">❓ Quizzes</a>

    <a href="student_certificates.php">🏆 Certificates</a>

    <a href="notifications.php">🔔 Notifications</a>

    <a href="student_profile.php">👤 My Profile</a>

    <a href="logout.php" class="logout">🚪 Logout</a>

</div>

<div class="main">

    <div class="topbar">

        <div>
            <h1>My Quizzes</h1>
            <p>Test your knowledge and track your quiz performance.</p>
        </div>

        <div class="profile">
            👤 <?= htmlspecialchars($_SESSION['full_name']) ?>
        </div>

    </div>

    <div class="stats">

        <div class="stat-card">
            <div class="icon">❓</div>
            <h3><?= $total_quizzes ?></h3>
            <p>Total Quizzes</p>
        </div>

        <div class="stat-card">
            <div class="icon">✅</div>
            <h3><?= $attempted ?></h3>
            <p>Attempted</p>
        </div>

        <div class="stat-card">
            <div class="icon">⏳</div>
            <h3><?= $not_attempted ?></h3>
            <p>Not Attempted</p>
        </div>

        <div class="stat-card">
            <div class="icon">📊</div>
            <h3><?= $average_percentage ?>%</h3>
            <p>Average Score</p>
        </div>

    </div>

    <h2 class="section-title">Available Quizzes</h2>

    <?php if (empty($quizzes)): ?>

        <div class="empty">

            <div class="empty-icon">📝</div>

            <h2>No Quizzes Available</h2>

            <p>
                You don't have any quizzes available yet.
                Enroll in a course to access quizzes.
            </p>

            <a href="student_browse_courses.php">
                Browse Courses
            </a>

        </div>

    <?php else: ?>

        <div class="quiz-grid">

            <?php foreach ($quizzes as $quiz): ?>

                <?php
                $is_attempted = !empty($quiz['result_id']);

                $percentage = 0;

                if (
                    $is_attempted &&
                    (int)$quiz['result_total'] > 0
                ) {
                    $percentage = round(
                        ((int)$quiz['score'] /
                        (int)$quiz['result_total']) * 100
                    );
                }
                ?>

                <div class="quiz-card">

                    <span class="course-code">
                        <?= htmlspecialchars($quiz['course_code']) ?>
                    </span>

                    <h2>
                        <?= htmlspecialchars($quiz['title']) ?>
                    </h2>

                    <div class="course-name">
                        <?= htmlspecialchars($quiz['course_name']) ?>
                    </div>

                    <div class="description">
                        <?php
                        if (!empty($quiz['description'])) {
                            echo htmlspecialchars(
                                strlen($quiz['description']) > 100
                                ? substr($quiz['description'], 0, 100) . "..."
                                : $quiz['description']
                            );
                        } else {
                            echo "Test your knowledge with this quiz.";
                        }
                        ?>
                    </div>

                    <div class="details">

                        <div class="detail">
                            <strong>❓ Questions</strong>
                            <?= (int)$quiz['question_count'] ?>
                        </div>

                        <div class="detail">
                            <strong>🏆 Marks</strong>
                            <?= (int)$quiz['total_marks'] ?>
                        </div>

                        <div class="detail">
                            <strong>⏱ Duration</strong>
                            <?= (int)$quiz['duration_minutes'] ?> min
                        </div>

                        <div class="detail">
                            <strong>📊 Score</strong>

                            <?php if ($is_attempted): ?>
                                <?= (int)$quiz['score'] ?>/<?= (int)$quiz['result_total'] ?>
                            <?php else: ?>
                                Not attempted
                            <?php endif; ?>

                        </div>

                    </div>

                    <?php if (!$is_attempted): ?>

                        <div class="status pending">
                            ⏳ Quiz not attempted
                        </div>

                        <?php if ((int)$quiz['question_count'] > 0): ?>

                            <a
                                href="take_quiz.php?quiz_id=<?= (int)$quiz['quiz_id'] ?>"
                                class="btn btn-primary"
                            >
                                Start Quiz →
                            </a>

                        <?php else: ?>

                            <div class="status pending">
                                ⚠️ Questions not added yet
                            </div>

                        <?php endif; ?>

                    <?php else: ?>

                        <?php if ($percentage >= 50): ?>

                            <div class="status completed">
                                ✅ Completed — <?= $percentage ?>%
                            </div>

                        <?php else: ?>

                            <div class="status failed">
                                📉 Score — <?= $percentage ?>%
                            </div>

                        <?php endif; ?>

                        <a
                            href="take_quiz.php?quiz_id=<?= (int)$quiz['quiz_id'] ?>"
                            class="btn btn-secondary"
                        >
                            Quiz Attempted
                        </a>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>