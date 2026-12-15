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


// ----------------------------------------------------
// COURSE FILTER
// ----------------------------------------------------

$selected_course = 0;

if (isset($_GET["course_id"])) {
    $selected_course = (int) $_GET["course_id"];
}


// ----------------------------------------------------
// GET ENROLLED COURSES
// ----------------------------------------------------

$courses = [];

$stmt = $conn->prepare("
    SELECT
        c.course_id,
        c.course_name,
        c.course_code
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.course_id
    WHERE e.student_id = ?
      AND e.status IN ('Active', 'Completed')
    ORDER BY c.course_name ASC
");

if ($stmt) {

    $stmt->bind_param(
        "i",
        $student_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $courses[] = $row;
    }

    $stmt->close();
}


// ----------------------------------------------------
// GET MATERIALS
// ----------------------------------------------------

$materials = [];

if ($selected_course > 0) {

    // Make sure student is enrolled in this course

    $stmt = $conn->prepare("
        SELECT enrollment_id
        FROM enrollments
        WHERE student_id = ?
          AND course_id = ?
          AND status IN ('Active', 'Completed')
    ");

    $allowed = false;

    if ($stmt) {

        $stmt->bind_param(
            "ii",
            $student_id,
            $selected_course
        );

        $stmt->execute();

        $result = $stmt->get_result();

        $allowed = $result->num_rows > 0;

        $stmt->close();
    }


    if ($allowed) {

        $stmt = $conn->prepare("
            SELECT
                m.material_id,
                m.title,
                m.description,
                m.file_name,
                m.file_path,
                m.material_type,
                m.uploaded_at,
                c.course_name,
                c.course_code,
                u.full_name AS teacher_name
            FROM materials m

            INNER JOIN courses c
                ON m.course_id = c.course_id

            LEFT JOIN users u
                ON m.uploaded_by = u.user_id

            WHERE m.course_id = ?

            ORDER BY m.uploaded_at DESC
        ");

        if ($stmt) {

            $stmt->bind_param(
                "i",
                $selected_course
            );

            $stmt->execute();

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $materials[] = $row;
            }

            $stmt->close();
        }
    }

} else {

    // ------------------------------------------------
    // SHOW ALL MATERIALS FROM ENROLLED COURSES
    // ------------------------------------------------

    $stmt = $conn->prepare("
        SELECT
            m.material_id,
            m.title,
            m.description,
            m.file_name,
            m.file_path,
            m.material_type,
            m.uploaded_at,
            c.course_name,
            c.course_code,
            u.full_name AS teacher_name

        FROM materials m

        INNER JOIN courses c
            ON m.course_id = c.course_id

        INNER JOIN enrollments e
            ON e.course_id = c.course_id

        LEFT JOIN users u
            ON m.uploaded_by = u.user_id

        WHERE e.student_id = ?
          AND e.status IN ('Active', 'Completed')

        ORDER BY m.uploaded_at DESC
    ");

    if ($stmt) {

        $stmt->bind_param(
            "i",
            $student_id
        );

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $materials[] = $row;
        }

        $stmt->close();
    }
}


// ----------------------------------------------------
// MATERIAL ICON
// ----------------------------------------------------

function materialIcon($type)
{
    switch ($type) {

        case "PDF":
            return "📕";

        case "Video":
            return "🎥";

        case "Document":
            return "📄";

        case "Link":
            return "🔗";

        default:
            return "📚";
    }
}


// ----------------------------------------------------
// MATERIAL LINK
// ----------------------------------------------------

function getMaterialLink($material)
{
    $type = $material["material_type"];

    $path = trim(
        $material["file_path"] ?? ""
    );

    if ($path === "") {
        return "";
    }

    // External links

    if ($type === "Link") {
        return $path;
    }

    // Uploaded files

    return $path;
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Learning Materials - LearnHub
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

    overflow-y: auto;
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

    box-shadow:
        0 3px 12px rgba(0,0,0,0.05);
}

.topbar h1 {
    font-size: 25px;
}

.user-info {
    color: #6b7280;

    font-size: 14px;
}


/* FILTER */

.filter-box {
    background: white;

    padding: 20px;

    border-radius: 12px;

    margin-bottom: 25px;

    box-shadow:
        0 3px 12px rgba(0,0,0,0.05);
}

.filter-box label {
    display: block;

    font-size: 13px;

    font-weight: bold;

    margin-bottom: 8px;
}

.filter-row {
    display: flex;

    gap: 12px;

    align-items: center;
}

select {
    width: 100%;

    max-width: 500px;

    padding: 12px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    background: white;

    outline: none;
}

select:focus {
    border-color: #6366f1;
}


/* MATERIAL GRID */

.material-grid {
    display: grid;

    grid-template-columns:
        repeat(2, minmax(0, 1fr));

    gap: 20px;
}


/* MATERIAL CARD */

.material-card {
    background: white;

    border-radius: 14px;

    padding: 22px;

    box-shadow:
        0 4px 16px rgba(0,0,0,0.05);

    border: 1px solid #eef0f4;

    transition:
        transform 0.2s,
        box-shadow 0.2s;
}

.material-card:hover {
    transform: translateY(-3px);

    box-shadow:
        0 8px 22px rgba(0,0,0,0.08);
}

.material-header {
    display: flex;

    align-items: flex-start;

    gap: 14px;

    margin-bottom: 15px;
}

.material-icon {
    width: 48px;
    height: 48px;

    background: #eef2ff;

    border-radius: 12px;

    display: flex;

    align-items: center;
    justify-content: center;

    font-size: 24px;

    flex-shrink: 0;
}

.material-title {
    flex: 1;
}

.material-title h3 {
    font-size: 17px;

    margin-bottom: 5px;
}

.material-type {
    display: inline-block;

    font-size: 10px;

    font-weight: bold;

    color: #6366f1;

    background: #eef2ff;

    padding: 5px 8px;

    border-radius: 20px;
}

.course-name {
    color: #6366f1;

    font-size: 12px;

    font-weight: bold;

    margin-bottom: 10px;
}

.description {
    color: #6b7280;

    font-size: 13px;

    line-height: 1.6;

    min-height: 40px;

    margin-bottom: 15px;
}

.material-footer {
    border-top: 1px solid #eef0f4;

    padding-top: 14px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;
}

.meta {
    color: #9ca3af;

    font-size: 11px;
}

.btn {
    display: inline-block;

    padding: 9px 13px;

    border-radius: 8px;

    text-decoration: none;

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

.btn-disabled {
    background: #e5e7eb;

    color: #9ca3af;

    cursor: not-allowed;
}


/* EMPTY */

.empty {
    background: white;

    border-radius: 14px;

    padding: 60px 20px;

    text-align: center;

    box-shadow:
        0 3px 15px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 55px;

    margin-bottom: 15px;
}

.empty h3 {
    color: #4b5563;

    margin-bottom: 7px;
}

.empty p {
    color: #9ca3af;

    font-size: 13px;
}


/* RESPONSIVE */

@media (max-width: 950px) {

    .material-grid {
        grid-template-columns: 1fr;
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
    }

    .topbar {
        flex-direction: column;

        align-items: flex-start;

        gap: 8px;
    }
}

@media (max-width: 550px) {

    .main {
        padding: 15px;
    }

    .filter-row {
        flex-direction: column;

        align-items: stretch;
    }

    select {
        max-width: none;
    }

    .material-footer {
        flex-direction: column;

        align-items: flex-start;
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

    <a href="student_materials.php"
       class="active">
        📖 Learning Materials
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


    <!-- TOPBAR -->

    <div class="topbar">

        <h1>
            📖 Learning Materials
        </h1>

        <div class="user-info">

            <?= htmlspecialchars(
                $_SESSION["full_name"]
            ) ?>

            · Student

        </div>

    </div>


    <!-- COURSE FILTER -->

    <div class="filter-box">

        <label>
            Select Course
        </label>

        <form method="GET">

            <div class="filter-row">

                <select
                    name="course_id"
                    onchange="this.form.submit()"
                >

                    <option value="0">

                        All My Courses

                    </option>

                    <?php foreach (
                        $courses
                        as $course
                    ): ?>

                        <option
                            value="<?= (int)
                                $course[
                                    "course_id"
                                ] ?>"
                            <?= (
                                $selected_course
                                ==
                                $course[
                                    "course_id"
                                ]
                            )
                            ? "selected"
                            : ""
                            ?>
                        >

                            <?= htmlspecialchars(
                                $course[
                                    "course_name"
                                ]
                            ) ?>

                            -

                            <?= htmlspecialchars(
                                $course[
                                    "course_code"
                                ]
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </form>

    </div>


    <!-- MATERIALS -->

    <?php if (
        count($materials) > 0
    ): ?>

        <div class="material-grid">

            <?php foreach (
                $materials
                as $material
            ): ?>

                <?php

                $link =
                    getMaterialLink(
                        $material
                    );

                ?>

                <div class="material-card">

                    <div class="material-header">

                        <div class="material-icon">

                            <?= materialIcon(
                                $material[
                                    "material_type"
                                ]
                            ) ?>

                        </div>


                        <div class="material-title">

                            <h3>

                                <?= htmlspecialchars(
                                    $material[
                                        "title"
                                    ]
                                ) ?>

                            </h3>

                            <span class="material-type">

                                <?= htmlspecialchars(
                                    $material[
                                        "material_type"
                                    ]
                                ) ?>

                            </span>

                        </div>

                    </div>


                    <div class="course-name">

                        📚

                        <?= htmlspecialchars(
                            $material[
                                "course_name"
                            ]
                        ) ?>

                        <br>

                        <span
                            style="
                            color:#9ca3af;
                            font-weight:normal;
                            "
                        >

                            <?= htmlspecialchars(
                                $material[
                                    "course_code"
                                ]
                            ) ?>

                        </span>

                    </div>


                    <div class="description">

                        <?php

                        $description =
                            trim(
                                $material[
                                    "description"
                                ] ?? ""
                            );

                        if ($description !== "") {

                            echo nl2br(
                                htmlspecialchars(
                                    $description
                                )
                            );

                        } else {

                            echo "No description provided.";

                        }

                        ?>

                    </div>


                    <div class="material-footer">

                        <div class="meta">

                            <?php if (
                                !empty(
                                    $material[
                                        "teacher_name"
                                    ]
                                )
                            ): ?>

                                👨‍🏫

                                <?= htmlspecialchars(
                                    $material[
                                        "teacher_name"
                                    ]
                                ) ?>

                                <br>

                            <?php endif; ?>


                            Uploaded:

                            <?= date(
                                "d M Y",
                                strtotime(
                                    $material[
                                        "uploaded_at"
                                    ]
                                )
                            ) ?>

                        </div>


                        <?php if (
                            $link !== ""
                        ): ?>

                            <a
                                href="<?= htmlspecialchars(
                                    $link
                                ) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-primary"
                            >

                                <?php if (
                                    $material[
                                        "material_type"
                                    ]
                                    ===
                                    "Link"
                                ): ?>

                                    🔗 Open Link

                                <?php elseif (
                                    $material[
                                        "material_type"
                                    ]
                                    ===
                                    "Video"
                                ): ?>

                                    ▶ Watch Video

                                <?php else: ?>

                                    📥 Open Material

                                <?php endif; ?>

                            </a>

                        <?php else: ?>

                            <span class="btn btn-disabled">

                                No File

                            </span>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">
                📚
            </div>

            <h3>
                No learning materials found
            </h3>

            <p>
                Your teacher has not uploaded any materials yet.
            </p>

        </div>

    <?php endif; ?>


</div>

</body>

</html>
```