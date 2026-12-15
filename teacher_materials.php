<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

// Teacher only
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "Teacher") {
    header("Location: index.php");
    exit;
}

$teacher_id = (int)$_SESSION["user_id"];

$message = "";
$message_type = "success";

// Create upload folder automatically
$upload_dir = __DIR__ . "/uploads/materials/";

if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

/* =========================================================
   DELETE MATERIAL
========================================================= */
if (isset($_GET["delete"])) {

    $material_id = (int)$_GET["delete"];

    // Get material only if it belongs to teacher's course
    $stmt = $conn->prepare("
        SELECT m.material_id, m.file_path
        FROM materials m
        INNER JOIN courses c ON m.course_id = c.course_id
        WHERE m.material_id = ?
        AND c.teacher_id = ?
    ");

    $stmt->bind_param("ii", $material_id, $teacher_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {

        $material = $result->fetch_assoc();

        // Delete physical uploaded file
        if (!empty($material["file_path"])) {

            $file = basename($material["file_path"]);
            $file_full_path = $upload_dir . $file;

            if (file_exists($file_full_path)) {
                unlink($file_full_path);
            }
        }

        // Delete database record
        $delete_stmt = $conn->prepare("
            DELETE FROM materials
            WHERE material_id = ?
        ");

        $delete_stmt->bind_param("i", $material_id);

        if ($delete_stmt->execute()) {
            $message = "Material deleted successfully.";
            $message_type = "success";
        } else {
            $message = "Unable to delete material.";
            $message_type = "error";
        }

        $delete_stmt->close();

    } else {

        $message = "You are not allowed to delete this material.";
        $message_type = "error";
    }

    $stmt->close();
}

/* =========================================================
   ADD MATERIAL
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_material"])) {

    $course_id = (int)($_POST["course_id"] ?? 0);
    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $material_type = $_POST["material_type"] ?? "Document";
    $material_link = trim($_POST["material_link"] ?? "");

    $allowed_types = ["PDF", "Video", "Document", "Link", "Other"];

    if (!in_array($material_type, $allowed_types, true)) {
        $material_type = "Other";
    }

    // Check course belongs to this teacher
    $course_check = $conn->prepare("
        SELECT course_id
        FROM courses
        WHERE course_id = ?
        AND teacher_id = ?
        AND status = 'Active'
    ");

    $course_check->bind_param("ii", $course_id, $teacher_id);
    $course_check->execute();

    $course_result = $course_check->get_result();

    if ($course_result->num_rows === 0) {

        $message = "Invalid course selected.";
        $message_type = "error";

    } elseif ($title === "") {

        $message = "Please enter a material title.";
        $message_type = "error";

    } else {

        $file_name = "";
        $file_path = "";

        /*
        =====================================================
        LINK MATERIAL
        =====================================================
        */
        if ($material_type === "Link") {

            if ($material_link === "") {

                $message = "Please enter the material link.";
                $message_type = "error";

            } elseif (!filter_var($material_link, FILTER_VALIDATE_URL)) {

                $message = "Please enter a valid URL.";
                $message_type = "error";

            } else {

                $file_path = $material_link;

                $stmt = $conn->prepare("
                    INSERT INTO materials
                    (
                        course_id,
                        title,
                        description,
                        file_name,
                        file_path,
                        material_type,
                        uploaded_by
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $empty_file = "";

                $stmt->bind_param(
                    "isssssi",
                    $course_id,
                    $title,
                    $description,
                    $empty_file,
                    $file_path,
                    $material_type,
                    $teacher_id
                );

                if ($stmt->execute()) {
                    $message = "Link material added successfully.";
                    $message_type = "success";
                } else {
                    $message = "Failed to add link material.";
                    $message_type = "error";
                }

                $stmt->close();
            }

        /*
        =====================================================
        FILE MATERIAL
        =====================================================
        */
        } else {

            if (!isset($_FILES["material_file"]) ||
                $_FILES["material_file"]["error"] === UPLOAD_ERR_NO_FILE) {

                $message = "Please select a file.";
                $message_type = "error";

            } elseif ($_FILES["material_file"]["error"] !== UPLOAD_ERR_OK) {

                $message = "File upload failed.";
                $message_type = "error";

            } else {

                $original_name = $_FILES["material_file"]["name"];
                $tmp_name = $_FILES["material_file"]["tmp_name"];
                $file_size = $_FILES["material_file"]["size"];

                // Maximum 20 MB
                $max_size = 20 * 1024 * 1024;

                if ($file_size > $max_size) {

                    $message = "File size must be 20 MB or less.";
                    $message_type = "error";

                } else {

                    $extension = strtolower(
                        pathinfo($original_name, PATHINFO_EXTENSION)
                    );

                    $allowed_extensions = [
                        "pdf",
                        "mp4",
                        "webm",
                        "avi",
                        "mov",
                        "doc",
                        "docx",
                        "ppt",
                        "pptx",
                        "txt",
                        "jpg",
                        "jpeg",
                        "png",
                        "zip"
                    ];

                    if (!in_array($extension, $allowed_extensions, true)) {

                        $message = "This file type is not allowed.";
                        $message_type = "error";

                    } else {

                        // Generate unique file name
                        $new_file_name =
                            time() . "_" .
                            bin2hex(random_bytes(5)) . "." .
                            $extension;

                        $destination = $upload_dir . $new_file_name;

                        if (move_uploaded_file($tmp_name, $destination)) {

                            $file_name = $original_name;
                            $file_path = "uploads/materials/" . $new_file_name;

                            $stmt = $conn->prepare("
                                INSERT INTO materials
                                (
                                    course_id,
                                    title,
                                    description,
                                    file_name,
                                    file_path,
                                    material_type,
                                    uploaded_by
                                )
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                            ");

                            $stmt->bind_param(
                                "isssssi",
                                $course_id,
                                $title,
                                $description,
                                $file_name,
                                $file_path,
                                $material_type,
                                $teacher_id
                            );

                            if ($stmt->execute()) {

                                $message = "Material uploaded successfully.";
                                $message_type = "success";

                            } else {

                                // Remove uploaded file if DB insert fails
                                if (file_exists($destination)) {
                                    unlink($destination);
                                }

                                $message = "Database error while saving material.";
                                $message_type = "error";
                            }

                            $stmt->close();

                        } else {

                            $message = "Unable to upload the file.";
                            $message_type = "error";
                        }
                    }
                }
            }
        }
    }

    $course_check->close();
}

/* =========================================================
   GET TEACHER COURSES
========================================================= */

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

$stmt->close();

/* =========================================================
   GET MATERIALS
========================================================= */

$materials = [];

$stmt = $conn->prepare("
    SELECT
        m.material_id,
        m.course_id,
        m.title,
        m.description,
        m.file_name,
        m.file_path,
        m.material_type,
        m.uploaded_at,
        c.course_name,
        c.course_code
    FROM materials m
    INNER JOIN courses c
        ON m.course_id = c.course_id
    WHERE c.teacher_id = ?
    ORDER BY m.uploaded_at DESC
");

$stmt->bind_param("i", $teacher_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

$stmt->close();

/* =========================================================
   STATISTICS
========================================================= */

$total_materials = count($materials);
$total_courses = count($courses);

$pdf_count = 0;
$video_count = 0;
$link_count = 0;
$document_count = 0;

foreach ($materials as $material) {

    switch ($material["material_type"]) {

        case "PDF":
            $pdf_count++;
            break;

        case "Video":
            $video_count++;
            break;

        case "Link":
            $link_count++;
            break;

        case "Document":
            $document_count++;
            break;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Teacher Materials | LearnHub</title>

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
    padding: 25px 18px;
    overflow-y: auto;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 35px;
    padding-left: 10px;
}

.logo span {
    color: #60a5fa;
}

.menu-title {
    font-size: 12px;
    color: #9ca3af;
    margin: 20px 10px 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #d1d5db;
    text-decoration: none;
    padding: 12px 14px;
    border-radius: 10px;
    margin-bottom: 5px;
    transition: 0.2s;
}

.sidebar a:hover {
    background: #1f2937;
    color: white;
}

.sidebar a.active {
    background: #2563eb;
    color: white;
}

.logout {
    margin-top: 25px;
}

/* MAIN */

.main {
    margin-left: 250px;
    padding: 30px;
}

/* HEADER */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.header h1 {
    font-size: 30px;
}

.header p {
    color: #6b7280;
    margin-top: 5px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background: #2563eb;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

/* ALERT */

.alert {
    padding: 14px 18px;
    border-radius: 10px;
    margin-bottom: 20px;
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
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.stat-card h3 {
    font-size: 28px;
    margin-bottom: 6px;
}

.stat-card p {
    color: #6b7280;
}

/* ADD MATERIAL */

.card {
    background: white;
    border-radius: 16px;
    padding: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
    margin-bottom: 25px;
}

.card-header {
    margin-bottom: 20px;
}

.card-header h2 {
    font-size: 21px;
}

.card-header p {
    color: #6b7280;
    margin-top: 5px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    font-weight: 600;
    margin-bottom: 7px;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #d1d5db;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #2563eb;
}

textarea {
    resize: vertical;
    min-height: 100px;
}

.btn {
    border: none;
    padding: 12px 20px;
    border-radius: 9px;
    cursor: pointer;
    font-weight: 600;
    text-decoration: none;
    display: inline-block;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-primary:hover {
    background: #1d4ed8;
}

.btn-danger {
    background: #fee2e2;
    color: #b91c1c;
}

.btn-view {
    background: #e0f2fe;
    color: #0369a1;
}

.form-actions {
    margin-top: 20px;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    text-align: left;
    background: #f9fafb;
    padding: 14px;
    color: #4b5563;
    font-size: 13px;
}

td {
    padding: 15px 14px;
    border-top: 1px solid #e5e7eb;
    vertical-align: top;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.badge-pdf {
    background: #fee2e2;
    color: #b91c1c;
}

.badge-video {
    background: #ede9fe;
    color: #6d28d9;
}

.badge-document {
    background: #dbeafe;
    color: #1d4ed8;
}

.badge-link {
    background: #dcfce7;
    color: #15803d;
}

.badge-other {
    background: #f3f4f6;
    color: #374151;
}

.material-title {
    font-weight: 600;
}

.material-description {
    color: #6b7280;
    font-size: 13px;
    margin-top: 5px;
    max-width: 300px;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}

.empty {
    text-align: center;
    padding: 45px;
    color: #6b7280;
}

/* RESPONSIVE */

@media (max-width: 1100px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media (max-width: 800px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .stats {
        grid-template-columns: 1fr;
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

<!-- =====================================================
     SIDEBAR
===================================================== -->

<div class="sidebar">

    <div class="logo">
        Learn<span>Hub</span>
    </div>

    <div class="menu-title">Main</div>

    <a href="teacher_dashboard.php">
        📊 Dashboard
    </a>

    <a href="teacher_courses.php">
        📚 My Courses
    </a>

    <a href="teacher_materials.php" class="active">
        📁 Materials
    </a>

    <a href="teacher_assignments.php">
        📝 Assignments
    </a>

    <a href="teacher_quizzes.php">
        🧠 Quizzes
    </a>

    <div class="menu-title">Students</div>

    <a href="teacher_students.php">
        👨‍🎓 Students
    </a>

    <a href="teacher_results.php">
        📈 Results
    </a>

    <div class="menu-title">Account</div>

    <a href="notifications.php">
        🔔 Notifications
    </a>

    <a href="logout.php" class="logout">
        🚪 Logout
    </a>

</div>


<!-- =====================================================
     MAIN
===================================================== -->

<div class="main">

    <div class="header">

        <div>
            <h1>Learning Materials</h1>
            <p>Upload and manage materials for your courses.</p>
        </div>

        <div class="profile">

            <div>
                <strong>
                    <?= htmlspecialchars($_SESSION["full_name"] ?? "Teacher") ?>
                </strong>

                <div style="font-size:13px;color:#6b7280;">
                    Teacher
                </div>
            </div>

            <div class="avatar">
                <?= strtoupper(substr($_SESSION["full_name"] ?? "T", 0, 1)) ?>
            </div>

        </div>

    </div>


    <!-- ALERT -->

    <?php if ($message !== ""): ?>

        <div class="alert <?= $message_type ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- =================================================
         STATISTICS
    ================================================= -->

    <div class="stats">

        <div class="stat-card">
            <h3><?= $total_materials ?></h3>
            <p>Total Materials</p>
        </div>

        <div class="stat-card">
            <h3><?= $total_courses ?></h3>
            <p>My Courses</p>
        </div>

        <div class="stat-card">
            <h3><?= $pdf_count ?></h3>
            <p>PDF Materials</p>
        </div>

        <div class="stat-card">
            <h3><?= $video_count ?></h3>
            <p>Video Materials</p>
        </div>

    </div>


    <!-- =================================================
         ADD MATERIAL
    ================================================= -->

    <div class="card">

        <div class="card-header">

            <h2>➕ Add New Material</h2>

            <p>
                Upload study materials or add an external learning link.
            </p>

        </div>


        <?php if (count($courses) === 0): ?>

            <div class="empty">

                <h3>No courses found</h3>

                <p style="margin:10px 0 20px;">
                    Create a course before adding learning materials.
                </p>

                <a href="teacher_courses.php"
                   class="btn btn-primary">
                    Create Course
                </a>

            </div>

        <?php else: ?>

        <form method="POST"
              enctype="multipart/form-data">

            <div class="form-grid">

                <!-- COURSE -->

                <div class="form-group">

                    <label>Course</label>

                    <select name="course_id" required>

                        <option value="">
                            Select Course
                        </option>

                        <?php foreach ($courses as $course): ?>

                            <option value="<?= $course["course_id"] ?>">

                                <?= htmlspecialchars($course["course_name"]) ?>

                                -
                                <?= htmlspecialchars($course["course_code"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- TYPE -->

                <div class="form-group">

                    <label>Material Type</label>

                    <select name="material_type"
                            id="material_type"
                            required
                            onchange="toggleMaterialInput()">

                        <option value="PDF">PDF</option>

                        <option value="Video">Video</option>

                        <option value="Document">
                            Document
                        </option>

                        <option value="Link">
                            External Link
                        </option>

                        <option value="Other">
                            Other
                        </option>

                    </select>

                </div>


                <!-- TITLE -->

                <div class="form-group full">

                    <label>Material Title</label>

                    <input
                        type="text"
                        name="title"
                        placeholder="Example: Introduction to Python"
                        required
                    >

                </div>


                <!-- DESCRIPTION -->

                <div class="form-group full">

                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Enter a short description about this material..."
                    ></textarea>

                </div>


                <!-- FILE -->

                <div class="form-group"
                     id="file_input">

                    <label>Select File</label>

                    <input
                        type="file"
                        name="material_file"
                    >

                    <small style="color:#6b7280;margin-top:5px;">
                        Maximum size: 20 MB
                    </small>

                </div>


                <!-- LINK -->

                <div class="form-group"
                     id="link_input"
                     style="display:none;">

                    <label>Material URL</label>

                    <input
                        type="url"
                        name="material_link"
                        placeholder="https://example.com/course-material"
                    >

                </div>

            </div>


            <div class="form-actions">

                <button
                    type="submit"
                    name="add_material"
                    class="btn btn-primary">

                    📤 Add Material

                </button>

            </div>

        </form>

        <?php endif; ?>

    </div>


    <!-- =================================================
         MATERIAL LIST
    ================================================= -->

    <div class="card">

        <div class="card-header">

            <h2>📁 My Materials</h2>

            <p>
                All materials uploaded for your courses.
            </p>

        </div>


        <?php if (count($materials) === 0): ?>

            <div class="empty">

                <h3>No materials yet</h3>

                <p style="margin-top:8px;">
                    Upload your first learning material above.
                </p>

            </div>

        <?php else: ?>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>Material</th>

                        <th>Course</th>

                        <th>Type</th>

                        <th>Uploaded</th>

                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($materials as $material): ?>

                    <tr>

                        <!-- MATERIAL -->

                        <td>

                            <div class="material-title">

                                <?= htmlspecialchars($material["title"]) ?>

                            </div>

                            <?php if (!empty($material["description"])): ?>

                                <div class="material-description">

                                    <?= htmlspecialchars(
                                        $material["description"]
                                    ) ?>

                                </div>

                            <?php endif; ?>

                        </td>


                        <!-- COURSE -->

                        <td>

                            <strong>
                                <?= htmlspecialchars(
                                    $material["course_name"]
                                ) ?>
                            </strong>

                            <div style="font-size:12px;color:#6b7280;">

                                <?= htmlspecialchars(
                                    $material["course_code"]
                                ) ?>

                            </div>

                        </td>


                        <!-- TYPE -->

                        <td>

                            <?php

                            $badge_class = "badge-other";

                            if ($material["material_type"] === "PDF") {
                                $badge_class = "badge-pdf";
                            } elseif ($material["material_type"] === "Video") {
                                $badge_class = "badge-video";
                            } elseif ($material["material_type"] === "Document") {
                                $badge_class = "badge-document";
                            } elseif ($material["material_type"] === "Link") {
                                $badge_class = "badge-link";
                            }

                            ?>

                            <span class="badge <?= $badge_class ?>">

                                <?= htmlspecialchars(
                                    $material["material_type"]
                                ) ?>

                            </span>

                        </td>


                        <!-- DATE -->

                        <td>

                            <?= date(
                                "d M Y",
                                strtotime($material["uploaded_at"])
                            ) ?>

                        </td>


                        <!-- ACTIONS -->

                        <td>

                            <div class="actions">

                                <?php if (!empty($material["file_path"])): ?>

                                    <?php if ($material["material_type"] === "Link"): ?>

                                        <a
                                            href="<?= htmlspecialchars(
                                                $material["file_path"]
                                            ) ?>"
                                            target="_blank"
                                            class="btn btn-view">

                                            🔗 Open

                                        </a>

                                    <?php else: ?>

                                        <a
                                            href="<?= htmlspecialchars(
                                                $material["file_path"]
                                            ) ?>"
                                            target="_blank"
                                            class="btn btn-view">

                                            👁 View

                                        </a>

                                    <?php endif; ?>

                                <?php endif; ?>


                                <a
                                    href="teacher_materials.php?delete=<?= $material["material_id"] ?>"
                                    class="btn btn-danger"
                                    onclick="return confirm('Are you sure you want to delete this material?');">

                                    🗑 Delete

                                </a>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <?php endif; ?>

    </div>

</div>


<script>

function toggleMaterialInput() {

    const type =
        document.getElementById("material_type").value;

    const fileInput =
        document.getElementById("file_input");

    const linkInput =
        document.getElementById("link_input");

    if (type === "Link") {

        fileInput.style.display = "none";
        linkInput.style.display = "flex";

    } else {

        fileInput.style.display = "flex";
        linkInput.style.display = "none";

    }
}

</script>

</body>

</html>