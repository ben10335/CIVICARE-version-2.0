<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $users = new Users($pdo);
    $rows = $users->show_update_data($auth->user()["id"]);

    $policy = new RolePolicy($pdo);
    $user = $auth->user();

    // The System Administrator gets a different home page. It is about
    // the accounts and the security of the system. Nothing on it counts,
    // averages, or names a complaint, because complaints are barangay
    // work and belong to the LGU Administrator's home page.
    $is_system_admin = $policy->is_system_admin($user["role"]);

    // ---------------------------------------------------------------
    // Summary figures for the cards (Module 6 and 8, Member 5).
    // These are barangay figures, so only the LGU Administrator sees
    // them.
    // ---------------------------------------------------------------
    $is_admin = ($user["role"] === "lgu_admin");

    $overview = null;
    $satisfaction = null;
    $latest_announcements = [];

    if($is_admin){

        require_once "../classes/ServiceMonitoring.php";
        require_once "../classes/Reports.php";
        require_once "../classes/Announcements.php";

        try{
            $monitoring = new ServiceMonitoring($pdo);
            $reports    = new Reports($pdo);

            $overview     = $reports->summary();
            $unresolved   = $monitoring->unresolved_summary();
            $satisfaction = $reports->satisfaction_summary();

            $latest_announcements = (new Announcements($pdo))->show_latest_published(3);
        }catch(PDOException $e){
            error_log("Dashboard summary error: " . $e->getMessage());
            $overview = null;
        }
    }

    // ---------------------------------------------------------------
    // Figures for the System Administrator only. Every one of them is
    // counted from the users, citizen_profiles, and activity_logs
    // tables that the system already fills.
    // ---------------------------------------------------------------
    $accounts_overview = [
        "total_accounts"    => 0,
        "resident_accounts" => 0,
        "staff_accounts"    => 0,
        "active_accounts"   => 0,
        "inactive_accounts" => 0,
    ];
    $failed_logins = 0;
    $role_counts = [];
    $verification_counts = [];
    $security_rows = [];
    $technical = [];

    // Plain words for the activity log actions this page shows.
    $action_words = [
        "login"                  => "Signed in",
        "login_failed"           => "Wrong password",
        "login_blocked"          => "Blocked, the account is off",
        "logout"                 => "Signed out",
        "session_timeout"        => "Signed out after being idle",
        "forced_logout"          => "Signed out by the system",
        "staff_created"          => "Created a staff account",
        "citizen_registered"     => "Created a resident account",
        "account_status_changed" => "Turned an account on or off",
        "password_reset"         => "Reset an account password",
        "setting_updated"        => "Changed a system setting",
        "access_denied"          => "Opened a page they may not use",
    ];

    if($is_system_admin){

        try{
            $count_rows = $users->show_account_counts();

            if(count($count_rows) > 0){
                $accounts_overview = [
                    "total_accounts"    => (int) $count_rows[0]["total_accounts"],
                    "resident_accounts" => (int) $count_rows[0]["resident_accounts"],
                    "staff_accounts"    => (int) $count_rows[0]["staff_accounts"],
                    "active_accounts"   => (int) $count_rows[0]["active_accounts"],
                    "inactive_accounts" => (int) $count_rows[0]["inactive_accounts"],
                ];
            }

            $logs = new ActivityLogs($pdo);

            $failed_rows = $logs->count_recent("login_failed", RolePolicy::FAILED_LOGIN_DAYS);

            if(count($failed_rows) > 0){
                $failed_logins = (int) $failed_rows[0]["total"];
            }

            foreach($users->show_role_counts() as $role_row){
                $role_counts[$role_row["role"]] = (int) $role_row["total"];
            }

            foreach($users->show_verification_counts() as $verify_row){
                $verification_counts[$verify_row["verification_status"]] = (int) $verify_row["total"];
            }

            $security_rows = $logs->show_recent_security(8);

            $settings_now = new SystemSettings($pdo);

            $technical = [
                "system_name"          => $settings_now->get("system_name", "Civicare"),
                "max_evidence_files"   => $settings_now->get("max_evidence_files", "Not set"),
                "max_evidence_size_mb" => $settings_now->get("max_evidence_size_mb", "Not set"),
            ];
        }catch(PDOException $e){
            error_log("System admin dashboard error: " . $e->getMessage());
        }
    }

    // A count that is not in the list yet reads as 0, not as a blank.
    function m7_count($counts, $key){
        if(isset($counts[$key])){
            return $counts[$key];
        }
        return 0;
    }

    $page_title = "Dashboard";
    require_once "../includes/header.php";
?>

    <?php
        foreach($rows as $row){
    ?>
        <div class="welcome-block">
            <p class="eyebrow"><?php echo htmlspecialchars($auth->role_label($row["role"]));?></p>
            <h1>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h1>
            <p>
                <?php
                    if($is_system_admin){
                        echo "Accounts, settings, and system security";
                    }else{
                        echo "Barangay operations overview";
                    }
                ?>
            </p>
        </div>

        <?php
            // =========================================================
            // SYSTEM ADMINISTRATOR HOME
            //
            // Accounts and security only. No complaint count, no
            // resolution rate, no satisfaction rating, and no made-up
            // server figure: the system does not measure uptime, memory,
            // or storage, so this page does not pretend to show them.
            // =========================================================
            if($is_system_admin){
        ?>

            <div class="section-heading">
                <p class="eyebrow">At a glance</p>
                <h2>Accounts</h2>
            </div>

            <div class="stat-grid">

                <div class="stat-card">
                    <p class="stat-label">All accounts</p>
                    <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["total_accounts"]);?></p>
                    <p class="stat-note">Every account in the system</p>
                </div>

                <div class="stat-card">
                    <p class="stat-label">Resident accounts</p>
                    <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["resident_accounts"]);?></p>
                    <p class="stat-note">Accounts with the Resident role</p>
                </div>

                <div class="stat-card">
                    <p class="stat-label">Staff accounts</p>
                    <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["staff_accounts"]);?></p>
                    <p class="stat-note">Every account that is not a Resident</p>
                </div>

                <div class="stat-card">
                    <p class="stat-label">Active accounts</p>
                    <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["active_accounts"]);?></p>
                    <p class="stat-note">Residents and staff who can log in</p>
                </div>

                <div class="stat-card <?php if($accounts_overview["inactive_accounts"] > 0){ echo "warn"; } ?>">
                    <p class="stat-label">Turned off</p>
                    <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["inactive_accounts"]);?></p>
                    <p class="stat-note">Residents and staff who cannot log in</p>
                </div>

                <div class="stat-card <?php if($failed_logins > 0){ echo "warn"; } ?>">
                    <p class="stat-label">Wrong passwords</p>
                    <p class="stat-value"><?php echo htmlspecialchars($failed_logins);?></p>
                    <p class="stat-note">Failed sign-ins in the last <?php echo htmlspecialchars(RolePolicy::FAILED_LOGIN_DAYS);?> days</p>
                </div>

            </div>

            <div class="section-heading">
                <p class="eyebrow">Accounts</p>
                <h2>Who the accounts belong to</h2>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th>Accounts</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            // Every role the system has, in order, so a
                            // role with no accounts still shows as 0
                            // instead of quietly disappearing.
                            foreach(["system_admin", "lgu_admin", "dept_head", "personnel", "citizen"] as $one_role){
                        ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($auth->role_label($one_role));?></strong></td>
                                <td><?php echo htmlspecialchars(m7_count($role_counts, $one_role));?></td>
                            </tr>
                        <?php
                            }
                        ?>
                    </tbody>
                </table>
            </div>

            <div class="section-heading">
                <p class="eyebrow">Accounts</p>
                <h2>Where the resident accounts stand</h2>
            </div>

            <section class="card">

                <p>
                    <strong>Verified:</strong> <?php echo htmlspecialchars(m7_count($verification_counts, "Verified"));?><br>
                    <strong>Waiting for a decision:</strong> <?php echo htmlspecialchars(m7_count($verification_counts, "Pending"));?><br>
                    <strong>Rejected:</strong> <?php echo htmlspecialchars(m7_count($verification_counts, "Rejected"));?>
                </p>

                <p class="muted">
                    These numbers are here so you can see that accounts are moving.
                    Verifying a resident is the LGU Administrator's decision, and the
                    buttons for it are not on your pages.
                </p>

            </section>

            <div class="section-heading">
                <p class="eyebrow">Security</p>
                <h2>Recent account and security activity</h2>
            </div>

            <section class="card">

                <?php
                    if(count($security_rows) === 0){
                ?>
                    <p class="muted">Nothing has been recorded yet.</p>
                <?php
                    }

                    foreach($security_rows as $log_row){
                        $what = $log_row["action"];

                        if(isset($action_words[$log_row["action"]])){
                            $what = $action_words[$log_row["action"]];
                        }

                        // A staff name is shown, because technical
                        // accountability needs it. A resident's name is
                        // masked: watching the system does not require
                        // knowing which resident it was.
                        $who = "Unknown visitor";

                        if($log_row["first_name"] !== null){
                            $who = $log_row["first_name"] . " " . $log_row["last_name"];

                            if($log_row["role"] === "citizen"){
                                $who = $policy->mask_name($who);
                            }

                            $who = $who . " (" . $auth->role_label($log_row["role"]) . ")";
                        }
                ?>
                    <p>
                        <strong><?php echo htmlspecialchars($what);?></strong><br>
                        <?php echo htmlspecialchars($who);?><br>
                        <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($log_row["created_at"])));?>
                    </p>
                <?php
                    }
                ?>

                <a class="btn btn-primary btn-block" href="<?php echo BASE_URL;?>staff/activity_logs.php">Open the activity log</a>
            </section>

            <div class="section-heading">
                <p class="eyebrow">Setup</p>
                <h2>Technical settings now in use</h2>
            </div>

            <section class="card">
                <dl class="details">
                    <dt>Name of the system</dt>
                    <dd><?php echo htmlspecialchars($technical["system_name"] ?? "Not set");?></dd>

                    <dt>Photos a resident may attach</dt>
                    <dd><?php echo htmlspecialchars($technical["max_evidence_files"] ?? "Not set");?></dd>

                    <dt>Biggest size of one photo</dt>
                    <dd><?php echo htmlspecialchars($technical["max_evidence_size_mb"] ?? "Not set");?> MB</dd>
                </dl>

                <a class="btn btn-light btn-block" href="<?php echo BASE_URL;?>staff/settings.php">Change these settings</a>
            </section>

            <div class="section-heading">
                <p class="eyebrow">Quick access</p>
                <h2>What would you like to do?</h2>
            </div>

            <div class="action-grid">

                <a class="action-card primary-action" href="<?php echo BASE_URL;?>staff/accounts.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/></svg>
                    </span>
                    <span class="action-title">Staff accounts</span>
                    <span class="action-open">Add or manage staff &rarr;</span>
                </a>

                <a class="action-card" href="<?php echo BASE_URL;?>staff/citizens.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/></svg>
                    </span>
                    <span class="action-title">Resident accounts</span>
                    <span class="action-open">Turn accounts on or off &rarr;</span>
                </a>

                <a class="action-card" href="<?php echo BASE_URL;?>staff/settings.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></svg>
                    </span>
                    <span class="action-title">System settings</span>
                    <span class="action-open">Change the technical settings &rarr;</span>
                </a>

                <a class="action-card" href="<?php echo BASE_URL;?>staff/activity_logs.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                    </span>
                    <span class="action-title">Activity log</span>
                    <span class="action-open">See what users did &rarr;</span>
                </a>

            </div>

        <?php
            }else{
        ?>

            <?php
                // ---------------------------------------------------------
                // SUMMARY CARDS
                // ---------------------------------------------------------
                if($overview !== null){
            ?>
                <div class="section-heading">
                    <p class="eyebrow">At a glance</p>
                    <h2>How the barangay is doing</h2>
                </div>

                <div class="stat-grid">

                    <div class="stat-card">
                        <p class="stat-label">Complaints</p>
                        <p class="stat-value"><?php echo htmlspecialchars($overview["total"]);?></p>
                        <p class="stat-note">Reported in all</p>
                    </div>

                    <div class="stat-card <?php if($overview["open_complaints"] > 0){ echo "warn"; } ?>">
                        <p class="stat-label">Still open</p>
                        <p class="stat-value"><?php echo htmlspecialchars($overview["open_complaints"]);?></p>
                        <p class="stat-note">Waiting on the barangay</p>
                    </div>

                    <div class="stat-card <?php if($unresolved["overdue"] > 0){ echo "warn"; } ?>">
                        <p class="stat-label">Past deadline</p>
                        <p class="stat-value"><?php echo htmlspecialchars($unresolved["overdue"]);?></p>
                        <p class="stat-note">Late and still open</p>
                    </div>

                    <div class="stat-card">
                        <p class="stat-label">Resolution rate</p>
                        <p class="stat-value"><?php echo htmlspecialchars(m5_percent($overview["resolution_rate"]));?></p>
                        <p class="stat-note">Rejected complaints left out</p>
                    </div>

                    <div class="stat-card">
                        <p class="stat-label">Average resolution</p>
                        <p class="stat-value"><?php echo htmlspecialchars(m5_hours($overview["avg_resolution_hours"], "—"));?></p>
                        <p class="stat-note">From report to resolved</p>
                    </div>

                    <div class="stat-card">
                        <p class="stat-label">Satisfaction</p>
                        <p class="stat-value"><?php echo htmlspecialchars(m5_rating($satisfaction["overall"]));?></p>
                        <p class="stat-note">
                            <?php
                                if($satisfaction["responses"] > 0){
                                    echo htmlspecialchars($satisfaction["responses"]) . " residents rated us";
                                }else{
                                    echo "No ratings yet";
                                }
                            ?>
                        </p>
                    </div>

                </div>
            <?php
                }
            ?>

            <div class="section-heading">
                <p class="eyebrow">Quick access</p>
                <h2>What would you like to do?</h2>
            </div>

            <div class="action-grid">
                <a class="action-card primary-action" href="<?php echo BASE_URL;?>staff/complaints.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                    </span>
                    <span class="action-title">Complaints</span>
                    <span class="action-open">View and assign complaints &rarr;</span>
                </a>

                <?php
                    // These cards are only for the LGU Administrator.
                    if($user["role"] === "lgu_admin"){
                ?>
                    <a class="action-card" href="<?php echo BASE_URL;?>staff/citizens.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/></svg>
                        </span>
                        <span class="action-title">Residents</span>
                        <span class="action-open">Verify resident accounts &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/accounts.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/></svg>
                        </span>
                        <span class="action-title">Staff accounts</span>
                        <span class="action-open">Add or manage staff &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/departments.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/></svg>
                        </span>
                        <span class="action-title">Departments</span>
                        <span class="action-open">Add or edit departments &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/categories.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                        </span>
                        <span class="action-title">Complaint categories</span>
                        <span class="action-open">Add or edit categories &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/monitoring.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M7 15l4-5 3 3 5-7"/></svg>
                        </span>
                        <span class="action-title">Service monitoring</span>
                        <span class="action-open">See response and resolution times &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/reports.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5"/><path d="M8 17v-3M12 17v-6M16 17v-4"/></svg>
                        </span>
                        <span class="action-title">Reports and analytics</span>
                        <span class="action-open">Counts by category and department &rarr;</span>
                    </a>

                    <a class="action-card" href="<?php echo BASE_URL;?>staff/announcements.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10v4h4l6 4V6l-6 4z"/><path d="M17 9c1 1 1 5 0 6"/></svg>
                        </span>
                        <span class="action-title">Announcements</span>
                        <span class="action-open">Post advisories and updates &rarr;</span>
                    </a>
                <?php
                    }
                ?>
            </div>

        <?php
            }
        ?>

        <!-- Set apart from the buttons above it -->
        <div class="section-heading">
            <p class="eyebrow">Your details</p>
            <h2>My account</h2>
        </div>

        <section class="card">

            <dl class="details">
                <dt>Name</dt>
                <dd><?php echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);?></dd>

                <dt>Role</dt>
                <dd><?php echo htmlspecialchars($auth->role_label($row["role"]));?></dd>

                <dt>Email</dt>
                <dd><?php echo htmlspecialchars($row["email"]);?></dd>

                <dt>Last login</dt>
                <dd><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["last_login_at"] ?? "now")));?></dd>
            </dl>

            <?php
                if($is_system_admin){
            ?>
                <a class="btn btn-light btn-block" href="<?php echo BASE_URL;?>staff/my_account.php">Open My Account</a>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
