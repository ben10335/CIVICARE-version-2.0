<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // Complaint records carry the resident's words, their purok, and
    // their photos. The System Administrator does not need them to keep
    // the system running, so the page is refused here and not merely
    // hidden from the menu.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_view_complaint_records($user["role"])){
        $policy->block($user["id"], "staff/complaints.php");
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "not_found"){
        $message = "Complaint not found, or you are not allowed to open it.";
    }

    // Sent back here after a complaint was saved.
    if(isset($_GET["msg"]) && $_GET["msg"] === "saved"){
        $message = "The complaint was updated.";
        $message_type = "success";
    }

    $statuses = ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"];

    // Statuses where the complaint is finished.
    $closed_statuses = ["Resolved", "Rejected"];

    // Only these two roles assign complaints, so only they have a
    // "needs action" list. The text tells the user what to do.
    $has_todo = false;
    $todo_label = "";
    $todo_button = "";
    $intro = "These are the complaints assigned to you.";

    if($user["role"] === "lgu_admin"){
        $has_todo = true;
        $todo_label = "Needs a department";
        $todo_button = "Assign department";
        $intro = "Your task: give each new complaint a department and a priority level.";
    }elseif($user["role"] === "dept_head"){
        $has_todo = true;
        $todo_label = "Needs a staff member";
        $todo_button = "Assign staff member";
        $intro = "Your task: choose a staff member for each complaint sent to your department.";
    }elseif($user["role"] === "system_admin"){
        $intro = "You can view all complaints. Assigning is done by the LGU Administrator and the Department Heads.";
    }

    // What to show: "todo", "all", "overdue", or one status (from ?show= in the address).
    $show = trim($_GET["show"] ?? "");

    if($show === ""){
        if($has_todo){
            $show = "todo";
        }else{
            $show = "all";
        }
    }

    if($show === "todo" && !$has_todo){
        $show = "all";
    }

    if($show !== "todo" && $show !== "all" && $show !== "overdue" && !in_array($show, $statuses)){
        $show = "all";
    }

    $all_rows = [];

    try{
        // Each role gets a different list from the database.
        if($user["role"] === "system_admin" || $user["role"] === "lgu_admin"){
            $all_rows = $complaints->show_complaints();
        }elseif($user["role"] === "dept_head"){
            $all_rows = $complaints->show_department_complaints($user["department_id"]);
        }else{
            $all_rows = $complaints->show_personnel_complaints($user["id"]);
        }
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load complaints.";
    }

    $now = date("Y-m-d H:i:s");

    // Find the complaints that wait for this user's action, and the
    // complaints that are past their deadline and still open.
    $todo_ids = [];
    $overdue_ids = [];

    foreach($all_rows as $row){
        if(!in_array($row["status"], $closed_statuses)){
            if($user["role"] === "lgu_admin" && $row["department_id"] === null){
                $todo_ids[] = $row["id"];
            }

            if($user["role"] === "dept_head" && $row["assigned_personnel_id"] === null){
                $todo_ids[] = $row["id"];
            }

            if($row["deadline_at"] !== null && $row["deadline_at"] < $now){
                $overdue_ids[] = $row["id"];
            }
        }
    }

    // Keep only the complaints that match the chosen button.
    $rows = [];

    foreach($all_rows as $row){
        if($show === "all"){
            $rows[] = $row;
        }elseif($show === "todo"){
            if(in_array($row["id"], $todo_ids)){
                $rows[] = $row;
            }
        }elseif($show === "overdue"){
            if(in_array($row["id"], $overdue_ids)){
                $rows[] = $row;
            }
        }elseif($row["status"] === $show){
            $rows[] = $row;
        }
    }

    $page_title = "Complaints";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro">
        <p class="eyebrow">Complaint records</p>
        <h1>Complaints</h1>
        <p><?php echo htmlspecialchars($intro);?></p>
    </div>

    <!-- Filter buttons. The chosen one is yellow. -->
    <div class="button-row filter-row">
        <?php
            if($has_todo){
        ?>
            <a href="complaints.php?show=todo" class="btn btn-small <?php if($show === "todo"){ echo "btn-primary"; } ?>">
                <?php echo htmlspecialchars($todo_label);?> (<?php echo count($todo_ids);?>)
            </a>
        <?php
            }
        ?>

        <a href="complaints.php?show=all" class="btn btn-small <?php if($show === "all"){ echo "btn-primary"; } ?>">
            All (<?php echo count($all_rows);?>)
        </a>

        <a href="complaints.php?show=overdue" class="btn btn-small <?php if($show === "overdue"){ echo "btn-primary"; } ?>">
            Overdue (<?php echo count($overdue_ids);?>)
        </a>

        <?php
            foreach($statuses as $type){
                $type_label = $type;

                if($type === "Rejected"){
                    $type_label = "Rejected / Invalid";
                }
        ?>
            <a href="complaints.php?show=<?php echo urlencode($type);?>" class="btn btn-small <?php if($show === $type){ echo "btn-primary"; } ?>">
                <?php echo htmlspecialchars($type_label);?>
            </a>
        <?php
            }
        ?>
    </div>

    <?php
        if(count($rows) === 0){
            if($show === "todo"){
    ?>
        <div class="alert alert-success">Nothing needs your action right now.</div>
    <?php
            }else{
    ?>
        <section class="card">
            <p class="muted">No complaints found.</p>
        </section>
    <?php
            }
        }
    ?>

    <div class="cmp-list">
        <?php
            foreach($rows as $row){
                $needs_action = in_array($row["id"], $todo_ids);
                $is_overdue = in_array($row["id"], $overdue_ids);

                // Used for the colour of the status label, example: "under-investigation".
                $status_class = str_replace(" ", "-", strtolower($row["status"]));

                $status_text = $row["status"];

                if($row["status"] === "Rejected"){
                    $status_text = "Rejected / Invalid";
                }
        ?>
            <!-- One row for each complaint. The details open underneath
                 when the row is pressed; <details> does this on its own,
                 so no JavaScript is needed. -->
            <div class="cmp-row">

                <details class="cmp-fold">

                    <summary class="cmp-summary">

                        <!-- First line, left: what the complaint is about -->
                        <span class="cmp-title"><?php echo htmlspecialchars($row["subject"]);?></span>

                        <!-- First line, far right: where it stands -->
                        <span class="cmp-badges">
                            <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>

                            <?php
                                if($is_overdue){
                            ?>
                                <span class="status overdue">Overdue</span>
                            <?php
                                }
                            ?>
                        </span>

                        <!-- Second line, left: where it came from -->
                        <span class="cmp-meta">
                            <?php echo htmlspecialchars($row["reference_no"]);?>
                            &middot;
                            <?php echo htmlspecialchars($row["category_name"]);?>
                            &middot;
                            Submitted <?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?>
                        </span>

                        <!-- Second line, right: the arrow and the button -->
                        <span class="cmp-controls">

                            <span class="cmp-chevron" aria-hidden="true">
                                <svg class="icon" viewBox="0 0 24 24">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </span>

                            <?php
                                // The link sits inside the summary, so a press
                                // on it must not also fold the row open.
                                if($needs_action){
                            ?>
                                <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                                   class="btn btn-small btn-primary"
                                   onclick="event.stopPropagation();"><?php echo htmlspecialchars($todo_button);?></a>
                            <?php
                                }else{
                            ?>
                                <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                                   class="btn btn-small"
                                   onclick="event.stopPropagation();">View complaint</a>
                            <?php
                                }
                            ?>

                        </span>

                    </summary>

                    <!-- What is hidden until the row is opened -->
                    <div class="cmp-details">

                        <div class="cmp-field">
                            <small>Department</small>
                            <b><?php echo htmlspecialchars($row["department_name"] ?? "Not assigned yet");?></b>
                        </div>

                        <div class="cmp-field">
                            <small>Staff member</small>
                            <b>
                                <?php
                                    if($row["personnel_first_name"] === null){
                                        echo "Not assigned yet";
                                    }else{
                                        echo htmlspecialchars($row["personnel_first_name"] . " " . $row["personnel_last_name"]);
                                    }
                                ?>
                            </b>
                        </div>

                        <div class="cmp-field">
                            <small>Priority</small>
                            <b>
                                <?php
                                    // The priority is only set when the complaint is assigned.
                                    if($row["deadline_at"] === null){
                                        echo "Not set";
                                    }else{
                                        echo htmlspecialchars($row["priority"]);
                                    }
                                ?>
                            </b>
                        </div>

                        <div class="cmp-field">
                            <small>Deadline</small>
                            <b>
                                <?php
                                    if($row["deadline_at"] === null){
                                        echo "Not set";
                                    }else{
                                        echo htmlspecialchars(date("M j, Y", strtotime($row["deadline_at"])));
                                    }
                                ?>
                            </b>
                        </div>

                    </div>

                </details>

            </div>
        <?php
            }
        ?>
    </div>

<?php require_once "../includes/footer.php"; ?>