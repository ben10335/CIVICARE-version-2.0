<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $user = $auth->user();
    $id = (int) $user["id"];

    $accounts = new MemberAccounts($pdo);
    $complaints = new Complaints($pdo);
    $feedback = new Feedback($pdo);

    $citizen = null;
    $rows = [];
    $waiting_for_rating = [];
    $latest_announcements = [];

    // Every figure on this page is counted from the resident's own
    // complaints. A resident never sees another resident's record.
    $total = 0;
    $open = 0;
    $resolved = 0;

    try{
        $citizen = $accounts->citizen($id);

        $rows = $complaints->show_citizen_complaints($id, "");

        foreach($rows as $row){
            $total = $total + 1;

            if($row["status"] === "Resolved"){
                $resolved = $resolved + 1;
            }elseif($row["status"] !== "Rejected"){
                $open = $open + 1;
            }
        }

        $waiting_for_rating = $feedback->show_resolved_without_feedback($id);

        // Announcements is not in civicare_functions.php, so the page
        // that uses it brings it in itself, the same way the staff
        // dashboard does.
        require_once "../classes/Announcements.php";

        $announcements = new Announcements($pdo);
        $latest_announcements = $announcements->show_latest_published(3);
    }catch(PDOException $e){
        error_log("Citizen dashboard error: " . $e->getMessage());
        $message = "Some of your details could not be loaded. Please try again.";
        $message_type = "error";
    }

    $verification = "Unknown";

    if($citizen !== null && isset($citizen["verification_status"])){
        $verification = $citizen["verification_status"];
    }

    $is_verified = ($verification === "Verified");

    $page_title = "Home";
    require_once "../includes/header.php";
?>

    <div class="welcome-block">
        <p class="eyebrow">Resident</p>
        <h1>Welcome, <?php echo htmlspecialchars($user["first_name"]);?></h1>
        <p>This is where you report a problem in the barangay and follow what happens to it.</p>
    </div>

    <?php
        // A resident may sign in while the barangay office is still
        // checking their records, but they cannot send a complaint yet.
        // The page says so plainly instead of letting them find out at
        // the end of a form.
        if(!$is_verified){
    ?>
        <div class="alert alert-warning" role="alert">
            Your account is <?php echo htmlspecialchars($verification);?>.
            The barangay office checks your records before you can send a complaint.
            You can still read announcements while you wait.
        </div>
    <?php
        }
    ?>

    <div class="section-heading">
        <h2>Your complaints</h2>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">All you have sent</p>
            <p class="stat-value"><?php echo htmlspecialchars($total);?></p>
            <p class="stat-note">Since you joined</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Still being handled</p>
            <p class="stat-value"><?php echo htmlspecialchars($open);?></p>
            <p class="stat-note">The barangay is working on these</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Finished</p>
            <p class="stat-value"><?php echo htmlspecialchars($resolved);?></p>
            <p class="stat-note">Marked Resolved</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Waiting for your rating</p>
            <p class="stat-value"><?php echo htmlspecialchars(count($waiting_for_rating));?></p>
            <p class="stat-note">Tell us how it went</p>
        </div>

    </div>

    <div class="section-heading">
        <h2>What would you like to do?</h2>
    </div>

    <div class="action-grid">

        <?php
            if($is_verified){
        ?>
            <a class="action-card primary-action" href="<?php echo BASE_URL;?>citizen/submit_complaint.php">
                <span class="action-icon">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M12 11v6M9 14h6"/>
                    </svg>
                </span>
                <span class="action-title">Report a problem</span>
                <span class="action-open">Send a new complaint</span>
            </a>
        <?php
            }
        ?>

        <a class="action-card" href="<?php echo BASE_URL;?>citizen/complaints.php">
            <span class="action-icon">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/>
                </svg>
            </span>
            <span class="action-title">My complaints</span>
            <span class="action-open"><?php echo htmlspecialchars($total);?> in all</span>
        </a>

        <a class="action-card" href="<?php echo BASE_URL;?>citizen/feedback.php">
            <span class="action-icon">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 4l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 9.7l5.4-.8z"/>
                </svg>
            </span>
            <span class="action-title">Rate a complaint</span>
            <span class="action-open"><?php echo htmlspecialchars(count($waiting_for_rating));?> waiting</span>
        </a>

        <a class="action-card" href="<?php echo BASE_URL;?>announcements.php">
            <span class="action-icon">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 10v4h3l5 4V6L7 10z"/><path d="M16.5 9a4 4 0 0 1 0 6"/>
                </svg>
            </span>
            <span class="action-title">Announcements</span>
            <span class="action-open">News from the barangay</span>
        </a>

        <a class="action-card" href="<?php echo BASE_URL;?>citizen/profile.php">
            <span class="action-icon">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="8" r="4"/><path d="M4 21c0-5 3-8 8-8s8 3 8 8"/>
                </svg>
            </span>
            <span class="action-title">My profile</span>
            <span class="action-open">Verification: <?php echo htmlspecialchars($verification);?></span>
        </a>

    </div>

    <?php
        // The three newest complaints, so the most common question a
        // resident has - what happened to mine - is answered on the
        // page they land on.
        if(count($rows) > 0){
    ?>
        <div class="section-heading">
            <h2>Your latest complaints</h2>
        </div>

        <div class="cmp-list">
            <?php
                $shown = 0;

                foreach($rows as $row){
                    if($shown >= 3){
                        continue;
                    }

                    $shown = $shown + 1;

                    $status_class = str_replace(" ", "-", strtolower($row["status"]));

                    $status_text = $row["status"];

                    if($row["status"] === "Rejected"){
                        $status_text = "Rejected / Invalid";
                    }
            ?>
                <div class="cmp-row">
                    <div class="cmp-fold">
                        <div class="cmp-summary">

                            <span class="cmp-title"><?php echo htmlspecialchars($row["subject"]);?></span>

                            <span class="cmp-badges">
                                <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>
                            </span>

                            <span class="cmp-meta">
                                <?php echo htmlspecialchars($row["reference_no"]);?>
                                &middot;
                                <?php echo htmlspecialchars($row["category_name"]);?>
                                &middot;
                                Sent <?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?>
                            </span>

                            <span class="cmp-controls">
                                <a href="<?php echo BASE_URL;?>citizen/complaints.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                                   class="btn btn-small">See what happened</a>
                            </span>

                        </div>
                    </div>
                </div>
            <?php
                }
            ?>
        </div>
    <?php
        }
    ?>

    <?php
        if(count($latest_announcements) > 0){
    ?>
        <div class="section-heading">
            <h2>From the barangay</h2>
        </div>

        <div class="card">
            <ul class="update-list">
                <?php
                    foreach($latest_announcements as $one){
                ?>
                    <li>
                        <strong><?php echo htmlspecialchars($one["title"]);?></strong>
                        <span class="muted">
                            <?php echo htmlspecialchars(date("M j, Y", strtotime($one["publish_at"])));?>
                        </span>
                        <p>
                            <a href="<?php echo BASE_URL;?>Announcement_view.php?id=<?php echo htmlspecialchars($one["id"]);?>">Read this</a>
                        </p>
                    </li>
                <?php
                    }
                ?>
            </ul>
        </div>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
