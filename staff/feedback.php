<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $feedback = new Feedback($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // A rating is tied to one resident and one complaint, and the
    // message is written in the resident's own words. Resident feedback
    // is barangay work, so the System Administrator is refused the
    // whole page.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_view_individual_feedback($user["role"])){
        $policy->block($user["id"], "staff/feedback.php");
    }

    // The Barangay Secretary reads the ratings on the Resident
    // Satisfaction page, where they sit under the figures.
    if($user["role"] === "secretary"){
        header("Location: satisfaction.php");
        exit;
    }

    // The words shown beside every rating number.
    $rating_words = [
        1 => "1 - Very poor",
        2 => "2 - Poor",
        3 => "3 - Okay",
        4 => "4 - Good",
        5 => "5 - Very good",
    ];

    $rows = [];

    try{
        // Administrators see every rating, a Committee Head only the
        // ratings of their committee.
        if($user["role"] === "system_admin" || $user["role"] === "secretary"){
            $rows = $feedback->show_all_feedback();
        }elseif($user["role"] === "dept_head"){
            $rows = $feedback->show_department_feedback($user["department_id"]);
        }
    }catch(PDOException $e){
        error_log("Feedback list error: " . $e->getMessage());
        $message = "Unable to load the ratings.";
    }

    // The average overall rating of the ratings on this page.
    $total = 0;
    $average = "No ratings yet";

    foreach($rows as $row){
        $total = $total + $row["rating_overall"];
    }

    if(count($rows) > 0){
        $average = number_format($total / count($rows), 2) . " out of 5";
    }

    $page_title = "Citizen Feedback";
    require_once "../includes/header.php";
?>

    <div class="page-intro">
        <h1>Citizen Feedback</h1>
    </div>

    <section class="card">
        <h2>Summary</h2>

        <p>
            <strong>Number of ratings:</strong> <?php echo count($rows);?><br>
            <strong>Average overall rating:</strong> <?php echo htmlspecialchars($average);?>
        </p>

        <?php
            if(count($rows) === 0){
        ?>
            <p class="muted">No resident has sent a rating yet.</p>
        <?php
            }
        ?>
    </section>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["subject"]);?></h2>

            <p>
                <strong>Reference No.:</strong> <?php echo htmlspecialchars($row["reference_no"]);?><br>
                <strong>Resident:</strong> <?php echo htmlspecialchars($row["citizen_first_name"] . " " . $row["citizen_last_name"]);?><br>
                <strong>Committee:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "Not recorded");?><br>
                <strong>Sent on:</strong> <?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($row["created_at"])));?>
            </p>

            <p>
                <strong>Overall:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_overall"]]);?><br>
                <strong>Fixed fast enough:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_timeliness"]]);?><br>
                <strong>Staff were polite:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_courtesy"]]);?><br>
                <strong>Work was done well:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_quality"]]);?>
            </p>

            <?php
                if($row["comment"] !== null){
            ?>
                <p><strong>Message from the resident:</strong><br><?php echo nl2br(htmlspecialchars($row["comment"]));?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
