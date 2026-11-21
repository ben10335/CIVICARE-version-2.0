
<?php

    define("BASE_URL", "/Civicare/");

    // Start the session with safer cookie settings.
    if(session_status() === PHP_SESSION_NONE){
        ini_set("session.use_strict_mode", "1");
        session_name("CIVICARE_SESSION");

        session_set_cookie_params([
            "lifetime" => 0,
            "path"     => "/",
            "httponly" => true,
            "samesite" => "Lax",
        ]);

        session_start();
    }

    require_once __DIR__ . "/classes/ActivityLogs.php";
    require_once __DIR__ . "/classes/SystemSettings.php";
    require_once __DIR__ . "/classes/Users.php";
    require_once __DIR__ . "/classes/Auth.php";
    require_once __DIR__ . "/classes/Complaints.php";
    require_once __DIR__ . "/classes/MemberAccounts.php";

    // Safely display values in HTML.
    function m1h($value){
        return htmlspecialchars(
            (string) ($value ?? ""),
            ENT_QUOTES,
            "UTF-8"
        );
    }

    // Handle account management errors.
    function m1_error(Throwable $e){

        if($e instanceof InvalidArgumentException){
            return $e->getMessage();
        }

        if($e instanceof PDOException && $e->getCode() === "23000"){
            return "That email or department name already exists, or the record is in use.";
        }

        error_log("Member 1 error: " . $e->getMessage());

        return "Unable to save changes. Please try again.";
    }
