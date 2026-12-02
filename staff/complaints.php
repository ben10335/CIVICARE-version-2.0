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
        $todo_label = "Needs a committee";
        $todo_button = "Assign committee";
        $intro = "Your task: give each new complaint a committee and a priority level.";
    }elseif($user["role"] === "dept_head"){
        $has_todo = true;
        $todo_label = "Needs a staff member";
        $todo_button = "Assign staff member";
        $intro = "Your task: choose a staff member for each complaint sent to your committee.";
    }elseif($user["role"] === "system_admin"){
        $intro = "You can view all complaints. Assigning is done by the LGU Administrator and the Committee Heads.";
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

    // How many complaints sit at each stage, so the list on the filter
    // says what is behind every choice before it is made.
    $status_counts = [];

    foreach($statuses as $one_status){
        $status_counts[$one_status] = 0;
    }

    // Find the complaints that wait for this user's action, and the
    // complaints that are past their deadline and still open.
    $todo_ids = [];
    $overdue_ids = [];

    foreach($all_rows as $row){

        if(isset($status_counts[$row["status"]])){
            $status_counts[$row["status"]] = $status_counts[$row["status"]] + 1;
        }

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
    </div>

    <!-- One list instead of eight buttons.
         Eight buttons across a line are read one by one before the
         right one is found, and on a narrow screen they wrapped into
         four ragged rows. The order is the order a person thinks in:
         everything first, then the two lists that are asking for
         something, then the stages of a complaint in the order they
         happen. -->
    <form method="get" class="card filter-card">

        <div class="filter-grid">

            <div class="form-group wide">

                <label for="show">Show</label>

                <select id="show" name="show" onchange="this.form.submit()">

                    <optgroup label="Everything">
                        <option value="all" <?php if($show === "all"){ echo "selected"; } ?>>
                            All complaints (<?php echo count($all_rows);?>)
                        </option>
                    </optgroup>

                    <optgroup label="Waiting for someone">
                        <?php
                            if($has_todo){
                        ?>
                            <option value="todo" <?php if($show === "todo"){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($todo_label);?> (<?php echo count($todo_ids);?>)
                            </option>
                        <?php
                            }
                        ?>
                        <option value="overdue" <?php if($show === "overdue"){ echo "selected"; } ?>>
                            Past the deadline (<?php echo count($overdue_ids);?>)
                        </option>
                    </optgroup>

                    <optgroup label="By stage">
                        <?php
                            foreach($statuses as $type){
                                $type_label = $type;

                                if($type === "Rejected"){
                                    $type_label = "Rejected / Invalid";
                                }
                        ?>
                            <option value="<?php echo m1h($type);?>" <?php if($show === $type){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($type_label);?> (<?php echo htmlspecialchars($status_counts[$type]);?>)
                            </option>
                        <?php
                            }
                        ?>
                    </optgroup>

                </select>

            </div>

            <div class="filter-buttons">
                <!-- For a browser with no script. The list submits
                     itself everywhere else. -->
                <button class="btn btn-primary">Show</button>
            </div>

        </div>

    </form>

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
            <!-- One row for each complaint, open from the start.
                 A clerk reading this list wants to know what was
                 reported, and hiding it behind an arrow made them
                 press once on every row to find out. The arrow is
                 still there to fold a row away once it is dealt
                 with. -->
            <div class="cmp-row">

                <div class="cmp-fold">

                    <div class="cmp-summary">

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
                            Submitted <?php echo htmlspecialchars(date("m/d/Y", strtotime($row["created_at"])));?>
                        </span>

                        <!-- Second line, right: the arrow and the button -->
                        <span class="cmp-controls">


                            <?php
                                // The button says the job, not the page. A
                                // clerk opening this list is here to give a
                                // complaint its committee, so that is what
                                // the button offers; the row above already
                                // shows everything "View complaint" used to
                                // be opened for.
                                //
                                // The row no longer folds, so the link needs no
                                // guard against opening it.
                                $go_label = "Open complaint";

                                if($has_todo){
                                    $go_label = $todo_button;
                                }
                            ?>
                            <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                               class="btn btn-small <?php if($needs_action){ echo "btn-primary"; } ?>"
                               ><?php echo htmlspecialchars($go_label);?></a>

                        </span>

                    </div>

                    <!-- What is hidden until the row is opened.
                         What the resident actually wrote comes first
                         and runs the whole width: it is the thing a
                         clerk is deciding about, and opening a second
                         page to read it was a click for nothing. -->
                    <div class="cmp-details">

                        <div class="cmp-field wide">
                            <small>What the resident reported</small>
                            <b class="cmp-said"><?php echo nl2br(htmlspecialchars($row["description"]));?></b>
                        </div>

                        <div class="cmp-field wide">
                            <small>Where it is</small>
                            <b>
                                <?php
                                    $place = [];

                                    if(($row["street"] ?? "") !== ""){
                                        $place[] = $row["street"];
                                    }

                                    $place[] = "Purok " . $row["purok"];

                                    if(($row["landmark"] ?? "") !== ""){
                                        $place[] = "near " . $row["landmark"];
                                    }

                                    echo htmlspecialchars(implode(", ", $place));
                                ?>
                            </b>
                        </div>

                        <div class="cmp-field">
                            <small>Committee</small>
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
                                        echo htmlspecialchars(date("m/d/Y", strtotime($row["deadline_at"])));
                                    }
                                ?>
                            </b>
                        </div>

                    </div>

                </div>

            </div>
        <?php
            }
        ?>
    </div>

<?php require_once "../includes/footer.php"; ?>