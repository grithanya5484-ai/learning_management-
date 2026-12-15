<?php
session_start();

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Logged Out - LearnHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;

    display: flex;
    align-items: center;
    justify-content: center;

    font-family: Arial, Helvetica, sans-serif;

    background:
        linear-gradient(
            135deg,
            #eef2ff,
            #f8fafc,
            #e0e7ff
        );
}

.logout-box {
    width: 430px;
    max-width: 90%;

    background: white;

    padding: 45px 35px;

    border-radius: 24px;

    text-align: center;

    box-shadow:
        0 20px 50px rgba(0,0,0,0.12);
}

.icon {
    width: 85px;
    height: 85px;

    margin: 0 auto 22px;

    border-radius: 50%;

    background: #eef2ff;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 40px;
}

h1 {
    color: #111827;

    font-size: 28px;

    margin-bottom: 10px;
}

p {
    color: #6b7280;

    line-height: 1.6;

    margin-bottom: 25px;
}

.brand {
    color: #6366f1;

    font-weight: bold;
}

.btn {
    display: inline-block;

    padding: 13px 25px;

    border-radius: 10px;

    background: #6366f1;

    color: white;

    text-decoration: none;

    font-weight: bold;

    transition: 0.2s;
}

.btn:hover {
    background: #4f46e5;

    transform: translateY(-2px);
}

.small {
    margin-top: 20px;

    font-size: 12px;

    color: #9ca3af;
}

</style>

</head>

<body>

<div class="logout-box">

    <div class="icon">
        👋
    </div>

    <h1>
        You're Logged Out
    </h1>

    <p>
        You have successfully logged out of
        <span class="brand">LearnHub</span>.
        <br>
        Thank you for learning with us!
    </p>

    <a href="index.php" class="btn">
        🔐 Login Again
    </a>

    <div class="small">
        Learn • Grow • Succeed
    </div>

</div>

</body>

</html>