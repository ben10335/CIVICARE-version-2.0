<?php

    // =================================================================
    // RBI Form B, on paper
    //
    // This page is the printed form, not a screen in the system. It is
    // laid out to match the sheet the barangay already uses - the same
    // heading, the same order, the same single box, the same
    // certification and signature line at the bottom - so a printout
    // can be filed beside the handwritten ones without looking out of
    // place.
    //
    // Its styling is written here rather than in style.css on purpose.
    // Nothing else in the system looks like a government form, and
    // putting these rules in the shared stylesheet would mean every
    // other page carries them for nothing - and a classmate editing
    // style.css could change this form without ever knowing it existed.
    //
    // A blank form prints when no id is given, for the staff who still
    // go house to house with a clipboard.
    // =================================================================

    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_login();

    $policy = new RolePolicy($pdo);
    $user = $auth->user();

    if(!$policy->can_manage_census($user["role"])){
        $policy->block($user["id"], "staff/census_print.php");
    }

    $census = new Census($pdo);
    $settings = new SystemSettings($pdo);

    $id = filter_var($_GET["id"] ?? "", FILTER_VALIDATE_INT);
    $is_blank = ($id === false || $id === null || $id === 0);

    $record = null;

    if(!$is_blank){
        try{
            $rows = $census->show_record($id);

            if(count($rows) === 0){
                header("Location: census.php?msg=not_found");
                exit();
            }

            $record = $rows[0];

        }catch(PDOException $e){
            error_log("Census print error: " . $e->getMessage());
            header("Location: census.php?msg=not_found");
            exit();
        }
    }

    $lgu_name = $settings->get("lgu_name", "Barangay Lopez Jaena");

    // -----------------------------------------------------------------
    // Three small helpers. The paper is a long run of "label: answer"
    // and "label: ___", and writing that out by hand forty times is how
    // a form ends up with one field quietly missing.
    // -----------------------------------------------------------------

    // An answer on a ruled line. Empty on a blank form, so there is
    // something to write on.
    function rbi_line($value, $width){
        $text = ($value === null || $value === "") ? "" : $value;
    ?>
        <span class="rbi-fill" style="min-width: <?php echo htmlspecialchars($width);?>;"><?php echo htmlspecialchars($text);?></span>
    <?php
    }

    // A tick box. On the paper these are short blanks that get a check
    // mark, so a filled one is shown as a check and an empty one as the
    // blank it is.
    function rbi_tick($on){
    ?>
        <span class="rbi-tick"><?php echo $on ? "&#10003;" : "";?></span>
    <?php
    }

    // Yes or No, written out, because that is what the paper asks for.
    function rbi_yes_no($value, $blank){
        if($blank){
            return "";
        }

        return ((int) $value === 1) ? "Yes" : "No";
    }

    // Whether a dropdown answer matches, for the tick boxes. On a blank
    // form nothing is ticked.
    function rbi_is($record, $field, $wanted, $blank){
        if($blank || $record === null){
            return false;
        }

        return ($record[$field] ?? "") === $wanted;
    }

    // "Others" answers are written in the blank beside the word, the
    // same as on the paper.
    function rbi_choice($record, $field, $other_field, $blank){
        if($blank || $record === null){
            return "";
        }

        $value = $record[$field] ?? "";

        if($value === "Others" && !empty($record[$other_field])){
            return $record[$other_field];
        }

        return $value;
    }

    $age = $is_blank ? null : $census->age_from_birth_date($record["birth_date"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RBI Form B<?php echo $is_blank ? "" : " - " . htmlspecialchars($record["last_name"] . ", " . $record["first_name"]);?></title>

    <style>

        /* One sheet of A4 with the margins a barangay printer can
           actually reach. */
        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 16px;
            background: #e9e9e9;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.85;
            color: #000000;
        }

        .rbi-sheet {
            width: 190mm;
            margin: 0 auto;
            padding: 10mm;
            background: #ffffff;
        }

        /* The two buttons are for the screen only and must never reach
           the paper. */
        .rbi-actions {
            width: 190mm;
            margin: 0 auto 12px auto;
            display: flex;
            gap: 8px;
        }

        .rbi-actions a,
        .rbi-actions button {
            font: inherit;
            padding: 8px 16px;
            border: 1px solid #333333;
            background: #ffffff;
            color: #000000;
            text-decoration: none;
            cursor: pointer;
            border-radius: 4px;
        }

        /* THE HEADING, as it is printed on the sheet. */
        .rbi-head {
            position: relative;
            margin-bottom: 10px;
        }

        .rbi-formno {
            font-size: 10.5pt;
        }

        .rbi-title {
            text-align: center;
            font-size: 13pt;
            margin: -24px 60px 6px 60px;
        }

        .rbi-place {
            display: flex;
            gap: 60px;
            font-size: 11pt;
        }

        .rbi-seal {
            position: absolute;
            top: -6px;
            right: 0;
            width: 78px;
            height: 78px;
            object-fit: contain;
        }

        /* THE BOX. Everything from Personal Information down to the
           signature sits inside one border, as on the paper. */
        .rbi-box {
            border: 1px solid #000000;
            padding: 10px 12px 16px 12px;
        }

        .rbi-section {
            font-weight: bold;
            margin-bottom: 2px;
        }

        .rbi-row {
            margin-bottom: 1px;
        }

        /* Rows of tick boxes hold to one line, the way they are
           printed on the sheet. */
        .rbi-row-tight {
            white-space: nowrap;
        }

        /* An answer sits on a ruled line, so a blank form can be
           written on and a filled one reads like the handwritten
           ones beside it. */
        .rbi-fill {
            display: inline-block;
            border-bottom: 1px solid #000000;
            padding: 0 4px;
            min-height: 1.15em;
            vertical-align: bottom;
        }

        .rbi-tick {
            display: inline-block;
            width: 1.8em;
            border-bottom: 1px solid #000000;
            text-align: center;
            vertical-align: bottom;
        }

        /* The four little labels under the name line. */
        .rbi-namelabels {
            display: flex;
            font-size: 8.5pt;
            margin: -6px 0 4px 0;
        }

        .rbi-namelabels span {
            text-align: center;
        }

        .rbi-certify {
            margin: 26px 0 30px 0;
            text-indent: 40px;
        }

        .rbi-signatures {
            display: flex;
            gap: 40px;
            margin-top: 34px;
        }

        .rbi-sign {
            text-align: center;
        }

        .rbi-sign-line {
            border-top: 1px solid #000000;
            padding-top: 2px;
            font-size: 9pt;
        }

        .rbi-sign-value {
            height: 1.4em;
            font-size: 10.5pt;
        }

        @media print {

            body {
                background: #ffffff;
                padding: 0;
                font-size: 10.5pt;
                line-height: 1.75;
            }

            .rbi-sheet {
                width: auto;
                padding: 0;
            }

            .rbi-actions {
                display: none;
            }
        }

    </style>

</head>
<body>

    <div class="rbi-actions">
        <button onclick="window.print()">Print this form</button>
        <a href="<?php echo $is_blank ? "census.php" : "census_record.php?id=" . htmlspecialchars($id);?>">Back</a>
        <?php
            if(!$is_blank){
        ?>
            <a href="census_print.php">Print a blank form</a>
        <?php
            }
        ?>
    </div>

    <div class="rbi-sheet">

        <!-- THE HEADING ------------------------------------------- -->
        <div class="rbi-head">

            <img class="rbi-seal" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">

            <div class="rbi-formno">RBI Form B</div>

            <div class="rbi-title">INDIVIDUAL RECORD OF BARANGAY INHABITANT</div>

            <div class="rbi-place">
                <span>REGION: CAR</span>
                <span>City: BAGUIO CITY</span>
            </div>

        </div>

        <!-- THE BOX ----------------------------------------------- -->
        <div class="rbi-box">

            <div class="rbi-section">I. PERSONAL INFORMATION:</div>

            <div class="rbi-row">NAME:</div>

            <div class="rbi-row">
                <?php rbi_line($is_blank ? "" : $record["last_name"], "25%"); ?><?php rbi_line($is_blank ? "" : $record["first_name"], "25%"); ?><?php rbi_line($is_blank ? "" : $record["middle_name"], "25%"); ?><?php rbi_line($is_blank ? "" : $record["name_ext"], "12%"); ?>
            </div>

            <div class="rbi-namelabels">
                <span style="width: 25%;">(LAST NAME)</span>
                <span style="width: 25%;">(FIRST NAME)</span>
                <span style="width: 25%;">(MIDDLE NAME)</span>
                <span style="width: 12%;">(Ext)</span>
            </div>

            <div class="rbi-row">
                DATE OF BIRTH: <?php rbi_line($is_blank ? "" : date("m/d/Y", strtotime($record["birth_date"])), "22%"); ?>
                PLACE OF BIRTH: <?php rbi_line($is_blank ? "" : $record["birth_place"], "33%"); ?>
            </div>

            <div class="rbi-row">
                SEX: <?php rbi_line($is_blank ? "" : $record["sex"], "9%"); ?>
                CIVIL STATUS: <?php rbi_line($is_blank ? "" : $record["civil_status"], "18%"); ?>
                Age: <?php rbi_line($age === null ? "" : $age, "8%"); ?>
            </div>

            <div class="rbi-row">
                CITIZENSHIP: <?php rbi_line(rbi_choice($record, "citizenship", "citizenship_other", $is_blank), "20%"); ?>
                No. of Month(s)/Year(s) in the Barangay:
                <?php
                    $stay = "";

                    if(!$is_blank && $record["stay_in_barangay"] !== null){
                        $stay = $record["stay_in_barangay"] . " " . strtolower($record["stay_unit"] ?? "");
                    }

                    rbi_line($stay, "16%");
                ?>
            </div>

            <div class="rbi-row">
                PROFESSION/OCCUPATION: <?php rbi_line($is_blank ? "" : $record["occupation"], "26%"); ?>
                Private: <?php rbi_tick(!$is_blank && (int) $record["sector_private"] === 1); ?>
                Public: <?php rbi_tick(!$is_blank && (int) $record["sector_public"] === 1); ?>
            </div>

            <div class="rbi-row">
                RESIDENTIAL ADDRESS: <?php rbi_line($is_blank ? "" : $record["residential_address"], "60%"); ?>
            </div>

            <div class="rbi-row">
                HIGHEST EDUCATIONAL ATTAINMENT: <?php rbi_line($is_blank ? "" : $record["education"], "48%"); ?>
            </div>

            <div class="rbi-row">
                LANGUAGE/DIALECT SPOKEN: <?php rbi_line(rbi_choice($record, "language", "language_other", $is_blank), "52%"); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                RELIGION: <?php rbi_line(rbi_choice($record, "religion", "religion_other", $is_blank), "19%"); ?>
                ETHNICITY: <?php rbi_line(rbi_choice($record, "ethnicity", "ethnicity_other", $is_blank), "15%"); ?>
                SOLO PARENT: (Yes/No) <?php rbi_line(rbi_yes_no($is_blank ? 0 : $record["solo_parent"], $is_blank), "7%"); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                TYPE OF DWELLING:
                Concrete: <?php rbi_tick(rbi_is($record, "dwelling_type", "Concrete", $is_blank)); ?>
                Semi-concrete: <?php rbi_tick(rbi_is($record, "dwelling_type", "Semi-concrete", $is_blank)); ?>
                Wood: <?php rbi_tick(rbi_is($record, "dwelling_type", "Wood", $is_blank)); ?>
                Others: <?php rbi_tick(rbi_is($record, "dwelling_type", "Others", $is_blank)); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                TYPE OF HOUSE OWNERSHIP:
                Owned: <?php rbi_tick(rbi_is($record, "house_ownership", "Owned", $is_blank)); ?>
                Renting: <?php rbi_tick(rbi_is($record, "house_ownership", "Renting", $is_blank)); ?>
                Caretaker: <?php rbi_tick(rbi_is($record, "house_ownership", "Caretaker", $is_blank)); ?>
                Free Use: <?php rbi_tick(rbi_is($record, "house_ownership", "Free use", $is_blank)); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                TYPE OF LOT OWNERSHIP:
                Owned: <?php rbi_tick(rbi_is($record, "lot_ownership", "Owned", $is_blank)); ?>
                Renting: <?php rbi_tick(rbi_is($record, "lot_ownership", "Renting", $is_blank)); ?>
                Caretaker: <?php rbi_tick(rbi_is($record, "lot_ownership", "Caretaker", $is_blank)); ?>
                Free Use: <?php rbi_tick(rbi_is($record, "lot_ownership", "Free use", $is_blank)); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                COMMUNICATION SERVICES:
                Telephone: <?php rbi_tick(!$is_blank && (int) $record["has_telephone"] === 1); ?>
                Cellphone: <?php rbi_tick(!$is_blank && (int) $record["has_cellphone"] === 1); ?>
                Internet: <?php rbi_tick(!$is_blank && (int) $record["has_internet"] === 1); ?>
                Postal Services: <?php rbi_tick(!$is_blank && (int) $record["has_postal"] === 1); ?>
            </div>

            <div class="rbi-row rbi-row-tight">
                MEANS OF TRANSPORTATION:
                PUB: <?php rbi_tick(!$is_blank && (int) $record["uses_pub"] === 1); ?>
                PUJ: <?php rbi_tick(!$is_blank && (int) $record["uses_puj"] === 1); ?>
                TAXI: <?php rbi_tick(!$is_blank && (int) $record["uses_taxi"] === 1); ?>
                PRIVATE CAR: <?php rbi_tick(!$is_blank && (int) $record["uses_private_car"] === 1); ?>
                Others: <?php rbi_line($is_blank ? "" : $record["transport_other"], "9%"); ?>
            </div>

            <div class="rbi-row">
                Iodized Salt User: (Yes/No) <?php rbi_line(rbi_yes_no($is_blank ? 0 : $record["iodized_salt"], $is_blank), "7%"); ?>
                PWD: (Yes/No) <?php rbi_line(rbi_yes_no($is_blank ? 0 : $record["is_pwd"], $is_blank), "7%"); ?>
                Type of PWD: <?php rbi_line($is_blank ? "" : $record["pwd_type"], "20%"); ?>
            </div>

            <div class="rbi-row">
                Source of Water Supply:
                Spring: <?php rbi_tick(rbi_is($record, "water_source", "Spring", $is_blank)); ?>
                Deepwell (Public): <?php rbi_tick(rbi_is($record, "water_source", "Deepwell (public)", $is_blank)); ?>
                Deepwell (Private): <?php rbi_tick(rbi_is($record, "water_source", "Deepwell (private)", $is_blank)); ?>
            </div>

            <div class="rbi-row">
                Public Faucet: <?php rbi_tick(rbi_is($record, "water_source", "Public faucet", $is_blank)); ?>
                Piped (In house): <?php rbi_tick(rbi_is($record, "water_source", "Piped (in house)", $is_blank)); ?>
                Piped (Public): <?php rbi_tick(rbi_is($record, "water_source", "Piped (public)", $is_blank)); ?>
            </div>

            <div class="rbi-row">
                Toilet Facilities:
                Flush with septic tank: <?php rbi_tick(rbi_is($record, "toilet_facility", "Flush with septic tank", $is_blank)); ?>
                Flush w/sewer system: <?php rbi_tick(rbi_is($record, "toilet_facility", "Flush with sewer system", $is_blank)); ?>
                Pit Privy: <?php rbi_tick(rbi_is($record, "toilet_facility", "Pit privy", $is_blank)); ?>
            </div>

            <div class="rbi-row">
                No. of Dead Children (after birth): <?php rbi_line($is_blank ? "" : $record["dead_children"], "9%"); ?>
                No. of Dead Adults: <?php rbi_line($is_blank ? "" : $record["dead_adults"], "9%"); ?>
            </div>

            <div class="rbi-row">Causes:</div>

            <div class="rbi-row">
                <?php rbi_line($is_blank ? "" : $record["death_causes"], "97%"); ?>
            </div>

            <div class="rbi-row">
                With pets: (Yes /No:) <?php rbi_line(rbi_yes_no($is_blank ? 0 : $record["has_pets"], $is_blank), "9%"); ?>
                No. of pets: <?php rbi_line($is_blank ? "" : $record["pet_count"], "9%"); ?>
                Type of Pets: <?php rbi_line(rbi_choice($record, "pet_type", "pet_type_other", $is_blank), "20%"); ?>
            </div>

            <!-- THE CERTIFICATION, word for word from the sheet. -->
            <p class="rbi-certify">
                I hereby certify that the above information is true and correct to the best of my
                knowledge.
            </p>

            <div class="rbi-signatures">

                <div class="rbi-sign" style="width: 32%;">
                    <div class="rbi-sign-value">
                        <?php echo $is_blank ? "" : htmlspecialchars(date("m/d/Y", strtotime($record["date_accomplished"])));?>
                    </div>
                    <div class="rbi-sign-line">Date Accomplished</div>
                </div>

                <div class="rbi-sign" style="width: 60%;">
                    <div class="rbi-sign-value">
                        <?php
                            // The paper is signed by hand. What is
                            // printed here is only the name of whoever
                            // encoded it; the signature itself is still
                            // written above the line.
                            if(!$is_blank && $record["recorder_first_name"] !== null){
                                echo htmlspecialchars($record["recorder_first_name"] . " " . $record["recorder_last_name"]);
                            }
                        ?>
                    </div>
                    <div class="rbi-sign-line">Name and Signature of Person Accomplishing this Form</div>
                </div>

            </div>

        </div>

    </div>

</body>
</html>
