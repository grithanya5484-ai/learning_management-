<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = "127.0.0.1";
$port = 3307;
$user = "root";
$password = "";
$database = "learning_management";

try {

    $conn = new mysqli(
        $host,
        $user,
        $password,
        $database,
        $port
    );

    $conn->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {

    die("
        <div style='
            font-family:Arial;
            padding:30px;
            background:#fee2e2;
            color:#991b1b;
            margin:30px;
            border-radius:10px;
        '>

            <h2>Database Connection Error</h2>

            <p>
                " . htmlspecialchars($e->getMessage()) . "
            </p>

            <p>
                Please check that MariaDB is running on port 3307.
            </p>

        </div>
    ");

}

?>