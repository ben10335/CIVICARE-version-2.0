<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $settings = new SystemSettings($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // Plain words for every setting, the help text under its box, and
    // whether the answer is a number. A key that is not listed here
    // cannot be changed on this page.
    $setting_labels = [
        "system_name"          => "Name of the system",
        "lgu_name"             => "Name of the barangay",
        "lgu_address"          => "Office address",
        "lgu_contact"          => "Office phone or email",
        "deadline_days_urgent" => "Days to finish an Urgent complaint",
        "deadline_days_high"   => "Days to finish a High priority complaint",
        "deadline_days_medium" => "Days to finish a Medium priority complaint",
        "deadline_days_low"    => "Days to finish a Low priority complaint",
        "max_evidence_files"   => "How many photos a resident may attach",
        "max_evidence_size_mb" => "Biggest size of one photo, in megabytes",
    ];

    $setting_hints = [
        "system_name"          => "Shown at the top of every page. Example: Civicare",
        "lgu_name"             => "Example: Barangay Lopez Jaena",
        "lgu_address"          => "Shown at the bottom of every page. May be left empty.",
        "lgu_contact"          => "Shown at the bottom of every page. May be left empty.",
        "deadline_days_urgent" => "1 to 365 days. The deadline is counted from the day the complaint is assigned.",
        "deadline_days_high"   => "1 to 365 days.",
        "deadline_days_medium" => "1 to 365 days.",
        "deadline_days_low"    => "1 to 365 days.",
        "max_evidence_files"   => "1 to 10 photos.",
        "max_evidence_size_mb" => "1 to 50 megabytes.",
    ];

    // Settings that must be answered with a number, and their limits.
    $number_limits = [
        "deadline_days_urgent" => [1, 365],
        "deadline_days_high"   => [1, 365],
        "deadline_days_medium" => [1, 365],
        "deadline_days_low"    => [1, 365],
        "max_evidence_files"   => [1, 10],
        "max_evidence_size_mb" => [1, 50],
    ];

    // Settings that cannot be left empty.
    $required_keys = ["system_name", "lgu_name"];

    // Save one setting
    if(isset($_POST["save_setting"])){
        $auth->check_csrf();

        $setting_key   = trim($_POST["setting_key"] ?? "");
        $setting_value = trim($_POST["setting_value"] ?? "");

        if(!isset($setting_labels[$setting_key])){
            $message = "That setting cannot be changed here.";
        }elseif(in_array($setting_key, $required_keys) && $setting_value === ""){
            $message = "Please type a value for " . $setting_labels[$setting_key] . ".";
        }elseif(isset($number_limits[$setting_key]) && !filter_var($setting_value, FILTER_VALIDATE_INT)){
            $message = "Please type a whole number.";
        }elseif(isset($number_limits[$setting_key]) && $setting_value < $number_limits[$setting_key][0]){
            $message = "Please type a number that is " . $number_limits[$setting_key][0] . " or more.";
        }elseif(isset($number_limits[$setting_key]) && $setting_value > $number_limits[$setting_key][1]){
            $message = "Please type a number that is " . $number_limits[$setting_key][1] . " or less.";
        }elseif(mb_strlen($setting_value) > 255){
            $message = "The value must be 255 characters or fewer.";
        }else{
            try{
                $settings->update_data($setting_key, $setting_value, $user["id"]);
                $logs->insert_data($user["id"], "setting_updated", "system_settings", null, "Changed " . $setting_key . " to " . $setting_value);

                $message = $setting_labels[$setting_key] . " was saved.";
                $message_type = "success";
            }catch(PDOException $e){
                error_log("Setting update error: " . $e->getMessage());
                $message = "Unable to save the setting. Please try again.";
            }
        }
    }

    $rows = [];

    try{
        $rows = $settings->show_data();
    }catch(PDOException $e){
        error_log("Settings list error: " . $e->getMessage());
        $message = "Unable to load the settings.";
    }

    // One thing per screen: ?key= shows only the form for that setting.
    $key = $_GET["key"] ?? "";
    $current = "";

    if($message_type === "success"){
        $key = "";
    }

    if($key !== "" && !isset($setting_labels[$key])){
        $key = "";
    }

    if($key !== ""){
        $current = $settings->get($key, "");
    }

    $page_title = "System Settings";
    require_once "../includes/header.php";
?>

<?php
    if($key !== ""){
?>
    <a class="back-link" href="settings.php">&larr; Back to the settings</a>

    <div class="page-intro">
        <h1>Change this setting</h1>
        <p>Your task: type the new value and press Save.</p>
    </div>

    <section class="card form-card">
        <form method="POST">
            <?php echo $auth->csrf_field();?>
            <input type="hidden" name="setting_key" value="<?php echo htmlspecialchars($key);?>">

            <div class="form-group">
                <label for="setting_value">1. <?php echo htmlspecialchars($setting_labels[$key]);?></label>

                <?php
                    if(isset($number_limits[$key])){
                ?>
                    <input type="number" id="setting_value" name="setting_value" value="<?php echo htmlspecialchars($current);?>" min="<?php echo htmlspecialchars($number_limits[$key][0]);?>" max="<?php echo htmlspecialchars($number_limits[$key][1]);?>" required>
                <?php
                    }else{
                ?>
                    <input type="text" id="setting_value" name="setting_value" value="<?php echo htmlspecialchars($current);?>" maxlength="255" <?php if(in_array($key, $required_keys)){ echo "required"; } ?>>
                <?php
                    }
                ?>

                <span class="form-hint"><?php echo htmlspecialchars($setting_hints[$key]);?></span>
            </div>

            <button name="save_setting" class="btn btn-primary btn-block">Save</button>
            <a class="btn btn-light btn-block" href="settings.php">Cancel</a>
        </form>
    </section>
<?php
    }else{
?>
    <div class="page-intro">
        <h1>System Settings</h1>
        <p>This page is where you change the name of the barangay, the number of days to finish a complaint, and the limits for photos.</p>
    </div>

    <?php
        foreach($rows as $row){
            // Settings that are not in the list above are not shown,
            // so a new setting cannot be changed by mistake.
            if(isset($setting_labels[$row["setting_key"]])){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($setting_labels[$row["setting_key"]]);?></h2>

            <p>
                <strong>Now set to:</strong>
                <?php
                    if($row["setting_value"] === ""){
                        echo "Empty";
                    }else{
                        echo htmlspecialchars($row["setting_value"]);
                    }
                ?><br>
                <strong>Last changed:</strong> <?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["updated_at"])));?>
            </p>

            <a class="btn btn-primary btn-block" href="settings.php?key=<?php echo urlencode($row["setting_key"]);?>">Change this</a>
        </section>
    <?php
            }
        }
    ?>
<?php
    }
?>

<?php require_once "../includes/footer.php"; ?>
