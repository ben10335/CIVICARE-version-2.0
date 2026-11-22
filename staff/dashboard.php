<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $users = new Users($pdo);
    $rows = $users->show_update_data($auth->user()["id"]);

    // ---------------------------------------------------------------
    // Summary figures for the cards (Module 6 and 8, Member 5).
    // Only the two administrators see them, because the pages they
    // lead to are open to those two roles alone.
    // ---------------------------------------------------------------
    $is_admin = in_array($auth->user()["role"], ["system_admin", "lgu_admin"], true);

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

    $page_title = "Dashboard";
    require_once "../includes/header.php";
?>

    <?php
        foreach($rows as $row){
    ?>
        <div class="welcome-block">
            <p class="eyebrow"><?php echo htmlspecialchars($auth->role_label($row["role"]));?></p>
            <h1>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h1>
            <p>Barangay operations overview</p>
        </div>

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
                // These cards are only for the administrators.
                if(in_array($auth->user()["role"], ["system_admin", "lgu_admin"], true)){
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
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>