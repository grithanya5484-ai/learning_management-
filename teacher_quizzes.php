<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

session_start();
require_once "db.php";

/* =========================
   TEACHER LOGIN CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Teacher') {
    header("Location: index.php");
    exit;
}

$teacher_id = (int) $_SESSION['user_id'];
$message = "";
$message_type = "";

/* =========================
   DELETE QUESTION
========================= */
if (isset($_GET['delete_question'])) {

    $question_id = (int) $_GET['delete_question'];

    $sql = "
        DELETE qq
        FROM quiz_questions qq
        INNER JOIN quizzes q
            ON qq.quiz_id = q.quiz_id
        INNER JOIN courses c
            ON q.course_id = c.course_id
        WHERE qq.question_id = ?
        AND c.teacher_id = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $question_id, $teacher_id);
    $stmt->execute();

    header("Location: teacher_quizzes.php?msg=question_deleted");
    exit;
}

/* =========================
   DELETE QUIZ
========================= */
if (isset($_GET['delete_quiz'])) {

    $quiz_id = (int) $_GET['delete_quiz'];

    $sql = "
        DELETE q
        FROM quizzes q
        INNER JOIN courses c
            ON q.course_id = c.course_id
        WHERE q.quiz_id = ?
        AND c.teacher_id = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $quiz_id, $teacher_id);
    $stmt->execute();

    header("Location: teacher_quizzes.php?msg=quiz_deleted");
    exit;
}

/* =========================
   SUCCESS MESSAGES
========================= */
if (isset($_GET['msg'])) {

    if ($_GET['msg'] === 'quiz_created') {
        $message = "Quiz created successfully.";
        $message_type = "success";
    }

    if ($_GET['msg'] === 'question_added') {
        $message = "Question added successfully.";
        $message_type = "success";
    }

    if ($_GET['msg'] === 'question_deleted') {
        $message = "Question deleted successfully.";
        $message_type = "success";
    }

    if ($_GET['msg'] === 'quiz_deleted') {
        $message = "Quiz deleted successfully.";
        $message_type = "success";
    }
}

/* =========================
   CREATE QUIZ
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_quiz'])) {

    $course_id = (int) $_POST['course_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $total_marks = (int) $_POST['total_marks'];
    $duration_minutes = (int) $_POST['duration_minutes'];

    if ($course_id <= 0 || $title === '') {

        $message = "Please enter all required quiz details.";
        $message_type = "error";

    } else {

        /* Check course belongs to teacher */
        $check = $conn->prepare("
            SELECT course_id
            FROM courses
            WHERE course_id = ?
            AND teacher_id = ?
        ");

        $check->bind_param("ii", $course_id, $teacher_id);
        $check->execute();

        $course_result = $check->get_result();

        if ($course_result->num_rows === 0) {

            $message = "Invalid course selected.";
            $message_type = "error";

        } else {

            $stmt = $conn->prepare("
                INSERT INTO quizzes
                (
                    course_id,
                    title,
                    description,
                    total_marks,
                    duration_minutes,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "issiii",
                $course_id,
                $title,
                $description,
                $total_marks,
                $duration_minutes,
                $teacher_id
            );

            if ($stmt->execute()) {

                header("Location: teacher_quizzes.php?msg=quiz_created");
                exit;

            } else {

                $message = "Failed to create quiz.";
                $message_type = "error";
            }
        }
    }
}

/* =========================
   ADD QUESTION
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_question'])) {

    $quiz_id = (int) $_POST['quiz_id'];
    $question = trim($_POST['question']);
    $option_a = trim($_POST['option_a']);
    $option_b = trim($_POST['option_b']);
    $option_c = trim($_POST['option_c']);
    $option_d = trim($_POST['option_d']);
    $correct_answer = strtoupper(trim($_POST['correct_answer']));
    $marks = (int) $_POST['marks'];

    /* Check quiz belongs to teacher */
    $check = $conn->prepare("
        SELECT q.quiz_id
        FROM quizzes q
        INNER JOIN courses c
            ON q.course_id = c.course_id
        WHERE q.quiz_id = ?
        AND c.teacher_id = ?
    ");

    $check->bind_param("ii", $quiz_id, $teacher_id);
    $check->execute();

    $quiz_result = $check->get_result();

    if ($quiz_result->num_rows === 0) {

        $message = "Invalid quiz selected.";
        $message_type = "error";

    } elseif (
        $question === '' ||
        $option_a === '' ||
        $option_b === '' ||
        $option_c === '' ||
        $option_d === ''
    ) {

        $message = "Please fill all question and option fields.";
        $message_type = "error";

    } elseif (!in_array($correct_answer, ['A', 'B', 'C', 'D'])) {

        $message = "Please select a valid correct answer.";
        $message_type = "error";

    } else {

        if ($marks <= 0) {
            $marks = 1;
        }

        $stmt = $conn->prepare("
            INSERT INTO quiz_questions
            (
                quiz_id,
                question,
                option_a,
                option_b,
                option_c,
                option_d,
                correct_answer,
                marks
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "issssssi",
            $quiz_id,
            $question,
            $option_a,
            $option_b,
            $option_c,
            $option_d,
            $correct_answer,
            $marks
        );

        if ($stmt->execute()) {

            header("Location: teacher_quizzes.php?msg=question_added");
            exit;

        } else {

            $message = "Failed to add question.";
            $message_type = "error";
        }
    }
}

/* =========================
   FETCH TEACHER COURSES
========================= */
$courses = [];

$stmt = $conn->prepare("
    SELECT course_id, course_name, course_code
    FROM courses
    WHERE teacher_id = ?
    ORDER BY course_name ASC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

/* =========================
   FETCH TEACHER QUIZZES
========================= */
$quizzes = [];

$sql = "
    SELECT
        q.quiz_id,
        q.course_id,
        q.title,
        q.description,
        q.total_marks,
        q.duration_minutes,
        q.created_at,
        c.course_name,
        c.course_code,

        COUNT(DISTINCT qq.question_id) AS question_count,

        COUNT(DISTINCT qr.result_id) AS attempt_count

    FROM quizzes q

    INNER JOIN courses c
        ON q.course_id = c.course_id

    LEFT JOIN quiz_questions qq
        ON q.quiz_id = qq.quiz_id

    LEFT JOIN quiz_results qr
        ON q.quiz_id = qr.quiz_id

    WHERE c.teacher_id = ?

    GROUP BY
        q.quiz_id,
        q.course_id,
        q.title,
        q.description,
        q.total_marks,
        q.duration_minutes,
        q.created_at,
        c.course_name,
        c.course_code

    ORDER BY q.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $quizzes[] = $row;
}

/* =========================
   SELECT QUIZ
========================= */
$selected_quiz_id = 0;

if (isset($_GET['quiz_id'])) {
    $selected_quiz_id = (int) $_GET['quiz_id'];
}

$selected_quiz = null;
$questions = [];

if ($selected_quiz_id > 0) {

    $stmt = $conn->prepare("
        SELECT
            q.quiz_id,
            q.course_id,
            q.title,
            q.description,
            q.total_marks,
            q.duration_minutes,
            c.course_name,
            c.course_code
        FROM quizzes q
        INNER JOIN courses c
            ON q.course_id = c.course_id
        WHERE q.quiz_id = ?
        AND c.teacher_id = ?
    ");

    $stmt->bind_param("ii", $selected_quiz_id, $teacher_id);
    $stmt->execute();

    $quiz_data = $stmt->get_result();

    if ($quiz_data->num_rows > 0) {

        $selected_quiz = $quiz_data->fetch_assoc();

        $stmt = $conn->prepare("
            SELECT
                question_id,
                question,
                option_a,
                option_b,
                option_c,
                option_d,
                correct_answer,
                marks
            FROM quiz_questions
            WHERE quiz_id = ?
            ORDER BY question_id ASC
        ");

        $stmt->bind_param("i", $selected_quiz_id);
        $stmt->execute();

        $question_result = $stmt->get_result();

        while ($row = $question_result->fetch_assoc()) {
            $questions[] = $row;
        }
    }
}

/* =========================
   STATS
========================= */
$total_quizzes = count($quizzes);
$total_questions = 0;
$total_attempts = 0;

foreach ($quizzes as $quiz) {
    $total_questions += (int) $quiz['question_count'];
    $total_attempts += (int) $quiz['attempt_count'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Teacher Quizzes - LearnHub</title>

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
    color: #60a5fa;
}

.sidebar a {
    display: block;
    color: #d1d5db;
    text-decoration: none;
    padding: 13px 15px;
    margin-bottom: 6px;
    border-radius: 8px;
    transition: 0.2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #2563eb;
    color: white;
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
    font-size: 28px;
}

.topbar p {
    color: #6b7280;
    margin-top: 5px;
}

.profile {
    background: white;
    padding: 10px 16px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
}

.stat-card h3 {
    color: #6b7280;
    font-size: 14px;
    margin-bottom: 10px;
}

.stat-card strong {
    font-size: 30px;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
    align-items: start;
}

.card {
    background: white;
    border-radius: 14px;
    padding: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
    margin-bottom: 25px;
}

.card h2 {
    margin-bottom: 20px;
    font-size: 20px;
}

label {
    display: block;
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 7px;
}

input,
textarea,
select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    margin-bottom: 15px;
    font-size: 14px;
    outline: none;
}

input:focus,
textarea:focus,
select:focus {
    border-color: #2563eb;
}

textarea {
    resize: vertical;
    min-height: 90px;
}

.btn {
    border: none;
    background: #2563eb;
    color: white;
    padding: 11px 17px;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.btn:hover {
    background: #1d4ed8;
}

.btn-success {
    background: #16a34a;
}

.btn-success:hover {
    background: #15803d;
}

.btn-danger {
    background: #dc2626;
}

.btn-danger:hover {
    background: #b91c1c;
}

.btn-secondary {
    background: #6b7280;
}

.btn-small {
    padding: 8px 11px;
    font-size: 12px;
}

.quiz-card {
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 15px;
}

.quiz-title {
    font-size: 18px;
    font-weight: bold;
    margin-bottom: 7px;
}

.quiz-course {
    color: #2563eb;
    font-size: 13px;
    margin-bottom: 12px;
}

.quiz-description {
    color: #6b7280;
    line-height: 1.5;
    margin-bottom: 15px;
}

.quiz-info {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 15px;
}

.badge {
    background: #eff6ff;
    color: #1d4ed8;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 12px;
}

.quiz-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.question {
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 15px;
}

.question-number {
    font-weight: bold;
    color: #2563eb;
    margin-bottom: 8px;
}

.question-text {
    font-weight: bold;
    margin-bottom: 15px;
    line-height: 1.5;
}

.options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
}

.option {
    padding: 10px;
    background: #f9fafb;
    border-radius: 7px;
    font-size: 14px;
}

.correct {
    background: #dcfce7;
    color: #166534;
    font-weight: bold;
}

.empty {
    text-align: center;
    padding: 35px 15px;
    color: #6b7280;
}

.empty h3 {
    color: #374151;
    margin-bottom: 8px;
}

.alert {
    padding: 14px 18px;
    border-radius: 9px;
    margin-bottom: 20px;
}

.alert-success {
    background: #dcfce7;
    color: #166534;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
}

.info-box {
    background: #eff6ff;
    color: #1e40af;
    padding: 14px;
    border-radius: 9px;
    margin-bottom: 20px;
    line-height: 1.5;
}

@media(max-width: 900px) {

    .sidebar {
        width: 210px;
    }

    .main {
        margin-left: 210px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 650px) {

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
        display: block;
    }

    .profile {
        margin-top: 15px;
    }

    .options {
        grid-template-columns: 1fr;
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

    <a href="teacher_dashboard.php">
        🏠 Dashboard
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

    <a href="teacher_quizzes.php" class="active">
        ❓ Quizzes
    </a>

    <a href="teacher_results.php">
        📊 Results
    </a>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- =========================
     MAIN
========================= -->

<div class="main">

    <div class="topbar">

        <div>
            <h1>Quiz Management</h1>
            <p>Create quizzes and manage MCQ questions.</p>
        </div>

        <div class="profile">
            👨‍🏫
            <?php echo htmlspecialchars($_SESSION['full_name']); ?>
        </div>

    </div>


    <!-- =========================
         ALERT
    ========================= -->

    <?php if ($message !== ""): ?>

        <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <!-- =========================
         STATS
    ========================= -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Quizzes</h3>
            <strong><?php echo $total_quizzes; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Total Questions</h3>
            <strong><?php echo $total_questions; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Total Attempts</h3>
            <strong><?php echo $total_attempts; ?></strong>
        </div>

    </div>


    <div class="grid">

        <!-- =========================
             CREATE QUIZ
        ========================= -->

        <div class="card">

            <h2>➕ Create New Quiz</h2>

            <?php if (count($courses) === 0): ?>

                <div class="empty">

                    <h3>No Courses Available</h3>

                    <p>
                        Create a course first before creating a quiz.
                    </p>

                    <br>

                    <a href="teacher_courses.php" class="btn">
                        Go to Courses
                    </a>

                </div>

            <?php else: ?>

                <form method="POST">

                    <label>Select Course</label>

                    <select name="course_id" required>

                        <option value="">
                            -- Select Course --
                        </option>

                        <?php foreach ($courses as $course): ?>

                            <option value="<?php echo $course['course_id']; ?>">

                                <?php
                                echo htmlspecialchars(
                                    $course['course_name']
                                    . " (" .
                                    $course['course_code']
                                    . ")"
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <label>Quiz Title</label>

                    <input
                        type="text"
                        name="title"
                        placeholder="Example: Python Basics Quiz"
                        required
                    >


                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Enter quiz description..."
                    ></textarea>


                    <label>Total Marks</label>

                    <input
                        type="number"
                        name="total_marks"
                        value="10"
                        min="1"
                        required
                    >


                    <label>Duration (Minutes)</label>

                    <input
                        type="number"
                        name="duration_minutes"
                        value="30"
                        min="1"
                        required
                    >


                    <button
                        type="submit"
                        name="create_quiz"
                        class="btn"
                    >
                        Create Quiz
                    </button>

                </form>

            <?php endif; ?>

        </div>


        <!-- =========================
             ADD QUESTION
        ========================= -->

        <div class="card">

            <h2>➕ Add MCQ Question</h2>

            <?php if (count($quizzes) === 0): ?>

                <div class="empty">

                    <h3>No Quiz Available</h3>

                    <p>
                        Create a quiz first, then add questions.
                    </p>

                </div>

            <?php else: ?>

                <form method="POST">

                    <label>Select Quiz</label>

                    <select name="quiz_id" required>

                        <option value="">
                            -- Select Quiz --
                        </option>

                        <?php foreach ($quizzes as $quiz): ?>

                            <option value="<?php echo $quiz['quiz_id']; ?>">

                                <?php
                                echo htmlspecialchars(
                                    $quiz['title']
                                    . " - "
                                    . $quiz['course_name']
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <label>Question</label>

                    <textarea
                        name="question"
                        placeholder="Enter your question..."
                        required
                    ></textarea>


                    <label>Option A</label>

                    <input
                        type="text"
                        name="option_a"
                        placeholder="Enter option A"
                        required
                    >


                    <label>Option B</label>

                    <input
                        type="text"
                        name="option_b"
                        placeholder="Enter option B"
                        required
                    >


                    <label>Option C</label>

                    <input
                        type="text"
                        name="option_c"
                        placeholder="Enter option C"
                        required
                    >


                    <label>Option D</label>

                    <input
                        type="text"
                        name="option_d"
                        placeholder="Enter option D"
                        required
                    >


                    <label>Correct Answer</label>

                    <select name="correct_answer" required>

                        <option value="">
                            -- Select Correct Answer --
                        </option>

                        <option value="A">
                            A
                        </option>

                        <option value="B">
                            B
                        </option>

                        <option value="C">
                            C
                        </option>

                        <option value="D">
                            D
                        </option>

                    </select>


                    <label>Question Marks</label>

                    <input
                        type="number"
                        name="marks"
                        value="1"
                        min="1"
                        required
                    >


                    <button
                        type="submit"
                        name="add_question"
                        class="btn btn-success"
                    >
                        Add Question
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>


    <!-- =========================
         QUIZ LIST
    ========================= -->

    <div class="card">

        <h2>📋 My Quizzes</h2>

        <?php if (count($quizzes) === 0): ?>

            <div class="empty">

                <h3>No Quizzes Yet</h3>

                <p>
                    You haven't created any quizzes yet.
                </p>

            </div>

        <?php else: ?>

            <?php foreach ($quizzes as $quiz): ?>

                <div class="quiz-card">

                    <div class="quiz-title">

                        <?php
                        echo htmlspecialchars($quiz['title']);
                        ?>

                    </div>


                    <div class="quiz-course">

                        <?php
                        echo htmlspecialchars(
                            $quiz['course_name']
                            . " • "
                            . $quiz['course_code']
                        );
                        ?>

                    </div>


                    <div class="quiz-description">

                        <?php

                        if (!empty($quiz['description'])) {

                            echo nl2br(
                                htmlspecialchars($quiz['description'])
                            );

                        } else {

                            echo "No description provided.";

                        }

                        ?>

                    </div>


                    <div class="quiz-info">

                        <span class="badge">
                            📋
                            <?php echo $quiz['question_count']; ?>
                            Questions
                        </span>

                        <span class="badge">
                            🏆
                            <?php echo $quiz['total_marks']; ?>
                            Marks
                        </span>

                        <span class="badge">
                            ⏱
                            <?php echo $quiz['duration_minutes']; ?>
                            Minutes
                        </span>

                        <span class="badge">
                            👥
                            <?php echo $quiz['attempt_count']; ?>
                            Attempts
                        </span>

                    </div>


                    <div class="quiz-actions">

                        <a
                            href="teacher_quizzes.php?quiz_id=<?php echo $quiz['quiz_id']; ?>"
                            class="btn btn-small"
                        >
                            👁 View Questions
                        </a>


                        <a
                            href="teacher_quizzes.php?delete_quiz=<?php echo $quiz['quiz_id']; ?>"
                            class="btn btn-danger btn-small"
                            onclick="return confirm('Are you sure you want to delete this quiz? All questions and results will also be deleted.');"
                        >
                            🗑 Delete
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>


    <!-- =========================
         SELECTED QUIZ QUESTIONS
    ========================= -->

    <?php if ($selected_quiz !== null): ?>

        <div class="card">

            <h2>
                ❓
                <?php echo htmlspecialchars($selected_quiz['title']); ?>
            </h2>

            <div class="info-box">

                <strong>
                    Course:
                </strong>

                <?php
                echo htmlspecialchars(
                    $selected_quiz['course_name']
                    . " ("
                    . $selected_quiz['course_code']
                    . ")"
                );
                ?>

                <br>

                <strong>
                    Total Marks:
                </strong>

                <?php echo $selected_quiz['total_marks']; ?>

                <br>

                <strong>
                    Duration:
                </strong>

                <?php echo $selected_quiz['duration_minutes']; ?>
                minutes

            </div>


            <?php if (count($questions) === 0): ?>

                <div class="empty">

                    <h3>No Questions Added</h3>

                    <p>
                        Add MCQ questions using the form above.
                    </p>

                </div>

            <?php else: ?>

                <?php $number = 1; ?>

                <?php foreach ($questions as $question): ?>

                    <div class="question">

                        <div class="question-number">

                            Question <?php echo $number; ?>

                            •
                            <?php echo $question['marks']; ?>
                            Mark(s)

                        </div>


                        <div class="question-text">

                            <?php
                            echo nl2br(
                                htmlspecialchars(
                                    $question['question']
                                )
                            );
                            ?>

                        </div>


                        <div class="options">

                            <div class="option <?php echo $question['correct_answer'] === 'A' ? 'correct' : ''; ?>">

                                <strong>A.</strong>

                                <?php
                                echo htmlspecialchars(
                                    $question['option_a']
                                );
                                ?>

                                <?php
                                if ($question['correct_answer'] === 'A') {
                                    echo " ✓";
                                }
                                ?>

                            </div>


                            <div class="option <?php echo $question['correct_answer'] === 'B' ? 'correct' : ''; ?>">

                                <strong>B.</strong>

                                <?php
                                echo htmlspecialchars(
                                    $question['option_b']
                                );
                                ?>

                                <?php
                                if ($question['correct_answer'] === 'B') {
                                    echo " ✓";
                                }
                                ?>

                            </div>


                            <div class="option <?php echo $question['correct_answer'] === 'C' ? 'correct' : ''; ?>">

                                <strong>C.</strong>

                                <?php
                                echo htmlspecialchars(
                                    $question['option_c']
                                );
                                ?>

                                <?php
                                if ($question['correct_answer'] === 'C') {
                                    echo " ✓";
                                }
                                ?>

                            </div>


                            <div class="option <?php echo $question['correct_answer'] === 'D' ? 'correct' : ''; ?>">

                                <strong>D.</strong>

                                <?php
                                echo htmlspecialchars(
                                    $question['option_d']
                                );
                                ?>

                                <?php
                                if ($question['correct_answer'] === 'D') {
                                    echo " ✓";
                                }
                                ?>

                            </div>

                        </div>


                        <br>


                        <a
                            href="teacher_quizzes.php?delete_question=<?php echo $question['question_id']; ?>"
                            class="btn btn-danger btn-small"
                            onclick="return confirm('Delete this question?');"
                        >
                            🗑 Delete Question
                        </a>

                    </div>

                    <?php $number++; ?>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>