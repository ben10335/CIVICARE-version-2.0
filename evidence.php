<?php
    // Shows one uploaded photo. The uploads folder cannot be opened
    // directly in the browser, so every photo passes through this
    // file, which checks who is asking first.
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_login();

    $complaints = new Complaints($pdo);
    $policy = new RolePolicy($pdo);
    $user = $auth->user();

    // Photos belong to the complaint, so whoever may not open the
    // complaint may not open its photos either. This is checked before
    // the file name is even looked up.
    if($user["role"] !== "citizen" && !$policy->can_view_evidence($user["role"])){
        (new ActivityLogs($pdo))->insert_data($user["id"], "access_denied", "complaint_evidence", null, "Not allowed: evidence.php");
        http_response_code(403);
        echo "You are not allowed to view this photo.";
        exit();
    }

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
        http_response_code(404);
        echo "Photo not found. The original upload may be missing.";
        exit();
    }

    // A citizen can only see photos of their own complaints.
    if($user["role"] === "citizen" && $rows[0]["citizen_id"] != $user["id"]){
        http_response_code(403);
        echo "You are not allowed to view this photo.";
        exit();
    }

    // Use the same complaint visibility rules as the complaint detail page.
    if($user["role"] !== "citizen"){
        $details = $complaints->show_complaint($rows[0]["complaint_id"]);
        if(!$details){
            http_response_code(404);
            exit();
        }
        $rows[0]["forwarded_at"] = $details[0]["forwarded_at"];
        $rows[0]["complaint_status"] = $details[0]["status"];
    }

    // Staff can only see photos of complaints they are allowed to open.
    if($user["role"] !== "citizen" && !$complaints->can_view_complaint($rows[0]["department_id"], $rows[0]["assigned_personnel_id"], $user["role"], $user["id"], $user["department_id"], $rows[0]["forwarded_at"], $rows[0]["complaint_status"])){
        http_response_code(403);
        echo "You are not allowed to view this photo.";
        exit();
    }

    $path = __DIR__ . "/uploads/evidence/" . basename($rows[0]["stored_name"]);

    if(!is_file($path)){
        http_response_code(404);
        echo "Photo not found. The original upload may be missing.";
        exit();
    }

    // Clear anything a stray space in an included file may have printed,
    // or the photo bytes come out broken in the browser.
    while(ob_get_level() > 0){
        ob_end_clean();
    }

    header("Cache-Control: private, no-store");
    header("X-Content-Type-Options: nosniff");
    header("Content-Type: " . $rows[0]["mime_type"]);
    header("Content-Length: " . filesize($path));
    readfile($path);
    exit();
