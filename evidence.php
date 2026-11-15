<?php
    // Shows one uploaded photo. The uploads folder cannot be opened
    // directly in the browser, so every photo passes through this
    // file, which checks who is asking first.
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_login();

    $complaints = new Complaints($pdo);
    $user = $auth->user();

    $id = $_GET["id"] ?? "";

    if(!filter_var($id, FILTER_VALIDATE_INT)){
        echo "Invalid photo ID.";
        exit();
    }

    try{
        $rows = $complaints->show_evidence_file($id);
    }catch(PDOException $e){
        error_log("Evidence error: " . $e->getMessage());
        echo "Unable to load the photo.";
        exit();
    }

    if(count($rows) === 0){
        echo "Photo not found.";
        exit();
    }

    // A citizen can only see photos of their own complaints.
    // Staff can only see photos of complaints they are allowed to open.
    if($user["role"] === "citizen"){
        if($rows[0]["citizen_id"] != $user["id"]){
            echo "You are not allowed to view this photo.";
            exit();
        }
    }else{
        if(!$complaints->can_view_complaint($rows[0]["department_id"], $rows[0]["assigned_personnel_id"], $user["role"], $user["id"], $user["department_id"])){
            echo "You are not allowed to view this photo.";
            exit();
        }
    }

    $path = "uploads/evidence/" . $rows[0]["stored_name"];

    if(!is_file($path)){
        echo "Photo not found.";
        exit();
    }

    header("Content-Type: " . $rows[0]["mime_type"]);
    header("Content-Length: " . filesize($path));
    readfile($path);
    exit();
