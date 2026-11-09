<?php
    $host    = "localhost";
    $user    = "root";
    $pass    = "";
    $db      = "civicare_db";
    $charset = "utf8mb4";

    $dsn = "mysql:host=$host;dbname=$db;charset=$charset";

    $attributes = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    date_default_timezone_set("Asia/Manila");

    try{
        $pdo = new PDO($dsn, $user, $pass, $attributes);
        $pdo->exec("SET time_zone = '+08:00'");
    }catch(PDOException $e){
        error_log("Database connection failed: " . $e->getMessage());
        die("Database connection failed.");
    }

    // No closing PHP tag on purpose. Any blank line after a closing tag
    // would be sent to the browser and break header() redirects and sessions.