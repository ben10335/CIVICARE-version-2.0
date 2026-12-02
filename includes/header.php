<?php
    if(!isset($auth)){
        $auth = new Auth($pdo);
    }

    $settings     = new SystemSettings($pdo);
    $system_name  = $settings->get("system_name", "Civicare");
    $lgu_name     = $settings->get("lgu_name", "");
    $current_user = $auth->user();

    if(!isset($page_title)){
        $page_title = "Home";
    }

    if(!isset($message)){
        $message = "";
    }

    if(!isset($message_type)){
        $message_type = "error";
    }

    $common_messages = [
        "access_denied"  => ["You do not have permission to open that page.", "error"],
        "login_required" => ["Please log in to continue.", "info"],
        "timeout"        => ["You were logged out after 30 minutes of inactivity.", "info"],
        "logged_out"     => ["You have been logged out.", "success"],
        "verification_required" => ["Your citizen account must be verified before submitting complaints.", "info"],
        "registered"     => ["Registration successful. Log in to view your Pending verification status.", "success"],
        "no_self_signup" => ["Accounts are made at the barangay office. Bring a valid ID and proof of address, and the staff will register you.", "info"],
    ];

    if($message === "" && isset($_GET["msg"]) && is_string($_GET["msg"]) && isset($common_messages[$_GET["msg"]])){
        $message      = $common_messages[$_GET["msg"]][0];
        $message_type = $common_messages[$_GET["msg"]][1];
    }

    $nav_groups = [];

    if($current_user === null){
        $nav_links = [
            ["Home", "index.php", "home"],
            ["Announcements", "announcements.php", "file"],
        ];
    }elseif($current_user["role"] === "citizen"){
        $nav_links = [
            ["Home", "citizen/dashboard.php", "home"],
            ["Report a problem", "citizen/submit_complaint.php", "plus"],
            ["My reports", "citizen/complaints.php", "list"],
            ["Rate a service", "citizen/feedback.php", "star"],
            ["Announcements", "announcements.php", "megaphone"],
            ["My profile", "citizen/profile.php", "user"],
        ];

        $tab_links = [
            ["Home", "citizen/dashboard.php", "home"],
            ["Report", "citizen/submit_complaint.php", "plus"],
            ["Reports", "citizen/complaints.php", "list"],
            ["News", "announcements.php", "megaphone"],
            ["Profile", "citizen/profile.php", "user"],
        ];
    }elseif($current_user["role"] === "system_admin"){

        // The System Administrator looks after accounts, the technical
        // settings and the audit trail. Every operational page - the
        // complaints, the feedback, the reports, the announcements, the
        // committees and the categories - is refused to this role by
        // RolePolicy, so those links are not put in the menu at all. A
        // link that only answers "You do not have permission" is worse
        // than no link.
        $nav_links = [
            ["Home", "staff/dashboard.php", "home"],
            ["My account", "staff/my_account.php", "user"],
        ];
        $nav_groups = [
            "Accounts" => [
                ["Resident accounts", "staff/citizens.php"],
                ["Staff accounts", "staff/accounts.php"],
            ],
            "Security and audit" => [
                ["Activity log", "staff/activity_logs.php"],
                ["Login monitoring", "staff/login_monitoring.php"],
            ],
        ];
    }elseif($current_user["role"] === "lgu_admin"){
        $nav_links = [
            ["Home", "staff/dashboard.php", "home"],
            ["Complaints", "staff/complaints.php", "file"],
            ["Announcements", "staff/announcements.php", "megaphone"],
            ["Feedback", "staff/feedback.php", "file"],
        ];
        $nav_groups = [
            "People" => [
                ["Residents", "staff/citizens.php"],
                ["Staff accounts", "staff/accounts.php"],
            ],
            // Posting a notice is not watching a service, so
            // Announcements sits on its own above, under Complaints.
            "Monitor service" => [
                ["Service monitoring", "staff/monitoring.php"],
                ["Committee performance", "staff/performance.php"],
                ["Unresolved complaints", "staff/unresolved.php"],
                ["Reports and analytics", "staff/reports.php"],
                ["Resident satisfaction", "staff/satisfaction.php"],
            ],
            "Setup" => [
                ["Committees", "staff/departments.php"],
                ["Complaint categories", "staff/categories.php"],
            ],
        ];
    }else{
        $nav_links = [
            ["Home", "staff/dashboard.php", "home"],
            ["Complaints", "staff/complaints.php", "file"],
            ["Feedback", "staff/feedback.php", "file"],
            ["Announcements", "announcements.php", "file"],
        ];
    }

    $seal_url = BASE_URL . "assets/img/barangay-seal.png";

    $my_avatar = "";

    if($current_user !== null){
        try{
            $avatar_rows = (new Users($pdo))->show_avatar($current_user["id"]);

            if(count($avatar_rows) > 0 && $avatar_rows[0]["avatar"] !== null){
                $my_avatar = BASE_URL . "uploads/avatars/" . $avatar_rows[0]["avatar"];
            }
        }catch(PDOException $e){
            error_log("Avatar read error: " . $e->getMessage());
        }
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title . " | " . $system_name);?></title>
    <?php
        $style_path = __DIR__ . "/../assets/css/style.css";
        $style_version = file_exists($style_path) ? filemtime($style_path) : "1";
    ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700&family=Inter:wght@400;500;600;700&family=Lexend:wght@300;400;500;600;700&display=swap">

    <link rel="stylesheet" href="<?php echo BASE_URL;?>assets/css/style.css?v=<?php echo $style_version;?>">
</head>
<body>

    <?php
        require_once __DIR__ . "/accessibility.php";
    ?>

    <?php
        require_once __DIR__ . "/confirm.php";
    ?>

    <?php
        if($current_user === null){
    ?>

        <header class="top-nav">

            <a class="top-brand" href="<?php echo BASE_URL;?>index.php">
                <img src="<?php echo $seal_url;?>" alt="Barangay seal">
                <span class="brand-text">
                    <span class="brand-name"><?php echo htmlspecialchars($lgu_name);?></span>
                    <span class="brand-lgu"><?php echo htmlspecialchars($system_name);?></span>
                </span>
            </a>

            <nav class="top-links" aria-label="Main menu">
                <?php
                    foreach($nav_links as $link){
                        $is_active = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $link[1]);

                ?>
                    <a class="top-link<?php if($is_active){ echo " active"; } ?>" href="<?php echo BASE_URL . htmlspecialchars($link[1]);?>" <?php if($is_active){ echo 'aria-current="page"'; } ?>>
                        <?php echo htmlspecialchars($link[0]);?>
                    </a>
                <?php
                    }
                ?>
            </nav>

        </header>

    <?php
        }else{
    ?>

        <?php
            if($current_user["role"] === "citizen"){

                $initials_top = mb_strtoupper(mb_substr($current_user["first_name"], 0, 1)
                                            . mb_substr($current_user["last_name"], 0, 1));

                $top_tabs = [
                    ["Home", "citizen/dashboard.php", "home"],
                    ["Report a problem", "citizen/submit_complaint.php", "plus"],
                    ["My reports", "citizen/complaints.php", "list"],
                    ["Announcements", "announcements.php", "megaphone"],
                ];
        ?>

        <header class="appbar">

            <div class="appbar-left">
                <a class="appbar-seal" href="<?php echo BASE_URL;?>citizen/dashboard.php">
                    <img src="<?php echo $seal_url;?>" alt="<?php echo htmlspecialchars($lgu_name);?>">
                </a>

                <form class="appbar-search" method="GET" action="<?php echo BASE_URL;?>citizen/complaints.php">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line>
                    </svg>
                    <label class="sr-only" for="appbar-q">Search my reports</label>
                    <input type="text" id="appbar-q" name="search" placeholder="Search my reports">
                </form>
            </div>

            <nav class="appbar-tabs" aria-label="Main menu">
                <?php
                    foreach($top_tabs as $tab){
                        $is_tab = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $tab[1]);
                ?>
                    <a class="appbar-tab<?php if($is_tab){ echo " on"; } ?>" href="<?php echo BASE_URL . htmlspecialchars($tab[1]);?>" title="<?php echo htmlspecialchars($tab[0]);?>" aria-label="<?php echo htmlspecialchars($tab[0]);?>">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <?php
                                if($tab[2] === "home"){
                            ?>
                                <path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>
                            <?php
                                }elseif($tab[2] === "plus"){
                            ?>
                                <circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>
                            <?php
                                }elseif($tab[2] === "list"){
                            ?>
                                <path d="M4 6h16M4 12h16M4 18h10"/>
                            <?php
                                }else{
                            ?>
                                <path d="M3 10v4h4l6 4V6l-6 4z"/><path d="M17 9c1 1 1 5 0 6"/>
                            <?php
                                }
                            ?>
                        </svg>
                    </a>
                <?php
                    }
                ?>
            </nav>

            <div class="appbar-right">
                <a class="appbar-me" href="<?php echo BASE_URL;?>citizen/profile.php" title="My profile">
                    <?php
                        if($my_avatar !== ""){
                    ?>
                        <img class="appbar-avatar is-photo" src="<?php echo htmlspecialchars($my_avatar);?>" alt="">
                    <?php
                        }else{
                    ?>
                        <span class="appbar-avatar"><?php echo htmlspecialchars($initials_top);?></span>
                    <?php
                        }
                    ?>
                    <span class="appbar-name"><?php echo htmlspecialchars($current_user["first_name"]);?></span>
                </a>

                <form method="POST" action="<?php echo BASE_URL;?>logout.php">
                    <?php echo $auth->csrf_field();?>
                    <button name="logout" class="appbar-out" title="Log out" aria-label="Log out"
                            data-confirm="Log out of Civicare?"
                            data-confirm-yes="Yes, log out"
                            data-confirm-no="Stay signed in">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>
                        </svg>
                    </button>
                </form>
            </div>

        </header>

        <?php
            }
        ?>

    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Open or close the menu">

    <input type="checkbox" id="nav-collapse" class="nav-collapse" aria-label="Narrow or widen the menu">

    <header class="mobile-header">
        <img src="<?php echo $seal_url;?>" alt="Barangay seal">
        <div>
            <span class="brand-name"><?php echo htmlspecialchars($lgu_name);?></span>
            <span class="brand-lgu"><?php echo htmlspecialchars($system_name);?></span>
        </div>
        <label for="nav-toggle" class="menu-button" title="Menu" aria-label="Menu">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 7h16M4 12h16M4 17h16"/>
            </svg>
        </label>
    </header>

    <label for="nav-toggle" class="menu-overlay" aria-hidden="true"></label>

    <aside class="side-nav" aria-label="Main menu">
        <label for="nav-toggle" class="close-menu">Close menu</label>

        <div class="brand-row">
            <a class="brand" href="<?php echo BASE_URL;?>index.php">
                <img src="<?php echo $seal_url;?>" alt="Barangay seal">
                <span class="brand-text">
                    <span class="brand-name"><?php echo htmlspecialchars($lgu_name);?></span>
                    <span class="brand-lgu"><?php echo htmlspecialchars($system_name);?></span>
                </span>
            </a>

            <label for="nav-collapse" class="collapse-btn" title="Narrow or widen the menu">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M15 6l-6 6 6 6"/>
                </svg>
            </label>
        </div>

        <nav class="menu-links">
            <?php
                foreach($nav_links as $link){
                    $is_active = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $link[1]);
            ?>
                <a class="menu-row<?php if($is_active){ echo " active"; } ?>" href="<?php echo BASE_URL . htmlspecialchars($link[1]);?>" title="<?php echo htmlspecialchars($link[0]);?>" <?php if($is_active){ echo 'aria-current="page"'; } ?>>
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <?php
                            if($link[2] === "home"){
                        ?>
                            <path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>
                        <?php
                            }elseif($link[2] === "user"){
                        ?>
                            <circle cx="12" cy="8" r="4"/><path d="M4 21c0-5 3-8 8-8s8 3 8 8"/>
                        <?php
                            }elseif($link[2] === "plus"){
                        ?>
                            <circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>
                        <?php
                            }elseif($link[2] === "list"){
                        ?>
                            <path d="M4 6h16M4 12h16M4 18h10"/>
                        <?php
                            }elseif($link[2] === "star"){
                        ?>
                            <path d="M12 4l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 9.7l5.4-.8z"/>
                        <?php
                            }elseif($link[2] === "megaphone"){
                        ?>
                            <path d="M3 10v4h4l6 4V6l-6 4z"/><path d="M17 9c1 1 1 5 0 6"/>
                        <?php
                            }elseif($link[2] === "file"){
                        ?>
                            <path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h6"/>
                        <?php
                            }else{
                        ?>
                            <circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/>
                        <?php
                            }
                        ?>
                    </svg>
                    <span><?php echo htmlspecialchars($link[0]);?></span>
                </a>
            <?php
                }

                foreach($nav_groups as $group_name => $group_links){
                    $group_open = false;

                    foreach($group_links as $link){
                        if(str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $link[1])){
                            $group_open = true;
                        }
                    }
            ?>
                <details class="menu-group" <?php if($group_open){ echo "open"; } ?>>
                    <summary class="menu-row" title="<?php echo htmlspecialchars($group_name);?>">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <?php
                                if($group_name === "People" || $group_name === "Accounts"){
                            ?>
                                <circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 4c3 0 5 2 5 5s-2 5-5 5"/>
                            <?php
                                }elseif($group_name === "Security and audit"){
                            ?>
                                <path d="M12 3l7 3v6c0 4-3 7-7 9-4-2-7-5-7-9V6z"/><path d="M9 12l2 2 4-4"/>
                            <?php
                                }elseif($group_name === "Monitor service"){
                            ?>
                                <path d="M3 3v18h18"/><path d="M7 15l4-5 3 3 5-7"/>
                            <?php
                                }else{
                            ?>
                                <circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>
                            <?php
                                }
                            ?>
                        </svg>
                        <span><?php echo htmlspecialchars($group_name);?></span>
                    </summary>

                    <div class="submenu">
                        <?php
                            foreach($group_links as $link){
                                $is_active = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $link[1]);
                        ?>
                            <a class="menu-row<?php if($is_active){ echo " active"; } ?>" href="<?php echo BASE_URL . htmlspecialchars($link[1]);?>" <?php if($is_active){ echo 'aria-current="page"'; } ?>>
                                <span><?php echo htmlspecialchars($link[0]);?></span>
                            </a>
                        <?php
                            }
                        ?>
                    </div>
                </details>
            <?php
                }
            ?>
        </nav>

        <?php
            if($current_user !== null){
        ?>
            <?php
                $initials = mb_strtoupper(mb_substr($current_user["first_name"], 0, 1)
                                        . mb_substr($current_user["last_name"], 0, 1));

                $under_name = $current_user["email"] ?? $auth->role_label($current_user["role"]);
            ?>

            <?php
                // Pressing your own name opens your account. A resident
                // goes to their profile, a member of staff to My
                // account.
                if($current_user["role"] === "citizen"){
                    $account_url = BASE_URL . "citizen/profile.php";
                }else{
                    $account_url = BASE_URL . "staff/my_account.php";
                }
            ?>

            <div class="menu-bottom">
                <div class="nav-user">

                    <a class="nav-user-link" href="<?php echo $account_url;?>">

                        <?php
                            if($my_avatar !== ""){
                        ?>
                            <img class="nav-avatar is-photo" src="<?php echo htmlspecialchars($my_avatar);?>" alt="">
                        <?php
                            }else{
                        ?>
                            <span class="nav-avatar" aria-hidden="true"><?php echo htmlspecialchars($initials);?></span>
                        <?php
                            }
                        ?>

                        <span class="nav-user-text">
                            <span class="nav-user-name">
                                <?php echo htmlspecialchars($current_user["first_name"] . " " . $current_user["last_name"]);?>
                            </span>
                            <small><?php echo htmlspecialchars($under_name);?></small>
                        </span>

                    </a>

                    <form method="POST" action="<?php echo BASE_URL;?>logout.php">
                        <?php echo $auth->csrf_field();?>
                        <button name="logout" class="nav-logout" title="Log out" aria-label="Log out"
                                data-confirm="Log out of Civicare?"
                                data-confirm-note="You will need to sign in again before you can go on."
                                data-confirm-yes="Yes, log out"
                                data-confirm-no="Stay signed in">
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>
                            </svg>
                        </button>
                    </form>

                </div>
            </div>
        <?php
            }
        ?>
    </aside>

        <?php
            if($current_user["role"] === "citizen"){
        ?>

        <nav class="tabbar" aria-label="Quick menu">
            <?php
                foreach($tab_links as $tab){
                    $is_tab = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $tab[1]);
            ?>
                <a class="tab<?php if($is_tab){ echo " on"; } ?>" href="<?php echo BASE_URL . htmlspecialchars($tab[1]);?>">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <?php
                            if($tab[2] === "home"){
                        ?>
                            <path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>
                        <?php
                            }elseif($tab[2] === "plus"){
                        ?>
                            <circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>
                        <?php
                            }elseif($tab[2] === "list"){
                        ?>
                            <path d="M4 6h16M4 12h16M4 18h10"/>
                        <?php
                            }elseif($tab[2] === "megaphone"){
                        ?>
                            <path d="M3 10v4h4l6 4V6l-6 4z"/><path d="M17 9c1 1 1 5 0 6"/>
                        <?php
                            }else{
                        ?>
                            <circle cx="12" cy="8" r="4"/><path d="M4 21c0-5 3-8 8-8s8 3 8 8"/>
                        <?php
                            }
                        ?>
                    </svg>
                    <span><?php echo htmlspecialchars($tab[0]);?></span>
                </a>
            <?php
                }
            ?>
        </nav>

        <button type="button" class="to-top" id="to_top" title="Back to top" aria-label="Back to top">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 19V5M5 12l7-7 7 7"/>
            </svg>
        </button>

        <script>
            (function(){
                var arrow = document.getElementById("to_top");

                function watch(){
                    if(window.scrollY > 260){
                        arrow.classList.add("show");
                    }else{
                        arrow.classList.remove("show");
                    }
                }

                window.addEventListener("scroll", watch, { passive: true });
                watch();

                arrow.addEventListener("click", function(){
                    var start = window.scrollY;
                    var began = null;

                    function step(now){
                        if(began === null){
                            began = now;
                        }

                        var gone = (now - began) / 600;

                        if(gone > 1){
                            gone = 1;
                        }

                        var eased = 1 - Math.pow(1 - gone, 3);
                        window.scrollTo(0, start * (1 - eased));

                        if(gone < 1){
                            window.requestAnimationFrame(step);
                        }
                    }

                    window.requestAnimationFrame(step);
                });
            })();
        </script>

        <script>
            (function(){
                var pages = <?php
                    $tab_urls = [];

                    foreach($tab_links as $tab){
                        $tab_urls[] = BASE_URL . $tab[1];
                    }

                    echo json_encode($tab_urls);
                ?>;

                var here = -1;

                for(var i = 0; i < pages.length; i++){
                    if(window.location.pathname.indexOf(pages[i]) === 0){
                        here = i;
                    }
                }

                if(here < 0){
                    return;
                }

                var x0 = 0;
                var y0 = 0;

                document.addEventListener("touchstart", function(e){
                    x0 = e.changedTouches[0].clientX;
                    y0 = e.changedTouches[0].clientY;
                }, { passive: true });

                document.addEventListener("touchend", function(e){
                    var dx = e.changedTouches[0].clientX - x0;
                    var dy = e.changedTouches[0].clientY - y0;

                    if(Math.abs(dx) < 70 || Math.abs(dy) > 60){
                        return;
                    }

                    var go = dx < 0 ? here + 1 : here - 1;

                    if(go >= 0 && go < pages.length){
                        window.location.href = pages[go];
                    }
                }, { passive: true });
            })();
        </script>

        <?php
            }
        ?>

    <?php
        }
    ?>



    <main class="main-content<?php if($current_user === null){ echo " public"; } ?><?php if($current_user !== null && $current_user["role"] === "citizen"){ echo " resident"; } ?><?php if(isset($is_home)){ echo " home"; } ?><?php if($current_user !== null && $current_user["role"] === "system_admin"){ echo " sysadmin"; } ?>">
        <?php
            if($message !== "" && !isset($hide_message)){
        ?>
            <div class="alert alert-<?php echo htmlspecialchars($message_type);?><?php if($message_type === "success"){ echo " flash"; } ?>" role="alert">
                <?php echo htmlspecialchars($message);?>
            </div>

            <?php
                if($message_type === "success"){
            ?>
                <script>
                    (function(){
                        var note = document.querySelector(".alert.flash");

                        if(!note){
                            return;
                        }

                        setTimeout(function(){
                            note.classList.add("gone");
                        }, 3000);

                        setTimeout(function(){
                            note.remove();
                        }, 3400);
                    })();
                </script>
            <?php
                }
            ?>
        <?php
            }
        ?>