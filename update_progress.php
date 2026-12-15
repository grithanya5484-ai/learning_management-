<?php

session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Student") {
    header("Location: index.php");
    exit;
}

$student_id = (int)$_SESSION["user_id"];
$course_id = isset($_GET["course_id"]) ? (int)$_GET["course_id"] : 0;

if ($course_id <= 0) {
    header("Location: courses.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Check whether student is enrolled
|--------------------------------------------------------------------------
*/

$check = $conn->prepare("
    SELECT enrollment_id
    FROM enrollments
    WHERE student_id = ? AND course_id = ?
");

$check->bind_param("ii", $student_id, $course_id);
$check->execute();

$enrollment = $check->get_result()->fetch_assoc();
$check->close();

if (!$enrollment) {
    header("Location: courses.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Count course materials
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM materials
    WHERE course_id = ?
");

$stmt->bind_param("i", $course_id);
$stmt->execute();

$total_materials = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

/*
|--------------------------------------------------------------------------
| Count assignments
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM assignments
    WHERE course_id = ?
");

$stmt->bind_param("i", $course_id);
$stmt->execute();

$total_assignments = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

/*
|--------------------------------------------------------------------------
| Count submitted assignments
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM assignment_submissions s
    INNER JOIN assignments a
        ON s.assignment_id = a.assignment_id
    WHERE a.course_id = ?
      AND s.student_id = ?
");

$stmt->bind_param("ii", $course_id, $student_id);
$stmt->execute();

$submitted_assignments = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

/*
|--------------------------------------------------------------------------
| Count quizzes
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM quizzes
    WHERE course_id = ?
");

$stmt->bind_param("i", $course_id);
$stmt->execute();

$total_quizzes = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

/*
|--------------------------------------------------------------------------
| Count attempted quizzes
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM quiz_results qr
    INNER JOIN quizzes q
        ON qr.quiz_id = q.quiz_id
    WHERE q.course_id = ?
      AND qr.student_id = ?
");

$stmt->bind_param("ii", $course_id, $student_id);
$stmt->execute();

$attempted_quizzes = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

/*
|--------------------------------------------------------------------------
| Calculate progress
|--------------------------------------------------------------------------
*/

$progress = 0;

$total_items =
    $total_materials +
    $total_assignments +
    $total_quizzes;

if ($total_items > 0) {

    /*
     * Materials are currently treated as available learning items.
     * Assignments count when submitted.
     * Quizzes count when attempted.
     */

    $completed_items =
        $submitted_assignments +
        $attempted_quizzes;

    /*
     * Give materials a basic contribution.
     * This will be improved in the next step with
     * individual material tracking.
     */

    $material_progress = 0;

    if ($total_materials > 0) {
        $material_progress = $total_materials * 0.5;
    }

    $completed_items += $material_progress;

    $progress = ($completed_items / $total_items) * 100;

    $progress = round($progress);

    if ($progress > 100) {
        $progress = 100;
    }

    if ($progress < 0) {
        $progress = 0;
    }
}

/*
|--------------------------------------------------------------------------
| Determine enrollment status
|--------------------------------------------------------------------------
*/

$status = ($progress >= 100) ? "Completed" : "Active";

/*
|--------------------------------------------------------------------------
| Update enrollment
|--------------------------------------------------------------------------
*/

$update = $conn->prepare("
    UPDATE enrollments
    SET progress = ?, status = ?
    WHERE student_id = ?
      AND course_id = ?
");

$update->bind_param(
    "isii",
    $progress,
    $status,
    $student_id,
    $course_id
);

$update->execute();
$update->close();

/*
|--------------------------------------------------------------------------
| Return to course details
|--------------------------------------------------------------------------
*/

header(
    "Location: student_course_details.php?course_id=" .
    $course_id .
    "&updated=1"
);

exit;
?>