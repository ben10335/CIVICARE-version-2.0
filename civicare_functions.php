<?php

    define("BASE_URL", "/Civicare/");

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
    require_once __DIR__ . "/classes/RolePolicy.php";
    require_once __DIR__ . "/classes/Complaints.php";
    require_once __DIR__ . "/classes/Census.php";
    require_once __DIR__ . "/classes/Feedback.php";
    require_once __DIR__ . "/classes/MemberAccounts.php";

    function m1h($value){
        return htmlspecialchars(
            (string) ($value ?? ""),
            ENT_QUOTES,
            "UTF-8"
        );
    }

    function m1_error(Throwable $e){

        if($e instanceof InvalidArgumentException){
            return $e->getMessage();
        }

        if($e instanceof PDOException && $e->getCode() === "23000"){
            return "That email or committee name already exists, or the record is in use.";
        }

        error_log("Account error: " . $e->getMessage());

        return "Unable to save changes. Please try again.";
    }