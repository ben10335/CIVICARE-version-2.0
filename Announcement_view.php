<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";
    require_once "classes/Announcements.php";

    $auth = new Auth($pdo);

    $announcements = new Announcements($pdo);
    $message = "";
    $message_type = "error";

    $id = $_GET["id"] ?? "";

    $selected = [];
    $others = [];

    if(!filter_var($id, FILTER_VALIDATE_INT)){
        $message = "Announcement not found.";
    }else{
        try{
            $selected = $announcements->show_public_announcement($id);

            if(count($selected) === 0){
                $message = "That announcement is not available.";
            }else{
                $others = $announcements->show_other_published($id, 5);
            }
        }catch(PDOException $e){
            error_log("Public announcement view error: " . $e->getMessage());
            $message = "The announcement could not be loaded.";
        }
    }

    $page_title = "Announcement";

    if(count($selected) > 0){
        $page_title = $selected[0]["title"];
    }

    require_once "includes/header.php";
?>

    <a class="back-link" href="announcements.php">&larr; Back to Announcements</a>

    <?php
        if(count($selected) === 0){
    ?>
        <div class="page-intro">
            <p class="eyebrow">Barangay updates</p>
            <h1>Announcement not available</h1>
            <p>It may have been archived, or it is not published yet.</p>
        </div>

        <section class="card">
            <div class="button-row">
                <a href="announcements.php" class="btn btn-primary">See all announcements</a>
            </div>
        </section>
    <?php
        }

        foreach($selected as $row){

            $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
    ?>
        <article class="card ann-card <?php echo m1h($type_class);?>">

            <div class="ann-head">

                <div>
                    <h1 class="ann-title large">
                        <?php echo m1h($row["title"]);?>
                    </h1>

                    <p class="ann-meta">
                        Posted by <?php echo m1h($row["posted_by"]);?>
                        on <?php echo m1h(date("F d, Y g:i A", strtotime($row["publish_at"])));?>
                    </p>
                </div>

                <span class="ann-type"><?php echo m1h($row["announcement_type"]);?></span>

            </div>

            <p class="ann-text">
                <?php echo nl2br(m1h($row["content"]));?>
            </p>

        </article>
    <?php
        }

        if(count($others) > 0){
    ?>
        <div class="section-heading">
            <h2>Other announcements</h2>
        </div>

        <?php
            foreach($others as $other){

                $other_class = strtolower(str_replace(" ", "-", $other["announcement_type"]));
        ?>
            <article class="card ann-card <?php echo m1h($other_class);?>">

                <div class="ann-head">

                    <div>
                        <h2 class="ann-title">
                            <a href="announcement_view.php?id=<?php echo m1h($other["id"]);?>">
                                <?php echo m1h($other["title"]);?>
                            </a>
                        </h2>

                        <p class="ann-meta">
                            <?php echo m1h(date("M d, Y g:i A", strtotime($other["publish_at"])));?>
                        </p>
                    </div>

                    <span class="ann-type"><?php echo m1h($other["announcement_type"]);?></span>

                </div>

            </article>
        <?php
            }
        }
    ?>

<?php require_once "includes/footer.php"; ?>