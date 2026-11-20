<?php
    //     require_once "dbconn.php";
    //     require_once "civicare_functions.php";

    define("BASE_URL", "/Civicare/");

    // Start the session with safer cookie settings.
    if(session_status() === PHP_SESSION_NONE){
        ini_set("session.use_strict_mode", "1");
        session_name("CIVICARE_SESSION");
        session_set_cookie_params([
            "lifetime" => 0,        // cookie ends when the browser closes
            "path"     => "/",
            "httponly" => true,     // JavaScript cannot read the cookie
            "samesite" => "Lax",    // cookie is not sent by other websites' forms
        ]);
        session_start();
    }

    require_once __DIR__ . "/classes/ActivityLogs.php";
    require_once __DIR__ . "/classes/SystemSettings.php";
    require_once __DIR__ . "/classes/Users.php";
    require_once __DIR__ . "/classes/Auth.php";
    require_once __DIR__ . "/classes/Complaints.php";
    require_once __DIR__ . "/classes/Feedback.php";
    require_once __DIR__ . "/classes/MemberAccounts.php";
