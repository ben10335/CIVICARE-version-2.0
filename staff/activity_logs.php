<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    // Plain words for every kind of action. An action that is not
    // listed here is shown as it was saved.
    $action_words = [
        "login"                        => "Logged in",
        "logout"                       => "Logged out",
        "session_timeout"              => "Was logged out after being idle",
        "login_failed"                 => "Tried to log in with a wrong password",
        "citizen_verification"         => "Decided on a resident's verification",
        "citizen_registered"           => "Created a resident account",
        "staff_created"                => "Created a staff account",
        "account_status_changed"       => "Turned a staff account on or off",
        "department_created"           => "Added a department",
        "department_updated"           => "Changed a department",
        "department_status_changed"    => "Hid or showed a department",
        "category_created"             => "Added a complaint category",
        "category_updated"             => "Changed a complaint category",
        "category_status_changed"      => "Hid or showed a complaint category",
        "complaint_submitted"          => "Submitted a complaint",
        "complaint_department_assigned"=> "Sent a complaint to a department",
        "complaint_personnel_assigned" => "Gave a complaint to a staff member",
        "complaint_status_updated"     => "Updated the status of a complaint",
        "feedback_sent"                => "Sent a rating",
        "setting_updated"              => "Changed a system setting",
    ];

    $rows = [];
    $actions = [];
    $totals = [];

    // The filter: "" means every kind of action.
    $show = $_GET["show"] ?? "";

    try{
        $actions = $logs->show_actions();
        $totals = $logs->show_total();

        if($show === ""){
            $rows = $logs->show_logs();
        }else{
            $rows = $logs->show_logs_by_action($show);
        }
    }catch(PDOException $e){
        error_log("Activity log error: " . $e->getMessage());
        $message = "Unable to load the activity log.";
    }

    $total = 0;

    if(count($totals) > 0){
        $total = $totals[0]["total"];
    }

    $page_title = "Activity Log";
    require_once "../includes/header.php";
?>

    <div class="page-intro">
        <h1>Activity Log</h1>
        <p>This page shows what the users did in the system. The newest 100 records are shown.</p>
    </div>

    <section class="card">
        <h2>Show only</h2>

        <p>
            <a class="btn btn-small <?php if($show === ""){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="activity_logs.php">
                <?php echo htmlspecialchars("Everything (" . $total . ")");?>
            </a>

            <?php
                foreach($actions as $row){
                    $label = $row["action"];

                    if(isset($action_words[$row["action"]])){
                        $label = $action_words[$row["action"]];
                    }
            ?>
                <a class="btn btn-small <?php if($show === $row["action"]){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="activity_logs.php?show=<?php echo urlencode($row["action"]);?>">
                    <?php echo htmlspecialchars($label . " (" . $row["total"] . ")");?>
                </a>
            <?php
                }
            ?>
        </p>

        <?php
            if(count($rows) === 0){
        ?>
            <p class="muted">There is nothing to show here yet.</p>
        <?php
            }
        ?>
    </section>

    <?php
        foreach($rows as $row){
            $what = $row["action"];

            if(isset($action_words[$row["action"]])){
                $what = $action_words[$row["action"]];
            }
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($what);?></h2>

            <p>
                <strong>Who:</strong>
                <?php
                    // user_id is empty when the person was not logged in,
                    // for example a log in with an unknown email.
                    if($row["first_name"] === null){
                        echo "Unknown visitor";
                    }else{
                        echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);
                        echo " (" . htmlspecialchars($auth->role_label($row["role"])) . ")";
                    }
                ?><br>

                <strong>When:</strong> <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["created_at"])));?><br>

                <strong>From:</strong>
                <?php
                    if($row["ip_address"] === null){
                        echo "Not recorded";
                    }else{
                        echo htmlspecialchars($row["ip_address"]);
                    }
                ?>
            </p>

            <?php
                if($row["details"] !== null){
            ?>
                <p><strong>Details:</strong> <?php echo htmlspecialchars($row["details"]);?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
