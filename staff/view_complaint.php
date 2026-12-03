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

    if(count($rows) === 0 || !$complaints->can_view_complaint($rows[0]["department_id"], $rows[0]["assigned_personnel_id"], $user["role"], $user["id"], $user["department_id"])){
        header("Location: complaints.php?msg=not_found");
        exit();
    }

    $complaint = $rows[0];

    $allowed_statuses = $processing->allowed_statuses($user["role"]);

    $can_assign_department = ($user["role"] === "lgu_admin" && !in_array($complaint["status"], $closed_statuses));

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && (!in_array($complaint["status"], $closed_statuses) || $user["role"] === "lgu_admin");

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

                $logs = new ActivityLogs($pdo);
                $logs->insert_data($user["id"], "work_photo_added", "complaints", $id,
                                   $saved . " " . strtolower($photo_stage) . " photo(s) added");

                header("Location: view_complaint.php?id=" . $id . "&msg=photos_added");
                exit();
            }catch(PDOException $e){
                error_log("Work photo error: " . $e->getMessage());
                $message = "The photos could not be saved. Please try again.";
            }
        }
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "photos_added"){
        $message = "The photos were added.";
        $message_type = "success";
    }

    $before_photos = [];
    $after_photos = [];

    try{
        $before_photos = $complaints->show_work_photos($id, "Before");
        $after_photos = $complaints->show_work_photos($id, "After");
    }catch(PDOException $e){
        error_log("Work photo list error: " . $e->getMessage());
    }

    if(isset($_POST["save_complaint"])){
        $auth->check_csrf();

        $department_id  = trim($_POST["department_id"] ?? "");
        $priority       = trim($_POST["priority"] ?? "");
        $remarks        = trim($_POST["remarks"] ?? "");
        $new_status     = trim($_POST["new_status"] ?? "");
        $public_remarks = trim($_POST["public_remarks"] ?? "");
        $internal_notes = trim($_POST["internal_notes"] ?? "");

        // The LGU Administrator has two forms: Assign a committee at the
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

                header("Location: complaints.php?msg=saved");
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

        if($user["role"] === "lgu_admin"){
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
        $next_step = "This complaint is closed. It can no longer be assigned.";
    }elseif($complaint["department_id"] === null){
        if($user["role"] === "lgu_admin"){
            $next_step = "Next step: choose a committee and a priority level in the form below.";
            $next_step_type = "warning";
        }else{
            $next_step = "Waiting for the LGU Administrator to assign a committee.";
        }
    }elseif($user["role"] === "dept_head"){
        $next_step = "Next step: handle this complaint and record its stage in the form below.";
        $next_step_type = "warning";
    }else{
        $next_step = "Assigned to " . $complaint["department_name"] . ".";
        $next_step_type = "success";
    }

    $can_assign_department = ($user["role"] === "lgu_admin" && !$is_closed);

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && (!$is_closed || $user["role"] === "lgu_admin");

    $has_anything_to_do = $can_assign_department || $can_record;

    $page_title = "Complaint " . $complaint["reference_no"];
    require_once "../includes/header.php";
?>

    <a class="back-link" href="complaints.php">&larr; Back to Complaints</a>

    <div class="page-intro">
        <p class="eyebrow">Reference No. <?php echo htmlspecialchars($complaint["reference_no"]);?></p>
        <h1><?php echo htmlspecialchars($complaint["subject"]);?></h1>
        <p>
            <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>

            <?php
                if($is_overdue){
            ?>
                <span class="status overdue">Overdue</span>
            <?php
                }
            ?>
        </p>
    </div>

    <div class="alert alert-<?php echo htmlspecialchars($next_step_type);?>">
        <?php echo htmlspecialchars($next_step);?>
    </div>

    <div class="cv-layout">

        <?php
            // Giving the complaint its committee is the LGU
            // Administrator's main job here, so it has its own short
            // form at the top of the page, open from the start.
            if($can_assign_department){
                $chosen = $complaint["department_id"];

                if($chosen === null){
                    $chosen = $complaint["default_department_id"];
                }
        ?>
            <section class="card assign-card">

                <h2><?php echo $complaint["department_id"] === null ? "Assign a committee" : "Change the committee";?></h2>

                <form method="POST">

                    <?php echo $auth->csrf_field();?>

                    <input type="hidden" name="assign_committee" value="1">

                    <div class="form-row cols-2">

                        <div class="form-group">
                            <label for="department_id">Committee</label>
                            <div class="req-field has-icon">
                            <select id="department_id" name="department_id" required>
                                <option value="">Choose a committee</option>
                                <?php
                                    foreach($departments as $department){
                                ?>
                                    <option value="<?php echo htmlspecialchars($department["id"]);?>" <?php if($chosen == $department["id"]){ echo "selected"; } ?>>
                                        <?php echo htmlspecialchars($department["name"]);?>
                                    </option>
                                <?php
                                    }
                                ?>
                            </select>
                            <span class="req">*</span>
                            </div>

                            <?php
                                if($complaint["department_id"] === null && $complaint["default_department_id"] !== null){
                            ?>
                                <span class="form-hint">Suggested for <?php echo htmlspecialchars($complaint["category_name"]);?>. You can choose another.</span>
                            <?php
                                }
                            ?>
                        </div>

                        <div class="form-group">
                            <label for="assign_priority">Priority</label>
                            <div class="req-field has-icon">
                            <select id="assign_priority" name="priority" required>
                                <option value="">Choose a priority</option>
                                <?php
                                    foreach($priorities as $level){
                                        $days = $settings->get("deadline_days_" . strtolower($level), "7");
                                ?>
                                    <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                                        <?php echo htmlspecialchars($level . ": within " . $days . " day" . ($days == 1 ? "" : "s"));?>
                                    </option>
                                <?php
                                    }
                                ?>
                            </select>
                            <span class="req">*</span>
                            </div>
                            <span class="form-hint">The deadline is counted from today.</span>
                        </div>

                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="assign_remarks">Note to the committee <span class="optional">Optional</span></label>
                            <input type="text" id="assign_remarks" name="remarks" maxlength="255">
                        </div>
                    </div>

                    <div class="button-row">
                        <button name="save_complaint" class="btn btn-primary"
                                data-confirm="<?php echo $complaint["department_id"] === null ? "Assign this committee?" : "Change the committee?";?>"
                                data-confirm-note="The committee will see this complaint in its list, and you will be taken back to the complaint list."
                                data-confirm-yes="Yes, assign"><?php echo $complaint["department_id"] === null ? "Assign committee" : "Save committee";?></button>
                    </div>

                </form>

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
                         summary is the button that opens it. -->
                    <details class="side-fold update-fold" id="update-fold">

                        <summary>
                            <h2>Update this complaint</h2>
                            <span class="cmp-chevron" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                            </span>
                        </summary>

                    <?php
                        if($user["role"] === "dept_head"){
                    ?>
                        <p class="muted">Record what stage the complaint is at and what has been done.</p>
                    <?php
                        }
                    ?>

                    <form method="POST" class="row-form">

                        <?php echo $auth->csrf_field();?>

                        <?php
                            if($can_record){
                        ?>
                            <div class="form-row cols-2">

                                <div class="form-group">
                                    <label for="new_status">What stage is it at now?</label>
                                    <select id="new_status" name="new_status">
                                        <option value="">Leave it as it is</option>
                                        <?php
                                            foreach($allowed_statuses as $stage){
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

                                <div class="form-group">
                                    <label for="internal_notes">Private note, staff only <span class="optional">Optional</span></label>
                                    <input type="text" id="internal_notes" name="internal_notes" maxlength="1000">
                                    <span class="form-hint">The resident never sees this.</span>
                                </div>

                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="public_remarks">What should the resident be told?</label>
                                    <textarea id="public_remarks" name="public_remarks" rows="4" maxlength="1000"></textarea>
                                    <span class="form-hint">
                                        Needed when you choose a stage. For Resolved or Rejected,
                                        this is kept as the record of how the complaint ended.
                                    </span>
                                </div>
                            </div>
                        <?php
                            }
                        ?>

                        <div class="button-row">
                            <button name="save_complaint" class="btn btn-primary"
                                    data-confirm="Save this update?"
                                    data-confirm-note="Everything above is saved together, and you will be taken back to the complaint list."
                                    data-confirm-yes="Yes, save">Save and go back</button>

                            <a href="complaints.php" class="btn"
                               data-confirm="Leave without saving?"
                               data-confirm-note="Anything you have typed will be lost."
                               data-confirm-yes="Yes, leave">Cancel</a>
                        </div>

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
                                echo "This complaint is closed. Only the LGU Administrator can change it now.";
                            }elseif($complaint["department_id"] === null){
                                echo "This complaint is waiting for the LGU Administrator to give it a committee.";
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
                        <a href="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>">
                            <img src="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>" alt="Photo evidence">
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
            <section class="card work-photos">

                <h2>Before and after the work</h2>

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
                                        <a href="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($one_photo["id"]);?>">
                                            <img src="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($one_photo["id"]);?>"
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
                                <form method="POST" enctype="multipart/form-data" class="work-photo-form">

                                    <?php echo $auth->csrf_field();?>

                                    <input type="hidden" name="photo_stage" value="<?php echo htmlspecialchars($stage_key);?>">

                                    <label for="work_photos_<?php echo htmlspecialchars(strtolower($stage_key));?>">
                                        Add <?php echo htmlspecialchars(strtolower($stage["heading"]));?> photos
                                    </label>

                                    <input type="file" class="file-input"
                                           id="work_photos_<?php echo htmlspecialchars(strtolower($stage_key));?>"
                                           name="work_photos[]" accept="image/jpeg,image/png,image/webp" multiple>

                                    <span class="form-hint">
                                        Up to <?php echo htmlspecialchars($max_files);?> photos,
                                        <?php echo htmlspecialchars($max_mb);?> MB each. JPG, PNG or WEBP.
                                    </span>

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
            }

            document.querySelectorAll(".photo-list").forEach(function(list){
                var links = Array.prototype.slice.call(list.querySelectorAll("a"));

                links.forEach(function(link, index){
                    link.addEventListener("click", function(e){
                        e.preventDefault();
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

<?php require_once "../includes/footer.php"; ?>