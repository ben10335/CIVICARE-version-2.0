<?php

    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_login();

    $policy = new RolePolicy($pdo);
    $user = $auth->user();

    if(!$policy->can_manage_census($user["role"])){
        $policy->block($user["id"], "staff/census_record.php");
    }

    $census = new Census($pdo);
    $logs = new ActivityLogs($pdo);

    $message = "";
    $message_type = "error";

    // No id means a new inhabitant; an id means an existing record is
    // being opened to be corrected.
    $id = filter_var($_GET["id"] ?? "", FILTER_VALIDATE_INT);
    $is_new = ($id === false || $id === null || $id === 0);

    // Everything the form holds, blank to start with. Whatever the user
    // typed is put back in here when the form comes back with an error,
    // so a long form is never lost to one mistake near the bottom.
    $values = [];

    foreach($census->columns() as $column){
        $values[$column] = "";
    }

    $values["date_accomplished"] = date("Y-m-d");
    $values["citizenship"] = "Filipino";

    $record = null;

    if(!$is_new){
        try{
            $rows = $census->show_record($id);

            if(count($rows) === 0){
                header("Location: census.php?msg=not_found");
                exit();
            }

            $record = $rows[0];

            foreach($census->columns() as $column){
                $values[$column] = $record[$column] ?? "";
            }

        }catch(PDOException $e){
            error_log("Census open error: " . $e->getMessage());
            $message = "That record could not be opened. Please try again.";
        }
    }

    // -----------------------------------------------------------------
    // SWITCHING A RECORD OFF
    //
    // Someone who moved away or died is switched off, never deleted.
    // Deleting would quietly change last year's counts, and a census
    // you cannot compare across years is not worth keeping.
    // -----------------------------------------------------------------
    if(isset($_POST["set_status"]) && !$is_new){
        $auth->check_csrf();

        $make_active = (($_POST["make_active"] ?? "") === "1");
        $reason = trim($_POST["inactive_reason"] ?? "");

        if(!$make_active && $reason === ""){
            $message = "Please say why this record is being switched off.";
        }elseif(mb_strlen($reason) > 255){
            $message = "The reason must be 255 characters or fewer.";
        }else{
            try{
                $census->set_record_status($make_active ? 1 : 0, $make_active ? null : $reason, $id);

                $logs->insert_data($user["id"], "census_status_changed", "census_records", $id,
                    $make_active ? "Switched back on" : "Switched off");

                header("Location: census.php?msg=" . ($make_active ? "reactivated" : "deactivated"));
                exit();

            }catch(PDOException $e){
                error_log("Census status error: " . $e->getMessage());
                $message = "The record could not be changed. Please try again.";
            }
        }
    }

    // -----------------------------------------------------------------
    // SAVING
    // -----------------------------------------------------------------
    if(isset($_POST["save_record"])){
        $auth->check_csrf();

        // Text and dropdown fields, straight across.
        foreach($census->columns() as $column){
            $values[$column] = trim($_POST[$column] ?? "");
        }

        // Tick boxes send nothing at all when they are not ticked, so
        // they are read by presence rather than by value.
        $tick_boxes = ["solo_parent", "sector_private", "sector_public",
                       "has_telephone", "has_cellphone", "has_internet",
                       "has_postal", "uses_pub", "uses_puj", "uses_taxi",
                       "uses_private_car", "iodized_salt", "is_pwd", "has_pets"];

        foreach($tick_boxes as $box){
            $values[$box] = isset($_POST[$box]) ? 1 : 0;
        }

        $age = $census->age_from_birth_date($values["birth_date"]);

        // One chain, stopping at the first thing wrong, so the user is
        // told about one problem at a time instead of a wall of them.
        if($values["last_name"] === "" || $values["first_name"] === ""){
            $message = "Please write the last name and the first name.";

        }elseif($values["birth_date"] === ""){
            $message = "Please give the date of birth. The age and the age group are worked out from it.";

        }elseif($age === null){
            $message = "That date of birth is in the future. Please check it.";

        }elseif($age > 130){
            $message = "That date of birth would make the person " . $age . " years old. Please check it.";

        }elseif(!in_array($values["sex"], $census->sexes())){
            $message = "Please choose Male or Female.";

        }elseif(!in_array($values["civil_status"], $census->civil_statuses())){
            $message = "Please choose a civil status.";

        }elseif($values["residential_address"] === ""){
            $message = "Please write the residential address.";

        }elseif($values["citizenship"] === "Others" && $values["citizenship_other"] === ""){
            $message = "You chose Others for citizenship. Please write which one.";

        }elseif($values["religion"] === "Others" && $values["religion_other"] === ""){
            $message = "You chose Others for religion. Please write which one.";

        }elseif($values["ethnicity"] === "Others" && $values["ethnicity_other"] === ""){
            $message = "You chose Others for ethnicity. Please write which one.";

        }elseif($values["language"] === "Others" && $values["language_other"] === ""){
            $message = "You chose Others for language or dialect. Please write which one.";

        }elseif($values["dwelling_type"] === "Others" && $values["dwelling_other"] === ""){
            $message = "You chose Others for the type of dwelling. Please write which one.";

        }elseif((int) $values["is_pwd"] === 1 && $values["pwd_type"] === ""){
            $message = "You ticked PWD. Please write the type.";

        }elseif((int) $values["has_pets"] === 1 && $values["pet_count"] === ""){
            $message = "You ticked that they have pets. Please give how many.";

        }elseif($values["pet_type"] === "Others" && $values["pet_type_other"] === ""){
            $message = "You chose Others for the type of pets. Please write which one.";

        }elseif($values["stay_in_barangay"] !== "" && $values["stay_unit"] === ""){
            $message = "You gave a length of stay. Please say whether that is in months or in years.";

        }elseif($values["date_accomplished"] === ""){
            $message = "Please give the date this form was accomplished.";

        }else{

            // Numbers that the table keeps as numbers. An empty box
            // means "not answered", which is NULL, not zero - a blank
            // for the number of pets is not the same as none.
            foreach(["stay_in_barangay", "pet_count"] as $number){
                $values[$number] = ($values[$number] === "") ? null : (int) $values[$number];
            }

            foreach(["dead_children", "dead_adults"] as $number){
                $values[$number] = ($values[$number] === "") ? 0 : (int) $values[$number];
            }

            // A dropdown left on "Choose one" is NULL rather than an
            // empty string, which an ENUM column will not take.
            foreach(["stay_unit", "education", "dwelling_type", "house_ownership",
                     "lot_ownership", "water_source", "toilet_facility"] as $choice){
                if($values[$choice] === ""){
                    $values[$choice] = null;
                }
            }

            // The "Others" boxes only matter when Others was chosen.
            // Clearing them otherwise stops a stale answer being kept
            // after the user changes their mind.
            $pairs = [
                "citizenship" => "citizenship_other",
                "religion"    => "religion_other",
                "ethnicity"   => "ethnicity_other",
                "language"    => "language_other",
                "pet_type"    => "pet_type_other",
            ];

            foreach($pairs as $choice => $other){
                if($values[$choice] !== "Others"){
                    $values[$other] = null;
                }
            }

            if($values["dwelling_type"] !== "Others"){
                $values["dwelling_other"] = null;
            }

            try{
                $duplicates = $census->show_possible_duplicate(
                    $values["last_name"], $values["first_name"], $values["birth_date"],
                    $is_new ? 0 : $id);

                // A warning, not a refusal. Two people in one barangay
                // really can share a name and a birthday, and a census
                // that refuses to record the second one is worse than a
                // census with a duplicate in it.
                if(count($duplicates) > 0 && ($_POST["confirm_duplicate"] ?? "") !== "1"){
                    $message = "Someone with the same name and the same date of birth is already in the census. "
                             . "If this is a different person, tick the box below and save again.";
                    $message_type = "warning";

                }else{

                    if($is_new){
                        $new_id = $census->insert_record($values, $user["id"]);

                        $logs->insert_data($user["id"], "census_record_added", "census_records", $new_id,
                            "Added an inhabitant to the census");

                        header("Location: census.php?msg=added");
                        exit();

                    }else{
                        $census->update_record($values, $id);

                        $logs->insert_data($user["id"], "census_record_updated", "census_records", $id,
                            "Corrected a census record");

                        header("Location: census.php?msg=saved");
                        exit();
                    }
                }

            }catch(PDOException $e){
                error_log("Census save error: " . $e->getMessage());
                $message = "The record could not be saved. Please try again.";
            }
        }
    }

    // -----------------------------------------------------------------
    // Two small helpers, so a form with this many fields is written
    // once rather than forty times. A typo in one dropdown is a bug you
    // only find in front of the barangay; a typo in one helper shows up
    // on every dropdown at once, which is the kind you catch.
    // -----------------------------------------------------------------
    function census_select($name, $label, $choices, $chosen, $blank){
    ?>
        <div class="form-group">
            <label for="<?php echo htmlspecialchars($name);?>"><?php echo htmlspecialchars($label);?></label>
            <select id="<?php echo htmlspecialchars($name);?>" name="<?php echo htmlspecialchars($name);?>">
                <?php
                    if($blank !== ""){
                ?>
                    <option value=""><?php echo htmlspecialchars($blank);?></option>
                <?php
                    }

                    foreach($choices as $choice){
                ?>
                    <option value="<?php echo htmlspecialchars($choice);?>" <?php if((string) $chosen === (string) $choice){ echo "selected"; } ?>>
                        <?php echo htmlspecialchars($choice);?>
                    </option>
                <?php
                    }
                ?>
            </select>
        </div>
    <?php
    }

    // A tick box uses the project's own check-row class, which lays the
    // box and its words out side by side. Wrapping one in a form-group
    // instead puts the box on its own line above the words, because
    // every label in the stylesheet is display:block - which is exactly
    // how these came out crooked the first time.
    function census_tick($name, $label, $ticked){
    ?>
        <label class="check-row" for="<?php echo htmlspecialchars($name);?>">
            <input type="checkbox" id="<?php echo htmlspecialchars($name);?>"
                   name="<?php echo htmlspecialchars($name);?>" value="1"
                   <?php if((int) $ticked === 1){ echo "checked"; } ?>>
            <?php echo htmlspecialchars($label);?>
        </label>
    <?php
    }

    $page_title = $is_new ? "Add an inhabitant" : "Census record";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="census.php">&larr; Back to Census</a>

    <div class="page-intro">
        <h1><?php echo $is_new ? "Add an inhabitant" : "Census record";?></h1>
        <p>RBI Form B. Only the name, date of birth, sex, civil status and address are required &mdash; the rest can be filled in later.</p>
    </div>

    <?php
        if(!$is_new && $record !== null){
            $age = $census->age_from_birth_date($record["birth_date"]);
            $key = $census->category_from_age($age);
    ?>
        <section class="card">

            <h2>Age</h2>

            <div class="form-row cols-2">

                <div class="details">
                    <small>Age today</small>
                    <b><?php echo $age === null ? "Unknown" : htmlspecialchars($age) . " years old";?></b>
                </div>

                <div class="details">
                    <small>Age group</small>
                    <b><?php echo htmlspecialchars($census->category_label($key));?></b>
                </div>

            </div>

            <p class="muted">
                Both are worked out from the date of birth every time this page is opened,
                so they are never out of date. Nothing here has to be re-encoded next year.
            </p>

            <?php
                if($record["recorder_first_name"] !== null){
            ?>
                <p class="muted">
                    Recorded by <?php echo htmlspecialchars($record["recorder_first_name"] . " " . $record["recorder_last_name"]);?>
                    on <?php echo htmlspecialchars(date("j M Y", strtotime($record["created_at"])));?>.
                </p>
            <?php
                }
            ?>

        </section>
    <?php
        }
    ?>

    <form method="POST">

        <?php echo $auth->csrf_field();?>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Who they are</h2>

            <div class="form-row cols-3">

                <div class="form-group">
                    <label for="last_name">Last name</label>
                    <div class="req-field">
                        <input id="last_name" name="last_name" maxlength="80" required
                               value="<?php echo htmlspecialchars($values["last_name"]);?>">
                        <span class="req">*</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="first_name">First name</label>
                    <div class="req-field">
                        <input id="first_name" name="first_name" maxlength="80" required
                               value="<?php echo htmlspecialchars($values["first_name"]);?>">
                        <span class="req">*</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="middle_name">Middle name</label>
                    <input id="middle_name" name="middle_name" maxlength="80"
                           value="<?php echo htmlspecialchars($values["middle_name"]);?>">
                </div>

            </div>

            <div class="form-row cols-3">

                <div class="form-group">
                    <label for="name_ext">Extension <span class="optional">Jr., Sr., III</span></label>
                    <input id="name_ext" name="name_ext" maxlength="20"
                           value="<?php echo htmlspecialchars($values["name_ext"]);?>">
                </div>

                <div class="form-group">
                    <label for="birth_date">Date of birth</label>
                    <div class="req-field">
                        <input type="date" id="birth_date" name="birth_date" required
                               value="<?php echo htmlspecialchars($values["birth_date"]);?>">
                        <span class="req">*</span>
                    </div>
                    <span class="form-hint">The age and the age group come from this. There is no age box to fill in.</span>
                </div>

                <div class="form-group">
                    <label for="birth_place">Place of birth</label>
                    <input id="birth_place" name="birth_place" maxlength="150"
                           value="<?php echo htmlspecialchars($values["birth_place"]);?>">
                </div>

            </div>

            <div class="form-row cols-2">

                <?php census_select("sex", "Sex", $census->sexes(), $values["sex"], "Choose one"); ?>
                <?php census_select("civil_status", "Civil status", $census->civil_statuses(), $values["civil_status"], "Choose one"); ?>

            </div>

            <!-- "No. of Month(s)/Year(s) in the Barangay" on the paper.
                 The number and its unit sit together, so 40 years is
                 encoded as 40 and Years, not as 480. -->
            <div class="form-row cols-2">

                <div class="form-group">
                    <label for="stay_in_barangay">Length of stay in the barangay</label>
                    <input type="number" id="stay_in_barangay" name="stay_in_barangay" min="0" max="1500"
                           value="<?php echo htmlspecialchars($values["stay_in_barangay"]);?>">
                </div>

                <?php census_select("stay_unit", "Months or years", $census->stay_units(), $values["stay_unit"], "Choose one"); ?>

            </div>

            <div class="census-ticks">
                <?php census_tick("solo_parent", "Solo parent", $values["solo_parent"]); ?>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Where they live</h2>

            <div class="form-row cols-2">

                <div class="form-group">
                    <label for="residential_address">Residential address</label>
                    <div class="req-field">
                        <input id="residential_address" name="residential_address" maxlength="200" required
                               value="<?php echo htmlspecialchars($values["residential_address"]);?>">
                        <span class="req">*</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="purok">Purok</label>
                    <input id="purok" name="purok" maxlength="60"
                           value="<?php echo htmlspecialchars($values["purok"]);?>">
                    <span class="form-hint">Used to narrow the census down later, so spell it the same way every time.</span>
                </div>

            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Work and schooling</h2>

            <div class="form-row cols-2">

                <div class="form-group">
                    <label for="occupation">Profession or occupation</label>
                    <input id="occupation" name="occupation" maxlength="100"
                           value="<?php echo htmlspecialchars($values["occupation"]);?>">
                </div>

                <?php census_select("education", "Highest educational attainment", $census->educations(), $values["education"], "Choose one"); ?>

            </div>

            <!-- "Private: ___ Public: ___" on the paper, so two tick
                 boxes. Neither one ticked is a real answer: it means
                 the person is not employed. -->
            <div class="census-ticks">
                <span class="census-ticks-label">Private or public</span>
                <div class="form-row cols-2">
                    <?php census_tick("sector_private", "Private", $values["sector_private"]); ?>
                    <?php census_tick("sector_public", "Public", $values["sector_public"]); ?>
                </div>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Background</h2>

            <p class="muted">
                These four lists hold what is common in this barangay. When the
                real answer is not on a list, choose <b>Others</b> and write it in
                the box beside it.
            </p>

            <div class="form-row cols-2">
                <?php census_select("citizenship", "Citizenship", $census->citizenships(), $values["citizenship"], ""); ?>
                <div class="form-group">
                    <label for="citizenship_other">If Others, which one</label>
                    <input id="citizenship_other" name="citizenship_other" maxlength="60"
                           value="<?php echo htmlspecialchars($values["citizenship_other"]);?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <?php census_select("religion", "Religion", $census->religions(), $values["religion"], "Choose one"); ?>
                <div class="form-group">
                    <label for="religion_other">If Others, which one</label>
                    <input id="religion_other" name="religion_other" maxlength="80"
                           value="<?php echo htmlspecialchars($values["religion_other"]);?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <?php census_select("ethnicity", "Ethnicity", $census->ethnicities(), $values["ethnicity"], "Choose one"); ?>
                <div class="form-group">
                    <label for="ethnicity_other">If Others, which one</label>
                    <input id="ethnicity_other" name="ethnicity_other" maxlength="60"
                           value="<?php echo htmlspecialchars($values["ethnicity_other"]);?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <?php census_select("language", "Language or dialect spoken", $census->languages(), $values["language"], "Choose one"); ?>
                <div class="form-group">
                    <label for="language_other">If Others, which one</label>
                    <input id="language_other" name="language_other" maxlength="60"
                           value="<?php echo htmlspecialchars($values["language_other"]);?>">
                </div>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>The house</h2>

            <div class="form-row cols-2">
                <?php census_select("dwelling_type", "Type of dwelling", $census->dwelling_types(), $values["dwelling_type"], "Choose one"); ?>
                <div class="form-group">
                    <label for="dwelling_other">If Others, which one</label>
                    <input id="dwelling_other" name="dwelling_other" maxlength="60"
                           value="<?php echo htmlspecialchars($values["dwelling_other"]);?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <?php census_select("house_ownership", "Type of house ownership", $census->ownership_types(), $values["house_ownership"], "Choose one"); ?>
                <?php census_select("lot_ownership", "Type of lot ownership", $census->ownership_types(), $values["lot_ownership"], "Choose one"); ?>
            </div>

            <div class="form-row cols-2">
                <?php census_select("water_source", "Source of water supply", $census->water_sources(), $values["water_source"], "Choose one"); ?>
                <?php census_select("toilet_facility", "Toilet facility", $census->toilet_facilities(), $values["toilet_facility"], "Choose one"); ?>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Communication services</h2>

            <p class="muted">Tick everything the household has.</p>

            <!-- cols-2, not cols-4: the stylesheet only has cols-2 and
                 cols-3, so a cols-4 row falls back to one column and the
                 boxes come out in a crooked stack. -->
            <div class="census-ticks">
                <div class="form-row cols-2">
                    <?php census_tick("has_telephone", "Telephone", $values["has_telephone"]); ?>
                    <?php census_tick("has_cellphone", "Cellphone", $values["has_cellphone"]); ?>
                    <?php census_tick("has_internet", "Internet", $values["has_internet"]); ?>
                    <?php census_tick("has_postal", "Postal services", $values["has_postal"]); ?>
                </div>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Means of transportation</h2>

            <p class="muted">Tick everything the household uses.</p>

            <div class="census-ticks">
                <div class="form-row cols-2">
                    <?php census_tick("uses_pub", "PUB", $values["uses_pub"]); ?>
                    <?php census_tick("uses_puj", "PUJ", $values["uses_puj"]); ?>
                    <?php census_tick("uses_taxi", "Taxi", $values["uses_taxi"]); ?>
                    <?php census_tick("uses_private_car", "Private car", $values["uses_private_car"]); ?>
                </div>
            </div>

            <div class="form-group">
                <label for="transport_other">Others</label>
                <input id="transport_other" name="transport_other" maxlength="60"
                       value="<?php echo htmlspecialchars($values["transport_other"]);?>">
                <span class="form-hint">Tricycle, habal-habal, bicycle, or anything else not on the list.</span>
            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Health</h2>

            <div class="census-ticks">
                <div class="form-row cols-2">
                    <?php census_tick("iodized_salt", "Uses iodized salt", $values["iodized_salt"]); ?>
                    <?php census_tick("is_pwd", "Person with disability", $values["is_pwd"]); ?>
                </div>
            </div>

            <div class="form-group">
                <label for="pwd_type">Type of disability</label>
                <input id="pwd_type" name="pwd_type" maxlength="100"
                       value="<?php echo htmlspecialchars($values["pwd_type"]);?>">
                <span class="form-hint">Only needed when the box above is ticked.</span>
            </div>

            <div class="form-row cols-3">

                <div class="form-group">
                    <label for="dead_children">Number of dead children (after birth)</label>
                    <input type="number" id="dead_children" name="dead_children" min="0" max="50"
                           value="<?php echo htmlspecialchars($values["dead_children"]);?>">
                </div>

                <div class="form-group">
                    <label for="dead_adults">Number of dead adults</label>
                    <input type="number" id="dead_adults" name="dead_adults" min="0" max="50"
                           value="<?php echo htmlspecialchars($values["dead_adults"]);?>">
                </div>

                <div class="form-group">
                    <label for="death_causes">Causes</label>
                    <input id="death_causes" name="death_causes" maxlength="255"
                           value="<?php echo htmlspecialchars($values["death_causes"]);?>">
                </div>

            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>Pets</h2>

            <div class="census-tick-lead">
                <?php census_tick("has_pets", "Has pets", $values["has_pets"]); ?>
            </div>

            <div class="form-row cols-3">

                <div class="form-group">
                    <label for="pet_count">How many</label>
                    <input type="number" id="pet_count" name="pet_count" min="0" max="200"
                           value="<?php echo htmlspecialchars($values["pet_count"]);?>">
                </div>

                <?php census_select("pet_type", "Type of pets", $census->pet_types(), $values["pet_type"], "Choose one"); ?>

                <div class="form-group">
                    <label for="pet_type_other">If Others, which one</label>
                    <input id="pet_type_other" name="pet_type_other" maxlength="100"
                           value="<?php echo htmlspecialchars($values["pet_type_other"]);?>">
                </div>

            </div>

        </section>

        <!-- ===================================================== -->
        <section class="card form-card">

            <h2>The form itself</h2>

            <div class="form-group">
                <label for="date_accomplished">Date accomplished</label>
                <div class="req-field">
                    <input type="date" id="date_accomplished" name="date_accomplished" required
                           value="<?php echo htmlspecialchars($values["date_accomplished"]);?>">
                    <span class="req">*</span>
                </div>
                <span class="form-hint">
                    The paper is signed by whoever filled it in. Here that is your own
                    account, saved with the record automatically.
                </span>
            </div>

            <?php
                // Only drawn after a duplicate was found, so an ordinary
                // save never shows a box asking about something that has
                // not happened.
                if($message_type === "warning"){
            ?>
                <div class="form-group">
                    <label for="confirm_duplicate">
                        <input type="checkbox" id="confirm_duplicate" name="confirm_duplicate" value="1">
                        This is a different person. Save it anyway.
                    </label>
                </div>
            <?php
                }
            ?>

            <div class="button-row">
                <button name="save_record" class="btn btn-primary">
                    <?php echo $is_new ? "Add to the census" : "Save the changes";?>
                </button>

                <?php
                    // Opens in its own tab, because the form being
                    // filled in is left exactly as it was. Printing in
                    // the middle of encoding should not cost you the
                    // answers you have already typed.
                    if(!$is_new){
                ?>
                    <a class="btn btn-light" href="census_print.php?id=<?php echo htmlspecialchars($id);?>" target="_blank">Print RBI Form B</a>
                <?php
                    }
                ?>

                <a class="btn btn-light" href="census.php">Cancel</a>
            </div>

        </section>

    </form>

    <?php
        // Switching off lives in its own form, well away from Save, so
        // it can never be sent by accident with an ordinary correction.
        if(!$is_new && $record !== null){
    ?>
        <section class="card form-card">

            <h2><?php echo (int) $record["is_active"] === 1 ? "Switch this record off" : "This record is switched off";?></h2>

            <?php
                if((int) $record["is_active"] === 1){
            ?>
                <p class="muted">
                    For someone who has moved away or died. The record stays in the
                    census and still counts for the years it was part of &mdash; it
                    only stops showing in the current list and the current numbers.
                    Nothing is deleted.
                </p>

                <form method="POST">

                    <?php echo $auth->csrf_field();?>

                    <div class="form-group">
                        <label for="inactive_reason">Why</label>
                        <div class="req-field">
                            <input id="inactive_reason" name="inactive_reason" maxlength="255" required>
                            <span class="req">*</span>
                        </div>
                        <span class="form-hint">For example: moved to another barangay, or deceased.</span>
                    </div>

                    <div class="button-row">
                        <button name="set_status" class="btn btn-danger"
                                data-confirm="Switch this record off?"
                                data-confirm-note="It stays in the census and nothing is deleted. It only leaves the current list and the current numbers."
                                data-confirm-yes="Yes, switch it off">Switch it off</button>
                    </div>

                </form>
            <?php
                }else{
            ?>
                <div class="details">
                    <small>Reason given</small>
                    <b><?php echo htmlspecialchars($record["inactive_reason"] ?? "");?></b>
                </div>

                <form method="POST">

                    <?php echo $auth->csrf_field();?>

                    <input type="hidden" name="make_active" value="1">

                    <div class="button-row">
                        <button name="set_status" class="btn btn-light">Switch it back on</button>
                    </div>

                </form>
            <?php
                }
            ?>

        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
