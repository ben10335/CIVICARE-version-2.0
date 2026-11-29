<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $query = "";

    if(isset($_GET["msg"]) && is_string($_GET["msg"])){
        $query = "?msg=" . urlencode($_GET["msg"]);
    }

    header("Location: " . BASE_URL . "index.php" . $query);
    exit();