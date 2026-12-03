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
        "staff_created"                => "Made a new staff account",
        "citizen_registered"           => "Made a new resident account",
        "account_status_changed"       => "Turned an account on or off",
        "account_deleted"              => "Deleted an account",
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

    // The Show list: a few plain groups instead of one entry for every
    // kind of record. A group with nothing in it is left out.
    $group_words = [
        "sessions"   => "Sign-ins and sign-outs",
        "passwords"  => "Wrong passwords",
        "accounts"   => "Account changes",
        "complaints" => "Complaints",
        "other"      => "Other changes",
    ];

    // Signing in and signing out say everything in the event column,
    // so the details beside them would only repeat it.
    $plain_actions = ["login", "logout", "session_timeout", "forced_logout"];

    $group = $_GET["group"] ?? "";

    if(!is_string($group) || !isset($group_words[$group])){
        $group = "";
    }

    $rows = [];
    $group_counts = [];

    try{
        $group_counts = $logs->show_group_counts();

        if($group === ""){
            $rows = $logs->show_logs();
        }else{
            $rows = $logs->show_logs_by_group($group);
        }
    }catch(PDOException $e){
        error_log("Activity log error: " . $e->getMessage());
        $message = "Unable to load the activity log.";
    }

    // Everything the table shows, already put into words.
    $log_rows = [];

    foreach($rows as $row){
        $what = $row["action"];

        if(isset($action_words[$row["action"]])){
            $what = $action_words[$row["action"]];
        }

        $who = "Unknown visitor";
        $role = "";

        if($row["first_name"] !== null){
            $who = $row["first_name"] . " " . $row["last_name"];

            if($mask_residents && $row["role"] === "citizen"){
                $who = $policy->mask_name($who);
            }

            $role = $auth->role_label($row["role"]);
        }

        // A line that only repeats the event is left out; there is
        // nothing in it to read.
        $details = "";

        if(
            $row["details"] !== null
            && !in_array($row["action"], $plain_actions)
            && strcasecmp(trim($row["details"]), $what) !== 0
        ){
            $details = $row["details"];

            // A failed sign-in stores the email that was typed. It is
            // masked only when the account behind it belongs to a
            // resident and this role may not see it.
            if(!$show_email && $row["role"] === "citizen" && $row["action"] === "login_failed"){
                $parts = explode(" ", $details);
                $last = array_pop($parts);

                if(strpos($last, "@") !== false){
                    $parts[] = $policy->mask_email($last);
                    $details = implode(" ", $parts);
                }
            }
        }

        $log_rows[] = [
            "what"    => $what,
            "who"     => $who,
            "role"    => $role,
            "when"    => date("m/d/Y g:i A", strtotime($row["created_at"])),
            "details" => $details,
        ];
    }

    // The choices in the Show list.
    $log_page = "activity_logs.php";
    $filter_name = "group";
    $filter_value = $group;
    $filter_options = ["" => "Everything"];

    foreach($group_words as $group_key => $group_label){
        if(($group_counts[$group_key] ?? 0) > 0){
            $filter_options[$group_key] = $group_label;
        }
    }

    $page_title = "Activity Log";
    require_once "../includes/header.php";
?>


    <div class="page-intro">
        <p class="eyebrow">Security and audit</p>
        <h1>Activity log</h1>
    </div>

<?php require_once "../includes/log_table.php"; ?>

<?php require_once "../includes/footer.php"; ?>
