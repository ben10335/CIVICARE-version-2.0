<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $users = new Users($pdo);
    $rows = $users->show_update_data($auth->user()["id"]);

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
            <?php
                }
            ?>
        </div>

        <section class="card">
            <h2>My account</h2>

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
