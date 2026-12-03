<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    require_once "../classes/ComplaintProcessing.php";

    $complaints = new Complaints($pdo);
    $processing = new ComplaintProcessing($pdo);
    $settings = new SystemSettings($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // One complaint shows the resident's name, contact number, exact
    // place, description, and photos. That is the private part of the
    // system, so the System Administrator is refused here, before the
    // complaint is even read from the database.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_view_complaint_records($user["role"])){
        $policy->block($user["id"], "staff/view_complaint.php");
    }

    $priorities = ["Low", "Medium", "High", "Urgent"];

    $closed_statuses = ["Resolved", "Rejected"];

    $id = $_GET["id"] ?? "";

    if(!filter_var($id, FILTER_VALIDATE_INT)){
        header("Location: complaints.php?msg=not_found");
        exit();
    }

    try{
        $rows = $complaints->show_complaint($id);
    }catch(PDOException $e){
        error_log("Complaint view error: " . $e->getMessage());
        $rows = [];
    }

    // The last two arguments are what lets the Punong Barangay in: a
    // complaint the Secretary forwarded, or one the committee has
    // finished. Every other role ignores them.
    if(count($rows) === 0 || !$complaints->can_view_complaint($rows[0]["department_id"], $rows[0]["assigned_personnel_id"], $user["role"], $user["id"], $user["department_id"], $rows[0]["forwarded_at"], $rows[0]["status"])){
        header("Location: complaints.php?msg=not_found");
        exit();
    }

    $complaint = $rows[0];

    if($_SERVER["REQUEST_METHOD"] === "POST" && in_array($complaint["status"], $closed_statuses, true)){
        http_response_code(403);
        exit("This complaint is closed and cannot be modified.");
    }

    $allowed_statuses = $processing->allowed_statuses($user["role"]);
    if($user["role"] === "secretary" && $complaint["status"] !== "Action Taken"){
        $allowed_statuses = array_values(array_diff($allowed_statuses, ["Resolved"]));
    }

    $can_assign_department = ($user["role"] === "secretary" && !in_array($complaint["status"], $closed_statuses));

    if($_SERVER["REQUEST_METHOD"] === "GET" && ($_GET["form"] ?? "") === "assign_committee"){
        if(!$can_assign_department){
            http_response_code(403);
            exit();
        }

        try{
            $departments = $complaints->show_active_departments();
        }catch(PDOException $e){
            error_log("Committee form error: " . $e->getMessage());
            http_response_code(503);
            exit();
        }

        header("Cache-Control: no-store");
        $assignment_in_dialog = true;
        require "../includes/assign_committee_form.php";
        exit();
    }

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && !in_array($complaint["status"], $closed_statuses);

    // The Punong Barangay closes complaints, and that has to work on
    // one the Secretary passed up before any committee was chosen.
    // Requiring a committee there would leave the complaint stuck.
    if($user["role"] === "kapitan"){
        $can_record = count($allowed_statuses) > 0
            && !in_array($complaint["status"], $closed_statuses);
    }

    // Passing a complaint up. One already closed has nothing left to
    // sign off, so the form is not offered on it.
    $can_forward = $policy->can_forward_to_kapitan($user["role"])
        && !in_array($complaint["status"], $closed_statuses);

    $is_forwarded = ($complaint["forwarded_at"] !== null);

    // -----------------------------------------------------------------
    // BEFORE AND AFTER PHOTOS OF THE WORK
    //
    // The Committee Head the complaint is with can show what the place looked like
    // before the work and what it looks like after. The photos go to
    // the same table and the same folder as the resident's, told apart
    // by photo_stage, so evidence.php serves them under the rules it
    // already has.
    // -----------------------------------------------------------------
    $settings = new SystemSettings($pdo);

    $photo_types = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
    ];

    $max_mb = $settings->get("max_evidence_size_mb", "8");
    $max_files = $settings->get("max_evidence_files", "5");
    $max_size = $max_mb * 1024 * 1024;

    $can_add_photos = $complaints->can_add_work_photo($user["role"], $user["id"], $user["department_id"],
                                                      $complaint["department_id"], $complaint["assigned_personnel_id"],
                                                      $complaint["status"]);

    if(isset($_POST["add_work_photos"])){
        $auth->check_csrf();

        $photo_stage = trim($_POST["photo_stage"] ?? "");

        $photos = [];

        if(isset($_FILES["work_photos"]) && is_array($_FILES["work_photos"]["name"])){
            foreach($_FILES["work_photos"]["name"] as $one_index => $one_name){
                if($_FILES["work_photos"]["error"][$one_index] !== UPLOAD_ERR_NO_FILE){
                    $photos[] = [
                        "name"     => $_FILES["work_photos"]["name"][$one_index],
                        "tmp_name" => $_FILES["work_photos"]["tmp_name"][$one_index],
                        "error"    => $_FILES["work_photos"]["error"][$one_index],
                        "size"     => $_FILES["work_photos"]["size"][$one_index],
                    ];
                }
            }
        }

        $photo_error = "";

        if(count($photos) > $max_files){
            $photo_error = "Please choose " . $max_files . " photos or fewer.";
        }

        foreach($photos as $photo){
            if($photo["error"] !== UPLOAD_ERR_OK){
                $photo_error = "A photo could not be uploaded. It may be too large.";
            }elseif($photo["size"] > $max_size){
                $photo_error = "Each photo must be " . $max_mb . " MB or smaller.";
            }else{
                $info = getimagesize($photo["tmp_name"]);

                if($info === false || !isset($photo_types[$info["mime"]])){
                    $photo_error = "Photos must be JPG, PNG, or WEBP images.";
                }
            }
        }

        if(!$can_add_photos){
            $message = "Only the committee handling this complaint can add photos of the work.";
        }elseif($photo_stage !== "Before" && $photo_stage !== "After"){
            $message = "Please say whether the photos are from before or after the work.";
        }elseif(count($photos) === 0){
            $message = "Please choose at least one photo.";
        }elseif($photo_error !== ""){
            $message = $photo_error;
        }else{
            try{
                $saved = 0;

                foreach($photos as $photo){
                    $info = getimagesize($photo["tmp_name"]);
                    $mime_type = $info["mime"];
                    $stored_name = bin2hex(random_bytes(16)) . "." . $photo_types[$mime_type];
                    $original_name = mb_substr(basename($photo["name"]), 0, 255);

                    if(move_uploaded_file($photo["tmp_name"], "../uploads/evidence/" . $stored_name)){
                        $complaints->insert_work_photo($id, $user["id"], $photo_stage, $stored_name,
                                                       $original_name, $mime_type, $photo["size"]);
                        $saved = $saved + 1;
                    }
                }

                if($saved === 0){ throw new PDOException("No work photos saved."); }
                $logs = new ActivityLogs($pdo);
                $logs->insert_data($user["id"], "work_photo_added", "complaints", $id,
                                   $saved . " " . strtolower($photo_stage) . " photo(s) added");

                header("Location: view_complaint.php?id=" . $id . "&msg=photos_added#work-photos");
                exit();
            }catch(PDOException $e){
                error_log("Work photo error: " . $e->getMessage());
                $message = "The photos could not be saved. Please try again.";
            }
        }
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "photos_added"){
        $work_photo_notice = "The photos were added successfully.";
    }

    $before_photos = [];
    $after_photos = [];

    try{
        $before_photos = $complaints->show_work_photos($id, "Before");
        $after_photos = $complaints->show_work_photos($id, "After");
    }catch(PDOException $e){
        error_log("Work photo list error: " . $e->getMessage());
    }

    // -----------------------------------------------------------------
    // PASSING A COMPLAINT UP TO THE PUNONG BARANGAY
    //
    // A form of its own, so it can never be sent by accident together
    // with an assignment or a stage change. Nothing about the complaint
    // changes: it keeps its status, it keeps its committee, and it
    // stays on the Secretary's own list. All that is written is who
    // passed it up, when, and why.
    // -----------------------------------------------------------------
    if(isset($_POST["forward_complaint"])){
        $auth->check_csrf();

        $forward_note = trim($_POST["forward_note"] ?? "");

        if(!$can_forward){
            $message = "You are not allowed to pass this complaint up.";
        }elseif($forward_note === ""){
            $message = "Please write why the Punong Barangay should see this.";
        }elseif(mb_strlen($forward_note) > 255){
            $message = "Your reason must be 255 characters or fewer.";
        }else{
            try{
                $complaints->forward_to_kapitan($forward_note, $user["id"], $id);

                $logs->insert_data($user["id"], "complaint_forwarded", "complaints", $id,
                    "Passed up to the Punong Barangay");

                header("Location: complaints.php?msg=forwarded");
                exit();

            }catch(PDOException $e){
                error_log("Forward error: " . $e->getMessage());
                $message = "Unable to pass this complaint up. Please try again.";
            }
        }
    }

    if(isset($_POST["withdraw_forward"])){
        $auth->check_csrf();

        if(!$policy->can_forward_to_kapitan($user["role"])){
            $message = "You are not allowed to do that.";
        }else{
            try{
                $complaints->withdraw_forward($id);

                $logs->insert_data($user["id"], "complaint_forward_withdrawn", "complaints", $id,
                    "Taken back off the Punong Barangay's desk");

                header("Location: complaints.php?msg=withdrawn");
                exit();

            }catch(PDOException $e){
                error_log("Withdraw forward error: " . $e->getMessage());
                $message = "Unable to take this complaint back. Please try again.";
            }
        }
    }

    $resolution_evidence = ["Before" => false, "After" => false];
    try{ $resolution_evidence = $processing->resolution_evidence($id); }
    catch(PDOException $e){ error_log("Resolution evidence: " . $e->getMessage()); }
    $resolution_ready = $resolution_evidence["Before"] && $resolution_evidence["After"];

    if(isset($_POST["save_complaint"])){
        $auth->check_csrf();

        $department_id  = trim($_POST["department_id"] ?? "");
        $priority       = trim($_POST["priority"] ?? "");
        $remarks        = trim($_POST["remarks"] ?? "");
        $new_status     = trim($_POST["new_status"] ?? "");
        if(($_POST["save_complaint"] ?? "") === "resolve"){ $new_status = "Resolved"; }
        if(($_POST["save_complaint"] ?? "") === "return_committee"){
            if($user["role"] !== "secretary" || $complaint["status"] !== "Action Taken" || !$can_record){
                http_response_code(403); exit("Return to Committee is not allowed.");
            }
            $new_status = "Under Investigation";
        }
        $public_remarks = trim($_POST["public_remarks"] ?? "");
        $internal_notes = trim($_POST["internal_notes"] ?? "");

        // The Barangay Secretary has two forms: Assign a committee at the
        // top, and the stage further down. Only the first one sends
        // assign_committee, so saving a stage never re-assigns.
        $assigning_department = $can_assign_department && isset($_POST["assign_committee"]);

        if($assigning_department && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a committee.";
        }elseif($assigning_department && !in_array($priority, $priorities)){
            $message = "Please choose a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "The note must be 255 characters or fewer.";
        }elseif($new_status !== "" && !in_array($new_status, $allowed_statuses, true)){
            $message = "Please choose a stage you are allowed to set.";
        }elseif($new_status !== "" && !$can_record){
            $message = "This complaint needs a committee before its stage can be changed.";
        }elseif($new_status === "Resolved" && !$resolution_ready){
            $message = "Upload at least one Before and one After photo before resolving.";
        }elseif($new_status !== "" && $public_remarks === ""){
            $message = "Please write what the resident should be told.";
        }elseif(mb_strlen($public_remarks) > 1000 || mb_strlen($internal_notes) > 1000){
            $message = "Your wording is too long.";
        }elseif(!$assigning_department && $new_status === ""){
            $message = "There is nothing to save. Choose a stage to record.";
        }else{
            try{
                $saved = [];

                if($assigning_department){
                    $department = $complaints->show_department($department_id);

                    if(count($department) === 0 || $department[0]["is_active"] != 1){
                        throw new InvalidArgumentException("Please choose an active committee.");
                    }

                    $days = $settings->get("deadline_days_" . strtolower($priority), "7");
                    $deadline_at = date("Y-m-d H:i:s", strtotime("+" . $days . " days"));

                    $complaints->assign_department($department_id, $priority, $deadline_at,
                        $remarks === "" ? null : $remarks, $user["id"], $id);

                    $logs->insert_data($user["id"], "complaint_department_assigned", "complaints", $id,
                        "Assigned to " . $department[0]["name"]);

                    $saved[] = "assigned to " . $department[0]["name"];
                }

                if($new_status !== ""){
                    $processing->update_status(
                        $id,
                        $complaint["status"],
                        $new_status,
                        $public_remarks,
                        $internal_notes === "" ? null : $internal_notes,
                        $user["id"]
                    );

                    $logs->insert_data($user["id"], "complaint_status_changed", "complaints", $id,
                        $complaint["status"] . " to " . $new_status);

                    if($new_status === $complaint["status"]){
                        $saved[] = "a note was added";
                    }else{
                        $saved[] = "now " . $new_status;
                    }
                }

                if($assigning_department){
                    $_SESSION["committee_assignment_notice"] = "Complaint successfully assigned to " . $department[0]["name"] . ".";
                    header("Location: complaints.php?msg=assigned");
                }else{
                    header("Location: complaints.php?msg=saved");
                }
                exit();

            }catch(InvalidArgumentException $e){
                $message = $e->getMessage();
            }catch(PDOException $e){
                error_log("Complaint save error: " . $e->getMessage());
                $message = "Unable to save. Please try again.";
            }
        }
    }

    $photos = [];
    $assignments = [];
    $departments = [];
    $history = [];

    try{
        $rows = $complaints->show_complaint($id);
        $complaint = $rows[0];

        $photos = $complaints->show_evidence($id);
        $assignments = $complaints->show_assignments($id);
        $history = $processing->show_staff_history($id);

        if($user["role"] === "secretary"){
            $departments = $complaints->show_active_departments();
        }
    }catch(PDOException $e){
        error_log("Complaint view error: " . $e->getMessage());
        $message = "Unable to load the complaint.";
    }

    $is_closed = in_array($complaint["status"], $closed_statuses);
    $now = date("Y-m-d H:i:s");

    $is_overdue = false;

    if($complaint["deadline_at"] !== null && $complaint["deadline_at"] < $now && !$is_closed){
        $is_overdue = true;
    }

    $status_class = str_replace(" ", "-", strtolower($complaint["status"]));

    $status_text = $complaint["status"];

    if($complaint["status"] === "Rejected"){
        $status_text = "Rejected / Invalid";
    }

    $next_step = "";
    $next_step_type = "info";

    if($is_closed){
        $next_step = "This complaint is closed and read-only. Its details, evidence and history remain available.";
    }elseif($complaint["department_id"] === null){
        if($user["role"] === "secretary"){
            $next_step = "Next step: choose a committee and a priority level in the form below.";
            $next_step_type = "warning";
        }else{
            $next_step = "Waiting for the Barangay Secretary to assign a committee.";
        }
    }elseif($user["role"] === "dept_head"){
        $next_step = "Next step: record the work below. After Action Taken, the Punong Barangay can review and resolve it.";
        $next_step_type = "warning";
    }else{
        $next_step = "Assigned to " . $complaint["department_name"] . ".";
        $next_step_type = "success";
    }

    $can_assign_department = ($user["role"] === "secretary" && !$is_closed);

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && !$is_closed;

    // Same two rules as above, worked out again against $is_closed.
    if($user["role"] === "kapitan"){
        $can_record = count($allowed_statuses) > 0 && !$is_closed;
    }

    $can_forward = $policy->can_forward_to_kapitan($user["role"]) && !$is_closed;

    $has_anything_to_do = $can_assign_department || $can_record || $can_forward;

    $page_title = "Complaint " . $complaint["reference_no"];
    require_once "../includes/header.php";
?>

    <a class="back-link" href="complaints.php">&larr; Back to Complaints</a>

    <div class="page-intro cv-heading">
        <div class="cv-heading-copy">
            <h1><?php echo htmlspecialchars($complaint["subject"]);?></h1>
            <p class="cv-heading-reference">Reference No. <?php echo htmlspecialchars($complaint["reference_no"]);?></p>
        </div>
        <div class="cv-heading-status">
            <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>

            <?php
                if($is_overdue){
            ?>
                <span class="status overdue">Overdue</span>
            <?php
                }
            ?>
        </div>
    </div>

    <div class="alert alert-<?php echo htmlspecialchars($next_step_type);?>">
        <?php echo htmlspecialchars($next_step);?>
    </div>

    <?php if($user["role"] === "secretary" && $can_record && !$is_closed && $complaint["status"] === "Action Taken"): ?>
    <div class="alert alert-success" style="display:block;">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
            <div style="flex:1 1 280px; min-width:0;">
                <strong style="display:block; margin-bottom:4px;">Ready for resolution review.</strong>
                <p style="margin:0;">Review the complaint and evidence before closing.</p>
            </div>
            <a href="#update-fold" class="btn btn-primary" style="width:auto !important; flex:0 0 auto; max-width:100%; white-space:normal;" onclick="document.getElementById('update-fold').open=true;">Review and resolve</a>
        </div>
    </div>
    <?php endif; ?>
    <div class="cv-layout">

        <?php
            // Giving the complaint its committee is the LGU
            // Administrator's main job here, so it has its own short
            // form at the top of the page, open from the start.
            if($can_assign_department){
        ?>
            <?php require "../includes/assign_committee_form.php"; ?>
        <?php
            }
        ?>

        <?php
            // Passing the complaint up. Kept apart from the committee
            // form above on purpose: this one changes nothing about the
            // complaint, and the two must never be sent together.
            if($can_forward){
        ?>
            <section class="card assign-card">

                <h2><?php echo $is_forwarded ? "With the Punong Barangay" : "Pass up to the Punong Barangay";?></h2>

                <?php
                    if($is_forwarded){
                ?>
                    <p class="muted">
                        Passed up on
                        <?php echo htmlspecialchars(date("j M Y, g:i a", strtotime($complaint["forwarded_at"])));?>.
                        It is still yours to follow, and it stays on your list.
                    </p>

                    <div class="details">
                        <small>Reason given</small>
                        <b><?php echo htmlspecialchars($complaint["forward_note"]);?></b>
                    </div>

                    <form method="POST">

                        <?php echo $auth->csrf_field();?>

                        <div class="button-row">
                            <button name="withdraw_forward" class="btn btn-light"
                                    data-confirm="Take this back off the Punong Barangay's desk?"
                                    data-confirm-note="The complaint itself does not change. It only stops showing on the Punong Barangay's list."
                                    data-confirm-yes="Yes, take it back"
                                    data-confirm-no="Leave it there">Take it back</button>
                        </div>

                    </form>
                <?php
                    }else{
                ?>
                    <p class="muted">
                        For a complaint the Punong Barangay should decide on.
                        Nothing about the complaint changes, and it stays on
                        your own list.
                    </p>

                    <form method="POST">

                        <?php echo $auth->csrf_field();?>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="forward_note">Why should the Punong Barangay see this?</label>
                                <div class="req-field">
                                    <input type="text" id="forward_note" name="forward_note" maxlength="255" required>
                                    <span class="req">*</span>
                                </div>
                                <span class="form-hint">One line. The Punong Barangay reads this first.</span>
                            </div>
                        </div>

                        <div class="button-row">
                            <button name="forward_complaint" class="btn btn-primary"
                                    data-confirm="Pass this complaint up to the Punong Barangay?"
                                    data-confirm-note="It will appear on the Punong Barangay's list. It stays on yours too."
                                    data-confirm-yes="Yes, pass it up">Pass it up</button>
                        </div>

                    </form>
                <?php
                    }
                ?>

            </section>
        <?php
            }
        ?>

        <?php
            // What the Punong Barangay sees instead: the reason the
            // Secretary gave, before anything else on the page.
            if($user["role"] === "kapitan" && $is_forwarded){
        ?>
            <section class="card assign-card">

                <h2>Passed up to you</h2>

                <div class="details">
                    <small>Reason given by the Barangay Secretary</small>
                    <b><?php echo htmlspecialchars($complaint["forward_note"]);?></b>
                </div>

                <p class="muted">
                    <?php echo htmlspecialchars(date("j M Y, g:i a", strtotime($complaint["forwarded_at"])));?>
                </p>

            </section>
        <?php
            }
        ?>

        <div class="cv-main">

            <?php
                if($can_record){
            ?>
                <section class="card update-card">

                    <!-- The form is folded away by default so the thing
                         being decided about - what the resident actually
                         reported - is what the page shows first. The
                         summary is the button that opens it.

                         The Punong Barangay is the exception. Signing a
                         complaint off is the whole reason that role
                         opens this page, so hiding the one button
                         behind a fold means looking at the page and
                         concluding there is no way to resolve anything. -->
                    <details class="side-fold update-fold" id="update-fold" <?php if($user["role"] === "kapitan" || ($user["role"] === "secretary" && $can_record && in_array("Resolved", $allowed_statuses, true))){ echo "open"; } ?>>

                        <summary>
                            <h2><?php echo $user["role"] === "kapitan" ? "Sign this complaint off" : "Update this complaint";?></h2>
                            <span class="cmp-chevron" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                            </span>
                        </summary>

                    <?php
                        if($user["role"] === "dept_head"){
                    ?>
                        <p class="muted">Record what stage the complaint is at and what has been done.</p>
                    <?php
                        }elseif($user["role"] === "kapitan"){
                    ?>
                        <p class="muted">Mark it Resolved once the work is done, or Rejected if it is not a barangay matter. The Secretary can also resolve completed work.</p>
                    <?php
                        }
                    ?>

                    <form method="POST" class="row-form">

                        <?php echo $auth->csrf_field();?>

                        <?php
                            if($can_record){
                        ?>
                            <div class="form-row cols-2">

                                <?php
                                    // The Punong Barangay has exactly two
                                    // things to say about a complaint:
                                    // it is done, or it is not ours. A
                                    // dropdown for two answers hides the
                                    // one action the role exists for, so
                                    // that choice is made with the
                                    // buttons at the bottom instead and
                                    // this box is skipped entirely.
                                    if($user["role"] !== "kapitan"){
                                ?>
                                    <div class="form-group">
                                        <label for="new_status">What stage is it at now?</label>
                                        <select id="new_status" name="new_status">
                                            <option value="">Leave it as it is</option>
                                            <?php
                                                foreach($allowed_statuses as $stage){
                                                    if($stage === "Resolved" && $user["role"] === "secretary"){ continue; }
                                            ?>
                                                <option value="<?php echo htmlspecialchars($stage);?>">
                                                    <?php
                                                        echo htmlspecialchars($stage);

                                                        if($stage === $complaint["status"]){
                                                            echo " (adds a note)";
                                                        }
                                                    ?>
                                                </option>
                                            <?php
                                                }
                                            ?>
                                        </select>
                                    </div>
                                <?php
                                    }
                                ?>

                                <div class="form-group">
                                    <label for="internal_notes">Private note, staff only <span class="optional">Optional</span></label>
                                    <input type="text" id="internal_notes" name="internal_notes" maxlength="1000">
                                </div>

                            </div>

                            <?php if(in_array("Resolved", $allowed_statuses, true)){ ?>
                                <div class="alert alert-<?php echo $resolution_ready ? 'success' : 'warning'; ?>">
                                    <strong>Required resolution evidence:</strong>
                                    Before: <?php echo $resolution_evidence["Before"] ? "Ready" : "Missing"; ?> ·
                                    After: <?php echo $resolution_evidence["After"] ? "Ready" : "Missing"; ?>.
                                    <a href="#work-photos">View work photos</a>.
                                </div>
                            <?php } ?>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="public_remarks">What should the resident be told? <span class="optional"><?php echo $user["role"] === "kapitan" ? "Required" : "Required to resolve";?></span></label>
                                    <textarea id="public_remarks" name="public_remarks" rows="4" maxlength="1000"></textarea>
                                </div>
                            </div>
                        <?php
                            }
                        ?>

                        <?php
                            if($user["role"] === "kapitan"){

                                // Each button carries the stage it sets.
                                // The hidden field is what the handler
                                // above looks for, so a button can be
                                // the thing that names the stage.
                        ?>
                            <input type="hidden" name="save_complaint" value="1">

                            <div class="button-row">
                                <button name="new_status" value="Resolved" class="btn btn-primary" <?php if(!$resolution_ready){ echo "disabled"; } ?>
                                        data-confirm="Mark this complaint as Resolved?"
                                        data-confirm-note="The resident is told what you wrote above, and the complaint is closed. Only a Resolved complaint counts as finished work."
                                        data-confirm-yes="Yes, mark it Resolved">Mark as Resolved</button>

                                <button name="new_status" value="Rejected" class="btn btn-danger"
                                        data-confirm="Reject this complaint?"
                                        data-confirm-note="This closes the complaint without the work being done. The reason you wrote above is what the resident sees."
                                        data-confirm-yes="Yes, reject it">Reject</button>

                                <a href="complaints.php" class="btn"
                                   data-confirm="Leave without saving?"
                                   data-confirm-note="Anything you have typed will be lost."
                                   data-confirm-yes="Yes, leave">Cancel</a>
                            </div>
                        <?php
                            }else{
                        ?>
                            <div class="button-row">
                                <?php if($user["role"] === "secretary" && $can_record && in_array("Resolved", $allowed_statuses, true)): ?>
                                <button type="submit" name="save_complaint" value="resolve" class="btn btn-primary" <?php if(!$resolution_ready){ echo "disabled"; } ?>
                                        data-confirm="Mark this complaint as Resolved?"
                                        data-confirm-note="Review the evidence and enter public remarks before closing this complaint."
                                        data-confirm-yes="Yes, mark it Resolved">Mark as Resolved</button>
                                <button type="submit" name="save_complaint" value="return_committee" class="btn" data-confirm="Return this complaint to the committee?" data-confirm-note="Enter the reason in public remarks. The complaint returns to Under Investigation." data-confirm-yes="Yes, return">Return to Committee</button>
                                <?php endif; ?>
                                <button name="save_complaint" class="btn btn-primary"
                                        data-confirm="Save this update?"
                                        data-confirm-note="Everything above is saved together, and you will be taken back to the complaint list."
                                        data-confirm-yes="Yes, save">Save and go back</button>

                                <a href="complaints.php" class="btn"
                                   data-confirm="Leave without saving?"
                                   data-confirm-note="Anything you have typed will be lost."
                                   data-confirm-yes="Yes, leave">Cancel</a>
                            </div>
                        <?php
                            }
                        ?>

                    </form>

                    </details>

                </section>
            <?php
                }elseif(!$has_anything_to_do){
            ?>
                <section class="card">
                    <h2>Update this complaint</h2>
                    <p class="muted">
                        <?php
                            if($is_closed){
                                echo "This complaint is closed. Only the Barangay Secretary can change it now.";
                            }elseif($complaint["department_id"] === null){
                                echo "This complaint is waiting for the Barangay Secretary to give it a committee.";
                            }else{
                                echo $processing->why_not($user["role"]);
                            }
                        ?>
                    </p>
                </section>
            <?php
                }
            ?>

        </div>

        <aside class="cv-side">

            <section class="card">

                <h2>Progress</h2>

                <?php
                    if(count($history) === 0){
                ?>
                    <p class="muted">Nothing has been recorded yet.</p>
                <?php
                    }
                ?>

                <ul class="update-list">
                    <?php
                        foreach($history as $update){
                            $update_class = str_replace(" ", "-", strtolower($update["new_status"]));
                            $is_note = $update["old_status"] === $update["new_status"];
                    ?>
                        <li>
                            <span class="status <?php echo htmlspecialchars($update_class);?>">
                                <?php echo htmlspecialchars($update["new_status"]);?>
                            </span>

                            <?php
                                if($is_note){
                            ?>
                                <span class="mark waiting">Note</span>
                            <?php
                                }
                            ?>

                            <span class="muted">
                                <?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($update["created_at"])));?>
                                &middot;
                                <?php echo htmlspecialchars($update["updated_by_name"]);?>
                            </span>

                            <?php
                                if($update["public_remarks"] !== null && $update["public_remarks"] !== ""){
                            ?>
                                <p><?php echo nl2br(htmlspecialchars($update["public_remarks"]));?></p>
                            <?php
                                }

                                if($update["internal_notes"] !== null && $update["internal_notes"] !== ""){
                            ?>
                                <p class="muted">Staff note: <?php echo nl2br(htmlspecialchars($update["internal_notes"]));?></p>
                            <?php
                                }
                            ?>
                        </li>
                    <?php
                        }
                    ?>
                </ul>

            </section>

            <section class="card">

                <h2>Assignment</h2>

                <dl class="details">
                    <dt>Committee</dt>
                    <dd><?php echo htmlspecialchars($complaint["department_name"] ?? "Not assigned yet");?></dd>

                    <dt>Priority</dt>
                    <dd>
                        <?php
                            if($complaint["deadline_at"] === null){
                                echo "Not set";
                            }else{
                                echo htmlspecialchars($complaint["priority"]);
                            }
                        ?>
                    </dd>

                    <dt>Deadline</dt>
                    <dd>
                        <?php
                            if($complaint["deadline_at"] === null){
                                echo "Not set";
                            }else{
                                echo htmlspecialchars(date("m/d/Y g:i A", strtotime($complaint["deadline_at"])));
                            }
                        ?>
                    </dd>
                </dl>

            </section>

            <section class="card">

                <details class="side-fold" open>

                    <summary>
                        <h2>Complaint details</h2>
                        <span class="cmp-chevron" aria-hidden="true">
                            <svg class="icon" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                        </span>
                    </summary>

                <dl class="details">
                    <dt>Category</dt>
                    <dd><?php echo htmlspecialchars($complaint["category_name"]);?></dd>

                    <dt>Description</dt>
                    <dd><?php echo nl2br(htmlspecialchars($complaint["description"]));?></dd>

                    <dt>Location</dt>
                    <dd>
                        <?php
                            echo htmlspecialchars($complaint["purok"]);

                            if($complaint["street"] !== null && $complaint["street"] !== ""){
                                echo ", " . htmlspecialchars($complaint["street"]);
                            }

                            if($complaint["landmark"] !== null && $complaint["landmark"] !== ""){
                                echo " (near " . htmlspecialchars($complaint["landmark"]) . ")";
                            }
                        ?>
                    </dd>

                    <dt>Submitted by</dt>
                    <dd>
                        <span class="by">
                            <span class="by-face as-text">
                                <?php echo htmlspecialchars(mb_strtoupper(mb_substr($complaint["citizen_first_name"], 0, 1) . mb_substr($complaint["citizen_last_name"], 0, 1)));?>
                            </span>

                            <span>
                                <?php
                                    echo htmlspecialchars($complaint["citizen_first_name"] . " " . $complaint["citizen_last_name"]);

                                    if($complaint["citizen_contact_number"] !== null && $complaint["citizen_contact_number"] !== ""){
                                        echo " (" . htmlspecialchars($complaint["citizen_contact_number"]) . ")";
                                    }
                                ?>
                            </span>
                        </span>
                    </dd>

                    <dt>Submitted on</dt>
                    <dd><?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($complaint["created_at"])));?></dd>
                </dl>

                </details>

            </section>

            <?php if($user["role"] === "secretary"): ?>
            <section class="card cv-location-map">
                <h2>Complaint location</h2>
                <?php $lat = $complaint["latitude"] ?? null; $lng = $complaint["longitude"] ?? null; ?>
                <?php if(is_numeric($lat) && is_numeric($lng) && abs((float)$lat) <= 90 && abs((float)$lng) <= 180): ?>
                    <p class="muted">Coordinates: <?= m1h($lat) ?>, <?= m1h($lng) ?></p>
                    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
                    <div id="complaint-location-map" data-lat="<?= m1h($lat) ?>" data-lng="<?= m1h($lng) ?>" role="region" aria-label="Complaint location map"></div>
                    <p id="complaint-map-note" class="muted">Loading map…</p>
                    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
                    <script>
                    (function(){
                        const el = document.getElementById('complaint-location-map');
                        const note = document.getElementById('complaint-map-note');
                        if(!window.L){ note.textContent = 'Map unavailable. Check your internet connection.'; return; }
                        const point = [Number(el.dataset.lat), Number(el.dataset.lng)];
                        const map = L.map(el, {scrollWheelZoom:false}).setView(point, 17);
                        const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; OpenStreetMap contributors'}).addTo(map);
                        L.marker(point).addTo(map).bindTooltip('Reported location');
                        note.textContent = 'Reported location (read-only).';
                        tiles.on('tileerror', function(){ note.textContent = 'Some map tiles could not load. Coordinates are shown above.'; });
                    })();
                    </script>
                <?php else: ?>
                    <p class="muted">No valid map coordinates were saved for this complaint.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="card">

                <h2>Photo evidence</h2>

                <?php
                    if(count($photos) === 0){
                ?>
                    <p class="muted">No photos were uploaded.</p>
                <?php
                    }
                ?>

                <div class="photo-list">
                    <?php
                        foreach($photos as $photo){
                    ?>
                        <a href="../evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>">
                            <img src="../evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>" alt="Photo evidence">
                        </a>
                    <?php
                        }
                    ?>
                </div>

            </section>

            <!-- ==================================================
                 BEFORE AND AFTER THE WORK
                 Two halves of one card, side by side, so the pair is
                 read as a pair. Each half says what it is for in plain
                 words, shows what is already there, and carries its own
                 Add photos control.
            =================================================== -->
            <section class="card work-photos" id="work-photos">

                <h2>Before and after the work</h2>
                <?php if(isset($work_photo_notice)): ?>
                    <div class="alert alert-success" role="status"><?= htmlspecialchars($work_photo_notice) ?></div>
                <?php endif; ?>

                <div class="work-photo-pair">

                    <?php
                        // The same half, drawn twice. Only the words and
                        // the list of photos differ.
                        $work_stages = [
                            "Before" => [
                                "heading" => "Before",
                                "hint"    => "How the place looked when the work started.",
                                "photos"  => $before_photos,
                                "empty"   => "No before photos yet.",
                            ],
                            "After" => [
                                "heading" => "After",
                                "hint"    => "How it looks now the work is done.",
                                "photos"  => $after_photos,
                                "empty"   => "No after photos yet.",
                            ],
                        ];

                        foreach($work_stages as $stage_key => $stage){
                    ?>
                        <div class="work-photo-half">

                            <h3><?php echo htmlspecialchars($stage["heading"]);?></h3>

                            <?php
                                if(count($stage["photos"]) === 0){
                            ?>
                                <p class="muted work-photo-empty"><?php echo htmlspecialchars($stage["empty"]);?></p>
                            <?php
                                }else{
                            ?>
                                <div class="photo-list">
                                    <?php
                                        foreach($stage["photos"] as $one_photo){
                                    ?>
                                        <a href="../evidence.php?id=<?php echo htmlspecialchars($one_photo["id"]);?>">
                                            <img src="../evidence.php?id=<?php echo htmlspecialchars($one_photo["id"]);?>"
                                                 alt="<?php echo htmlspecialchars($stage["heading"]);?> photo of the work">
                                        </a>
                                    <?php
                                        }
                                    ?>
                                </div>
                            <?php
                                }
                            ?>

                            <?php
                                if($can_add_photos){
                            ?>
                                <form method="POST" enctype="multipart/form-data" class="work-photo-form" action="view_complaint.php?id=<?= (int)$id ?>#work-photos">

                                    <?php echo $auth->csrf_field();?>

                                    <input type="hidden" name="photo_stage" value="<?php echo htmlspecialchars($stage_key);?>">

                                    <label for="work_photos_<?php echo htmlspecialchars(strtolower($stage_key));?>">
                                        Add <?php echo htmlspecialchars(strtolower($stage["heading"]));?> photos
                                        <span class="optional">Up to <?php echo htmlspecialchars($max_files);?> JPG, PNG or WEBP photos, <?php echo htmlspecialchars($max_mb);?> MB each</span>
                                    </label>

                                    <input type="file" class="file-input"
                                           id="work_photos_<?php echo htmlspecialchars(strtolower($stage_key));?>"
                                           name="work_photos[]" accept="image/jpeg,image/png,image/webp" multiple>


                                    <button name="add_work_photos" class="btn btn-primary btn-block">
                                        Save these <?php echo htmlspecialchars(strtolower($stage["heading"]));?> photos
                                    </button>

                                </form>
                            <?php
                                }
                            ?>

                        </div>
                    <?php
                        }
                    ?>

                </div>

                <?php
                    if(!$can_add_photos){
                ?>
                    <p class="muted">
                        Only the committee this complaint is with can add photos of the work.
                    </p>
                <?php
                    }
                ?>

            </section>

            <section class="card">

                <details class="side-fold">

                    <summary>
                        <h2>Assignment history</h2>
                        <span class="cmp-chevron" aria-hidden="true">
                            <svg class="icon" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                        </span>
                    </summary>

                    <?php
                        if(count($assignments) === 0){
                    ?>
                        <p class="muted">This complaint has not been assigned yet.</p>
                    <?php
                        }
                    ?>

                    <ul class="update-list">
                        <?php
                            foreach($assignments as $assignment){
                        ?>
                            <li>
                                <strong><?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($assignment["created_at"])));?></strong>

                                <p>
                                    <?php echo htmlspecialchars($assignment["assigner_first_name"] . " " . $assignment["assigner_last_name"]);?>
                                    assigned this to
                                    <?php
                                        if($assignment["assignment_type"] === "Committee"){
                                            echo htmlspecialchars($assignment["department_name"]);
                                        }else{
                                            echo htmlspecialchars($assignment["personnel_first_name"] . " " . $assignment["personnel_last_name"]);
                                        }
                                    ?>.
                                    Priority: <?php echo htmlspecialchars($assignment["priority"] ?? "");?>,
                                    deadline <?php echo htmlspecialchars(date("m/d/Y", strtotime($assignment["deadline_at"])));?>.
                                </p>

                                <?php
                                    if($assignment["remarks"] !== null){
                                ?>
                                    <p class="muted">Note: <?php echo htmlspecialchars($assignment["remarks"]);?></p>
                                <?php
                                    }
                                ?>
                            </li>
                        <?php
                            }
                        ?>
                    </ul>

                </details>

            </section>

        </aside>

    </div>

    <!-- Photo viewer. A photo opens here, fitted to the screen, with
         Previous and Next for the other photos in the same group and
         an X to close. Without script the photo link opens as before. -->
    <div class="photo-viewer" id="photo_viewer" hidden role="dialog" aria-modal="true" aria-label="Photo viewer">
        <button type="button" class="pv-close" id="pv_close" title="Close" aria-label="Close">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <button type="button" class="pv-nav pv-prev" id="pv_prev" title="Previous photo" aria-label="Previous photo">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
        </button>
        <img id="pv_image" src="" alt="">
        <button type="button" class="pv-nav pv-next" id="pv_next" title="Next photo" aria-label="Next photo">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
        </button>
        <p class="pv-count" id="pv_count"></p>
    </div>

    <script>
        (function(){
            var viewer = document.getElementById("photo_viewer");
            var image = document.getElementById("pv_image");
            var count = document.getElementById("pv_count");
            var prev = document.getElementById("pv_prev");
            var next = document.getElementById("pv_next");
            var group = [];
            var opener = null;
            image.addEventListener("error", function(){ count.textContent = "Photo unavailable. The original upload may be missing."; });
            var at = 0;

            function show(){
                var link = group[at];
                var thumb = link.querySelector("img");
                image.src = link.href;
                image.alt = thumb ? thumb.alt : "";
                count.textContent = (at + 1) + " of " + group.length;
                prev.hidden = group.length < 2;
                next.hidden = group.length < 2;
            }

            function close(){
                viewer.hidden = true;
                image.src = "";
                document.body.style.overflow = "";
                if(opener){ opener.focus(); }
            }

            document.querySelectorAll(".photo-list").forEach(function(list){
                var links = Array.prototype.slice.call(list.querySelectorAll("a"));
                links.forEach(function(link){
                    var thumb = link.querySelector("img");
                    if(!thumb){ return; }
                    function unavailable(){ thumb.alt = "Photo unavailable — original upload may be missing"; link.classList.add("photo-unavailable"); }
                    thumb.addEventListener("error", unavailable);
                    if(thumb.complete && !thumb.naturalWidth){ unavailable(); }
                });

                links.forEach(function(link, index){
                    link.addEventListener("click", function(e){
                        e.preventDefault();
                        opener = link;
                        group = links;
                        at = index;
                        show();
                        viewer.hidden = false;
                        document.body.style.overflow = "hidden";
                        document.getElementById("pv_close").focus();
                    });
                });
            });

            prev.addEventListener("click", function(){ at = (at - 1 + group.length) % group.length; show(); });
            next.addEventListener("click", function(){ at = (at + 1) % group.length; show(); });
            document.getElementById("pv_close").addEventListener("click", close);

            // A press on the dark space around the photo closes it too.
            viewer.addEventListener("click", function(e){
                if(e.target === viewer){ close(); }
            });

            document.addEventListener("keydown", function(e){
                if(viewer.hidden){ return; }
                if(e.key === "Escape"){ close(); }
                if(e.key === "ArrowLeft" && group.length > 1){ prev.click(); }
                if(e.key === "ArrowRight" && group.length > 1){ next.click(); }
            });
        })();
    </script>

<script id="civicare-work-preview-v29">
(function () {
    document.querySelectorAll('.work-photo-form').forEach(function (form) {
        var input = form.querySelector('input[type="file"][name="work_photos[]"]');
        var half = form.closest('.work-photo-half');
        if (!input || !half) return;
        var empty = half.querySelector('.work-photo-empty');
        var preview = document.createElement('div');
        preview.setAttribute('aria-live', 'polite');
        preview.style.cssText = 'display:none;margin:8px 0 14px;';
        half.insertBefore(preview, form);
        var urls = [];
        function render() {
            urls.forEach(function (url) { URL.revokeObjectURL(url); });
            urls = [];
            preview.replaceChildren();
            var files = Array.from(input.files || []);
            preview.style.display = files.length ? 'block' : 'none';
            if (empty) empty.style.display = files.length ? 'none' : '';
            if (!files.length) return;
            var label = document.createElement('p');
            label.textContent = 'Selected photos — not yet saved';
            label.style.cssText = 'font-weight:600;margin:0 0 8px;';
            preview.appendChild(label);
            var grid = document.createElement('div');
            grid.style.cssText = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(90px,1fr));gap:8px;';
            preview.appendChild(grid);
            files.forEach(function (file) {
                var item = document.createElement('div');
                item.style.cssText = 'min-width:0;border:1px solid #a5b5aa;border-radius:8px;padding:6px;';
                if (/^image\/(jpeg|png|webp)$/.test(file.type) && file.size <= 8 * 1024 * 1024) {
                    var url = URL.createObjectURL(file); urls.push(url);
                    var img = document.createElement('img');
                    img.src = url; img.alt = 'Selected photo: ' + file.name;
                    img.style.cssText = 'display:block;width:100%;height:100px;object-fit:contain;border-radius:5px;';
                    item.appendChild(img);
                } else {
                    item.textContent = 'Unsupported image or exceeds 8 MB. ';
                }
                var name = document.createElement('div');
                name.textContent = file.name;
                name.style.cssText = 'font-size:12px;overflow-wrap:anywhere;';
                item.appendChild(name); grid.appendChild(item);
            });
            if (files.length > 3) {
                var warning = document.createElement('p');
                warning.textContent = 'Select up to 3 photos per upload.';
                preview.appendChild(warning);
            }
        }
        input.addEventListener('change', render);
        form.addEventListener('reset', function () { setTimeout(render, 0); });
        render();
    });
})();
</script>
<?php require_once "../includes/footer.php"; ?>
