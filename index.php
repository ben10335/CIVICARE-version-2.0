<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $user = $auth->user();

    $page_title = "Home";
    require_once "includes/header.php";
?>

    <section class="hero">
        <h1>Report a concern. Track it until it is resolved.</h1>
        <p>
            <?php echo htmlspecialchars($system_name);?> lets residents of
            <?php echo htmlspecialchars($lgu_name);?> submit complaints, follow their progress,
            and rate how well they were handled.
        </p>

        <?php
            if($user === null){
        ?>
            <a href="<?php echo BASE_URL;?>login.php" class="btn btn-primary">Log In</a> <a href="<?php echo BASE_URL;?>register.php" class="btn">Register</a>
        <?php
            }else{
        ?>
            <a href="<?php echo BASE_URL . $auth->dashboard_url();?>" class="btn btn-primary">Go to my dashboard</a>
        <?php
            }
        ?>
    </section>

    <section class="steps">
        <h2>How it works</h2>
        <ol class="step-list">
            <li class="card">
                <strong>Register and get verified</strong>
                <span class="muted">Create an account. The barangay office checks your details against its records.</span>
            </li>
            <li class="card">
                <strong>Submit your complaint</strong>
                <span class="muted">Choose a category, describe the concern, add the location and photos. You get a reference number.</span>
            </li>
            <li class="card">
                <strong>Track and give feedback</strong>
                <span class="muted">See each status update. When it is resolved, rate the service.</span>
            </li>
        </ol>
    </section>

<?php require_once "includes/footer.php"; ?>
