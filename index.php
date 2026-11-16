<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $user = $auth->user();

    $page_title = "Home";
    require_once "includes/header.php";
?>

    <section class="hero">
        <div class="hero-copy">
            <p class="eyebrow"><?php echo htmlspecialchars($system_name);?> &middot; <?php echo htmlspecialchars($lgu_name);?></p>
            <h1>Report a problem in our barangay</h1>
            <p class="hero-text">
                <?php echo htmlspecialchars($system_name);?> lets residents of
                <?php echo htmlspecialchars($lgu_name);?> submit complaints, follow their progress,
                and rate how well they were handled.
            </p>

            <div class="button-row">
                <?php
                    if($user === null){
                ?>
                    <a href="<?php echo BASE_URL;?>login.php" class="btn btn-primary">Log in</a>
                    <a href="<?php echo BASE_URL;?>register.php" class="btn btn-light">Create an account</a>
                <?php
                    }else{
                ?>
                    <a href="<?php echo BASE_URL . $auth->dashboard_url();?>" class="btn btn-primary">Go to my home page</a>
                <?php
                    }
                ?>
            </div>
        </div>

        <div class="hero-mark">
            <img src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="Official seal of the barangay">
            <span>Here to listen.<br>Ready to help.</span>
        </div>
    </section>

    <section class="steps">
        <p class="eyebrow">Simple and clear</p>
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
