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

    <!-- ======================================
         SEARCH AND FILTER
    ====================================== -->

    <section class="card">

        <form method="GET" action="announcements.php" class="ann-search">

            <div class="form-group">
                <!-- The wording sits inside the box, so the label is
                     hidden from sight but still read aloud. -->
                <label for="q" class="sr-only">Search announcements</label>
                <input type="text" id="q" name="q" value="<?php echo m1h($search);?>" maxlength="100" placeholder="Search">
            </div>

            <div class="form-group">
                <label for="type" class="sr-only">Type of announcement</label>
                <select id="type" name="type">
                    <option value="">Types</option>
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

            <button class="btn ann-search-btn" title="Search announcements" aria-label="Search announcements">

                <!-- Magnifying glass -->
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"></circle>
                    <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
                </svg>

            </button>

        </form>

    </section>

    <!-- ======================================
         THE LIST
    ====================================== -->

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

            // "Service Advisory" becomes "service-advisory", which is
            // the class that gives the card its colour.
            $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
    ?>
        <article class="card ann-card <?php echo m1h($type_class);?>">

            <div class="ann-head">

                <div>
                    <h2 class="ann-title">
                        <a href="announcement_view.php?id=<?php echo m1h($row["id"]);?>">
                            <?php echo m1h($row["title"]);?>
                        </a>
                    </h2>

                    <p class="ann-meta">
                        <?php echo m1h(date("M d, Y g:i A", strtotime($row["publish_at"])));?>
                        &middot;
                        <?php echo m1h($row["posted_by"]);?>
                    </p>
                </div>

                <span class="ann-type"><?php echo m1h($row["announcement_type"]);?></span>

            </div>

            <p class="ann-text">
                <?php
                    // A short preview only. The full text is on the next page.
                    $plain = strip_tags($row["content"]);
                    echo m1h(mb_strimwidth($plain, 0, 200, "..."));
                ?>

                <a class="ann-more" href="announcement_view.php?id=<?php echo m1h($row["id"]);?>">Read more &rarr;</a>
            </p>

        </article>
    <?php
        }
    ?>

<?php require_once "includes/footer.php"; ?>