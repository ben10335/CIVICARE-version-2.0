<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";
    require_once "classes/Announcements.php";

    $auth = new Auth($pdo);

    $announcements = new Announcements($pdo);
    $message = "";
    $message_type = "error";

    $types = $announcements->types();

    $type = $_GET["type"] ?? "";
    $search = trim($_GET["q"] ?? "");

    if(!in_array($type, $types, true)){
        $type = "";
    }

    if(mb_strlen($search) > 100){
        $search = mb_substr($search, 0, 100);
    }

    $short_labels = [
        "Service Advisory" => "Advisory",
        "Public Announcement" => "Announcement",
        "Community Update" => "Update"
    ];

    $rows = [];

    try{
        $rows = $announcements->show_public_announcements($type, $search);
    }catch(PDOException $e){
        error_log("Public announcement list error: " . $e->getMessage());
        $message = "The announcements could not be loaded.";
    }

    $lgu_label = "";

    $page_title = "Announcements";
    require_once "includes/header.php";

    $lgu_label = $lgu_name;
?>

    <div class="feed">

        <div class="pg-head">
            <div>
                <h1>Announcements</h1>
                <p class="pg-sub">Advisories and updates from the barangay.</p>
            </div>
        </div>

        <form method="GET" action="<?php echo BASE_URL;?>announcements.php" class="rl-search">

            <input type="hidden" name="type" value="<?php echo m1h($type);?>">

            <label for="q" class="sr-only">Search announcements</label>
            <input type="text" id="q" name="q" value="<?php echo m1h($search);?>" maxlength="100" placeholder="Search announcements">

            <button class="btn btn-primary rl-search-btn"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg> Search</button>

            <?php
                if($search !== ""){
            ?>
                <a class="btn" href="<?php echo BASE_URL;?>announcements.php?type=<?php echo urlencode($type);?>">Show all</a>
            <?php
                }
            ?>

        </form>

        <nav class="feed-tabs" aria-label="Type of announcement">

            <a class="feed-tab <?php if($type === ""){ echo "on"; } ?>"
               href="<?php echo BASE_URL;?>announcements.php?q=<?php echo urlencode($search);?>">All</a>

            <?php
                foreach($types as $one_type){

                    $label = $one_type;

                    if(isset($short_labels[$one_type])){
                        $label = $short_labels[$one_type];
                    }
            ?>
                <a class="feed-tab <?php if($type === $one_type){ echo "on"; } ?>"
                   href="<?php echo BASE_URL;?>announcements.php?type=<?php echo urlencode($one_type);?>&amp;q=<?php echo urlencode($search);?>">
                    <?php echo m1h($label);?>
                </a>
            <?php
                }
            ?>

        </nav>

        <?php
            if(count($rows) === 0){
        ?>
            <div class="feed-empty">
                <p class="muted">
                    <?php
                        if($type !== "" || $search !== ""){
                            echo "No announcement matches your search.";
                        }else{
                            echo "Nothing has been posted yet.";
                        }
                    ?>
                </p>
            </div>
        <?php
            }

            foreach($rows as $row){

                $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
                $plain = strip_tags($row["content"]);
        ?>
            <article class="post <?php echo m1h($type_class);?>">

                <div class="post-head">
                    <img class="post-avatar" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">

                    <div class="post-who">
                        <span class="post-author"><?php echo m1h($lgu_label);?></span>
                        <span class="post-time">
                            <?php echo m1h(date("m/d/Y g:i A", strtotime($row["publish_at"])));?>
                            &middot;
                            <?php echo m1h($row["posted_by"]);?>
                        </span>
                    </div>

                    <span class="post-type"><?php echo m1h($row["announcement_type"]);?></span>
                </div>

                <h2 class="post-title">
                    <?php echo m1h($row["title"]);?>
                </h2>

                <p class="post-text"><?php echo m1h(mb_strimwidth($plain, 0, 260, "..."));?></p>

                <a class="post-more" href="<?php echo BASE_URL;?>announcement_view.php?id=<?php echo m1h($row["id"]);?>">Read the full post</a>

            </article>
        <?php
            }
        ?>

    </div>

<?php require_once "includes/footer.php"; ?>