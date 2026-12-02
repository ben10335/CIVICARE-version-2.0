<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    // The audit trail belongs to the System Administrator. It is
    // the record of who opened the system and what was changed in
    // the accounts, which is that role's work and nobody else's.
    $auth->require_role(["system_admin"]);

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

    // Plain words for every action. Written the way a barangay staff
    // member would say it out loud, not the way the database stores it.
    $action_words = [
        "login"                        => "Signed in",
        "logout"                       => "Signed out",
        "session_timeout"              => "Signed out after being away too long",
        "login_failed"                 => "Typed a wrong password",
        "login_blocked"                => "Locked out after too many wrong passwords",
        "forced_logout"                => "Signed out by the system",
        "access_denied"                => "Tried to open a page they are not allowed to see",
        "staff_created"                => "Made a new staff account",
        "citizen_registered"           => "Made a new resident account",
        "account_status_changed"       => "Turned an account on or off",
        "password_reset"               => "Changed an account password",
        "setting_updated"              => "Changed a system setting",
        "citizen_verification"         => "Decided on a resident's verification",
        "department_created"           => "Added a committee",
        "department_updated"           => "Changed a committee",
        "department_status_changed"    => "Hid or showed a committee",
        "category_created"             => "Added a complaint category",
        "category_updated"             => "Changed a complaint category",
        "category_status_changed"      => "Hid or showed a complaint category",
        "complaint_submitted"          => "Sent a complaint",
        "complaint_department_assigned"=> "Sent a complaint to a committee",
        "complaint_personnel_assigned" => "Gave a complaint to a staff member",
        "complaint_status_updated"     => "Updated the status of a complaint",
        "complaint_status_changed"     => "Updated the status of a complaint",
        "feedback_sent"                => "Sent a rating",
        "report_downloaded"            => "Downloaded a report",
    ];

    // What this page is for, now that Login monitoring answers every
    // question about signing in and out. Here the question is what
    // somebody changed: an account made, turned off or given a new
    // password, a setting altered, or a page they were refused.
    // Nothing is listed in both places.
    $log_groups = [
        "accounts" => ["staff_created", "citizen_registered", "account_status_changed", "password_reset"],
        "settings" => ["setting_updated"],
        "refused"  => ["access_denied"],
    ];

    $group_words = [
        "accounts" => "Account changes",
        "settings" => "Setting changes",
        "refused"  => "Blocked pages",
    ];

    // Signing in and signing out say everything in the heading, so the
    // line underneath them would only repeat it. The rest keep theirs,
    // because that is where the useful part is: which page was refused,
    // which account was changed.
    $plain_actions = ["login", "logout", "session_timeout", "forced_logout"];

    $sysadmin_actions = [];

    foreach($log_groups as $group_actions){
        foreach($group_actions as $one_action){
            $sysadmin_actions[$one_action] = true;
        }
    }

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

            // The System Administrator's log is built here rather than
            // asked for one filter at a time, so that the number on each
            // button is the number of records that button will actually
            // show. The newest hundred records are read once and the
            // rest of this page works from them.
            $kept = [];

            foreach($logs->show_logs() as $one_row){

                // Barangay work - complaints, ratings, committees,
                // reports - is not this role's business.
                if(!isset($sysadmin_actions[$one_row["action"]])){
                    continue;
                }

                // A resident signing in and out is barangay business
                // too. What is watched here is the staff: who opened
                // the system, who could not, and who changed an
                // account. A sign-in with no account behind it is kept,
                // because that is somebody trying to get in.
                if($one_row["role"] === "citizen"){
                    continue;
                }

                $kept[] = $one_row;
            }

            $group_counts = [];

            foreach($log_groups as $group_key => $group_actions){
                $group_counts[$group_key] = 0;

                foreach($kept as $one_row){
                    if(in_array($one_row["action"], $group_actions)){
                        $group_counts[$group_key] = $group_counts[$group_key] + 1;
                    }
                }
            }

            $rows = [];

            foreach($kept as $one_row){
                if($group === "" || in_array($one_row["action"], $log_groups[$group])){
                    $rows[] = $one_row;
                }
            }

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

    // The count beside "Everything" is the number of records this page
    // will show, not the number the whole table holds.
    if($mask_residents){
        $total = count($kept ?? []);
    }

    $page_title = "Activity Log";

    if($mask_residents){
        $page_title = "Activity Log";
    }
    require_once "../includes/header.php";
?>

    <div class="page-intro">
        <?php
            if($mask_residents){
        ?>
            <p class="eyebrow">Security and audit</p>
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
                    <?php echo htmlspecialchars("Everything (" . $total . ")");?>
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

                <strong>When:</strong> <?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($row["created_at"])));?>
            </p>

            <?php
                // A line that only repeats the heading above it is left
                // out; there is nothing in it to read.
                if(
                    $row["details"] !== null
                    && !in_array($row["action"], $plain_actions)
                    && strcasecmp(trim($row["details"]), $what) !== 0
                ){
                    $details = $row["details"];

                    // A failed sign-in stores the email that was
                    // typed, and that email is the whole point of the
                    // record: without it there is no telling which
                    // account somebody was trying to get into. It is
                    // masked only when the account behind it belongs to
                    // a resident, which the System Administrator's log
                    // no longer shows at all.
                    if(!$show_email && $row["role"] === "citizen" && $row["action"] === "login_failed"){
                        $parts = explode(" ", $details);
                        $last = array_pop($parts);

                        if(strpos($last, "@") !== false){
                            $parts[] = $policy->mask_email($last);
                            $details = implode(" ", $parts);
                        }
                    }
            ?>
                <p><strong>More:</strong> <?php echo htmlspecialchars($details);?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>