<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    // Module 4 keeps its own class, so Member 3's Complaints.php is
    // left untouched.
    require_once "../classes/ComplaintProcessing.php";

    $complaints = new Complaints($pdo);
    $processing = new ComplaintProcessing($pdo);
    $settings = new SystemSettings($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    $priorities = ["Low", "Medium", "High", "Urgent"];

    // Statuses where the complaint is finished and can no longer be assigned.
    $closed_statuses = ["Resolved", "Rejected"];

    $id = $_GET["id"] ?? "";

    if(!filter_var($id, FILTER_VALIDATE_INT)){
        header("Location: complaints.php?msg=not_found");
        exit();
    }

    // Load the complaint first. The same message is used when it does not
    // exist and when the user is not allowed to open it.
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

    // ==========================================
    // ONE SAVE FOR BOTH JOBS
    //
    // Assigning the complaint and recording what has happened are sent
    // together, so a Department Head picks the staff member and reports
    // the stage in one go. Each part is only carried out when that role
    // is allowed to do it.
    //
    // When everything saves, the browser is sent back to the complaint
    // list. That also stops a refresh from saving the same thing twice.
    // ==========================================

    $allowed_statuses = $processing->allowed_statuses($user["role"]);

    $can_assign_department = ($user["role"] === "lgu_admin" && !in_array($complaint["status"], $closed_statuses));
    $can_assign_personnel  = ($user["role"] === "dept_head" && !in_array($complaint["status"], $closed_statuses));

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && (!in_array($complaint["status"], $closed_statuses) || $user["role"] === "lgu_admin");

    if(isset($_POST["save_complaint"])){
        $auth->check_csrf();

        $department_id  = trim($_POST["department_id"] ?? "");
        $personnel_id   = trim($_POST["personnel_id"] ?? "");
        $priority       = trim($_POST["priority"] ?? "");
        $remarks        = trim($_POST["remarks"] ?? "");
        $new_status     = trim($_POST["new_status"] ?? "");
        $public_remarks = trim($_POST["public_remarks"] ?? "");
        $internal_notes = trim($_POST["internal_notes"] ?? "");

        // ---- Everything is checked before anything is saved ----
        if($can_assign_department && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a department.";
        }elseif($can_assign_personnel && !filter_var($personnel_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a staff member.";
        }elseif(($can_assign_department || $can_assign_personnel) && !in_array($priority, $priorities)){
            $message = "Please choose a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "The note must be 255 characters or fewer.";
        }elseif($new_status !== "" && !in_array($new_status, $allowed_statuses, true)){
            $message = "Please choose a stage you are allowed to set.";
        }elseif($new_status !== "" && !$can_record){
            $message = "This complaint needs a department before its stage can be changed.";
        }elseif($new_status !== "" && $public_remarks === ""){
            $message = "Please write what the resident should be told.";
        }elseif(mb_strlen($public_remarks) > 1000 || mb_strlen($internal_notes) > 1000){
            $message = "Your wording is too long.";
        }elseif(!$can_assign_department && !$can_assign_personnel && $new_status === ""){
            $message = "There is nothing to save. Choose a stage to record.";
        }else{
            try{
                $saved = [];

                // ---- The assignment ----
                if($can_assign_department){

                    $department = $complaints->show_department($department_id);

                    if(count($department) === 0 || $department[0]["is_active"] != 1){
                        throw new InvalidArgumentException("Please choose an active department.");
                    }

                    // The deadline is counted from today, using the
                    // number of days set for the chosen priority level.
                    $days = $settings->get("deadline_days_" . strtolower($priority), "7");
                    $deadline_at = date("Y-m-d H:i:s", strtotime("+" . $days . " days"));

                    $complaints->assign_department($department_id, $priority, $deadline_at,
                        $remarks === "" ? null : $remarks, $user["id"], $id);

                    $logs->insert_data($user["id"], "complaint_department_assigned", "complaints", $id,
                        "Assigned to " . $department[0]["name"]);

                    $saved[] = "assigned to " . $department[0]["name"];
                }

                if($can_assign_personnel){

                    // The staff member must belong to the head's own department.
                    $person = $complaints->show_department_person($personnel_id, $user["department_id"]);

                    if(count($person) === 0){
                        throw new InvalidArgumentException("Please choose a staff member from your department.");
                    }

                    $days = $settings->get("deadline_days_" . strtolower($priority), "7");
                    $deadline_at = date("Y-m-d H:i:s", strtotime("+" . $days . " days"));

                    // Keep the old deadline when the priority did not change.
                    if($priority === $complaint["priority"] && $complaint["deadline_at"] !== null){
                        $deadline_at = $complaint["deadline_at"];
                    }

                    $complaints->assign_personnel($personnel_id, $priority, $deadline_at,
                        $remarks === "" ? null : $remarks, $user["id"], $complaint["department_id"], $id);

                    $logs->insert_data($user["id"], "complaint_personnel_assigned", "complaints", $id,
                        "Assigned to " . $person[0]["first_name"] . " " . $person[0]["last_name"]);

                    $saved[] = "assigned to " . $person[0]["first_name"] . " " . $person[0]["last_name"];
                }

                // ---- What has happened ----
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

                // Back to the list, so a refresh cannot save it again.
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
    $personnel = [];
    $history = [];

    try{
        // Load the complaint again so the page shows the saved changes.
        $rows = $complaints->show_complaint($id);
        $complaint = $rows[0];

        $photos = $complaints->show_evidence($id);
        $assignments = $complaints->show_assignments($id);
        $history = $processing->show_staff_history($id);

        if($user["role"] === "lgu_admin"){
            $departments = $complaints->show_active_departments();
        }

        if($user["role"] === "dept_head"){
            $personnel = $complaints->show_department_personnel($user["department_id"]);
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

    // Used for the colour of the status label, example: "under-investigation".
    $status_class = str_replace(" ", "-", strtolower($complaint["status"]));

    $status_text = $complaint["status"];

    if($complaint["status"] === "Rejected"){
        $status_text = "Rejected / Invalid";
    }

    // One sentence that tells the user what happens next with this complaint.
    $next_step = "";
    $next_step_type = "info";

    if($is_closed){
        $next_step = "This complaint is closed. It can no longer be assigned.";
    }elseif($complaint["department_id"] === null){
        if($user["role"] === "lgu_admin"){
            $next_step = "Next step: choose a department and a priority level in the form below.";
            $next_step_type = "warning";
        }else{
            $next_step = "Waiting for the LGU Administrator to assign a department.";
        }
    }elseif($complaint["assigned_personnel_id"] === null){
        if($user["role"] === "dept_head"){
            $next_step = "Next step: choose the staff member who will handle this complaint in the form below.";
            $next_step_type = "warning";
        }else{
            $next_step = "Waiting for the Department Head of " . $complaint["department_name"] . " to assign a staff member.";
        }
    }else{
        $next_step = "Assigned to " . $complaint["personnel_first_name"] . " " . $complaint["personnel_last_name"] . " of " . $complaint["department_name"] . ".";
        $next_step_type = "success";
    }

    // The complaint was loaded again above, so the three questions of
    // "may this person do that" are answered once more.
    $can_assign_department = ($user["role"] === "lgu_admin" && !$is_closed);
    $can_assign_personnel  = ($user["role"] === "dept_head" && !$is_closed);

    $can_record = count($allowed_statuses) > 0
        && $complaint["department_id"] !== null
        && (!$is_closed || $user["role"] === "lgu_admin");

    $has_anything_to_do = $can_assign_department || $can_assign_personnel || $can_record;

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

    <!-- The work on the left, everything there is to know on the right -->
    <div class="cv-layout">

        <div class="cv-main">

            <?php
                if($has_anything_to_do){
            ?>
                <section class="card">

                    <h2>Update this complaint</h2>

                    <p class="muted">
                        <?php
                            if($user["role"] === "personnel"){
                                echo "Report your progress. Your Department Head marks the complaint Resolved once the work is checked.";
                            }elseif($user["role"] === "dept_head"){
                                echo "Choose who handles this and say what has happened. Both are saved together.";
                            }elseif($user["role"] === "lgu_admin"){
                                echo "Send this to a department and record its stage. Both are saved together.";
                            }
                        ?>
                    </p>

                    <form method="POST" class="row-form">

                        <?php echo $auth->csrf_field();?>

                        <?php
                            // ---- Who it goes to ----
                            if($can_assign_department || $can_assign_personnel){
                        ?>
                            <div class="form-row cols-2">

                                <?php
                                    if($can_assign_department){
                                ?>
                                    <div class="form-group">
                                        <label for="department_id">Which department should handle this?</label>
                                        <select id="department_id" name="department_id" required>
                                            <option value="">Choose a department</option>
                                            <?php
                                                // The current department, or the usual
                                                // department of the complaint's category.
                                                $chosen = $complaint["department_id"];

                                                if($chosen === null){
                                                    $chosen = $complaint["default_department_id"];
                                                }

                                                foreach($departments as $department){
                                            ?>
                                                <option value="<?php echo htmlspecialchars($department["id"]);?>" <?php if($chosen == $department["id"]){ echo "selected"; } ?>>
                                                    <?php echo htmlspecialchars($department["name"]);?>
                                                </option>
                                            <?php
                                                }
                                            ?>
                                        </select>

                                        <?php
                                            if($complaint["department_id"] !== null){
                                        ?>
                                            <span class="form-hint">Choosing a different department removes the assigned staff member.</span>
                                        <?php
                                            }
                                        ?>
                                    </div>
                                <?php
                                    }

                                    if($can_assign_personnel){
                                ?>
                                    <div class="form-group">
                                        <label for="personnel_id">Who will handle this complaint?</label>
                                        <select id="personnel_id" name="personnel_id" required>
                                            <option value="">Choose a staff member</option>
                                            <?php
                                                foreach($personnel as $person){
                                            ?>
                                                <option value="<?php echo htmlspecialchars($person["id"]);?>" <?php if($complaint["assigned_personnel_id"] == $person["id"]){ echo "selected"; } ?>>
                                                    <?php
                                                        echo htmlspecialchars($person["first_name"] . " " . $person["last_name"]);

                                                        if($person["position"] !== null && $person["position"] !== ""){
                                                            echo " - " . htmlspecialchars($person["position"]);
                                                        }
                                                    ?>
                                                </option>
                                            <?php
                                                }
                                            ?>
                                        </select>

                                        <?php
                                            if(count($personnel) === 0){
                                        ?>
                                            <span class="form-hint">Your department has no active staff accounts yet.</span>
                                        <?php
                                            }
                                        ?>
                                    </div>
                                <?php
                                    }
                                ?>

                                <div class="form-group">
                                    <label for="priority">How urgent is it?</label>
                                    <select id="priority" name="priority" required>
                                        <option value="">Choose a priority level</option>
                                        <?php
                                            foreach($priorities as $level){
                                                $days = $settings->get("deadline_days_" . strtolower($level), "7");
                                        ?>
                                            <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                                                <?php echo htmlspecialchars($level . " - within " . $days . " day(s)");?>
                                            </option>
                                        <?php
                                            }
                                        ?>
                                    </select>
                                    <span class="form-hint">Changing this sets a new deadline.</span>
                                </div>

                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="remarks">Note for the <?php echo $can_assign_department ? "department" : "staff member"; ?> <span class="optional">Optional</span></label>
                                    <input type="text" id="remarks" name="remarks" maxlength="255">
                                </div>
                            </div>

                            <hr class="form-divider">
                        <?php
                            }

                            // ---- What has happened ----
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
                                    <span class="form-hint">It is <?php echo htmlspecialchars($status_text);?> at the moment.</span>
                                </div>

                                <div class="form-group">
                                    <label for="internal_notes">Note for staff <span class="optional">Optional</span></label>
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

                </section>
            <?php
                }else{
            ?>
                <section class="card">
                    <h2>Update this complaint</h2>
                    <p class="muted">
                        <?php
                            if($is_closed){
                                echo "This complaint is closed. Only the LGU Administrator can change it now.";
                            }elseif($complaint["department_id"] === null){
                                echo "This complaint is waiting for the LGU Administrator to give it a department.";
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

        <!-- ======================================
             EVERYTHING THERE IS TO KNOW
        ====================================== -->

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
                                <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($update["created_at"])));?>
                                &middot;
                                <?php echo htmlspecialchars($update["updated_by_name"]);?>
                            </span>

                            <?php
                                if($update["public_remarks"] !== null && $update["public_remarks"] !== ""){
                            ?>
                                <p><?php echo nl2br(htmlspecialchars($update["public_remarks"]));?></p>
                            <?php
                                }

                                // Staff only. The resident's own page never
                                // selects this column.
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
                    <dt>Department</dt>
                    <dd><?php echo htmlspecialchars($complaint["department_name"] ?? "Not assigned yet");?></dd>

                    <dt>Staff member</dt>
                    <dd>
                        <?php
                            if($complaint["personnel_first_name"] === null){
                                echo "Not assigned yet";
                            }else{
                                echo htmlspecialchars($complaint["personnel_first_name"] . " " . $complaint["personnel_last_name"]);
                            }
                        ?>
                    </dd>

                    <dt>Priority</dt>
                    <dd>
                        <?php
                            // The priority is only set when the complaint is assigned.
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
                                echo htmlspecialchars(date("M j, Y g:i A", strtotime($complaint["deadline_at"])));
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

                            if($complaint["street"] !== null){
                                echo ", " . htmlspecialchars($complaint["street"]);
                            }

                            if($complaint["landmark"] !== null){
                                echo " (near " . htmlspecialchars($complaint["landmark"]) . ")";
                            }
                        ?>
                    </dd>

                    <dt>Submitted by</dt>
                    <dd>
                        <?php
                            echo htmlspecialchars($complaint["citizen_first_name"] . " " . $complaint["citizen_last_name"]);

                            if($complaint["citizen_contact_number"] !== null && $complaint["citizen_contact_number"] !== ""){
                                echo " (" . htmlspecialchars($complaint["citizen_contact_number"]) . ")";
                            }
                        ?>
                    </dd>

                    <dt>Submitted on</dt>
                    <dd><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($complaint["created_at"])));?></dd>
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
                    }else{
                ?>
                    <p class="muted">Tap a photo to see it full size.</p>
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

            <!-- Kept folded away: it is a record, not something read
                 every time the page is opened. -->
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
                                <strong><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($assignment["created_at"])));?></strong>

                                <p>
                                    <?php echo htmlspecialchars($assignment["assigner_first_name"] . " " . $assignment["assigner_last_name"]);?>
                                    assigned this to
                                    <?php
                                        if($assignment["assignment_type"] === "Department"){
                                            echo htmlspecialchars($assignment["department_name"]);
                                        }else{
                                            echo htmlspecialchars($assignment["personnel_first_name"] . " " . $assignment["personnel_last_name"]);
                                        }
                                    ?>.
                                    Priority: <?php echo htmlspecialchars($assignment["priority"] ?? "");?>,
                                    deadline <?php echo htmlspecialchars(date("M j, Y", strtotime($assignment["deadline_at"])));?>.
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

<?php require_once "../includes/footer.php"; ?>