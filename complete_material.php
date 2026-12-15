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

$material_id = isset($_GET['material_id'])
    ? (int) $_GET['material_id']
    : 0;

$course_id = isset($_GET['course_id'])
    ? (int) $_GET['course_id']
    : 0;


if ($material_id <= 0 || $course_id <= 0) {
    die("Invalid material or course.");
}


/* =========================
   VERIFY ENROLLMENT
========================= */

$stmt = $conn->prepare("
    SELECT enrollment_id
    FROM enrollments
    WHERE student_id = ?
      AND course_id = ?
      AND status IN ('Active', 'Completed')
    LIMIT 1
");

$stmt->bind_param(
    "ii",
    $student_id,
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

if (!$result->fetch_assoc()) {
    $stmt->close();
    die("You are not enrolled in this course.");
}

$stmt->close();


/* =========================
   VERIFY MATERIAL
========================= */

$stmt = $conn->prepare("
    SELECT material_id
    FROM materials
    WHERE material_id = ?
      AND course_id = ?
    LIMIT 1
");

$stmt->bind_param(
    "ii",
    $material_id,
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

if (!$result->fetch_assoc()) {
    $stmt->close();
    die("Material not found.");
}

$stmt->close();


/* =========================
   MARK COMPLETE
========================= */

$stmt = $conn->prepare("
    INSERT IGNORE INTO material_progress
    (material_id, student_id)
    VALUES (?, ?)
");

$stmt->bind_param(
    "ii",
    $material_id,
    $student_id
);

$stmt->execute();

$stmt->close();


/* =========================
   UPDATE COURSE PROGRESS
========================= */

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM materials
    WHERE course_id = ?
");

$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();

$total_materials = (int)$row['total'];

$stmt->close();


$stmt = $conn->prepare("
    SELECT COUNT(*) AS completed
    FROM material_progress mp

    INNER JOIN materials m
        ON mp.material_id = m.material_id

    WHERE mp.student_id = ?
      AND m.course_id = ?
");

$stmt->bind_param(
    "ii",
    $student_id,
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();

$row = $result->fetch_assoc();

$completed_materials = (int)$row['completed'];

$stmt->close();


if ($total_materials > 0) {

    $progress = (int) round(
        ($completed_materials / $total_materials) * 100
    );

} else {

    $progress = 0;

}


/* =========================
   UPDATE ENROLLMENT
========================= */

$status = ($progress >= 100)
    ? 'Completed'
    : 'Active';


$stmt = $conn->prepare("
    UPDATE enrollments

    SET progress = ?,
        status = ?

    WHERE student_id = ?
      AND course_id = ?
");

$stmt->bind_param(
    "isii",
    $progress,
    $status,
    $student_id,
    $course_id
);

$stmt->execute();

$stmt->close();


/* =========================
   REDIRECT
========================= */

header(
    "Location: student_course_details.php?course_id="
    . $course_id
);

exit;

?>