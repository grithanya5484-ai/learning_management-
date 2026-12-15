<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once "db.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    /* =========================
       VALIDATION
    ========================= */

    if (
        $full_name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {

        $message = "Please fill in all fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($username) < 3) {

        $message = "Username must contain at least 3 characters.";
        $message_type = "error";

    } elseif (strlen($password) < 6) {

        $message = "Password must contain at least 6 characters.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } else {

        /* =========================
           CHECK EXISTING USER
        ========================= */

        $stmt = $conn->prepare("
            SELECT user_id
            FROM users
            WHERE username = ? OR email = ?
            LIMIT 1
        ");

        $stmt->bind_param(
            "ss",
            $username,
            $email
        );

        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {

            $message = "Username or email already exists.";
            $message_type = "error";

            $stmt->close();

        } else {

            $stmt->close();

            /* =========================
               PASSWORD HASH
            ========================= */

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            /* =========================
               CREATE STUDENT
            ========================= */

            $stmt = $conn->prepare("
                INSERT INTO users
                (username, password, email, full_name, role, status)
                VALUES (?, ?, ?, ?, 'Student', 'Active')
            ");

            $stmt->bind_param(
                "ssss",
                $username,
                $hashed_password,
                $email,
                $full_name
            );

            if ($stmt->execute()) {

                $message = "Student account created successfully!";
                $message_type = "success";

                /* Clear form values */
                $full_name = "";
                $username = "";
                $email = "";

            } else {

                $message = "Unable to create student account.";
                $message_type = "error";
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Student Registration | LearnHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    min-height: 100vh;

    background:
        linear-gradient(
            135deg,
            #eff6ff,
            #f8fafc,
            #e0f2fe
        );

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 30px;
}

.container {
    width: 100%;
    max-width: 520px;
}

/* =========================
   LOGO
========================= */

.logo {
    text-align: center;
    font-size: 32px;
    font-weight: 800;
    margin-bottom: 25px;
    color: #111827;
}

.logo span {
    color: #1683e8;
}

/* =========================
   CARD
========================= */

.card {
    background: white;

    border-radius: 20px;

    padding: 35px;

    box-shadow:
        0 20px 50px rgba(15, 23, 42, 0.10);

    border: 1px solid #e5e7eb;
}

.card-header {
    text-align: center;
    margin-bottom: 28px;
}

.card-header .icon {
    font-size: 45px;
    margin-bottom: 10px;
}

.card-header h1 {
    font-size: 27px;
    color: #111827;
    margin-bottom: 8px;
}

.card-header p {
    color: #6b7280;
    font-size: 14px;
}

/* =========================
   MESSAGE
========================= */

.message {
    padding: 13px 15px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.5;
}

.message.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.message.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

/* =========================
   FORM
========================= */

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 700;
    color: #374151;
    margin-bottom: 8px;
}

.input-wrapper {
    position: relative;
}

.input-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 17px;
}

.form-group input {
    width: 100%;

    padding: 13px 14px 13px 43px;

    border: 1px solid #d1d5db;

    border-radius: 10px;

    font-size: 15px;

    outline: none;

    transition: 0.2s;
}

.form-group input:focus {
    border-color: #1683e8;

    box-shadow:
        0 0 0 3px rgba(22, 131, 232, 0.10);
}

/* =========================
   BUTTON
========================= */

.register-btn {
    width: 100%;

    border: none;

    background:
        linear-gradient(
            90deg,
            #1683e8,
            #06b6d4
        );

    color: white;

    padding: 14px;

    border-radius: 10px;

    font-size: 16px;

    font-weight: 700;

    cursor: pointer;

    margin-top: 5px;

    transition: 0.2s;
}

.register-btn:hover {
    transform: translateY(-1px);

    box-shadow:
        0 8px 20px rgba(22, 131, 232, 0.20);
}

/* =========================
   FOOTER
========================= */

.footer {
    text-align: center;

    margin-top: 22px;

    color: #6b7280;

    font-size: 14px;
}

.footer a {
    color: #1683e8;

    text-decoration: none;

    font-weight: 700;
}

.footer a:hover {
    text-decoration: underline;
}

/* =========================
   INFO
========================= */

.info {
    margin-top: 20px;

    background: #f0f9ff;

    border: 1px solid #bae6fd;

    color: #075985;

    padding: 13px;

    border-radius: 10px;

    font-size: 13px;

    line-height: 1.5;
}

/* =========================
   MOBILE
========================= */

@media (max-width: 600px) {

    body {
        padding: 15px;
    }

    .card {
        padding: 25px 20px;
    }

    .logo {
        font-size: 28px;
    }

}

</style>

</head>

<body>

<div class="container">

    <!-- LOGO -->

    <div class="logo">
        Learn<span>Hub</span>
    </div>


    <!-- CARD -->

    <div class="card">

        <div class="card-header">

            <div class="icon">
                👨‍🎓
            </div>

            <h1>Student Registration</h1>

            <p>
                Create your LearnHub student account
            </p>

        </div>


        <!-- MESSAGE -->

        <?php if ($message !== ""): ?>

            <div class="message <?php echo $message_type; ?>">

                <?php echo htmlspecialchars($message); ?>

                <?php if ($message_type === "success"): ?>

                    <br><br>

                    <a
                        href="index.php"
                        style="
                            color:#166534;
                            font-weight:700;
                            text-decoration:none;
                        "
                    >
                        → Go to Student Login
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>


        <!-- FORM -->

        <form method="POST">


            <!-- FULL NAME -->

            <div class="form-group">

                <label>
                    Full Name
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        👤
                    </span>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Enter your full name"
                        value="<?php
                            echo htmlspecialchars(
                                $full_name ?? ''
                            );
                        ?>"
                        required
                    >

                </div>

            </div>


            <!-- USERNAME -->

            <div class="form-group">

                <label>
                    Username
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        🪪
                    </span>

                    <input
                        type="text"
                        name="username"
                        placeholder="Create a username"
                        value="<?php
                            echo htmlspecialchars(
                                $username ?? ''
                            );
                        ?>"
                        required
                    >

                </div>

            </div>


            <!-- EMAIL -->

            <div class="form-group">

                <label>
                    Email Address
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        ✉️
                    </span>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?php
                            echo htmlspecialchars(
                                $email ?? ''
                            );
                        ?>"
                        required
                    >

                </div>

            </div>


            <!-- PASSWORD -->

            <div class="form-group">

                <label>
                    Password
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        🔒
                    </span>

                    <input
                        type="password"
                        name="password"
                        placeholder="Create a password"
                        required
                    >

                </div>

            </div>


            <!-- CONFIRM PASSWORD -->

            <div class="form-group">

                <label>
                    Confirm Password
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        🔐
                    </span>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        required
                    >

                </div>

            </div>


            <!-- REGISTER -->

            <button
                type="submit"
                class="register-btn"
            >
                Create Student Account
            </button>

        </form>


        <div class="info">
            💡 After registration, login with your account,
            browse available courses, and enroll in a course.
        </div>


        <div class="footer">

            Already have an account?

            <a href="index.php">
                Login here
            </a>

        </div>

    </div>

</div>

</body>

</html>