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

    <h1>Dashboard</h1>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <h2>Welcome, <?php echo htmlspecialchars($row["first_name"]);?></h2>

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

    <?php
        if($auth->user()["role"] === "system_admin" || $auth->user()["role"] === "lgu_admin"){
    ?>
        <section class="card">
            <h2>Account Management</h2>

            <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>staff/citizens.php">Citizen Verification</a></p>
            <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>staff/departments.php">Departments</a></p>
            <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>staff/accounts.php">Staff Accounts</a></p>
            <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>staff/categories.php">Complaint Categories</a></p>
        </section>
    <?php
        }
    ?>
    <p><a class="btn btn-primary" href="<?php echo BASE_URL;?>staff/complaints.php">Complaints</a></p>

    <p class="muted">Complaint summaries and monitoring cards will appear here once those modules are built.</p>

<?php require_once "../includes/footer.php"; ?>
