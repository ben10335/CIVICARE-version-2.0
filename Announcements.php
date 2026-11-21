<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";
    require_once "classes/Announcements.php";

    // No role check here. Announcements are public, so even a visitor
    // who is not logged in can read them. $auth is still created
    // because the shared header uses it for the menu.
    $auth = new Auth($pdo);

    $announcements = new Announcements($pdo);
    $message = "";
    $message_type = "error";

    $types = $announcements->types();

    // Filters from the address bar.
    $type = $_GET["type"] ?? "";
    $search = trim($_GET["q"] ?? "");

    if(!in_array($type, $types, true)){
        $type = "";
    }

    if(mb_strlen($search) > 100){
        $search = mb_substr($search, 0, 100);
    }

    $rows = [];

    try{
        $rows = $announcements->show_public_announcements($type, $search);
    }catch(PDOException $e){
        error_log("Public announcement list error: " . $e->getMessage());
        $message = "The announcements could not be loaded.";
    }

    $page_title = "Announcements";
    require_once "includes/header.php";
?>

    <div class="page-intro">
        <p class="eyebrow">Barangay updates</p>
        <h1>Announcements</h1>
        <p>Service advisories, public announcements, and community updates.</p>
    </div>

    <section class="card">
        <form method="GET" action="announcements.php">
            <div class="form-group">
                <label for="q">Search</label>
                <input type="text" id="q" name="q" value="<?php echo m1h($search);?>" maxlength="100" placeholder="Water interruption, clean-up drive">
            </div>

            <div class="form-group">
                <label for="type">Type</label>
                <select id="type" name="type">
                    <option value="">All types</option>
                    <?php
                        foreach($types as $one_type){
                    ?>
                        <option value="<?php echo m1h($one_type);?>" <?php if($type === $one_type){ echo "selected"; } ?>>
                            <?php echo m1h($one_type);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <div class="button-row">
                <button class="btn btn-primary">Search</button>
                <a href="announcements.php" class="btn">Clear</a>
            </div>
        </form>
    </section>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">
                <?php
                    if($type !== "" || $search !== ""){
                        echo "No announcement matches your search.";
                    }else{
                        echo "There are no announcements yet. Please check again later.";
                    }
                ?>
            </p>
        </section>
    <?php
        }

        foreach($rows as $row){
    ?>
        <section class="card">
            <div class="card-top">
                <h2>
                    <a href="announcement_view.php?id=<?php echo m1h($row["id"]);?>">
                        <?php echo m1h($row["title"]);?>
                    </a>
                </h2>

                <span class="status"><?php echo m1h($row["announcement_type"]);?></span>
            </div>

            <p class="muted">
                <?php echo m1h(date("M d, Y g:i A", strtotime($row["publish_at"])));?>
                &middot;
                <?php echo m1h($row["posted_by"]);?>
            </p>

            <p>
                <?php
                    // A short preview only. The full text is on the next page.
                    $plain = strip_tags($row["content"]);
                    echo m1h(mb_strimwidth($plain, 0, 180, "..."));
                ?>
            </p>

            <div class="card-actions button-row">
                <a href="announcement_view.php?id=<?php echo m1h($row["id"]);?>" class="btn">Read more</a>
            </div>
        </section>
    <?php
        }
    ?>

<?php require_once "includes/footer.php"; ?>