<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();
require_once "db.php";


/* =========================
   STUDENT CHECK
========================= */

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header("Location: index.php");
    exit;
}

$student_id = (int) $_SESSION['user_id'];

$message = "";
$message_type = "";


/* =========================
   SUBMIT ASSIGNMENT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assignment'])) {

    $assignment_id = isset($_POST['assignment_id'])
        ? (int)$_POST['assignment_id']
        : 0;

    $submission_text = trim(
        $_POST['submission_text'] ?? ''
    );


    if ($assignment_id <= 0) {

        $message = "Invalid assignment.";
        $message_type = "error";

    } else {

        /* Verify assignment belongs to enrolled course */

        $stmt = $conn->prepare("
            SELECT
                a.assignment_id,
                a.course_id,
                a.title,
                a.due_date

            FROM assignments a

            INNER JOIN enrollments e
                ON a.course_id = e.course_id

            WHERE a.assignment_id = ?
              AND e.student_id = ?
              AND e.status IN ('Active', 'Completed')

            LIMIT 1
        ");

        $stmt->bind_param(
            "ii",
            $assignment_id,
            $student_id
        );

        $stmt->execute();

        $result = $stmt->get_result();

        $assignment = $result->fetch_assoc();

        $stmt->close();


        if (!$assignment) {

            $message = "Assignment not found.";
            $message_type = "error";

        } else {

            $file_name = null;
            $file_path = null;


            /* =========================
               FILE UPLOAD
            ========================= */

            if (
                isset($_FILES['submission_file']) &&
                $_FILES['submission_file']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['submission_file']['error'] !== UPLOAD_ERR_OK) {

                    $message = "File upload failed.";
                    $message_type = "error";

                } else {

                    $max_size = 10 * 1024 * 1024;

                    if ($_FILES['submission_file']['size'] > $max_size) {

                        $message = "File size must be less than 10 MB.";
                        $message_type = "error";

                    } else {

                        $allowed_extensions = [
                            'pdf',
                            'doc',
                            'docx',
                            'txt',
                            'zip',
                            'jpg',
                            'jpeg',
                            'png'
                        ];

                        $original_name =
                            $_FILES['submission_file']['name'];

                        $extension = strtolower(
                            pathinfo(
                                $original_name,
                                PATHINFO_EXTENSION
                            )
                        );


                        if (!in_array(
                            $extension,
                            $allowed_extensions
                        )) {

                            $message =
                                "This file type is not allowed.";

                            $message_type = "error";

                        } else {

                            $upload_dir =
                                __DIR__ .
                                DIRECTORY_SEPARATOR .
                                "uploads" .
                                DIRECTORY_SEPARATOR .
                                "assignments" .
                                DIRECTORY_SEPARATOR;


                            if (!is_dir($upload_dir)) {

                                mkdir(
                                    $upload_dir,
                                    0777,
                                    true
                                );
                            }


                            $safe_name =
                                'submission_' .
                                $student_id .
                                '_' .
                                $assignment_id .
                                '_' .
                                time() .
                                '.' .
                                $extension;


                            $destination =
                                $upload_dir .
                                $safe_name;


                            if (
                                move_uploaded_file(
                                    $_FILES['submission_file']['tmp_name'],
                                    $destination
                                )
                            ) {

                                $file_name =
                                    $original_name;

                                $file_path =
                                    "uploads/assignments/" .
                                    $safe_name;

                            } else {

                                $message =
                                    "Unable to save uploaded file.";

                                $message_type = "error";
                            }
                        }
                    }
                }
            }


            /* =========================
               SAVE SUBMISSION
            ========================= */

            if ($message === "") {

                if (
                    $submission_text === "" &&
                    $file_path === null
                ) {

                    $message =
                        "Please enter a submission or upload a file.";

                    $message_type = "error";

                } else {

                    $current_time = date('Y-m-d');

                    $submission_status = 'Submitted';

                    if (
                        !empty($assignment['due_date']) &&
                        $current_time > $assignment['due_date']
                    ) {

                        $submission_status = 'Late';
                    }


                    /* Check existing submission */

                    $stmt = $conn->prepare("
                        SELECT submission_id
                        FROM assignment_submissions
                        WHERE assignment_id = ?
                          AND student_id = ?
                        LIMIT 1
                    ");

                    $stmt->bind_param(
                        "ii",
                        $assignment_id,
                        $student_id
                    );

                    $stmt->execute();

                    $result = $stmt->get_result();

                    $existing =
                        $result->fetch_assoc();

                    $stmt->close();


                    if ($existing) {

                        $stmt = $conn->prepare("
                            UPDATE assignment_submissions

                            SET submission_file = ?,
                                submission_text = ?,
                                submitted_at = CURRENT_TIMESTAMP,
                                status = ?

                            WHERE submission_id = ?
                        ");

                        $stmt->bind_param(
                            "sssi",
                            $file_path,
                            $submission_text,
                            $submission_status,
                            $existing['submission_id']
                        );

                        $stmt->execute();

                        $stmt->close();

                        $message =
                            "Assignment resubmitted successfully.";

                        $message_type = "success";

                    } else {

                        $stmt = $conn->prepare("
                            INSERT INTO assignment_submissions
                            (
                                assignment_id,
                                student_id,
                                submission_file,
                                submission_text,
                                status
                            )

                            VALUES (?, ?, ?, ?, ?)
                        ");

                        $stmt->bind_param(
                            "iisss",
                            $assignment_id,
                            $student_id,
                            $file_path,
                            $submission_text,
                            $submission_status
                        );

                        $stmt->execute();

                        $stmt->close();

                        $message =
                            "Assignment submitted successfully.";

                        $message_type = "success";
                    }
                }
            }
        }
    }
}


/* =========================
   GET ASSIGNMENTS
========================= */

$assignments = [];


$stmt = $conn->prepare("
    SELECT
        a.assignment_id,
        a.course_id,
        a.title,
        a.description,
        a.due_date,
        a.max_marks,
        c.course_name,
        c.course_code,

        s.submission_id,
        s.submission_file,
        s.submission_text,
        s.submitted_at,
        s.marks,
        s.feedback,
        s.status AS submission_status

    FROM assignments a

    INNER JOIN courses c
        ON a.course_id = c.course_id

    INNER JOIN enrollments e
        ON c.course_id = e.course_id

    LEFT JOIN assignment_submissions s
        ON a.assignment_id = s.assignment_id
       AND s.student_id = ?

    WHERE e.student_id = ?
      AND e.status IN ('Active', 'Completed')

    ORDER BY
        CASE
            WHEN a.due_date IS NULL THEN 1
            ELSE 0
        END,
        a.due_date ASC,
        a.created_at DESC
");

$stmt->bind_param(
    "ii",
    $student_id,
    $student_id
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $assignments[] = $row;
}

$stmt->close();


/* =========================
   STATISTICS
========================= */

$total_assignments = count($assignments);

$submitted_count = 0;
$graded_count = 0;
$pending_count = 0;


foreach ($assignments as $assignment) {

    if (!empty($assignment['submission_id'])) {

        $submitted_count++;

        if ($assignment['submission_status'] === 'Graded') {
            $graded_count++;
        }

    } else {

        $pending_count++;
    }
}


/* =========================
   HELPER
========================= */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Assignments - LearnHub</title>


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

    padding: 25px 15px;
}

.logo {

    color: white;

    font-size: 26px;

    font-weight: bold;

    padding-left: 15px;

    margin-bottom: 30px;
}

.logo span {
    color: #60a5fa;
}

.menu-title {

    color: #9ca3af;

    font-size: 12px;

    text-transform: uppercase;

    margin: 20px 15px 10px;
}

.sidebar a {

    display: block;

    color: #d1d5db;

    text-decoration: none;

    padding: 12px 15px;

    border-radius: 8px;

    margin-bottom: 5px;
}

.sidebar a:hover,
.sidebar a.active {

    background: #2563eb;

    color: white;
}


/* MAIN */

.main {

    margin-left: 250px;

    padding: 30px;
}

.header {

    margin-bottom: 25px;
}

.header h1 {

    font-size: 32px;

    margin-bottom: 8px;
}

.header p {

    color: #6b7280;
}


/* ALERT */

.alert {

    padding: 14px 18px;

    border-radius: 10px;

    margin-bottom: 20px;

    font-weight: 600;
}

.alert.success {

    background: #dcfce7;

    color: #166534;
}

.alert.error {

    background: #fee2e2;

    color: #991b1b;
}


/* STATS */

.stats {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 20px;

    margin-bottom: 25px;
}

.stat {

    background: white;

    padding: 22px;

    border-radius: 14px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.stat h2 {

    font-size: 30px;

    margin-bottom: 5px;
}

.stat p {

    color: #6b7280;
}


/* ASSIGNMENT */

.assignment {

    background: white;

    padding: 25px;

    border-radius: 15px;

    margin-bottom: 20px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.assignment-header {

    display: flex;

    justify-content: space-between;

    gap: 20px;

    margin-bottom: 12px;
}

.assignment h2 {

    font-size: 21px;
}

.course {

    color: #2563eb;

    font-size: 14px;

    margin-top: 5px;
}

.description {

    color: #6b7280;

    line-height: 1.5;

    margin: 15px 0;
}

.meta {

    display: flex;

    gap: 20px;

    flex-wrap: wrap;

    color: #6b7280;

    font-size: 14px;

    margin-bottom: 18px;
}


/* STATUS */

.badge {

    display: inline-block;

    padding: 6px 11px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: bold;
}

.badge.pending {

    background: #fef3c7;

    color: #92400e;
}

.badge.submitted {

    background: #dbeafe;

    color: #1e40af;
}

.badge.graded {

    background: #dcfce7;

    color: #166534;
}

.badge.late {

    background: #fee2e2;

    color: #991b1b;
}


/* FORM */

.submit-box {

    background: #f9fafb;

    padding: 20px;

    border-radius: 10px;

    margin-top: 15px;
}

.submit-box h3 {

    margin-bottom: 15px;
}

textarea {

    width: 100%;

    min-height: 100px;

    padding: 12px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    resize: vertical;

    font-family: inherit;

    margin-bottom: 12px;
}

input[type="file"] {

    margin-bottom: 15px;

    width: 100%;
}

.btn {

    display: inline-block;

    border: none;

    padding: 11px 18px;

    border-radius: 8px;

    background: #2563eb;

    color: white;

    font-weight: bold;

    cursor: pointer;
}

.btn:hover {

    background: #1d4ed8;
}


/* SUBMISSION */

.submission {

    margin-top: 15px;

    padding: 15px;

    background: #f0fdf4;

    border-radius: 10px;
}

.submission strong {

    color: #166534;
}


/* EMPTY */

.empty {

    background: white;

    padding: 70px 20px;

    text-align: center;

    border-radius: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,0.05);
}

.empty-icon {

    font-size: 55px;

    margin-bottom: 15px;
}

.empty h2 {

    margin-bottom: 8px;
}

.empty p {

    color: #6b7280;
}


/* RESPONSIVE */

@media(max-width:900px) {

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


<!-- SIDEBAR -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>


    <div class="menu-title">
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


    <a
        href="student_assignments.php"
        class="active"
    >
        📝 Assignments
    </a>


    <a href="student_quizzes.php">
        🧠 Quizzes
    </a>


    <a href="student_certificates.php">
        🏆 Certificates
    </a>


    <a href="notifications.php">
        🔔 Notifications
    </a>


    <a href="student_profile.php">
        👤 Profile
    </a>


    <div class="menu-title">
        Account
    </div>


    <a href="logout.php">
        🚪 Logout
    </a>

</div>


<!-- MAIN -->

<div class="main">


    <div class="header">

        <h1>
            Assignments
        </h1>

        <p>
            View and submit assignments from your enrolled courses.
        </p>

    </div>


    <!-- ALERT -->

    <?php if ($message !== ""): ?>

        <div class="alert <?= e($message_type) ?>">

            <?= e($message) ?>

        </div>

    <?php endif; ?>


    <!-- STATS -->

    <div class="stats">

        <div class="stat">

            <h2>
                <?= $total_assignments ?>
            </h2>

            <p>
                Total Assignments
            </p>

        </div>


        <div class="stat">

            <h2>
                <?= $submitted_count ?>
            </h2>

            <p>
                Submitted
            </p>

        </div>


        <div class="stat">

            <h2>
                <?= $graded_count ?>
            </h2>

            <p>
                Graded
            </p>

        </div>

    </div>


    <!-- ASSIGNMENTS -->

    <?php if (count($assignments) > 0): ?>


        <?php foreach ($assignments as $assignment): ?>


            <div class="assignment">


                <div class="assignment-header">

                    <div>

                        <h2>
                            <?= e($assignment['title']) ?>
                        </h2>

                        <div class="course">

                            📚
                            <?= e($assignment['course_name']) ?>

                            (<?= e($assignment['course_code']) ?>)

                        </div>

                    </div>


                    <?php if (
                        empty($assignment['submission_id'])
                    ): ?>

                        <span class="badge pending">
                            Pending
                        </span>

                    <?php elseif (
                        $assignment['submission_status']
                        === 'Graded'
                    ): ?>

                        <span class="badge graded">
                            Graded
                        </span>

                    <?php elseif (
                        $assignment['submission_status']
                        === 'Late'
                    ): ?>

                        <span class="badge late">
                            Late
                        </span>

                    <?php else: ?>

                        <span class="badge submitted">
                            Submitted
                        </span>

                    <?php endif; ?>

                </div>


                <div class="description">

                    <?= e(
                        $assignment['description']
                        ?: 'No description available.'
                    ) ?>

                </div>


                <div class="meta">

                    <span>
                        📅 Due:
                        <?= e(
                            $assignment['due_date']
                            ?: 'No due date'
                        ) ?>
                    </span>


                    <span>
                        🎯 Max Marks:
                        <?= (int)$assignment['max_marks'] ?>
                    </span>


                    <?php if (
                        !empty($assignment['marks'])
                    ): ?>

                        <span>
                            ⭐ Marks:
                            <?= (int)$assignment['marks'] ?>
                        </span>

                    <?php endif; ?>

                </div>


                <!-- EXISTING SUBMISSION -->

                <?php if (
                    !empty($assignment['submission_id'])
                ): ?>

                    <div class="submission">

                        <strong>
                            Your Submission
                        </strong>

                        <br><br>


                        <?php if (
                            !empty($assignment['submission_text'])
                        ): ?>

                            <div>

                                <?= nl2br(
                                    e(
                                        $assignment[
                                            'submission_text'
                                        ]
                                    )
                                ) ?>

                            </div>

                            <br>

                        <?php endif; ?>


                        <?php if (
                            !empty($assignment['submission_file'])
                        ): ?>

                            <a
                                href="<?= e(
                                    $assignment[
                                        'submission_file'
                                    ]
                                ) ?>"
                                target="_blank"
                            >
                                📎 View Submitted File
                            </a>

                            <br><br>

                        <?php endif; ?>


                        <?php if (
                            !empty($assignment['feedback'])
                        ): ?>

                            <strong>
                                Teacher Feedback:
                            </strong>

                            <br>

                            <?= nl2br(
                                e(
                                    $assignment['feedback']
                                )
                            ) ?>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>


                <!-- SUBMISSION FORM -->

                <div class="submit-box">

                    <h3>
                        <?= !empty($assignment['submission_id'])
                            ? 'Resubmit Assignment'
                            : 'Submit Assignment'
                        ?>
                    </h3>


                    <form
                        method="POST"
                        enctype="multipart/form-data"
                    >

                        <input
                            type="hidden"
                            name="assignment_id"
                            value="<?= (int)$assignment['assignment_id'] ?>"
                        >


                        <textarea
                            name="submission_text"
                            placeholder="Write your answer or submission here..."
                        ><?= e(
                            $assignment['submission_text']
                            ?? ''
                        ) ?></textarea>


                        <input
                            type="file"
                            name="submission_file"
                            accept=".pdf,.doc,.docx,.txt,.zip,.jpg,.jpeg,.png"
                        >


                        <button
                            type="submit"
                            name="submit_assignment"
                            class="btn"
                        >
                            📤 Submit Assignment
                        </button>

                    </form>

                </div>


            </div>


        <?php endforeach; ?>


    <?php else: ?>


        <div class="empty">

            <div class="empty-icon">
                📝
            </div>

            <h2>
                No Assignments Yet
            </h2>

            <p>
                Your enrolled courses don't have any assignments yet.
            </p>

        </div>


    <?php endif; ?>


</div>

</body>

</html>