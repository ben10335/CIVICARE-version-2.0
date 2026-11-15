<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    // A citizen only sees their own complaints, so the id
    // always comes from the login session.
    $citizen_id = $auth->user()["id"];

    $search = trim($_GET["search"] ?? "");

    $rows = [];
    $selected = [];
    $photos = [];
    $history = [];

    try{
        // A complaint was chosen from the list (?id= in the address).
        if(isset($_GET["id"])){
            $url_id = $_GET["id"];

            if(!filter_var($url_id, FILTER_VALIDATE_INT)){
                $message = "Invalid complaint ID.";
            }else{
                $selected = $complaints->show_citizen_complaint($url_id, $citizen_id);

                if(count($selected) === 0){
                    $message = "Complaint not found.";
                }else{
                    $photos = $complaints->show_evidence($url_id);
                    $history = $complaints->show_history($url_id);

                    if(isset($_GET["msg"]) && $_GET["msg"] === "submitted"){
                        $message = "Complaint submitted. Your reference number is " . $selected[0]["reference_no"] . ".";
                        $message_type = "success";
                    }
                }
            }
        }

        $rows = $complaints->show_citizen_complaints($citizen_id, $search);
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load your complaints.";
    }

    $page_title = "My Complaints";
    require_once "../includes/header.php";
?>

    <h1>My Complaints</h1>

    <?php
        foreach($selected as $row){
    ?>
        <section class="card">
            <h2>Reference No. <?php echo htmlspecialchars($row["reference_no"]);?></h2>

            <dl class="details">
                <dt>Status</dt>
                <dd>
                    <?php
                        if($row["status"] === "Rejected"){
                            echo "Rejected / Invalid";
                        }else{
                            echo htmlspecialchars($row["status"]);
                        }
                    ?>
                </dd>

                <dt>Category</dt>
                <dd><?php echo htmlspecialchars($row["category_name"]);?></dd>

                <dt>Subject</dt>
                <dd><?php echo htmlspecialchars($row["subject"]);?></dd>

                <dt>Description</dt>
                <dd><?php echo nl2br(htmlspecialchars($row["description"]));?></dd>

                <dt>Location</dt>
                <dd>
                    <?php
                        echo htmlspecialchars($row["purok"]);

                        if($row["street"] !== null){
                            echo ", " . htmlspecialchars($row["street"]);
                        }

                        if($row["landmark"] !== null){
                            echo " (near " . htmlspecialchars($row["landmark"]) . ")";
                        }
                    ?>
                </dd>

                <dt>Submitted</dt>
                <dd><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["created_at"])));?></dd>

                <dt>Department</dt>
                <dd><?php echo htmlspecialchars($row["department_name"] ?? "Not yet assigned");?></dd>

                <?php
                    if($row["status"] === "Rejected"){
                ?>
                    <dt>Reason</dt>
                    <dd><?php echo nl2br(htmlspecialchars($row["rejection_reason"] ?? ""));?></dd>
                <?php
                    }

                    if($row["status"] === "Resolved"){
                ?>
                    <dt>Resolution</dt>
                    <dd><?php echo nl2br(htmlspecialchars($row["resolution_details"] ?? ""));?></dd>
                <?php
                    }
                ?>
            </dl>

            <h3>Photo evidence</h3>

            <?php
                if(count($photos) === 0){
            ?>
                <p class="muted">No photos were uploaded.</p>
            <?php
                }

                foreach($photos as $photo){
            ?>
                <a href="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>">
                    <img src="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>" alt="Photo evidence" width="150">
                </a>
            <?php
                }
            ?>

            <h3>Progress</h3>

            <div class="table-wrap">
                <table>
                    <tr>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Remarks</th>
                    </tr>
                    <?php
                        foreach($history as $update){
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars(date("M j, Y g:i A", strtotime($update["created_at"])));?></td>
                            <td><?php echo htmlspecialchars($update["new_status"]);?></td>
                            <td><?php echo nl2br(htmlspecialchars($update["public_remarks"] ?? ""));?></td>
                        </tr>
                    <?php
                        }
                    ?>
                </table>
            </div>

            <p><a href="complaints.php">Close</a></p>
        </section>
    <?php
        }
    ?>

    <p><a href="submit_complaint.php" class="btn btn-primary">Submit a Complaint</a></p>

    <section class="card">
        <form method="GET">
            <div class="form-group">
                <label for="search">Search by reference number</label>
                <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search);?>" placeholder="CMP-2026-000001">
            </div>

            <button class="btn btn-primary">Search</button>
        </form>
    </section>

    <div class="table-wrap">
        <table>
            <tr>
                <th>Reference No.</th>
                <th>Subject</th>
                <th>Category</th>
                <th>Status</th>
                <th>Submitted</th>
                <th>Action</th>
            </tr>
            <?php
                if(count($rows) === 0){
            ?>
                <tr>
                    <td colspan="6">No complaints found.</td>
                </tr>
            <?php
                }

                foreach($rows as $row){
            ?>
                <tr>
                    <td><?php echo htmlspecialchars($row["reference_no"]);?></td>
                    <td><?php echo htmlspecialchars($row["subject"]);?></td>
                    <td><?php echo htmlspecialchars($row["category_name"]);?></td>
                    <td>
                        <?php
                            if($row["status"] === "Rejected"){
                                echo "Rejected / Invalid";
                            }else{
                                echo htmlspecialchars($row["status"]);
                            }
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars(date("M j, Y", strtotime($row["created_at"])));?></td>
                    <td><a href="complaints.php?id=<?php echo htmlspecialchars($row["id"]);?>">View</a></td>
                </tr>
            <?php
                }
            ?>
        </table>
    </div>

<?php require_once "../includes/footer.php"; ?>