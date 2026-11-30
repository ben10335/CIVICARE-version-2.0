<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    // The log is a record of who did what, so it names the account that
    // acted. Whoever looks after the accounts sees that name in full;
    // the rest of the resident's record is still closed to them.
    $policy = new RolePolicy($pdo);

    $user = $auth->user();

    $mask_residents = !$policy->can_view_account_name($user["role"]);

    // The email on a failed sign-in is the account that was tried, which
    // is the point of the record. It is shown in full to whoever manages
    // the accounts; only the resident's name is masked.
    $show_email = $policy->can_view_account_email($user["role"]);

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
        "complaint_status_changed"     => "Updated the status of a complaint",
        "report_downloaded"            => "Downloaded a report",
        "login_blocked"                => "Was blocked from logging in",
        "forced_logout"                => "Was logged out by the system",
        "access_denied"                => "Opened a page they are not allowed to use",
        "password_reset"               => "Reset an account password",
    ];

    // Plain words for the group filter buttons. Each one stands for a
    // fixed list of actions kept in ActivityLogs::log_groups().
    $group_words = [
        "logins"        => "Successful logins",
        "failed_logins" => "Failed login attempts",
        "logouts"       => "Logouts",
        "accounts"      => "Account activities",
        "settings"      => "Configuration changes",
        "security"      => "Security events",
    ];

    // Whether the action went through or was refused. This is read from
    // the action itself, which the system records; nothing is guessed
    // and no new column was added to store it.
    $refused_actions = ["login_failed", "login_blocked", "access_denied", "forced_logout"];

    // Plain words for the part of the system an action belongs to.
    $module_words = [
        "users"           => "User accounts",
        "system_settings" => "System settings",
        "pages"           => "Page access",
        "departments"     => "Departments",
        "complaints"      => "Complaints",
        "reports"         => "Reports",
        "complaint_evidence" => "Complaint evidence",
    ];

    $rows = [];
    $actions = [];
    $totals = [];
    $group_counts = [];

    // The System Administrator filters by group of actions; the LGU
    // Administrator keeps the per-action buttons it already had.
    $show = $_GET["show"] ?? "";
    $group = $_GET["group"] ?? "";

    if(!$mask_residents){
        $group = "";
    }

    if($group !== "" && !isset($group_words[$group])){
        $group = "";
    }

    try{
        $actions = $logs->show_actions();
        $totals = $logs->show_total();

        if($mask_residents){
            $group_counts = $logs->show_group_counts();
        }

        if($group !== ""){
            $rows = $logs->show_logs_by_group($group);
        }elseif($show === ""){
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

    if($mask_residents){
        $page_title = "Activity Log";
    }
    require_once "../includes/header.php";
?>

    <?php
        if($mask_residents){
    ?>
        <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Dashboard</a>
    <?php
        }
    ?>

    <div class="page-intro">
        <?php
            if($mask_residents){
        ?>
            <p class="eyebrow">Setup</p>
            <h1>Activity log</h1>
        <?php
            }else{
        ?>
            <h1>Activity Log</h1>
        <?php
            }
        ?>
    </div>

    <section class="card">
        <h2>Show only</h2>

        <p>
            <?php
                if($mask_residents){
            ?>
                <a class="btn btn-small <?php if($group === ""){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="activity_logs.php">
                    <?php echo htmlspecialchars("All activities (" . $total . ")");?>
                </a>

                <?php
                    foreach($group_words as $group_key => $group_label){
                        // A button is only offered when there is
                        // something behind it, so no filter leads to an
                        // empty page.
                        if(isset($group_counts[$group_key]) && $group_counts[$group_key] > 0){
                ?>
                    <a class="btn btn-small <?php if($group === $group_key){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="activity_logs.php?group=<?php echo urlencode($group_key);?>">
                        <?php echo htmlspecialchars($group_label . " (" . $group_counts[$group_key] . ")");?>
                    </a>
                <?php
                        }
                    }
                ?>
            <?php
                }else{
            ?>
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
                    if($row["first_name"] === null){
                        echo "Unknown visitor";
                    }else{
                        $who = $row["first_name"] . " " . $row["last_name"];

                        if($mask_residents && $row["role"] === "citizen"){
                            $who = $policy->mask_name($who);
                        }

                        echo htmlspecialchars($who);
                        echo " (" . htmlspecialchars($auth->role_label($row["role"])) . ")";
                    }
                ?><br>

                <strong>When:</strong> <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["created_at"])));?>

                <?php
                    // The address the action came from is NOT shown here.
                    // This page is the record of ordinary work - who
                    // assigned what, who changed a setting - and an
                    // address answers no question a person asks of it. It
                    // is still written to activity_logs.ip_address, so the
                    // audit trail is whole, and it is still shown on
                    // staff/login_monitoring.php, where the whole point of
                    // the page is where a sign-in came from.
                ?>

                <?php
                    // The part of the system and whether the action went
                    // through. Both are read from what the log already
                    // stores, so nothing here is invented.
                    if($mask_residents){
                ?>
                    <br>
                    <strong>Part of the system:</strong>
                    <?php
                        if($row["entity_type"] === null){
                            echo "Not recorded";
                        }elseif(isset($module_words[$row["entity_type"]])){
                            echo htmlspecialchars($module_words[$row["entity_type"]]);
                        }else{
                            echo htmlspecialchars($row["entity_type"]);
                        }
                    ?>

                    <br>
                    <strong>Result:</strong>
                    <?php
                        if(in_array($row["action"], $refused_actions)){
                            echo "Refused";
                        }else{
                            echo "Done";
                        }
                    ?>
                <?php
                    }
                ?>
            </p>

            <?php
                if($row["details"] !== null){
                    $details = $row["details"];

                    // A failed login stores the email that was typed.
                    // That email is the whole point of the record, so it
                    // is only masked for a role that does not look after
                    // the accounts.
                    if(!$show_email && $row["action"] === "login_failed"){
                        $parts = explode(" ", $details);
                        $last = array_pop($parts);

                        if(strpos($last, "@") !== false){
                            $parts[] = $policy->mask_email($last);
                            $details = implode(" ", $parts);
                        }
                    }
            ?>
                <p><strong>Details:</strong> <?php echo htmlspecialchars($details);?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>