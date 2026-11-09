<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);


    if(isset($_POST["logout"])){
        $auth->check_csrf();
        $auth->logout();

        header("Location: " . BASE_URL . "login.php?msg=logged_out");
        exit();
    }

    header("Location: " . BASE_URL . "index.php");
    exit();
