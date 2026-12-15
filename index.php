<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {

        $error = "Please enter username and password.";

    } else {

        $sql = "SELECT user_id, username, password, email, full_name, role, status
                FROM users
                WHERE username = ?
                LIMIT 1";

        $stmt = $conn->prepare($sql);

        if ($stmt === false) {

            $error = "Database query error: " . $conn->error;

        } else {

            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result->num_rows === 1) {

                $user = $result->fetch_assoc();

                if ($user["status"] !== "Active") {

                    $error = "Your account is inactive. Please contact the administrator.";

                } elseif (password_verify($password, $user["password"])) {

                    // Store login information in session
                    $_SESSION["user_id"] = $user["user_id"];
                    $_SESSION["username"] = $user["username"];
                    $_SESSION["full_name"] = $user["full_name"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = $user["role"];

                    // Redirect according to role
                    if ($user["role"] === "Admin") {

                        header("Location: admin_dashboard.php");
                        exit;

                    } elseif ($user["role"] === "Teacher") {

                        header("Location: teacher_dashboard.php");
                        exit;

                    } elseif ($user["role"] === "Student") {

                        header("Location: student_dashboard.php");
                        exit;

                    } else {

                        $error = "Invalid user role.";
                    }

                } else {

                    $error = "Invalid username or password.";
                }

            } else {

                $error = "Invalid username or password.";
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

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - LearnHub</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
        }

        body {
            min-height: 100vh;
            background: #f4f7fb;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .container {
            width: 900px;
            max-width: 95%;
            min-height: 550px;
            background: white;
            border-radius: 20px;
            overflow: hidden;
            display: flex;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.12);
        }

        /* LEFT SIDE */

        .left-panel {
            width: 50%;
            background: linear-gradient(135deg, #172554, #4f46e5);
            color: white;
            padding: 60px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .logo {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 25px;
        }

        .logo span {
            color: #a5b4fc;
        }

        .left-panel h1 {
            font-size: 40px;
            line-height: 1.2;
            margin-bottom: 20px;
        }

        .left-panel p {
            color: #dbeafe;
            font-size: 16px;
            line-height: 1.7;
            margin-bottom: 30px;
        }

        .feature {
            display: flex;
            align-items: center;
            margin: 15px 0;
            font-size: 15px;
        }

        .feature-icon {
            width: 35px;
            height: 35px;
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
        }

        /* RIGHT SIDE */

        .right-panel {
            width: 50%;
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .right-panel h2 {
            font-size: 30px;
            color: #172554;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: bold;
            color: #334155;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 15px;
            outline: none;
            transition: 0.3s;
        }

        .form-group input:focus {
            border-color: #4f46e5;
            box-shadow: 0 0 0 3px rgba(79,70,229,0.1);
        }

        .login-btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #4f46e5, #6366f1);
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
            transition: 0.3s;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(79,70,229,0.3);
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .register-link {
            text-align: center;
            margin-top: 25px;
            color: #64748b;
        }

        .register-link a {
            color: #4f46e5;
            font-weight: bold;
            text-decoration: none;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        .demo-info {
            margin-top: 20px;
            padding: 12px;
            background: #f8fafc;
            border-radius: 8px;
            font-size: 13px;
            color: #64748b;
            text-align: center;
        }

        /* MOBILE */

        @media (max-width: 750px) {

            .container {
                flex-direction: column;
            }

            .left-panel,
            .right-panel {
                width: 100%;
            }

            .left-panel {
                padding: 40px 30px;
            }

            .left-panel h1 {
                font-size: 30px;
            }

            .right-panel {
                padding: 40px 30px;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <!-- LEFT PANEL -->

    <div class="left-panel">

        <div class="logo">
            Learn<span>Hub</span>
        </div>

        <h1>
            Learn. Grow.<br>
            Succeed.
        </h1>

        <p>
            Your complete learning management platform
            for courses, assignments, quizzes and certificates.
        </p>

        <div class="feature">
            <div class="feature-icon">📚</div>
            <span>Access your courses easily</span>
        </div>

        <div class="feature">
            <div class="feature-icon">📝</div>
            <span>Complete assignments and quizzes</span>
        </div>

        <div class="feature">
            <div class="feature-icon">🏆</div>
            <span>Earn certificates and track progress</span>
        </div>

    </div>


    <!-- RIGHT PANEL -->

    <div class="right-panel">

        <h2>Welcome Back 👋</h2>

        <p class="subtitle">
            Login to continue your learning journey.
        </p>

        <?php if ($error !== ""): ?>

            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <div class="form-group">

                <label for="username">
                    Username
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    required
                    autocomplete="username"
                >

            </div>


            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                >

            </div>


            <button type="submit" class="login-btn">
                Login
            </button>

        </form>


        <div class="register-link">

            Don't have an account?

            <a href="register.php">
                Create Account
            </a>

        </div>


        <div class="demo-info">

            Register as a <strong>Student</strong> or
            <strong>Teacher</strong> to get started.

        </div>

    </div>

</div>

</body>

</html>