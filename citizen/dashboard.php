<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/Announcements.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $user = $auth->user();

    $users = new Users($pdo);
    $rows = $users->show_update_data($user["id"]);

    $my_complaints = [];
    $news = [];

    $status_counts = [
        "Pending"             => 0,
        "Under Investigation" => 0,
        "Action Taken"        => 0,
        "Resolved"            => 0,
        "Rejected"            => 0,
    ];

    try{
        $complaints = new Complaints($pdo);
        $my_complaints = $complaints->show_citizen_complaints($user["id"], "");

        foreach($my_complaints as $one_complaint){

            if(isset($status_counts[$one_complaint["status"]])){
                $status_counts[$one_complaint["status"]] = $status_counts[$one_complaint["status"]] + 1;
            }
        }

        $news = array_slice((new Announcements($pdo))->show_public_announcements("", ""), 0, 3);
    }catch(PDOException $e){
        error_log("Resident home error: " . $e->getMessage());
    }

    $open_count = $status_counts["Pending"] + $status_counts["Under Investigation"] + $status_counts["Action Taken"];

    function m2_status_class($status){

        if($status === "Resolved"){
            return "";
        }

        if($status === "Rejected"){
            return "rejected";
        }

        if($status === "Action Taken"){
            return "action-taken";
        }

        return "pending";
    }

    $page_title = "My Dashboard";
    require_once "../includes/header.php";
?>

    <?php
        foreach($rows as $row){

            $initials = mb_substr($row["first_name"], 0, 1) . mb_substr($row["last_name"], 0, 1);
    ?>

    <div class="fb">

    <div class="feed">

        <section class="composer">

            <div class="composer-top">
                <?php
                    if($my_avatar !== ""){
                ?>
                    <img class="composer-avatar is-photo" src="<?php echo htmlspecialchars($my_avatar);?>" alt="">
                <?php
                    }else{
                ?>
                    <span class="composer-avatar"><?php echo htmlspecialchars(mb_strtoupper($initials));?></span>
                <?php
                    }
                ?>

                <a class="composer-box" href="<?php echo BASE_URL;?>citizen/submit_complaint.php">
                    Hi <?php echo htmlspecialchars($row["first_name"]);?>, anong problema sa inyong lugar?
                </a>
            </div>

            <div class="composer-actions">

                <a class="composer-link" href="<?php echo BASE_URL;?>citizen/submit_complaint.php">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Report a problem
                </a>

                <a class="composer-link" href="<?php echo BASE_URL;?>citizen/complaints.php">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                    My reports
                </a>

                <a class="composer-link" href="<?php echo BASE_URL;?>citizen/feedback.php">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 9.7l5.4-.8z"/></svg>
                    Rate a service
                </a>

            </div>

        </section>

        <div class="tally">

            <a class="tally-item" href="<?php echo BASE_URL;?>citizen/complaints.php">
                <span class="tally-num"><?php echo htmlspecialchars(count($my_complaints));?></span>
                <span class="tally-word">Reports sent</span>
            </a>

            <a class="tally-item" href="<?php echo BASE_URL;?>citizen/complaints.php">
                <span class="tally-num"><?php echo htmlspecialchars($open_count);?></span>
                <span class="tally-word">Still being worked on</span>
            </a>

            <a class="tally-item" href="<?php echo BASE_URL;?>citizen/complaints.php">
                <span class="tally-num"><?php echo htmlspecialchars($status_counts["Resolved"]);?></span>
                <span class="tally-word">Fixed already</span>
            </a>

        </div>

        <?php
            if(count($my_complaints) === 0){
        ?>
            <article class="post blank">
                <h2 class="post-title">Nothing reported yet</h2>
                <p class="post-text">Anything you send will show up here, with where it stands.</p>
                <a class="btn btn-primary" href="<?php echo BASE_URL;?>citizen/submit_complaint.php">Report a problem</a>
            </article>
        <?php
            }else{
        ?>
            <h2 class="feed-head">My recent reports</h2>

            <?php
                foreach(array_slice($my_complaints, 0, 4) as $one_complaint){
            ?>
                <article class="post">

                    <div class="post-head">
                        <?php
                            if($my_avatar !== ""){
                        ?>
                            <img class="post-avatar" src="<?php echo htmlspecialchars($my_avatar);?>" alt="">
                        <?php
                            }else{
                        ?>
                            <span class="post-avatar as-text"><?php echo htmlspecialchars(mb_strtoupper($initials));?></span>
                        <?php
                            }
                        ?>

                        <span class="post-who">
                            <span class="post-author">You reported this</span>
                            <span class="post-time">
                                <?php echo htmlspecialchars(date("M d, Y g:i A", strtotime($one_complaint["created_at"])));?>
                                &middot;
                                <?php echo htmlspecialchars($one_complaint["reference_no"]);?>
                            </span>
                        </span>

                        <span class="status <?php echo htmlspecialchars(m2_status_class($one_complaint["status"]));?>">
                            <?php
                                if($one_complaint["status"] === "Rejected"){
                                    echo "Rejected / Invalid";
                                }else{
                                    echo htmlspecialchars($one_complaint["status"]);
                                }
                            ?>
                        </span>
                    </div>

                    <h3 class="post-title"><?php echo htmlspecialchars($one_complaint["subject"]);?></h3>

                    <p class="post-text">
                        <?php echo htmlspecialchars($one_complaint["category_name"]);?>
                        &middot;
                        <?php echo htmlspecialchars($one_complaint["purok"]);?>
                    </p>

                    <a class="post-more" href="<?php echo BASE_URL;?>citizen/complaints.php">Follow this report</a>

                </article>
            <?php
                }
            ?>
        <?php
            }

        ?>

    </div>

    <aside class="rail">

        <?php
            if(count($news) > 0){
        ?>
            <h2 class="rail-head">From the barangay</h2>

            <?php
                foreach($news as $one_news){

                    $type_class = strtolower(str_replace(" ", "-", $one_news["announcement_type"]));
                    $plain = strip_tags($one_news["content"]);
            ?>
                <article class="post <?php echo htmlspecialchars($type_class);?>">

                    <div class="post-head">
                        <img class="post-avatar" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">

                        <span class="post-who">
                            <span class="post-author"><?php echo htmlspecialchars($lgu_name);?></span>
                            <span class="post-time"><?php echo htmlspecialchars(date("M d, Y g:i A", strtotime($one_news["publish_at"])));?></span>
                        </span>

                        <span class="post-type"><?php echo htmlspecialchars($one_news["announcement_type"]);?></span>
                    </div>

                    <h3 class="post-title"><?php echo htmlspecialchars($one_news["title"]);?></h3>

                    <p class="post-text"><?php echo htmlspecialchars(mb_strimwidth($plain, 0, 220, "..."));?></p>

                    <a class="post-more" href="<?php echo BASE_URL;?>Announcement_view.php?id=<?php echo htmlspecialchars($one_news["id"]);?>">Read the full post</a>

                </article>
            <?php
                }
            ?>
        <?php
            }
        ?>

        <section class="rail-card">
            <h2 class="rail-head">What you can report</h2>
            <ul class="rail-list">
                <li>Garbage that was not collected</li>
                <li>A broken streetlight</li>
                <li>A clogged canal or flooding</li>
                <li>Stray dogs</li>
                <li>Noise at night</li>
            </ul>
        </section>

    </aside>

    </div>

    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>