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

    // The order here is the order of the buttons on the page: the way
    // in, the way out, and then the two that went wrong, which are the
    // ones worth stopping at.
    $action_words = [
        "login"         => "Signed in",
        "logout"        => "Signed out",
        "forced_logout" => "Signed out by the system",
        "login_blocked" => "Blocked, the account is off",
        "login_failed"  => "Wrong password",
    ];

    // Being signed out after sitting idle is the system looking after
    // itself, not something a person did. There is nothing to act on in
    // it, so it is kept out of the page and out of the counts.
    $ignored_actions = ["session_timeout"];

    // A heading that already says what happened does not need a line
    // under it repeating the stored wording. The two that are kept are
    // the ones that name the account somebody tried to get into.
    $plain_actions = ["login", "logout", "forced_logout"];

    // Which kind of record to show (?show= in the address). Anything
    // that is not a sign-in action falls back to all of them.
    $show = trim($_GET["show"] ?? "");

    if(!isset($action_words[$show])){
        $show = "";
    }

    $rows = [];
    $count_by_action = [];
    $newest_by_action = [];
    $total_records = 0;

    try{

        // The newest hundred sign-in records are read once and the whole
        // page is built from them, so every number on the screen is the
        // number of records the screen will actually show.
        $kept = [];

        foreach($logs->show_login_logs("") as $one_row){

            // Residents are left out. When a resident signs in and out
            // of their own account that is barangay business; what is
            // watched here is the staff, and anybody with no account at
            // all, because that is somebody trying to get in.
            if($one_row["role"] === "citizen"){
                continue;
            }

            if(in_array($one_row["action"], $ignored_actions)){
                continue;
            }

            $kept[] = $one_row;

            $one_action = $one_row["action"];

            if(!isset($count_by_action[$one_action])){
                $count_by_action[$one_action] = 0;

                // The rows arrive newest first, so the first one seen is
                // the latest of its kind.
                $newest_by_action[$one_action] = $one_row["created_at"];
            }

            $count_by_action[$one_action] = $count_by_action[$one_action] + 1;
            $total_records = $total_records + 1;
        }

        foreach($kept as $one_row){
            if($show === "" || $one_row["action"] === $show){
                $rows[] = $one_row;
            }
        }

    }catch(PDOException $e){
        error_log("Login monitoring error: " . $e->getMessage());
        $message = "The sign-in records could not be loaded.";
    }

    $page_title = "Login Monitoring";
    require_once "../includes/header.php";
?>

    <div class="page-intro">
        <p class="eyebrow">Security and audit</p>
        <h1>Login monitoring</h1>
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

        <div class="stat-card">
            <p class="stat-label">Sign-outs</p>
            <p class="stat-value">
                <?php
                    $sign_outs = 0;

                    foreach(["logout", "forced_logout"] as $one_action){
                        if(isset($count_by_action[$one_action])){
                            $sign_outs = $sign_outs + $count_by_action[$one_action];
                        }
                    }

                    echo htmlspecialchars($sign_outs);
                ?>
            </p>
            <p class="stat-note">By button, or by the system</p>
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

    </div>

    <section class="card">
        <h2>Show only</h2>

        <p>
            <a class="btn btn-small <?php if($show === ""){ echo "btn-primary"; }else{ echo "btn-light"; } ?>" href="login_monitoring.php">
                <?php echo htmlspecialchars("Everything (" . $total_records . ")");?>
            </a>

            <?php
                foreach(array_keys($action_words) as $one_action){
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

                <strong>When:</strong> <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["created_at"])));?>
            </p>

            <?php
                // Signing in and signing out are said in the heading, so
                // the stored wording under them would only repeat it.
                if(
                    $row["details"] !== null
                    && !in_array($row["action"], $plain_actions)
                ){
                    $details = $row["details"];

                    // A failed sign-in stores the email that was typed,
                    // and that is the whole point of the record: without
                    // it there is no telling which account somebody was
                    // trying to open. It is masked only when a resident
                    // is behind it, which this page no longer shows.
                    if($mask_residents && $row["role"] === "citizen" && $row["action"] === "login_failed"){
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