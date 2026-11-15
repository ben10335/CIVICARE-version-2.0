<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    if(isset($_GET["msg"]) && $_GET["msg"] === "not_found"){
        $message = "Complaint not found, or you are not allowed to open it.";
    }

    $statuses = ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"];

    // Statuses where the complaint is finished.
    $closed_statuses = ["Resolved", "Rejected"];

    // Only these two roles assign complaints, so only they have a
    // "Needs action" list. The text explains what the role should do.
    $has_todo = false;
    $todo_button = "";
    $intro = "These are the complaints assigned to you.";

    if($user["role"] === "lgu_admin"){
        $has_todo = true;
        $todo_button = "Assign Department";
        $intro = "Your task: give each new complaint a department and a priority level.";
    }elseif($user["role"] === "dept_head"){
        $has_todo = true;
        $todo_button = "Assign Personnel";
        $intro = "Your task: choose a staff member for each complaint sent to your department.";
    }elseif($user["role"] === "system_admin"){
        $intro = "You can view all complaints. Assigning is done by the LGU Administrator and the Department Heads.";
    }

    // What to show: "todo", "all", or one status (from ?show= in the address).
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

    if($show !== "todo" && $show !== "all" && !in_array($show, $statuses)){
        $show = "all";
    }

    $all_rows = [];

    try{
        // Each role gets a different list from the database.
        if($user["role"] === "system_admin" || $user["role"] === "lgu_admin"){
            $all_rows = $complaints->show_complaints("");
        }elseif($user["role"] === "dept_head"){
            $all_rows = $complaints->show_department_complaints($user["department_id"], "");
        }else{
            $all_rows = $complaints->show_personnel_complaints($user["id"], "");
        }
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load complaints.";
    }

    // Find the complaints that are waiting for this user's action:
    // no department yet (LGU Administrator) or no personnel yet (Department Head).
    $todo_ids = [];

    foreach($all_rows as $row){
        if(!in_array($row["status"], $closed_statuses)){
            if($user["role"] === "lgu_admin" && $row["department_name"] === null){
                $todo_ids[] = $row["id"];
            }

            if($user["role"] === "dept_head" && $row["personnel_first_name"] === null){
                $todo_ids[] = $row["id"];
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
        }elseif($row["status"] === $show){
            $rows[] = $row;
        }
    }

    $now = date("Y-m-d H:i:s");

    $page_title = "Complaints";
    require_once "../includes/header.php";
?>

    <h1>Complaints</h1>

    <p><?php echo htmlspecialchars($intro);?></p>

    <p>
        <?php
            if($has_todo){
        ?>
            <a href="complaints.php?show=todo" class="btn btn-small <?php if($show === "todo"){ echo "btn-primary"; }else{ echo "btn-light"; } ?>">
                Needs action (<?php echo count($todo_ids);?>)
            </a>
        <?php
            }
        ?>

        <a href="complaints.php?show=all" class="btn btn-small <?php if($show === "all"){ echo "btn-primary"; }else{ echo "btn-light"; } ?>">
            All (<?php echo count($all_rows);?>)
        </a>

        <?php
            foreach($statuses as $type){
        ?>
            <a href="complaints.php?show=<?php echo urlencode($type);?>" class="btn btn-small <?php if($show === $type){ echo "btn-primary"; }else{ echo "btn-light"; } ?>">
                <?php echo htmlspecialchars($type);?>
            </a>
        <?php
            }
        ?>
    </p>

    <?php
        if(count($rows) === 0){
            if($show === "todo"){
    ?>
        <div class="alert alert-success">Nothing needs your action right now.</div>
    <?php
            }else{
    ?>
        <p>No complaints found.</p>
    <?php
            }
        }

        foreach($rows as $row){
            $needs_action = in_array($row["id"], $todo_ids);
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["subject"]);?></h2>

            <p class="muted">
                <?php echo htmlspecialchars($row["reference_no"]);?> |
                <?php echo htmlspecialchars($row["category_name"]);?> |
                Submitted <?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?>
            </p>

            <p>
                <strong>Status:</strong> <?php echo htmlspecialchars($row["status"]);?><br>

                <strong>Department:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "Not assigned yet");?><br>

                <strong>Personnel:</strong>
                <?php
                    if($row["personnel_first_name"] === null){
                        echo "Not assigned yet";
                    }else{
                        echo htmlspecialchars($row["personnel_first_name"] . " " . $row["personnel_last_name"]);
                    }
                ?><br>

                <strong>Priority:</strong> <?php echo htmlspecialchars($row["priority"] ?? "Not set");?><br>

                <strong>Deadline:</strong>
                <?php
                    if($row["deadline_at"] === null){
                        echo "Not set";
                    }else{
                        echo htmlspecialchars(date("M j, Y", strtotime($row["deadline_at"])));

                        // Past the deadline and still not finished.
                        if($row["deadline_at"] < $now && !in_array($row["status"], $closed_statuses)){
                            echo " <strong>(Overdue)</strong>";
                        }
                    }
                ?>
            </p>

            <?php
                if($needs_action){
            ?>
                <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>" class="btn btn-primary"><?php echo htmlspecialchars($todo_button);?></a>
            <?php
                }else{
            ?>
                <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>" class="btn btn-light">Open</a>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
