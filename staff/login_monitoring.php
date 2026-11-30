<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin"]);

    $logs = new ActivityLogs($pdo);
    $policy = new RolePolicy($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // Everything on this page comes from the activity_logs table that
    // Auth::login() and Auth::logout() already write. No new table, no
    // new column, and no figure that the system does not actually
    // record. A resident's name and the email typed into a failed login
    // are masked, because watching the sign-ins does not require
    // knowing which resident it was.
    $mask_residents = !$policy->can_view_citizen_details($user["role"]);

    $action_words = [
        "login"           => "Signed in",
        "login_failed"    => "Wrong password",
        "login_blocked"   => "Blocked, account is off",
        "logout"          => "Signed out",
        "session_timeout" => "Signed out after being idle",
        "forced_logout"   => "Signed out by the system",
    ];

    $action_notes = [
        "login"           => "Email and password were correct",
        "login_failed"    => "Email or password did not match",
        "login_blocked"   => "The account was turned off",
        "logout"          => "Pressed the log out button",
        "session_timeout" => "30 minutes without a page visit",
        "forced_logout"   => "The account was turned off while signed in",
    ];

    // Which kind of record to show (?show= in the address). Anything
    // that is not a sign-in action falls back to all of them.
    $show = trim($_GET["show"] ?? "");

    if(!in_array($show, $logs->login_actions())){
        $show = "";
    }

    $rows = [];
    $counts = [];

    try{
        $counts = $logs->show_login_counts();
        $rows = $logs->show_login_logs($show);
    }catch(PDOException $e){
        error_log("Login monitoring error: " . $e->getMessage());
        $message = "The sign-in records could not be loaded.";
    }

    // Turn the rows of counts into one list that is easy to read from.
    $count_by_action = [];
    $newest_by_action = [];
    $total_records = 0;

    foreach($counts as $count_row){
        $count_by_action[$count_row["action"]] = (int) $count_row["total"];
        $newest_by_action[$count_row["action"]] = $count_row["newest"];
        $total_records = $total_records + (int) $count_row["total"];
    }

    $page_title = "Login Monitoring";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Dashboard</a>

    <div class="page-intro">
        <p class="eyebrow">Security and audit</p>
        <h1>Login monitoring</h1>
        <p>Who signed in, who failed, and who signed out. The newest 100 records are shown.</p>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Successful sign-ins</p>
            <p class="stat-value">
                <?php
                    if(isset($count_by_action["login"])){
                        echo htmlspecialchars($count_by_action["login"]);
                    }else{
                        echo "0";
                    }
                ?>
            </p>
            <p class="stat-note">
                <?php
                    if(isset($newest_by_action["login"])){
                        echo "Last: " . htmlspecialchars(date("M j, Y g:i A", strtotime($newest_by_action["login"])));
                    }else{
                        echo "None recorded yet";
                    }
                ?>
            </p>
        </div>

        <div class="stat-card <?php if(isset($count_by_action["login_failed"])){ echo "warn"; } ?>">
            <p class="stat-label">Wrong passwords</p>
            <p class="stat-value">
                <?php
                    if(isset($count_by_action["login_failed"])){
                        echo htmlspecialchars($count_by_action["login_failed"]);
                    }else{
                        echo "0";
                    }
                ?>
            </p>
            <p class="stat-note">
                <?php
                    if(isset($newest_by_action["login_failed"])){
                        echo "Last: " . htmlspecialchars(date("M j, Y g:i A", strtotime($newest_by_action["login_failed"])));
                    }else{
                        echo "None recorded yet";
                    }
                ?>
            </p>
        </div>

        <div class="stat-card <?php if(isset($count_by_action["login_blocked"])){ echo "warn"; } ?>">
            <p class="stat-label">Blocked sign-ins</p>
            <p class="stat-value">
                <?php
                    if(isset($count_by_action["login_blocked"])){
                        echo htmlspecialchars($count_by_action["login_blocked"]);
                    }else{
                        echo "0";
                    }
                ?>
            </p>
            <p class="stat-note">Accounts that are turned off</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Sign-outs</p>
            <p class="stat-value">
                <?php
                    $sign_outs = 0;

                    foreach(["logout", "session_timeout", "forced_logout"] as $one_action){
                        if(isset($count_by_action[$one_action])){
                            $sign_outs = $sign_outs + $count_by_action[$one_action];
                        }
                    }

                    echo htmlspecialchars($sign_outs);
                ?>
            </p>
            <p class="stat-note">By button, by idle time, or by the system</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">All sign-in records</p>
            <p class="stat-value"><?php echo htmlspecialchars($total_records);?></p>
            <p class="stat-note">Everything on this page</p>
        </div>

    </div>

    <section class="card">
        <h2>Show only</h2>

        <p>
            <a class="btn btn-small <?php if($show === ""){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="login_monitoring.php">
                <?php echo htmlspecialchars("Everything (" . $total_records . ")");?>
            </a>

            <?php
                foreach($logs->login_actions() as $one_action){
                    // A button is only offered when there is something
                    // behind it, so no button leads to an empty page.
                    if(isset($count_by_action[$one_action])){
            ?>
                <a class="btn btn-small <?php if($show === $one_action){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="login_monitoring.php?show=<?php echo urlencode($one_action);?>">
                    <?php echo htmlspecialchars($action_words[$one_action] . " (" . $count_by_action[$one_action] . ")");?>
                </a>
            <?php
                    }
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

            // A staff name is shown, because technical accountability
            // needs it. A resident's name is masked.
            $who = "Unknown visitor";

            if($row["first_name"] !== null){
                $who = $row["first_name"] . " " . $row["last_name"];

                if($mask_residents && $row["role"] === "citizen"){
                    $who = $policy->mask_name($who);
                }

                $who = $who . " (" . $auth->role_label($row["role"]) . ")";
            }
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($what);?></h2>

            <p>
                <strong>Who:</strong> <?php echo htmlspecialchars($who);?><br>

                <strong>When:</strong> <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["created_at"])));?><br>

                <strong>From:</strong>
                <?php
                    // ::1 and 127.0.0.1 are the computer talking to
                    // itself, which is what XAMPP always shows while the
                    // system is being tested on one machine. The number
                    // means nothing to a clerk, so it is said in words.
                    if($row["ip_address"] === null){
                        echo "Not recorded";
                    }elseif($row["ip_address"] === "::1" || $row["ip_address"] === "127.0.0.1"){
                        echo "This computer";
                    }else{
                        echo htmlspecialchars($row["ip_address"]);
                    }
                ?><br>

                <strong>What this means:</strong>
                <?php
                    if(isset($action_notes[$row["action"]])){
                        echo htmlspecialchars($action_notes[$row["action"]]);
                    }else{
                        echo "Recorded by the system";
                    }
                ?>
            </p>

            <?php
                if($row["details"] !== null){
                    $details = $row["details"];

                    // A failed sign-in stores the email that was typed.
                    // It is masked here, so the attempt is still visible
                    // without handing over somebody's address.
                    if($mask_residents && $row["action"] === "login_failed"){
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
