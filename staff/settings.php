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

    // The System Administrator keeps the system running, so it sees and
    // changes the technical settings only. The days a committee is
    // given to finish a complaint, and the name, address and contact of
    // the barangay, are operational decisions: they are not shown to
    // that role at all, not even as read-only rows. The LGU
    // Administrator keeps every setting it already had.
    $policy = new RolePolicy($pdo);

    // The settings are the barangay's own: what the system is called,
    // the office details, the deadlines, and the two limits on the
    // photos residents attach. All of them are decisions about how the
    // barangay runs, so they belong to the LGU Administrator. The
    // System Administrator is turned away here and not only in the
    // menu, so typing the address does not get past it either.
    if($policy->is_system_admin($user["role"]) || $user["role"] === "lgu_admin"){
        $policy->block($user["id"], "system settings");
    }

    $visible_keys = $policy->visible_settings($user["role"]);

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

    // The biggest photo the server itself will accept. A setting larger
    // than this would be a promise the server cannot keep.
    $server_limit_mb = 50;

    $upload_limit = ini_get("upload_max_filesize");

    if($upload_limit !== false && $upload_limit !== ""){
        $server_limit_mb = (int) $upload_limit;

        if(strtoupper(substr($upload_limit, -1)) === "K"){
            $server_limit_mb = 1;
        }

        if(strtoupper(substr($upload_limit, -1)) === "G"){
            $server_limit_mb = (int) $upload_limit * 1024;
        }

        if($server_limit_mb < 1){
            $server_limit_mb = 1;
        }

        if($server_limit_mb > 50){
            $server_limit_mb = 50;
        }
    }

    // Save one setting
    if(isset($_POST["save_setting"])){
        $auth->check_csrf();

        $setting_key   = trim($_POST["setting_key"] ?? "");
        $setting_value = trim($_POST["setting_value"] ?? "");

        if(!isset($setting_labels[$setting_key])){
            $message = "That setting cannot be changed here.";
        }elseif(!$policy->can_change_setting($user["role"], $setting_key)){
            // Refused on the server. The form is not even shown for this
            // key, so a request that gets here was made by hand.
            $policy->block($user["id"], "system setting " . $setting_key);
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
        }elseif($setting_key === "max_evidence_size_mb" && $setting_value > $server_limit_mb){
            $message = "This server only accepts files up to " . $server_limit_mb . " MB, so please type " . $server_limit_mb . " or less.";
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

    // No form is built for a setting this role may not change.
    if($key !== "" && !$policy->can_change_setting($user["role"], $key)){
        $key = "";
        $message = "That setting is not one of yours to change.";
        $message_type = "info";
    }

    if($key !== ""){
        $current = $settings->get($key, "");
    }

    // An empty list means "no narrowing", which is how the LGU
    // Administrator keeps all ten settings.
    if(count($visible_keys) === 0){
        $visible_keys = array_keys($setting_labels);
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
    </div>

    <?php
        foreach($rows as $row){
            // Settings that are not in the list above are not shown, so
            // a new setting cannot be changed by mistake, and settings
            // outside this role's list are not shown either.
            if(isset($setting_labels[$row["setting_key"]]) && in_array($row["setting_key"], $visible_keys)){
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
                <strong>Last changed:</strong> <?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($row["updated_at"])));?>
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