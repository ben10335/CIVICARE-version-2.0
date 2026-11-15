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

    <h1>My Dashboard</h1>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <h2>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h2>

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

    <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>citizen/profile.php">View / Edit My Profile</a></p>
    <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>citizen/submit_complaint.php">Submit a Complaint</a></p>
    <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>citizen/complaints.php">My Complaints</a></p>
    
    <p class="muted">Your complaints, their status, and announcements will appear here once those modules are built.</p>
    
<?php require_once "../includes/footer.php"; ?>
