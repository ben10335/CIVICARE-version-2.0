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
    // work and belong to the Barangay Secretary's home page.
    $is_system_admin = $policy->is_system_admin($user["role"]);

    // ---------------------------------------------------------------
    // Summary figures for the cards (Module 6 and 8, Member 5).
    // These are barangay figures, so only the Barangay Secretary sees
    // them.
    // ---------------------------------------------------------------
    $is_admin = ($user["role"] === "secretary");

    $overview = null;
    $satisfaction = null;
    $latest_announcements = [];
    $population = null;

    // How many complaints are sitting on the Punong Barangay's desk and
    // still open. Counted for that role only.
    $kapitan_waiting = 0;

    if($user["role"] === "kapitan"){
        try{
            $kapitan_waiting = (new Complaints($pdo))->count_waiting_for_kapitan();
        }catch(PDOException $e){
            error_log("Kapitan waiting count error: " . $e->getMessage());
            $kapitan_waiting = 0;
        }
    }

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

    if($policy->can_manage_census($user["role"])){
        try{
            $population = (new Census($pdo))->show_counts();
        }catch(PDOException $e){
            error_log("Dashboard census summary unavailable: " . $e->getMessage());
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
        "complaint_forwarded"    => "Passed a complaint up to the Punong Barangay",
        "census_record_added"    => "Added an inhabitant to the census",
        "census_record_updated"  => "Corrected a census record",
        "census_status_changed"  => "Switched a census record on or off",
        "complaint_forward_withdrawn" => "Took a complaint back off the Punong Barangay's desk",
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

            $security_rows = $logs->show_recent_security(8);

            $settings_now = new SystemSettings($pdo);

            $technical = [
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
    // Marks the page as a home page, for its spacing.
    $is_home = true;

    require_once "../includes/header.php";
?>

    <?php
        foreach($rows as $row){
    ?>
        <div class="welcome-block">
            <p class="eyebrow"><?php echo htmlspecialchars($auth->role_label($row["role"]));?></p>
            <h1>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h1>
            <p class="cc-welcome-note">Your Civicare workspace &middot; <?php echo htmlspecialchars(date("F j, Y"));?></p>
        </div>

        <hr class="home-divider">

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

            <?php
                // The roles, in order, with how many accounts each has.
                $role_rows = [];

                foreach(["system_admin", "secretary", "kapitan", "dept_head", "citizen"] as $one_role){
                    $role_rows[$one_role] = (int) m7_count($role_counts, $one_role);
                }

            ?>

            <div class="sa-split">

                <div class="sa-split-col">

                    <div class="section-heading">
                        <h2>Accounts</h2>
                    </div>

                    <div class="stat-grid two acc-figures">

                        <div class="stat-card">
                            <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["total_accounts"]);?></p>
                            <p class="stat-label">All accounts</p>
                        </div>

                        <div class="stat-card">
                            <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["active_accounts"]);?></p>
                            <p class="stat-label">Active accounts</p>
                        </div>

                        <div class="stat-card">
                            <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["resident_accounts"]);?></p>
                            <p class="stat-label">Resident accounts</p>
                        </div>

                        <div class="stat-card">
                            <p class="stat-value"><?php echo htmlspecialchars($accounts_overview["staff_accounts"]);?></p>
                            <p class="stat-label">Staff accounts</p>
                        </div>

                        <div class="stat-card wide">
                            <p class="stat-value"><?php echo htmlspecialchars($failed_logins);?></p>
                            <p class="stat-label">Wrong passwords</p>
                            <p class="stat-note">Last <?php echo htmlspecialchars(RolePolicy::FAILED_LOGIN_DAYS);?> days</p>
                        </div>

                    </div>

                </div>

                <div class="sa-split-col">

                    <div class="section-heading">
                        <h2>Who the accounts belong to</h2>
                    </div>

                    <div class="table-wrap role-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>Role</th>
                                    <th>Accounts</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                    foreach($role_rows as $one_role => $one_count){
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($auth->role_label($one_role));?></strong></td>
                                        <td><?php echo htmlspecialchars($one_count);?></td>
                                    </tr>
                                <?php
                                    }
                                ?>
                            </tbody>
                        </table>
                    </div>

                </div>

            </div>

            <?php if($is_admin){ ?>
                <section class="cc-dashboard-panel" aria-labelledby="cc-pop-title">
                    <div class="cc-panel-heading"><h2 id="cc-pop-title">Population overview</h2><a href="<?php echo BASE_URL;?>staff/census.php">Open census &rarr;</a></div>
                    <?php if($population !== null){ ?>
                    <div class="cc-pop-grid">
                        <?php foreach(["total" => "Active inhabitants", "Male" => "Male", "Female" => "Female"] as $key => $label){ ?>
                        <div><span><?php echo htmlspecialchars($label);?></span><strong><?php echo number_format($population[$key]);?></strong></div>
                        <?php } ?>
                    </div>
                    <?php }else{ ?><p class="muted">Census figures are currently unavailable.</p><?php } ?>
                </section>
                <?php if($overview !== null){ ?>
                <section class="cc-dashboard-panel" aria-labelledby="cc-status-title">
                    <div class="cc-panel-heading"><h2 id="cc-status-title">Complaint status breakdown</h2><a href="<?php echo BASE_URL;?>staff/reports.php">View reports &rarr;</a></div>
                    <?php foreach(["resolved" => "Resolved", "open_complaints" => "Open", "rejected" => "Rejected"] as $key => $label){ $count = $overview[$key]; $percent = $overview["total"] > 0 ? min(100, max(0, 100 * $count / $overview["total"])) : 0; ?>
                    <div class="cc-meter-row"><span><?php echo htmlspecialchars($label);?></span><meter min="0" max="100" value="<?php echo $percent;?>" aria-label="<?php echo htmlspecialchars($label);?> share of all complaints"></meter><strong><?php echo number_format($count);?></strong></div>
                    <?php } ?>
                </section>
                <?php } ?>
            <?php } ?>

            <div class="section-heading">
                <h2>Quick actions</h2>
            </div>

            <div class="action-grid no-icon">

                <a class="action-card" href="<?php echo BASE_URL;?>staff/accounts.php">
                    <span class="action-title">Staff accounts</span>
                    <span class="action-open">Add or manage staff &rarr;</span>
                </a>

                <a class="action-card" href="<?php echo BASE_URL;?>staff/citizens.php">
                    <span class="action-title">Resident accounts</span>
                    <span class="action-open">Turn accounts on or off &rarr;</span>
                </a>

                <a class="action-card" href="<?php echo BASE_URL;?>staff/activity_logs.php">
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
                    <h2>Service overview</h2>
                </div>

                <div class="stat-grid three">

                    <div class="stat-card">
                        <p class="stat-label">Complaints</p>
                        <p class="stat-value"><?php echo htmlspecialchars($overview["total"]);?></p>
                    </div>

                    <div class="stat-card <?php if($overview["open_complaints"] > 0){ echo "warn"; } ?>">
                        <p class="stat-label">Still open</p>
                        <p class="stat-value"><?php echo htmlspecialchars($overview["open_complaints"]);?></p>
                    </div>

                    <div class="stat-card <?php if($unresolved["overdue"] > 0){ echo "warn"; } ?>">
                        <p class="stat-label">Past deadline</p>
                        <p class="stat-value"><?php echo htmlspecialchars($unresolved["overdue"]);?></p>
                    </div>

                    <div class="stat-card">
                        <p class="stat-label">Resolution rate</p>
                        <p class="stat-value"><?php echo htmlspecialchars(m5_percent($overview["resolution_rate"]));?></p>
                        <p class="stat-note">Rejected complaints left out</p>
                    </div>

                    <div class="stat-card">
                        <p class="stat-label">Average resolution</p>
                        <p class="stat-value"><?php echo htmlspecialchars(m5_hours($overview["avg_resolution_hours"], "—"));?></p>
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

            <?php if($is_admin){ ?>
                <section class="cc-dashboard-panel" aria-labelledby="cc-pop-title">
                    <div class="cc-panel-heading"><h2 id="cc-pop-title">Population overview</h2><a href="<?php echo BASE_URL;?>staff/census.php">Open census &rarr;</a></div>
                    <?php if($population !== null){ ?>
                    <div class="cc-pop-grid">
                        <?php foreach(["total" => "Active inhabitants", "Male" => "Male", "Female" => "Female"] as $key => $label){ ?>
                        <div><span><?php echo htmlspecialchars($label);?></span><strong><?php echo number_format($population[$key]);?></strong></div>
                        <?php } ?>
                    </div>
                    <?php }else{ ?><p class="muted">Census figures are currently unavailable.</p><?php } ?>
                </section>
                <?php if($overview !== null){ ?>
                <section class="cc-dashboard-panel" aria-labelledby="cc-status-title">
                    <div class="cc-panel-heading"><h2 id="cc-status-title">Complaint status breakdown</h2><a href="<?php echo BASE_URL;?>staff/reports.php">View reports &rarr;</a></div>
                    <?php foreach(["resolved" => "Resolved", "open_complaints" => "Open", "rejected" => "Rejected"] as $key => $label){ $count = $overview[$key]; $percent = $overview["total"] > 0 ? min(100, max(0, 100 * $count / $overview["total"])) : 0; ?>
                    <div class="cc-meter-row"><span><?php echo htmlspecialchars($label);?></span><meter min="0" max="100" value="<?php echo $percent;?>" aria-label="<?php echo htmlspecialchars($label);?> share of all complaints"></meter><strong><?php echo number_format($count);?></strong></div>
                    <?php } ?>
                </section>
                <?php } ?>
            <?php } ?>

            <div class="section-heading">
                <h2>Quick actions</h2>
            </div>

            <div class="action-grid">
                <a class="action-card primary-action" href="<?php echo BASE_URL;?>staff/complaints.php">
                    <span class="action-icon">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                    </span>
                    <span class="action-title"><?php echo $user["role"] === "kapitan" ? "For my signature" : "Complaints";?></span>
                    <span class="action-open">
                        <?php
                            if($user["role"] === "kapitan"){
                                if($kapitan_waiting === 0){
                                    echo "Nothing is waiting right now &rarr;";
                                }elseif($kapitan_waiting === 1){
                                    echo "1 complaint is waiting for you &rarr;";
                                }else{
                                    echo htmlspecialchars($kapitan_waiting) . " complaints are waiting for you &rarr;";
                                }
                            }else{
                                echo "View and assign complaints &rarr;";
                            }
                        ?>
                    </span>
                </a>

                <?php
                    // These cards are only for the Barangay Secretary.
                    if($user["role"] === "secretary"){
                ?>
                    <a class="action-card" href="<?php echo BASE_URL;?>staff/citizens.php">
                        <span class="action-icon">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/></svg>
                        </span>
                        <span class="action-title">Residents</span>
                        <span class="action-open">Create or manage residents &rarr;</span>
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
                        <span class="action-title">Committees</span>
                        <span class="action-open">Add or edit committees &rarr;</span>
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
                        <span class="action-open">Counts by category and committee &rarr;</span>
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
        <?php
            // Your own details used to be repeated at the foot of every
            // dashboard. They live on one page now - My account - and
            // your name in the side menu is the way to it.
        ?>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>