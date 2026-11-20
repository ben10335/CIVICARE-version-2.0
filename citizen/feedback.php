<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_verified_citizen();

    $feedback = new Feedback($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // The words shown beside every rating number.
    $rating_words = [
        1 => "1 - Very poor",
        2 => "2 - Poor",
        3 => "3 - Okay",
        4 => "4 - Good",
        5 => "5 - Very good",
    ];

    // The four questions of the rating form.
    $questions = [
        "rating_overall"    => "How happy are you with how this complaint was handled?",
        "rating_timeliness" => "Was the problem fixed fast enough?",
        "rating_courtesy"   => "Were the barangay staff polite to you?",
        "rating_quality"    => "Was the work done well?",
    ];

    // Save the rating
    if(isset($_POST["save_feedback"])){
        $auth->check_csrf();

        $complaint_id = trim($_POST["complaint_id"] ?? "");
        $overall      = trim($_POST["rating_overall"] ?? "");
        $timeliness   = trim($_POST["rating_timeliness"] ?? "");
        $courtesy     = trim($_POST["rating_courtesy"] ?? "");
        $quality      = trim($_POST["rating_quality"] ?? "");
        $comment      = trim($_POST["comment"] ?? "");

        if(!filter_var($complaint_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a complaint to rate.";
        }elseif(!filter_var($overall, FILTER_VALIDATE_INT) || $overall < 1 || $overall > 5){
            $message = "Please answer question 1.";
        }elseif(!filter_var($timeliness, FILTER_VALIDATE_INT) || $timeliness < 1 || $timeliness > 5){
            $message = "Please answer question 2.";
        }elseif(!filter_var($courtesy, FILTER_VALIDATE_INT) || $courtesy < 1 || $courtesy > 5){
            $message = "Please answer question 3.";
        }elseif(!filter_var($quality, FILTER_VALIDATE_INT) || $quality < 1 || $quality > 5){
            $message = "Please answer question 4.";
        }elseif(mb_strlen($comment) > 1000){
            $message = "Your message must be 1000 characters or fewer.";
        }else{
            try{
                // The complaint must be the citizen's own, and resolved.
                $rows = $feedback->show_complaint_for_feedback($complaint_id, $user["id"]);

                if(count($rows) === 0){
                    $message = "That complaint cannot be rated.";
                }else{
                    $sent = $feedback->show_complaint_feedback($complaint_id);

                    if(count($sent) > 0){
                        $message = "You have already rated that complaint.";
                    }else{
                        if($comment === ""){
                            $comment = null;
                        }

                        $feedback->insert_feedback($user["id"], $complaint_id, $rows[0]["department_id"], $overall, $timeliness, $courtesy, $quality, $comment);
                        $logs->insert_data($user["id"], "feedback_sent", "complaints", $complaint_id, "Rated complaint " . $rows[0]["reference_no"]);

                        $message = "Thank you. Your rating for " . $rows[0]["reference_no"] . " was sent.";
                        $message_type = "success";
                    }
                }
            }catch(PDOException $e){
                error_log("Feedback error: " . $e->getMessage());
                $message = "Unable to send your rating. Please try again.";
            }
        }
    }

    $waiting = [];
    $sent_list = [];

    try{
        $waiting = $feedback->show_resolved_without_feedback($user["id"]);
        $sent_list = $feedback->show_citizen_feedback($user["id"]);
    }catch(PDOException $e){
        error_log("Feedback list error: " . $e->getMessage());
        $message = "Unable to load your complaints.";
    }

    // One thing per screen: ?id= shows only the rating form.
    $id = $_GET["id"] ?? "";
    $complaint = [];

    if($message_type === "success"){
        $id = "";
    }

    if($id !== "" && filter_var($id, FILTER_VALIDATE_INT)){
        try{
            $rows = $feedback->show_complaint_for_feedback($id, $user["id"]);
            $sent = $feedback->show_complaint_feedback($id);

            if(count($rows) > 0 && count($sent) === 0){
                $complaint = $rows[0];
            }
        }catch(PDOException $e){
            error_log("Feedback form error: " . $e->getMessage());
        }
    }

    $page_title = "Rate a Complaint";
    require_once "../includes/header.php";
?>

<?php
    if(count($complaint) > 0){
?>
    <a class="back-link" href="feedback.php">&larr; Back to the list</a>

    <div class="page-intro">
        <p class="eyebrow">Reference No. <?php echo htmlspecialchars($complaint["reference_no"]);?></p>
        <h1>Rate this complaint</h1>
        <p>Your task: answer the four questions below. You can rate a complaint only once.</p>
    </div>

    <section class="card">
        <h2><?php echo htmlspecialchars($complaint["subject"]);?></h2>
        <p><strong>Handled by:</strong> <?php echo htmlspecialchars($complaint["department_name"] ?? "Not recorded");?></p>

        <?php
            if($complaint["resolution_details"] !== null){
        ?>
            <p><strong>How it was fixed:</strong><br><?php echo nl2br(htmlspecialchars($complaint["resolution_details"]));?></p>
        <?php
            }
        ?>
    </section>

    <section class="card form-card">
        <form method="POST">
            <?php echo $auth->csrf_field();?>
            <input type="hidden" name="complaint_id" value="<?php echo htmlspecialchars($complaint["id"]);?>">

            <?php
                $number = 1;

                foreach($questions as $field => $question){
            ?>
                <div class="form-group">
                    <label><?php echo $number;?>. <?php echo htmlspecialchars($question);?></label>

                    <?php
                        foreach($rating_words as $score => $word){
                    ?>
                        <p>
                            <label for="<?php echo htmlspecialchars($field . "_" . $score);?>">
                                <input type="radio" id="<?php echo htmlspecialchars($field . "_" . $score);?>" name="<?php echo htmlspecialchars($field);?>" value="<?php echo htmlspecialchars($score);?>" required>
                                <?php echo htmlspecialchars($word);?>
                            </label>
                        </p>
                    <?php
                        }
                    ?>
                </div>
            <?php
                    $number = $number + 1;
                }
            ?>

            <div class="form-group">
                <label for="comment"><?php echo $number;?>. Anything you want to tell the barangay? <span class="optional">Optional</span></label>
                <textarea id="comment" name="comment" rows="4"></textarea>
                <span class="form-hint">Example: Mabilis po ang tanod, salamat.</span>
            </div>

            <button name="save_feedback" class="btn btn-primary btn-block">Send my rating</button>
            <a class="btn btn-light btn-block" href="feedback.php">Cancel</a>
        </form>
    </section>
<?php
    }else{
?>
    <div class="page-intro">
        <h1>Rate a Complaint</h1>
        <p>This page is where you tell the barangay how well your resolved complaints were handled.</p>
    </div>

    <section class="card">
        <h2>Waiting for your rating (<?php echo count($waiting);?>)</h2>

        <?php
            if(count($waiting) === 0){
        ?>
            <p class="muted">You have no resolved complaints to rate right now.</p>
        <?php
            }
        ?>
    </section>

    <?php
        foreach($waiting as $row){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["subject"]);?></h2>

            <p>
                <strong>Reference No.:</strong> <?php echo htmlspecialchars($row["reference_no"]);?><br>
                <strong>Kind of complaint:</strong> <?php echo htmlspecialchars($row["category_name"]);?><br>
                <strong>Handled by:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "Not recorded");?><br>
                <strong>Fixed on:</strong>
                <?php
                    if($row["resolved_at"] === null){
                        echo "Not recorded";
                    }else{
                        echo htmlspecialchars(date("M j, Y", strtotime($row["resolved_at"])));
                    }
                ?>
            </p>

            <a class="btn btn-primary btn-block" href="feedback.php?id=<?php echo htmlspecialchars($row["id"]);?>">Rate this complaint</a>
        </section>
    <?php
        }
    ?>

    <section class="card">
        <h2>Ratings you already sent (<?php echo count($sent_list);?>)</h2>

        <?php
            if(count($sent_list) === 0){
        ?>
            <p class="muted">You have not sent any rating yet.</p>
        <?php
            }
        ?>
    </section>

    <?php
        foreach($sent_list as $row){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["subject"]);?></h2>

            <p>
                <strong>Reference No.:</strong> <?php echo htmlspecialchars($row["reference_no"]);?><br>
                <strong>Handled by:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "Not recorded");?><br>
                <strong>Your overall rating:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_overall"]]);?><br>
                <strong>Sent on:</strong> <?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?>
            </p>

            <?php
                if($row["comment"] !== null){
            ?>
                <p><strong>Your message:</strong><br><?php echo nl2br(htmlspecialchars($row["comment"]));?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>
<?php
    }
?>

<?php require_once "../includes/footer.php"; ?>
