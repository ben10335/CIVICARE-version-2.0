<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $users = new Users($pdo);
    $rows = $users->show_update_data($auth->user()["id"]);

    $page_title = "My Dashboard";
    require_once "../includes/header.php";
?>

    <?php
        foreach($rows as $row){
    ?>
        <div class="welcome-block">
            <p class="eyebrow">Community Resident</p>
            <h1>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h1>
            <p>Your barangay service center</p>
        </div>

        <div class="section-heading">
            <p class="eyebrow">Quick access</p>
            <h2>What would you like to do?</h2>
        </div>

        <div class="action-grid">
            <a class="action-card primary-action" href="<?php echo BASE_URL;?>citizen/profile.php">
                <span class="action-icon">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-5 3-8 8-8s8 3 8 8"/></svg>
                </span>
                <span class="action-title">My profile</span>
                <span class="action-open">View or change my details &rarr;</span>
            </a>
        </div>

        <section class="card">
            <h2>My account</h2>

            <dl class="details">
                <dt>Name</dt>
                <dd><?php echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);?></dd>

                <dt>Email</dt>
                <dd><?php echo htmlspecialchars($row["email"]);?></dd>
            </dl>
        </section>
    <?php
        }
    ?>

    <p class="muted">Your complaints, their status, and announcements will appear here once those modules are built.</p>

<?php require_once "../includes/footer.php"; ?>
