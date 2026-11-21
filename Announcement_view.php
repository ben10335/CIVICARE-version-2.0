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
    ?>
        <div class="page-intro">
            <p class="eyebrow"><?php echo m1h($row["announcement_type"]);?></p>
            <h1><?php echo m1h($row["title"]);?></h1>
            <p>
                Posted by <?php echo m1h($row["posted_by"]);?>
                on <?php echo m1h(date("F d, Y g:i A", strtotime($row["publish_at"])));?>
            </p>
        </div>

        <section class="card">
            <p><?php echo nl2br(m1h($row["content"]));?></p>
        </section>
    <?php
        }

        if(count($others) > 0){
    ?>
        <div class="section-heading">
            <h2>Other announcements</h2>
        </div>

        <?php
            foreach($others as $other){
        ?>
            <section class="card">
                <div class="card-top">
                    <h2>
                        <a href="announcement_view.php?id=<?php echo m1h($other["id"]);?>">
                            <?php echo m1h($other["title"]);?>
                        </a>
                    </h2>

                    <span class="status"><?php echo m1h($other["announcement_type"]);?></span>
                </div>

                <p class="muted"><?php echo m1h(date("M d, Y g:i A", strtotime($other["publish_at"])));?></p>
            </section>
        <?php
            }
        }
    ?>

<?php require_once "includes/footer.php"; ?>