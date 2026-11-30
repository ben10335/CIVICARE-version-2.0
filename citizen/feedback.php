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

    <div class="pg-head">
        <div>
            <h1>Rate this service</h1>
            <p class="pg-sub"><?php echo htmlspecialchars($complaint["reference_no"]);?> &middot; <?php echo htmlspecialchars($complaint["subject"]);?></p>
        </div>
    </div>

    <?php
        if($complaint["resolution_details"] !== null){
    ?>
        <section class="rt-what">
            <h2>What the barangay did</h2>
            <p><?php echo nl2br(htmlspecialchars($complaint["resolution_details"]));?></p>
            <p class="muted">Handled by <?php echo htmlspecialchars($complaint["department_name"] ?? "the barangay office");?>.</p>
        </section>
    <?php
        }
    ?>

    <form class="rt-form" method="POST">

        <?php echo $auth->csrf_field();?>
        <input type="hidden" name="complaint_id" value="<?php echo htmlspecialchars($complaint["id"]);?>">

        <?php
            foreach($questions as $field => $question){
        ?>
            <div class="rt-q">

                <p class="rt-ask"><?php echo htmlspecialchars($question);?></p>

                <div class="stars">
                    <?php
                        for($score = 5; $score >= 1; $score--){
                    ?>
                        <input class="sr-only" type="radio"
                               id="<?php echo htmlspecialchars($field . "_" . $score);?>"
                               name="<?php echo htmlspecialchars($field);?>"
                               value="<?php echo htmlspecialchars($score);?>" required>

                        <label for="<?php echo htmlspecialchars($field . "_" . $score);?>"
                               title="<?php echo htmlspecialchars($rating_words[$score]);?>">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 3.5l2.7 5.5 6 .9-4.3 4.2 1 6-5.4-2.8-5.4 2.8 1-6L3.3 9.9l6-.9z"/>
                            </svg>
                            <span class="sr-only"><?php echo htmlspecialchars($rating_words[$score]);?></span>
                        </label>
                    <?php
                        }
                    ?>
                </div>

            </div>
        <?php
            }
        ?>

        <div class="rt-q">
            <label class="rt-ask" for="comment">Anything you want to tell the barangay? <span class="optional">Optional</span></label>
            <textarea id="comment" name="comment" rows="4" placeholder="Mabilis po ang tanod, salamat."></textarea>
        </div>

        <div class="rt-bar">
            <a class="btn" href="feedback.php">Cancel</a>
            <button name="save_feedback" class="btn btn-primary">Send my rating</button>
        </div>

    </form>

<?php
    }else{
?>
    <div class="pg-head">
        <div>
            <h1>Rate a service</h1>
            <p class="pg-sub">Tell the barangay how well your finished reports were handled.</p>
        </div>
    </div>

    <h2 class="feed-head">Waiting for your rating (<?php echo count($waiting);?>)</h2>

    <?php
        if(count($waiting) === 0){
    ?>
        <div class="rl-empty">
            <h2>Nothing to rate yet</h2>
            <p class="muted">A report can be rated once the barangay marks it fixed.</p>
        </div>
    <?php
        }
    ?>

    <div class="rl">
        <?php
            foreach($waiting as $row){
        ?>
            <div class="rl-row">

                <span class="rl-main">
                    <span class="rl-ref"><?php echo htmlspecialchars($row["reference_no"]);?></span>
                    <span class="rl-title"><?php echo htmlspecialchars($row["subject"]);?></span>
                    <span class="rl-meta">
                        <?php echo htmlspecialchars($row["department_name"] ?? "Not recorded");?>
                        &middot;
                        Fixed
                        <?php
                            if($row["resolved_at"] === null){
                                echo "- not recorded";
                            }else{
                                echo htmlspecialchars(date("M j, Y", strtotime($row["resolved_at"])));
                            }
                        ?>
                    </span>
                </span>

                <a class="btn btn-primary" href="feedback.php?id=<?php echo htmlspecialchars($row["id"]);?>">Rate it</a>

            </div>
        <?php
            }
        ?>
    </div>

    <h2 class="feed-head">Ratings you already sent (<?php echo count($sent_list);?>)</h2>

    <?php
        if(count($sent_list) === 0){
    ?>
        <div class="rl-empty">
            <p class="muted">You have not sent any rating yet.</p>
        </div>
    <?php
        }
    ?>

    <div class="rl">
        <?php
            foreach($sent_list as $row){
        ?>
            <div class="rl-row">

                <span class="rl-main">
                    <span class="rl-ref"><?php echo htmlspecialchars($row["reference_no"]);?></span>
                    <span class="rl-title"><?php echo htmlspecialchars($row["subject"]);?></span>

                    <span class="stars-shown" title="<?php echo htmlspecialchars($rating_words[$row["rating_overall"]]);?>">
                        <?php
                            for($score = 1; $score <= 5; $score++){
                        ?>
                            <svg viewBox="0 0 24 24" class="<?php if($score <= $row["rating_overall"]){ echo "on"; } ?>" aria-hidden="true">
                                <path d="M12 3.5l2.7 5.5 6 .9-4.3 4.2 1 6-5.4-2.8-5.4 2.8 1-6L3.3 9.9l6-.9z"/>
                            </svg>
                        <?php
                            }
                        ?>
                    </span>

                    <?php
                        if($row["comment"] !== null){
                    ?>
                        <span class="rl-meta">&ldquo;<?php echo htmlspecialchars($row["comment"]);?>&rdquo;</span>
                    <?php
                        }
                    ?>

                    <span class="rl-meta">Sent <?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?></span>
                </span>

            </div>
        <?php
            }
        ?>
    </div>
<?php
    }
?>

<?php require_once "../includes/footer.php"; ?>