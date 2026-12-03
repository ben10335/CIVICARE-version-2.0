<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $feedback = new Feedback($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // The words shown beside every rating number.
    $rating_words = [
        1 => "Very poor",
        2 => "Poor",
        3 => "Okay",
        4 => "Good",
        5 => "Very good",
    ];

    // The four questions of the rating form.
    $questions = [
        "rating_overall"    => "Overall experience",
        "rating_timeliness" => "Time taken to resolve the report",
        "rating_courtesy"   => "Courtesy of the barangay staff",
        "rating_quality"    => "Quality of the work",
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

<div class="resident-page">
    <?php if ($complaint !== []): ?>
        <?php
        $same_complaint = isset($_POST['save_feedback']) && (int) ($complaint_id ?? 0) === (int) $complaint['id'];
        $answers = $same_complaint ? [
            'rating_overall' => $overall,
            'rating_timeliness' => $timeliness,
            'rating_courtesy' => $courtesy,
            'rating_quality' => $quality,
        ] : [];
        $comment_value = $same_complaint ? ($comment ?? '') : '';
        ?>

        <a class="back-link" href="feedback.php">&larr; Back to ratings</a>

        <header class="pg-head">
            <div>
                <h1>Rate this service</h1>
                <p class="pg-sub"><?= m1h($complaint['reference_no']) ?> &middot; <?= m1h($complaint['subject']) ?></p>
            </div>
        </header>

        <?php if ($complaint['resolution_details'] !== null): ?>
            <section class="rt-what resident-surface">
                <h2>What the barangay did</h2>
                <p><?= nl2br(m1h($complaint['resolution_details'])) ?></p>
                <p class="muted">Handled by <?= m1h($complaint['department_name'] ?? 'the barangay office') ?>.</p>
            </section>
        <?php endif; ?>

        <form class="rating-form" method="POST">
            <?= $auth->csrf_field() ?>
            <input type="hidden" name="complaint_id" value="<?= m1h($complaint['id']) ?>">

            <?php $question_number = 0; ?>
            <?php foreach ($questions as $field => $question): ?>
                <?php $question_number++; ?>
                <div class="resident-surface">
                    <fieldset class="rating-question">
                        <legend><?= $question_number ?>. <?= m1h($question) ?></legend>
                        <div class="rating-choices">
                            <?php foreach ($rating_words as $score => $word): ?>
                                <label class="rating-choice">
                                    <input class="sr-only" type="radio" name="<?= m1h($field) ?>"
                                           value="<?= $score ?>" required <?= (string) $score === ($answers[$field] ?? '') ? 'checked' : '' ?>>
                                    <span class="rating-option">
                                        <strong><?= $score ?></strong>
                                        <span><?= m1h($word) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </div>
            <?php endforeach; ?>

            <div class="resident-surface">
                <label class="rt-ask" for="comment">Additional comments <span class="optional">Optional</span></label>
                <textarea id="comment" name="comment" rows="4" maxlength="1000"
                          placeholder="Tell us what went well or what could improve."><?= m1h($comment_value) ?></textarea>
            </div>

            <div class="rating-actions">
                <a class="btn" href="feedback.php">Cancel</a>
                <button type="submit" name="save_feedback" class="btn btn-primary">Send my rating</button>
            </div>
        </form>
    <?php else: ?>
        <header class="pg-head">
            <div>
                <h1>Rate a service</h1>
                <p class="pg-sub">Share feedback on how the barangay handled your resolved reports.</p>
            </div>
        </header>

        <div class="rating-lists">
            <section class="resident-surface" aria-labelledby="ratings_waiting">
                <h2 id="ratings_waiting">Ready to rate (<?= count($waiting) ?>)</h2>

                <?php if ($waiting === []): ?>
                    <p class="muted">You can rate a report once the barangay marks it resolved.</p>
                <?php else: ?>
                    <?php foreach ($waiting as $row): ?>
                        <article class="rating-record">
                            <div>
                                <p class="rl-ref"><?= m1h($row['reference_no']) ?></p>
                                <h3><?= m1h($row['subject']) ?></h3>
                                <p class="rl-meta">
                                    <?= m1h($row['department_name'] ?? 'Committee not recorded') ?>
                                    <?php if ($row['resolved_at'] !== null): ?>
                                        &middot; Resolved <?= m1h(date('m/d/Y', strtotime($row['resolved_at']))) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <a class="btn btn-primary" href="feedback.php?id=<?= (int) $row['id'] ?>">Rate this report</a>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <section class="resident-surface" aria-labelledby="ratings_sent">
                <h2 id="ratings_sent">Ratings sent (<?= count($sent_list) ?>)</h2>

                <?php if ($sent_list === []): ?>
                    <p class="muted">Your submitted ratings will appear here.</p>
                <?php else: ?>
                    <?php foreach ($sent_list as $row): ?>
                        <?php $score = (int) $row['rating_overall']; ?>
                        <article class="rating-record">
                            <div>
                                <p class="rl-ref"><?= m1h($row['reference_no']) ?></p>
                                <h3><?= m1h($row['subject']) ?></h3>
                                <p class="rl-meta">Sent <?= m1h(date('m/d/Y', strtotime($row['created_at']))) ?></p>
                                <?php if ($row['comment'] !== null): ?>
                                    <p><?= m1h($row['comment']) ?></p>
                                <?php endif; ?>
                            </div>
                            <span class="rating-score"><?= $score ?>/5 &middot; <?= m1h($rating_words[$score] ?? '') ?></span>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</div>

<?php require_once "../includes/footer.php"; ?>
