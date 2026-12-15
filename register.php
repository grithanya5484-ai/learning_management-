<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

require_once "db.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $role = $_POST["role"] ?? "Student";

    /* Validation */

    if (
        $full_name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {

        $error = "Please fill in all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif (strlen($password) < 6) {

        $error = "Password must contain at least 6 characters.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } elseif (!in_array($role, ["Teacher", "Student"])) {

        $error = "Invalid account type.";

    } else {

        /* Check existing username/email */

        $check = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE username = ? OR email = ?
             LIMIT 1"
        );

        if ($check === false) {

            $error = "Database error: " . $conn->error;

        } else {

            $check->bind_param(
                "ss",
                $username,
                $email
            );

            $check->execute();

            $result = $check->get_result();

            if ($result->num_rows > 0) {

                $error =
                    "Username or email already exists.";

            } else {

                /* Secure password */

                $hashed_password =
                    password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );


                /* Insert user */

                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (username, password, email, full_name, role)
                    VALUES (?, ?, ?, ?, ?)"
                );

                if ($stmt === false) {

                    $error =
                        "Database error: " .
                        $conn->error;

                } else {

                    $stmt->bind_param(
                        "sssss",
                        $username,
                        $hashed_password,
                        $email,
                        $full_name,
                        $role
                    );

                    if ($stmt->execute()) {

                        $success =
                            "Account created successfully! You can now login.";

                    } else {

                        $error =
                            "Registration failed: " .
                            $stmt->error;
                    }

                    $stmt->close();
                }
            }

            $check->close();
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

<title>LearnHub - Create Account</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {

    min-height: 100vh;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eef2ff,
            #f8fafc
        );

    display: flex;

    align-items: center;

    justify-content: center;

    padding: 25px;
}

.container {

    width: 100%;

    max-width: 1050px;

    min-height: 650px;

    background: white;

    border-radius: 25px;

    overflow: hidden;

    display: grid;

    grid-template-columns: 1fr 1fr;

    box-shadow:
        0 25px 70px
        rgba(0,0,0,0.12);
}


/* LEFT */

.left {

    background:
        linear-gradient(
            145deg,
            #111827,
            #1e3a8a,
            #4338ca
        );

    color: white;

    padding: 55px;

    display: flex;

    flex-direction: column;

    justify-content: center;

    position: relative;

    overflow: hidden;
}

.brand-icon {

    width: 58px;

    height: 58px;

    border-radius: 16px;

    background:
        linear-gradient(
            135deg,
            #6366f1,
            #8b5cf6
        );

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 21px;

    font-weight: bold;

    margin-bottom: 20px;
}

.left h1 {

    font-size: 36px;

    margin-bottom: 12px;
}

.left h1 span {

    color: #a5b4fc;
}

.left p {

    color: #dbeafe;

    font-size: 14px;

    line-height: 1.7;

    max-width: 390px;

    margin-bottom: 35px;
}

.features {

    display: flex;

    flex-direction: column;

    gap: 16px;
}

.feature {

    display: flex;

    align-items: center;

    gap: 12px;

    color: #e0e7ff;

    font-size: 14px;
}

.feature-icon {

    width: 35px;

    height: 35px;

    border-radius: 10px;

    background:
        rgba(255,255,255,0.12);

    display: flex;

    align-items: center;

    justify-content: center;
}


/* RIGHT */

.right {

    padding: 45px;

    display: flex;

    flex-direction: column;

    justify-content: center;
}

.right h2 {

    font-size: 29px;

    color: #111827;

    margin-bottom: 7px;
}

.subtitle {

    color: #7c8799;

    font-size: 13px;

    margin-bottom: 24px;
}

.form-group {

    margin-bottom: 16px;
}

.form-group label {

    display: block;

    font-size: 12px;

    font-weight: bold;

    color: #374151;

    margin-bottom: 7px;
}

.input,
select {

    width: 100%;

    height: 46px;

    border: 1px solid #dfe3ea;

    border-radius: 10px;

    padding: 0 13px;

    font-size: 13px;

    outline: none;

    background: white;

    transition: 0.2s;
}

.input:focus,
select:focus {

    border-color: #6366f1;

    box-shadow:
        0 0 0 4px
        rgba(99,102,241,0.1);
}

.register-btn {

    width: 100%;

    height: 50px;

    border: none;

    border-radius: 10px;

    background:
        linear-gradient(
            135deg,
            #6366f1,
            #7c3aed
        );

    color: white;

    font-size: 14px;

    font-weight: bold;

    cursor: pointer;

    margin-top: 5px;

    transition: 0.25s;
}

.register-btn:hover {

    transform: translateY(-2px);

    box-shadow:
        0 10px 25px
        rgba(99,102,241,0.3);
}

.message {

    padding: 11px 13px;

    border-radius: 9px;

    margin-bottom: 18px;

    font-size: 12px;
}

.error {

    background: #fee2e2;

    color: #b91c1c;

    border: 1px solid #fecaca;
}

.success {

    background: #dcfce7;

    color: #15803d;

    border: 1px solid #bbf7d0;
}

.login-text {

    text-align: center;

    margin-top: 20px;

    color: #7c8799;

    font-size: 12px;
}

.login-text a {

    color: #6366f1;

    font-weight: bold;

    text-decoration: none;
}


/* RESPONSIVE */

@media(max-width: 800px) {

    .container {

        grid-template-columns: 1fr;
    }

    .left {

        display: none;
    }

    .right {

        padding: 35px 25px;
    }
}

</style>

</head>

<body>


<div class="container">


    <!-- LEFT SIDE -->

    <div class="left">

        <div class="brand-icon">
            LH
        </div>

        <h1>
            Learn<span>Hub</span>
        </h1>

        <p>
            Your complete learning platform for
            courses, assignments, quizzes,
            progress tracking and certificates.
        </p>


        <div class="features">

            <div class="feature">

                <div class="feature-icon">
                    ✓
                </div>

                Learn from structured courses

            </div>


            <div class="feature">

                <div class="feature-icon">
                    ✓
                </div>

                Track your learning progress

            </div>


            <div class="feature">

                <div class="feature-icon">
                    ✓
                </div>

                Complete assignments and quizzes

            </div>


            <div class="feature">

                <div class="feature-icon">
                    ✓
                </div>

                Earn course certificates

            </div>

        </div>

    </div>


    <!-- RIGHT SIDE -->

    <div class="right">

        <h2>
            Create Account
        </h2>

        <p class="subtitle">
            Join LearnHub and start your learning journey.
        </p>


        <?php if ($error !== ""): ?>

            <div class="message error">

                <?php
                echo htmlspecialchars($error);
                ?>

            </div>

        <?php endif; ?>


        <?php if ($success !== ""): ?>

            <div class="message success">

                <?php
                echo htmlspecialchars($success);
                ?>

            </div>

        <?php endif; ?>


        <form method="POST">


            <div class="form-group">

                <label>
                    Full Name
                </label>

                <input
                    type="text"
                    name="full_name"
                    class="input"
                    placeholder="Enter your full name"
                    required
                >

            </div>


            <div class="form-group">

                <label>
                    Username
                </label>

                <input
                    type="text"
                    name="username"
                    class="input"
                    placeholder="Choose a username"
                    required
                >

            </div>


            <div class="form-group">

                <label>
                    Email Address
                </label>

                <input
                    type="email"
                    name="email"
                    class="input"
                    placeholder="Enter your email"
                    required
                >

            </div>


            <div class="form-group">

                <label>
                    Account Type
                </label>

                <select name="role" required>

                    <option value="Student">
                        Student
                    </option>

                    <option value="Teacher">
                        Teacher
                    </option>

                </select>

            </div>


            <div class="form-group">

                <label>
                    Password
                </label>

                <input
                    type="password"
                    name="password"
                    class="input"
                    placeholder="Minimum 6 characters"
                    minlength="6"
                    required
                >

            </div>


            <div class="form-group">

                <label>
                    Confirm Password
                </label>

                <input
                    type="password"
                    name="confirm_password"
                    class="input"
                    placeholder="Confirm your password"
                    minlength="6"
                    required
                >

            </div>


            <button
                type="submit"
                class="register-btn"
            >
                Create LearnHub Account
            </button>

        </form>


        <div class="login-text">

            Already have an account?

            <a href="index.php">
                Login
            </a>

        </div>

    </div>

</div>


</body>

</html>