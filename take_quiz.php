```php
<?php

session_start();

require_once "db.php";

// ----------------------------------------------------
// STUDENT LOGIN CHECK
// ----------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

if ($_SESSION["role"] !== "Student") {
    header("Location: index.php");
    exit;
}

$student_id = (int) $_SESSION["user_id"];

$quiz_id = (int) ($_GET["quiz_id"] ?? $_POST["quiz_id"] ?? 0);

if ($quiz_id <= 0) {
    header("Location: student_quizzes.php");
    exit;
}

// ----------------------------------------------------
// GET QUIZ DETAILS
// ----------------------------------------------------

$quiz = null;

$stmt = $conn->prepare("
    SELECT
        q.quiz_id,
        q.title,
        q.description,
        q.total_marks,
        q.duration_minutes,
        c.course_id,
        c.course_name,
        c.course_code

    FROM quizzes q

    INNER JOIN courses c
        ON q.course_id = c.course_id

    INNER JOIN enrollments e
        ON e.course_id = c.course_id

    WHERE q.quiz_id = ?
      AND e.student_id = ?
      AND e.status IN ('Active', 'Completed')
");

if ($stmt) {

    $stmt->bind_param(
        "ii",
        $quiz_id,
        $student_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    $quiz = $result->fetch_assoc();

    $stmt->close();
}

if (!$quiz) {

    header("Location: student_quizzes.php");
    exit;
}

// ----------------------------------------------------
// GET QUESTIONS
// ----------------------------------------------------

$questions = [];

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

if ($stmt) {

    $stmt->bind_param(
        "i",
        $quiz_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $questions[] = $row;
    }

    $stmt->close();
}

// ----------------------------------------------------
// IF NO QUESTIONS
// ----------------------------------------------------

if (count($questions) === 0) {

    header(
        "Location: student_quizzes.php"
    );

    exit;
}

// ----------------------------------------------------
// QUIZ SUBMISSION
// ----------------------------------------------------

$submitted = false;

$final_score = 0;
$final_total = 0;
$final_percentage = 0;

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    &&
    isset($_POST["submit_quiz"])
) {

    $answers =
        $_POST["answers"] ?? [];

    // -----------------------------------------------
    // CALCULATE SCORE
    // -----------------------------------------------

    foreach ($questions as $question) {

        $question_id =
            (int) $question["question_id"];

        $marks =
            (int) $question["marks"];

        $correct_answer =
            strtoupper(
                trim(
                    $question["correct_answer"]
                )
            );

        $student_answer =
            strtoupper(
                trim(
                    $answers[$question_id]
                    ?? ""
                )
            );

        $final_total += $marks;

        if (
            $student_answer !== ""
            &&
            $student_answer ===
            $correct_answer
        ) {

            $final_score += $marks;
        }
    }

    // -----------------------------------------------
    // PERCENTAGE
    // -----------------------------------------------

    if ($final_total > 0) {

        $final_percentage =
            round(
                (
                    $final_score
                    /
                    $final_total
                ) * 100,
                1
            );
    }

    // -----------------------------------------------
    // SAVE / UPDATE RESULT
    // -----------------------------------------------

    $stmt = $conn->prepare("
        INSERT INTO quiz_results
        (
            quiz_id,
            student_id,
            score,
            total_marks
        )
        VALUES (?, ?, ?, ?)

        ON DUPLICATE KEY UPDATE

            score = VALUES(score),
            total_marks = VALUES(total_marks),
            attempted_at = CURRENT_TIMESTAMP
    ");

    if ($stmt) {

        $stmt->bind_param(
            "iiii",
            $quiz_id,
            $student_id,
            $final_score,
            $final_total
        );

        if ($stmt->execute()) {

            $submitted = true;

        }

        $stmt->close();
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    <?= $submitted
        ? "Quiz Result"
        : "Take Quiz" ?>
    - LearnHub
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

    max-width: 1100px;
}

/* TOP */

.quiz-top {
    background: white;

    padding: 22px;

    border-radius: 14px;

    margin-bottom: 20px;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.05);

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 20px;
}

.course-name {
    color: #6366f1;

    font-size: 12px;

    font-weight: bold;

    text-transform: uppercase;

    margin-bottom: 7px;
}

.quiz-title {
    font-size: 24px;

    font-weight: bold;

    margin-bottom: 7px;
}

.quiz-description {
    color: #6b7280;

    font-size: 13px;

    line-height: 1.5;
}

/* TIMER */

.timer-box {
    min-width: 150px;

    background: #111827;

    color: white;

    border-radius: 12px;

    padding: 15px;

    text-align: center;
}

.timer-label {
    font-size: 10px;

    color: #9ca3af;

    text-transform: uppercase;

    margin-bottom: 5px;
}

.timer {
    font-size: 25px;

    font-weight: bold;
}

.timer.warning {
    color: #fbbf24;
}

.timer.danger {
    color: #f87171;
}

/* QUESTION */

.question-card {
    background: white;

    border-radius: 14px;

    padding: 22px;

    margin-bottom: 17px;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.05);
}

.question-number {
    color: #6366f1;

    font-size: 12px;

    font-weight: bold;

    margin-bottom: 10px;
}

.question-text {
    font-size: 16px;

    font-weight: bold;

    line-height: 1.5;

    margin-bottom: 18px;
}

.question-marks {
    float: right;

    color: #9ca3af;

    font-size: 11px;

    font-weight: normal;
}

/* OPTIONS */

.option {
    display: block;

    background: #f8fafc;

    border: 1px solid #e5e7eb;

    border-radius: 9px;

    padding: 13px;

    margin-bottom: 9px;

    cursor: pointer;

    transition: 0.2s;
}

.option:hover {
    border-color: #6366f1;

    background: #eef2ff;
}

.option input {
    margin-right: 10px;

    accent-color: #6366f1;
}

.option-letter {
    display: inline-flex;

    width: 25px;
    height: 25px;

    border-radius: 50%;

    background: #e5e7eb;

    align-items: center;
    justify-content: center;

    margin-right: 7px;

    font-size: 11px;

    font-weight: bold;
}

/* SUBMIT */

.submit-area {
    background: white;

    border-radius: 14px;

    padding: 22px;

    text-align: center;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.05);
}

.submit-button {
    border: none;

    background: #6366f1;

    color: white;

    padding: 13px 30px;

    border-radius: 9px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}

.submit-button:hover {
    background: #4f46e5;
}

/* RESULT */

.result-card {
    background: white;

    border-radius: 18px;

    padding: 45px 30px;

    text-align: center;

    box-shadow:
        0 5px 25px rgba(0,0,0,0.07);
}

.result-icon {
    font-size: 65px;

    margin-bottom: 15px;
}

.result-card h1 {
    margin-bottom: 8px;
}

.result-card p {
    color: #6b7280;

    margin-bottom: 25px;
}

.result-score {
    font-size: 48px;

    font-weight: bold;

    color: #6366f1;

    margin-bottom: 5px;
}

.result-percentage {
    color: #16a34a;

    font-size: 20px;

    font-weight: bold;

    margin-bottom: 25px;
}

.result-info {
    display: flex;

    justify-content: center;

    gap: 15px;

    flex-wrap: wrap;

    margin-bottom: 30px;
}

.result-box {
    background: #f8fafc;

    padding: 15px 25px;

    border-radius: 10px;
}

.result-box strong {
    display: block;

    font-size: 18px;

    margin-bottom: 4px;
}

.result-box span {
    color: #9ca3af;

    font-size: 11px;
}

.btn {
    display: inline-block;

    text-decoration: none;

    padding: 12px 20px;

    border-radius: 8px;

    font-size: 13px;

    font-weight: bold;

    margin: 4px;
}

.btn-primary {
    background: #6366f1;

    color: white;
}

.btn-secondary {
    background: #e5e7eb;

    color: #374151;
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

    .quiz-top {
        flex-direction: column;

        align-items: flex-start;
    }

    .timer-box {
        width: 100%;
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

    <a href="student_quizzes.php"
       class="active">
        ❓ Quizzes
    </a>

    <a href="student_certificates.php">
        🏆 Certificates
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

<?php if (!$submitted): ?>

    <!-- QUIZ HEADER -->

    <div class="quiz-top">

        <div>

            <div class="course-name">

                <?= htmlspecialchars(
                    $quiz["course_name"]
                ) ?>

            </div>

            <div class="quiz-title">

                <?= htmlspecialchars(
                    $quiz["title"]
                ) ?>

            </div>

            <div class="quiz-description">

                <?= !empty(
                    $quiz["description"]
                )
                    ? nl2br(
                        htmlspecialchars(
                            $quiz["description"]
                        )
                    )
                    : "Answer all questions carefully." ?>

            </div>

        </div>


        <!-- TIMER -->

        <div class="timer-box">

            <div class="timer-label">
                Time Remaining
            </div>

            <div
                class="timer"
                id="timer"
            >
                <?= sprintf(
                    "%02d:00",
                    (int)
                    $quiz[
                        "duration_minutes"
                    ]
                ) ?>
            </div>

        </div>

    </div>


    <!-- QUIZ FORM -->

    <form
        method="POST"
        id="quizForm"
    >

        <input
            type="hidden"
            name="quiz_id"
            value="<?= $quiz_id ?>"
        >


        <?php foreach (
            $questions
            as $index => $question
        ): ?>

            <div class="question-card">

                <div class="question-number">

                    QUESTION
                    <?= $index + 1 ?>

                    <span class="question-marks">

                        <?= (int)
                            $question["marks"] ?>

                        mark(s)

                    </span>

                </div>


                <div class="question-text">

                    <?= nl2br(
                        htmlspecialchars(
                            $question[
                                "question"
                            ]
                        )
                    ) ?>

                </div>


                <!-- OPTION A -->

                <label class="option">

                    <input
                        type="radio"
                        name="answers[<?= (int)
                            $question[
                                "question_id"
                            ] ?>]"
                        value="A"
                    >

                    <span class="option-letter">
                        A
                    </span>

                    <?= htmlspecialchars(
                        $question[
                            "option_a"
                        ]
                    ) ?>

                </label>


                <!-- OPTION B -->

                <label class="option">

                    <input
                        type="radio"
                        name="answers[<?= (int)
                            $question[
                                "question_id"
                            ] ?>]"
                        value="B"
                    >

                    <span class="option-letter">
                        B
                    </span>

                    <?= htmlspecialchars(
                        $question[
                            "option_b"
                        ]
                    ) ?>

                </label>


                <!-- OPTION C -->

                <label class="option">

                    <input
                        type="radio"
                        name="answers[<?= (int)
                            $question[
                                "question_id"
                            ] ?>]"
                        value="C"
                    >

                    <span class="option-letter">
                        C
                    </span>

                    <?= htmlspecialchars(
                        $question[
                            "option_c"
                        ]
                    ) ?>

                </label>


                <!-- OPTION D -->

                <label class="option">

                    <input
                        type="radio"
                        name="answers[<?= (int)
                            $question[
                                "question_id"
                            ] ?>]"
                        value="D"
                    >

                    <span class="option-letter">
                        D
                    </span>

                    <?= htmlspecialchars(
                        $question[
                            "option_d"
                        ]
                    ) ?>

                </label>

            </div>

        <?php endforeach; ?>


        <!-- SUBMIT -->

        <div class="submit-area">

            <p
                style="
                color:#6b7280;
                font-size:13px;
                margin-bottom:15px;
                "
            >
                Make sure you have answered all
                questions before submitting.
            </p>

            <button
                type="submit"
                name="submit_quiz"
                class="submit-button"
                onclick="
                    return confirm(
                        'Are you sure you want to submit the quiz?'
                    );
                "
            >
                🚀 Submit Quiz
            </button>

        </div>

    </form>


<?php else: ?>

    <!-- RESULT -->

    <div class="result-card">

        <div class="result-icon">
            🎉
        </div>

        <h1>
            Quiz Completed!
        </h1>

        <p>
            Great job,
            <?= htmlspecialchars(
                $_SESSION["full_name"]
            ) ?>!
        </p>


        <div class="result-score">

            <?= $final_score ?>

            /

            <?= $final_total ?>

        </div>


        <div class="result-percentage">

            <?= $final_percentage ?>%

        </div>


        <div class="result-info">

            <div class="result-box">

                <strong>
                    <?= count($questions) ?>
                </strong>

                <span>
                    Questions
                </span>

            </div>


            <div class="result-box">

                <strong>
                    <?= $final_score ?>
                </strong>

                <span>
                    Correct Marks
                </span>

            </div>


            <div class="result-box">

                <strong