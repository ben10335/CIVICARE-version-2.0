<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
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

    // Assign the complaint to a department (LGU Administrator only)
    if(isset($_POST["assign_department"])){
        $auth->check_csrf();

        $department_id = trim($_POST["department_id"] ?? "");
        $priority      = trim($_POST["priority"] ?? "");
        $remarks       = trim($_POST["remarks"] ?? "");

        if($user["role"] !== "lgu_admin"){
            $message = "Only the LGU Administrator can assign a department.";
        }elseif(in_array($complaint["status"], $closed_statuses)){
            $message = "This complaint is already closed.";
        }elseif(!filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a department.";
        }elseif(!in_array($priority, $priorities)){
            $message = "Please choose a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "The note must be 255 characters or fewer.";
        }else{
            try{
                $department = $complaints->show_department($department_id);

                if(count($department) === 0 || $department[0]["is_active"] != 1){
                    $message = "Please choose an active department.";
                }else{
                    // The deadline is counted from today, using the number
                    // of days set for the chosen priority level.
                    $days = $settings->get("deadline_days_" . strtolower($priority), "7");
                    $deadline_at = date("Y-m-d H:i:s", strtotime("+" . $days . " days"));

                    if($remarks === ""){
                        $remarks = null;
                    }

                    $complaints->assign_department($department_id, $priority, $deadline_at, $remarks, $user["id"], $id);
                    $logs->insert_data($user["id"], "complaint_department_assigned", "complaints", $id, "Assigned to " . $department[0]["name"]);

                    $message = "Complaint assigned to " . $department[0]["name"] . ".";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Department assignment error: " . $e->getMessage());
                $message = "Unable to save the assignment. Please try again.";
            }
        }
    }

    // Assign the complaint to a staff member (Department Head of that department only)
    if(isset($_POST["assign_personnel"])){
        $auth->check_csrf();

        $personnel_id = trim($_POST["personnel_id"] ?? "");
        $priority     = trim($_POST["priority"] ?? "");
        $remarks      = trim($_POST["remarks"] ?? "");

        if($user["role"] !== "dept_head"){
            $message = "Only the Department Head can assign a staff member.";
        }elseif(in_array($complaint["status"], $closed_statuses)){
            $message = "This complaint is already closed.";
        }elseif(!filter_var($personnel_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a staff member.";
        }elseif(!in_array($priority, $priorities)){
            $message = "Please choose a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "The note must be 255 characters or fewer.";
        }else{
            try{
                // The staff member must belong to the head's own department.
                $person = $complaints->show_department_person($personnel_id, $user["department_id"]);

                if(count($person) === 0){
                    $message = "Please choose a staff member from your department.";
                }else{
                    $days = $settings->get("deadline_days_" . strtolower($priority), "7");
                    $deadline_at = date("Y-m-d H:i:s", strtotime("+" . $days . " days"));

                    // Keep the old deadline when the priority did not change.
                    if($priority === $complaint["priority"] && $complaint["deadline_at"] !== null){
                        $deadline_at = $complaint["deadline_at"];
                    }

                    if($remarks === ""){
                        $remarks = null;
                    }

                    $complaints->assign_personnel($personnel_id, $priority, $deadline_at, $remarks, $user["id"], $complaint["department_id"], $id);
                    $logs->insert_data($user["id"], "complaint_personnel_assigned", "complaints", $id, "Assigned to " . $person[0]["first_name"] . " " . $person[0]["last_name"]);

                    $message = "Complaint assigned to " . $person[0]["first_name"] . " " . $person[0]["last_name"] . ".";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Personnel assignment error: " . $e->getMessage());
                $message = "Unable to save the assignment. Please try again.";
            }
        }
    }

    $photos = [];
    $assignments = [];
    $departments = [];
    $personnel = [];

    try{
        // Load the complaint again so the page shows the saved changes.
        $rows = $complaints->show_complaint($id);
        $complaint = $rows[0];

        $photos = $complaints->show_evidence($id);
        $assignments = $complaints->show_assignments($id);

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

    <?php
        if($user["role"] === "lgu_admin" && !$is_closed){
    ?>
        <section class="card wide-form">
            <h2>
                <?php
                    if($complaint["department_id"] === null){
                        echo "Assign this complaint";
                    }else{
                        echo "Change the department";
                    }
                ?>
            </h2>

            <?php
                if($complaint["department_id"] !== null){
            ?>
                <p class="muted">Choosing a different department removes the assigned staff member.</p>
            <?php
                }
            ?>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="department_id">1. Which department should handle this?</label>
                    <select id="department_id" name="department_id" required>
                        <option value="">Choose a department</option>
                        <?php
                            // Pre-select the current department, or the
                            // usual department of the complaint's category.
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
                </div>

                <div class="form-group">
                    <label for="priority">2. How urgent is it?</label>
                    <select id="priority" name="priority" required>
                        <option value="">Choose a priority level</option>
                        <?php
                            foreach($priorities as $level){
                                $days = $settings->get("deadline_days_" . strtolower($level), "7");
                        ?>
                            <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["deadline_at"] !== null && $complaint["priority"] === $level){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($level . " - must be resolved within " . $days . " day(s)");?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="remarks">3. Note for the department <span class="optional">Optional</span></label>
                    <input type="text" id="remarks" name="remarks" maxlength="255">
                </div>

                <button name="assign_department" class="btn btn-primary">Assign department</button>
            </form>
        </section>
    <?php
        }

        if($user["role"] === "dept_head" && !$is_closed){
    ?>
        <section class="card wide-form">
            <h2>
                <?php
                    if($complaint["assigned_personnel_id"] === null){
                        echo "Assign a staff member";
                    }else{
                        echo "Change the staff member or priority";
                    }
                ?>
            </h2>

            <?php
                if(count($personnel) === 0){
            ?>
                <div class="alert alert-warning">Your department has no active staff accounts yet. Ask the LGU Administrator to create one.</div>
            <?php
                }
            ?>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="personnel_id">1. Who will handle this complaint?</label>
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
                </div>

                <div class="form-group">
                    <label for="priority">2. How urgent is it?</label>
                    <select id="priority" name="priority" required>
                        <?php
                            foreach($priorities as $level){
                                $days = $settings->get("deadline_days_" . strtolower($level), "7");
                        ?>
                            <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($level . " - must be resolved within " . $days . " day(s)");?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                    <span class="form-hint">Changing the priority sets a new deadline.</span>
                </div>

                <div class="form-group">
                    <label for="remarks">3. Note for the staff member <span class="optional">Optional</span></label>
                    <input type="text" id="remarks" name="remarks" maxlength="255">
                </div>

                <button name="assign_personnel" class="btn btn-primary">Assign staff member</button>
            </form>
        </section>
    <?php
        }
    ?>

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
        <h2>Complaint details</h2>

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

    <section class="card">
        <h2>Assignment history</h2>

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
    </section>

<?php require_once "../includes/footer.php"; ?>
