<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
    $accounts = new MemberAccounts($pdo);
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
            $message = "Please select a department.";
        }elseif(!in_array($priority, $priorities)){
            $message = "Please select a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "Remarks must be 255 characters or fewer.";
        }else{
            try{
                $department = $accounts->show_department($department_id);

                if(count($department) === 0 || $department[0]["is_active"] != 1){
                    $message = "Please select an active department.";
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

    // Assign the complaint to personnel (Department Head of that department only)
    if(isset($_POST["assign_personnel"])){
        $auth->check_csrf();

        $personnel_id = trim($_POST["personnel_id"] ?? "");
        $priority     = trim($_POST["priority"] ?? "");
        $remarks      = trim($_POST["remarks"] ?? "");

        if($user["role"] !== "dept_head"){
            $message = "Only the Department Head can assign personnel.";
        }elseif(in_array($complaint["status"], $closed_statuses)){
            $message = "This complaint is already closed.";
        }elseif(!filter_var($personnel_id, FILTER_VALIDATE_INT)){
            $message = "Please select a staff member.";
        }elseif(!in_array($priority, $priorities)){
            $message = "Please select a priority level.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "Remarks must be 255 characters or fewer.";
        }else{
            try{
                // The staff member must belong to the head's own department.
                $person = $complaints->show_department_person($personnel_id, $user["department_id"]);

                if(count($person) === 0){
                    $message = "Please select a staff member from your department.";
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
            $departments = $accounts->show_active_departments();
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

    $page_title = "Complaint " . $complaint["reference_no"];
    require_once "../includes/header.php";
?>

    <h1>Complaint <?php echo htmlspecialchars($complaint["reference_no"]);?></h1>

    <p><a href="complaints.php">Back to complaints</a></p>

    <section class="card">
        <h2><?php echo htmlspecialchars($complaint["subject"]);?></h2>

        <dl class="details">
            <dt>Status</dt>
            <dd><?php echo htmlspecialchars($complaint["status"]);?></dd>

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
                <?php echo htmlspecialchars($complaint["citizen_first_name"] . " " . $complaint["citizen_last_name"]);?>
                <?php
                    if($complaint["citizen_contact_number"] !== null && $complaint["citizen_contact_number"] !== ""){
                        echo "(" . htmlspecialchars($complaint["citizen_contact_number"]) . ")";
                    }
                ?>
            </dd>

            <dt>Submitted</dt>
            <dd><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($complaint["created_at"])));?></dd>
        </dl>

        <h3>Photo evidence</h3>

        <?php
            if(count($photos) === 0){
        ?>
            <p class="muted">No photos were uploaded.</p>
        <?php
            }

            foreach($photos as $photo){
        ?>
            <a href="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>">
                <img src="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>" alt="Photo evidence" width="150">
            </a>
        <?php
            }
        ?>
    </section>

    <section class="card">
        <h2>Current Assignment</h2>

        <dl class="details">
            <dt>Department</dt>
            <dd><?php echo htmlspecialchars($complaint["department_name"] ?? "Not assigned");?></dd>

            <dt>Personnel</dt>
            <dd>
                <?php
                    if($complaint["personnel_first_name"] === null){
                        echo "Not assigned";
                    }else{
                        echo htmlspecialchars($complaint["personnel_first_name"] . " " . $complaint["personnel_last_name"]);
                    }
                ?>
            </dd>

            <dt>Priority</dt>
            <dd><?php echo htmlspecialchars($complaint["priority"] ?? "Not set");?></dd>

            <dt>Deadline</dt>
            <dd>
                <?php
                    if($complaint["deadline_at"] === null){
                        echo "Not set";
                    }else{
                        echo htmlspecialchars(date("M j, Y g:i A", strtotime($complaint["deadline_at"])));

                        if($complaint["deadline_at"] < $now && !$is_closed){
                            echo " <strong>(Overdue)</strong>";
                        }
                    }
                ?>
            </dd>
        </dl>
    </section>

    <?php
        if($user["role"] === "lgu_admin" && !$is_closed){
    ?>
        <section class="card">
            <h2>Assign Department</h2>

            <?php
                if($complaint["department_id"] !== null){
            ?>
                <p class="muted">Choosing a different department removes the assigned personnel.</p>
            <?php
                }
            ?>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="department_id">Department</label>
                    <select id="department_id" name="department_id" required>
                        <option value="">Select a department</option>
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
                    <label for="priority">Priority level</label>
                    <select id="priority" name="priority" required>
                        <option value="">Select a priority</option>
                        <?php
                            foreach($priorities as $level){
                        ?>
                            <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($level);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                    <p class="form-hint">The deadline is set from the priority level.</p>
                </div>

                <div class="form-group">
                    <label for="remarks">Remarks (optional)</label>
                    <input type="text" id="remarks" name="remarks" maxlength="255">
                </div>

                <button name="assign_department" class="btn btn-primary">Assign Department</button>
            </form>
        </section>
    <?php
        }

        if($user["role"] === "dept_head" && !$is_closed){
    ?>
        <section class="card">
            <h2>Assign Personnel</h2>

            <?php
                if(count($personnel) === 0){
            ?>
                <p class="muted">Your department has no active personnel accounts yet.</p>
            <?php
                }
            ?>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="personnel_id">Responsible personnel</label>
                    <select id="personnel_id" name="personnel_id" required>
                        <option value="">Select a staff member</option>
                        <?php
                            foreach($personnel as $person){
                        ?>
                            <option value="<?php echo htmlspecialchars($person["id"]);?>" <?php if($complaint["assigned_personnel_id"] == $person["id"]){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($person["first_name"] . " " . $person["last_name"]);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="priority">Priority level</label>
                    <select id="priority" name="priority" required>
                        <?php
                            foreach($priorities as $level){
                        ?>
                            <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($level);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                    <p class="form-hint">Changing the priority sets a new deadline.</p>
                </div>

                <div class="form-group">
                    <label for="remarks">Remarks (optional)</label>
                    <input type="text" id="remarks" name="remarks" maxlength="255">
                </div>

                <button name="assign_personnel" class="btn btn-primary">Assign Personnel</button>
            </form>
        </section>
    <?php
        }
    ?>

    <section class="card">
        <h2>Assignment History</h2>

        <div class="table-wrap">
            <table>
                <tr>
                    <th>Date</th>
                    <th>Assigned to</th>
                    <th>Priority</th>
                    <th>Deadline</th>
                    <th>Assigned by</th>
                    <th>Remarks</th>
                </tr>
                <?php
                    if(count($assignments) === 0){
                ?>
                    <tr>
                        <td colspan="6">This complaint has not been assigned yet.</td>
                    </tr>
                <?php
                    }

                    foreach($assignments as $assignment){
                ?>
                    <tr>
                        <td><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($assignment["created_at"])));?></td>
                        <td>
                            <?php
                                if($assignment["assignment_type"] === "Department"){
                                    echo htmlspecialchars($assignment["department_name"]);
                                }else{
                                    echo htmlspecialchars($assignment["personnel_first_name"] . " " . $assignment["personnel_last_name"]);
                                }
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($assignment["priority"] ?? "");?></td>
                        <td><?php echo htmlspecialchars(date("M j, Y", strtotime($assignment["deadline_at"])));?></td>
                        <td><?php echo htmlspecialchars($assignment["assigner_first_name"] . " " . $assignment["assigner_last_name"]);?></td>
                        <td><?php echo htmlspecialchars($assignment["remarks"] ?? "");?></td>
                    </tr>
                <?php
                    }
                ?>
            </table>
        </div>
    </section>

<?php require_once "../includes/footer.php"; ?>
