<?php

    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_login();

    $policy = new RolePolicy($pdo);
    $user = $auth->user();

    // The census belongs to the Barangay Secretary. Every other role is
    // turned away here and the attempt is written to the activity log,
    // the same as any other refused page.
    if(!$policy->can_manage_census($user["role"])){
        $policy->block($user["id"], "staff/census.php");
    }

    $census = new Census($pdo);

    $message = "";
    $message_type = "error";

    // Sent back here after a record was saved on the other page.
    if(isset($_GET["msg"]) && $_GET["msg"] === "saved"){
        $message = "The record was saved.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "added"){
        $message = "The inhabitant was added to the census.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "deactivated"){
        $message = "The record was switched off. It stays in the census and still counts for past years.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "reactivated"){
        $message = "The record was switched back on.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "not_found"){
        $message = "That record was not found.";
    }

    // -----------------------------------------------------------------
    // THE FILTERS
    //
    // All four come from the address bar, so a narrowed-down list can be
    // bookmarked or sent to someone else and it opens the same way.
    // -----------------------------------------------------------------
    $sex = trim($_GET["sex"] ?? "");
    $category = trim($_GET["category"] ?? "");
    $purok = trim($_GET["purok"] ?? "");
    $search = trim($_GET["search"] ?? "");
    $include_inactive = (($_GET["inactive"] ?? "") === "1");

    $categories = $census->age_categories();

    // Anything not on the list is treated as no filter at all, so a
    // typed-in address cannot ask for something that does not exist.
    if($sex !== "" && !in_array($sex, $census->sexes())){
        $sex = "";
    }

    if($category !== "" && !isset($categories[$category])){
        $category = "";
    }

    $rows = [];
    $counts = [];
    $puroks = [];

    try{
        $rows = $census->show_records($sex, $category, $purok, $search, $include_inactive);
        $counts = $census->show_counts();
        $puroks = $census->show_puroks();

    }catch(PDOException $e){
        error_log("Census list error: " . $e->getMessage());
        $message = "The census could not be loaded. Please try again.";
    }

    // Everything except the one filter being drawn, so a link can change
    // that one filter and leave the rest alone.
    function census_query($sex, $category, $purok, $search, $include_inactive, $replace_key, $replace_value){
        $parts = [
            "sex"      => $sex,
            "category" => $category,
            "purok"    => $purok,
            "search"   => $search,
            "inactive" => $include_inactive ? "1" : "",
        ];

        $parts[$replace_key] = $replace_value;

        $query = [];

        foreach($parts as $key => $value){
            if($value !== ""){
                $query[] = $key . "=" . rawurlencode($value);
            }
        }

        if(count($query) === 0){
            return "?";
        }

        return "?" . implode("&amp;", $query);
    }

    $page_title = "Census";
    require_once "../includes/header.php";
?>

    <div class="page-intro">
        <h1>Census</h1>
        <p>Every inhabitant of the barangay, from RBI Form B. A person does not need a Civicare account to be recorded here.</p>
    </div>

    <?php
        if(count($counts) > 0){
    ?>
        <section class="card">

            <h2>How many people are recorded</h2>

            <div class="form-row cols-3">

                <div class="details">
                    <small>Total</small>
                    <b><?php echo htmlspecialchars($counts["total"]);?></b>
                </div>

                <div class="details">
                    <small>Male</small>
                    <b><?php echo htmlspecialchars($counts["Male"]);?></b>
                </div>

                <div class="details">
                    <small>Female</small>
                    <b><?php echo htmlspecialchars($counts["Female"]);?></b>
                </div>

            </div>

            <p class="muted">Switched-off records are left out of these numbers.</p>

        </section>
    <?php
        }
    ?>

    <!-- Sex. Two buttons and an All, because there are only ever three
         answers and a dropdown for three answers is a wasted click. -->
    <nav class="cmp-filters" aria-label="Filter by sex">

        <a href="<?php echo census_query($sex, $category, $purok, $search, $include_inactive, "sex", "");?>"
           class="btn btn-small" <?php if($sex === ""){ echo 'aria-current="page"'; } ?>>
            Everyone (<?php echo htmlspecialchars($counts["total"] ?? 0);?>)
        </a>

        <?php
            foreach($census->sexes() as $one_sex){
        ?>
            <a href="<?php echo census_query($sex, $category, $purok, $search, $include_inactive, "sex", $one_sex);?>"
               class="btn btn-small" <?php if($sex === $one_sex){ echo 'aria-current="page"'; } ?>>
                <?php echo htmlspecialchars($one_sex);?> (<?php echo htmlspecialchars($counts[$one_sex] ?? 0);?>)
            </a>
        <?php
            }
        ?>

    </nav>

    <!-- Age group. The five the barangay asked for, plus Infant for the
         children under one year old that the five would otherwise
         leave out of the census entirely. -->
    <nav class="cmp-filters" aria-label="Filter by age group">

        <a href="<?php echo census_query($sex, $category, $purok, $search, $include_inactive, "category", "");?>"
           class="btn btn-small" <?php if($category === ""){ echo 'aria-current="page"'; } ?>>
            All ages
        </a>

        <?php
            foreach($categories as $key => $row){
        ?>
            <a href="<?php echo census_query($sex, $category, $purok, $search, $include_inactive, "category", $key);?>"
               class="btn btn-small" <?php if($category === $key){ echo 'aria-current="page"'; } ?>>
                <?php echo htmlspecialchars($row[0]);?> (<?php echo htmlspecialchars($counts[$key] ?? 0);?>)
            </a>
        <?php
            }
        ?>

    </nav>

    <form method="get" class="res-search filters-4">

        <div class="form-group">
            <label for="search">Search</label>
            <input id="search" name="search" value="<?php echo htmlspecialchars($search);?>"
                   maxlength="100" placeholder="Name or address" autocomplete="off">
        </div>

        <div class="form-group">
            <label for="purok">Purok</label>
            <select id="purok" name="purok">
                <option value="">All puroks</option>
                <?php
                    foreach($puroks as $one_purok){
                ?>
                    <option value="<?php echo htmlspecialchars($one_purok["purok"]);?>" <?php if($purok === $one_purok["purok"]){ echo "selected"; } ?>>
                        <?php echo htmlspecialchars($one_purok["purok"]);?>
                    </option>
                <?php
                    }
                ?>
            </select>
        </div>

        <div class="form-group">
            <label for="inactive">Switched-off records</label>
            <select id="inactive" name="inactive">
                <option value="">Hide them</option>
                <option value="1" <?php if($include_inactive){ echo "selected"; } ?>>Show them too</option>
            </select>
        </div>

        <!-- The two button filters above live in the address bar, so
             they are carried through this form rather than reset by it. -->
        <input type="hidden" name="sex" value="<?php echo htmlspecialchars($sex);?>">
        <input type="hidden" name="category" value="<?php echo htmlspecialchars($category);?>">

        <div class="form-group">
            <button class="btn btn-primary">Apply</button>
        </div>

    </form>

    <div class="button-row">
        <a class="btn btn-primary" href="census_record.php">Add an inhabitant</a>
        <a class="btn btn-light" href="census_print.php" target="_blank">Print a blank RBI Form B</a>
    </div>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">No record matches what you are looking for. Try clearing the filters, or add the inhabitant.</p>
        </section>
    <?php
        }else{
    ?>

        <p class="muted"><?php echo count($rows);?> record<?php echo count($rows) === 1 ? "" : "s";?> shown.</p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Age</th>
                        <th>Group</th>
                        <th>Sex</th>
                        <th>Address</th>
                        <th>Purok</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    <?php
                        foreach($rows as $row){
                            $age = $census->age_from_birth_date($row["birth_date"]);
                            $key = $census->category_from_age($age);
                    ?>
                        <tr>

                            <td>
                                <?php echo htmlspecialchars($row["last_name"] . ", " . $row["first_name"]);?>
                                <?php echo htmlspecialchars($row["middle_name"] ?? "");?>
                                <?php echo htmlspecialchars($row["name_ext"] ?? "");?>

                                <?php
                                    if((int) $row["is_active"] === 0){
                                ?>
                                    <span class="status">Switched off</span>
                                <?php
                                    }
                                ?>
                            </td>

                            <td><?php echo $age === null ? "Unknown" : htmlspecialchars($age);?></td>

                            <td>
                                <?php
                                    // Just the word, not the whole
                                    // "Youth: 18 to 30 years old" label,
                                    // which is too long for a table cell.
                                    if($key === ""){
                                        echo "Unknown";
                                    }else{
                                        $label = $census->category_label($key);
                                        echo htmlspecialchars(trim(strstr($label, ":", true)));
                                    }
                                ?>
                            </td>

                            <td><?php echo htmlspecialchars($row["sex"]);?></td>

                            <td><?php echo htmlspecialchars($row["residential_address"]);?></td>

                            <td><?php echo htmlspecialchars($row["purok"] ?? "");?></td>

                            <td>
                                <a class="btn btn-small" href="census_record.php?id=<?php echo htmlspecialchars($row["id"]);?>">Open</a>
                            </td>

                        </tr>
                    <?php
                        }
                    ?>
                </tbody>

            </table>

        </div>

    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
