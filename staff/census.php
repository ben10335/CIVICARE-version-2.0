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

    $page_title = "Census";
    require_once "../includes/header.php";
?>

    <div class="census-page">
        <header class="census-heading">
            <div><h1>Census Management</h1>
            <p>Manage barangay inhabitant records from RBI Form B. A Civicare account is not required.</p></div>
            <a class="btn btn-primary" href="census_record.php">+ Add Inhabitant</a>
        </header>

        <?php if(count($counts) > 0){ ?>
        <section aria-labelledby="population-heading">
            <h2 id="population-heading">Population Overview</h2>
            <div class="census-stats">
                <?php foreach(["total" => "Total Population", "Male" => "Male", "Female" => "Female"] as $stat => $label){ ?>
                    <div class="census-stat">
                        <span><?php echo htmlspecialchars($label);?></span>
                        <strong><?php echo htmlspecialchars($counts[$stat]);?></strong>
                        <small>Active records</small>
                    </div>
                <?php } ?>
            </div>
            <p class="census-note">Inactive records are excluded from these totals.</p>
        </section>
        <?php } ?>

        <section class="census-panel" aria-labelledby="filter-heading">
            <div class="census-section-head">
                <h2 id="filter-heading">Filter Records</h2>
                <a href="census.php">Clear filters</a>
            </div>
            <form method="get" class="census-filter-form">
                <div class="census-field census-search">
                    <label for="search">Search</label>
                    <input id="search" name="search" value="<?php echo htmlspecialchars($search);?>" maxlength="100" placeholder="Search by name or address" autocomplete="off">
                </div>
                <div class="census-field">
                    <label for="sex">Sex</label>
                    <select id="sex" name="sex">
                        <option value="">All sexes (<?php echo htmlspecialchars($counts["total"] ?? 0);?>)</option>
                        <?php foreach($census->sexes() as $one_sex){ ?>
                        <option value="<?php echo htmlspecialchars($one_sex);?>" <?php if($sex === $one_sex){ echo "selected"; } ?>><?php echo htmlspecialchars($one_sex);?> (<?php echo htmlspecialchars($counts[$one_sex] ?? 0);?>)</option>
                        <?php } ?>
                    </select>
                </div>
                <div class="census-field">
                    <label for="category">Age group</label>
                    <select id="category" name="category">
                        <option value="">All ages</option>
                        <?php foreach($categories as $key => $row){ ?>
                        <option value="<?php echo htmlspecialchars($key);?>" <?php if($category === $key){ echo "selected"; } ?>><?php echo htmlspecialchars($row[0]);?> (<?php echo htmlspecialchars($counts[$key] ?? 0);?>)</option>
                        <?php } ?>
                    </select>
                </div>
                <div class="census-field">
                    <label for="purok">Purok</label>
                    <select id="purok" name="purok">
                        <option value="">All puroks</option>
                        <?php foreach($puroks as $one_purok){ ?>
                        <option value="<?php echo htmlspecialchars($one_purok["purok"]);?>" <?php if($purok === $one_purok["purok"]){ echo "selected"; } ?>><?php echo htmlspecialchars($one_purok["purok"]);?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="census-field">
                    <label for="inactive">Record status</label>
                    <select id="inactive" name="inactive">
                        <option value="">Active records only</option>
                        <option value="1" <?php if($include_inactive){ echo "selected"; } ?>>Include inactive records</option>
                    </select>
                </div>
                <div class="census-filter-actions"><button type="submit" class="btn btn-primary">Apply Filters</button></div>
            </form>
        </section>

        <section class="census-panel" aria-labelledby="records-heading">
            <div class="census-section-head">
                <div><h2 id="records-heading">Inhabitant Records</h2>
                <p class="census-note"><?php echo count($rows);?> record<?php echo count($rows) === 1 ? "" : "s";?> shown</p></div>
                <a class="btn btn-light" href="census_print.php" target="_blank" rel="noopener">Print blank RBI Form B</a>
            </div>
            <?php if(count($rows) === 0){ ?>
                <div class="census-empty">
                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/></svg>
                    <h3>No matching inhabitants</h3>
                    <p>Try clearing the filters or add an inhabitant.</p>
                    <a class="btn btn-primary" href="census_record.php">+ Add Inhabitant</a>
                </div>
            <?php }else{ ?>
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
                        <th>Actions</th>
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

        </section>
    </div>

<?php require_once "../includes/footer.php"; ?>
