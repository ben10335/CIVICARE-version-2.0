<?php
    // Shared top part of every page: <head>, header bar, menu, and message box.
    //
    // A page can set these before including this file:
    //     $page_title    text for the browser tab
    //     $message       text for the message box
    //     $message_type  "success", "error", or "info"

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

    // Messages used by many pages (from ?msg= in the address).
    $common_messages = [
        "access_denied"  => ["You do not have permission to open that page.", "error"],
        "login_required" => ["Please log in to continue.", "info"],
        "timeout"        => ["You were logged out after 30 minutes of inactivity.", "info"],
        "logged_out"     => ["You have been logged out.", "success"],
        "verification_required" => ["Your citizen account must be verified before submitting complaints.", "info"],
        "registered"     => ["Registration successful. Log in to view your Pending verification status.", "success"],
    ];

    if($message === "" && isset($_GET["msg"]) && is_string($_GET["msg"]) && isset($common_messages[$_GET["msg"]])){
        $message      = $common_messages[$_GET["msg"]][0];
        $message_type = $common_messages[$_GET["msg"]][1];
    }

    // Menu links for each kind of user. Links are added as modules are built.
    if($current_user === null){
        $nav_links = [
            ["Home", "index.php"],
            ["Log In", "login.php"],
        ];
    }elseif($current_user["role"] === "citizen"){
        $nav_links = [
            ["Dashboard", "citizen/dashboard.php"],
        ];
    }else{
        $nav_links = [
            ["Dashboard", "staff/dashboard.php"],
            ["Complaints", "staff/complaints.php"],
        ];
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title . " | " . $system_name);?></title>
    <link rel="stylesheet" href="<?php echo BASE_URL;?>assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="<?php echo BASE_URL;?>index.php">
                <span class="brand-mark" aria-hidden="true"><?php echo htmlspecialchars(mb_substr($system_name, 0, 1));?></span>
                <span class="brand-text">
                    <span class="brand-name"><?php echo htmlspecialchars($system_name);?></span>
                    <span class="brand-lgu"><?php echo htmlspecialchars($lgu_name);?></span>
                </span>
            </a>

            <!-- Menu button for phones: the checkbox opens and closes the menu without JavaScript -->
            <input type="checkbox" id="nav-toggle" class="nav-toggle">
            <label for="nav-toggle" class="nav-toggle-label">Menu</label>

            <nav class="site-nav" aria-label="Main menu">
                <ul class="nav-links">
                    <?php
                        foreach($nav_links as $link){
                            $is_active = str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $link[1]);
                    ?>
                        <li>
                            <a href="<?php echo BASE_URL . htmlspecialchars($link[1]);?>" <?php if($is_active){ echo 'class="active" aria-current="page"'; } ?>>
                                <?php echo htmlspecialchars($link[0]);?>
                            </a>
                        </li>
                    <?php
                        }
                    ?>
                </ul>

                <?php
                    if($current_user !== null){
                ?>
                    <div class="nav-user">
                        <span class="nav-user-name">
                            <?php echo htmlspecialchars($current_user["first_name"] . " " . $current_user["last_name"]);?>
                            <small><?php echo htmlspecialchars($auth->role_label($current_user["role"]));?></small>
                        </span>
                        <form method="POST" action="<?php echo BASE_URL;?>logout.php">
                            <?php echo $auth->csrf_field();?>
                            <button name="logout" class="btn btn-small btn-light">Log Out</button>
                        </form>
                    </div>
                <?php
                    }
                ?>
            </nav>
        </div>
    </header>

    <main class="container page">
        <?php
            if($message !== ""){
        ?>
            <div class="alert alert-<?php echo htmlspecialchars($message_type);?>" role="alert">
                <?php echo htmlspecialchars($message);?>
            </div>
        <?php
            }
        ?>
