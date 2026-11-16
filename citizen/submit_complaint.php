<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);

    // Only verified citizens can submit complaints.
    $auth->require_verified_citizen();

    $complaints = new Complaints($pdo);
    $settings = new SystemSettings($pdo);
    $message = "";
    $message_type = "error";

    $citizen_id = $auth->user()["id"];

    // A complaint can have up to three photos.
    $photo_fields = ["photo1", "photo2", "photo3"];

    // Allowed photo types and the file extension saved for each one.
    $photo_types = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
    ];

    // Maximum size of one photo, converted from megabytes to bytes.
    $max_mb = $settings->get("max_evidence_size_mb", "8");
    $max_size = $max_mb * 1024 * 1024;

    // Empty values so the form can print them before the first submit.
    $category_id = "";
    $subject = "";
    $description = "";
    $purok = "";
    $street = "";
    $landmark = "";

    if(isset($_POST["submit"])){
        $auth->check_csrf();

        $category_id = trim($_POST["category_id"] ?? "");
        $subject     = trim($_POST["subject"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $purok       = trim($_POST["purok"] ?? "");
        $street      = trim($_POST["street"] ?? "");
        $landmark    = trim($_POST["landmark"] ?? "");

        // Check every photo that was chosen before saving anything.
        $photo_error = "";

        foreach($photo_fields as $field){
            if(isset($_FILES[$field]) && $_FILES[$field]["error"] !== UPLOAD_ERR_NO_FILE){
                if($_FILES[$field]["error"] !== UPLOAD_ERR_OK){
                    $photo_error = "A photo could not be uploaded. It may be too large.";
                }elseif($_FILES[$field]["size"] > $max_size){
                    $photo_error = "Each photo must be " . $max_mb . " MB or smaller.";
                }else{
                    // getimagesize() reads the file itself, so a renamed
                    // file that is not really an image is rejected.
                    $info = getimagesize($_FILES[$field]["tmp_name"]);

                    if($info === false || !isset($photo_types[$info["mime"]])){
                        $photo_error = "Photos must be JPG, PNG, or WEBP images.";
                    }
                }
            }
        }

        if($category_id === "" || $subject === "" || $description === "" || $purok === ""){
            $message = "Please fill in all required fields.";
        }elseif(!filter_var($category_id, FILTER_VALIDATE_INT)){
            $message = "Invalid complaint category.";
        }elseif(mb_strlen($subject) > 150){
            $message = "Subject must be 150 characters or fewer.";
        }elseif(mb_strlen($description) < 20){
            $message = "Please describe your concern in at least 20 characters.";
        }elseif(mb_strlen($description) > 2000){
            $message = "Description must be 2000 characters or fewer.";
        }elseif(mb_strlen($purok) > 50 || mb_strlen($street) > 150 || mb_strlen($landmark) > 150){
            $message = "Location details are too long.";
        }elseif($photo_error !== ""){
            $message = $photo_error;
        }else{
            try{
                $rows = $complaints->show_category($category_id);

                if(count($rows) === 0 || $rows[0]["is_active"] != 1){
                    $message = "Invalid complaint category.";
                }else{
                    // Empty optional fields are saved as NULL.
                    if($street === ""){
                        $street = null;
                    }

                    if($landmark === ""){
                        $landmark = null;
                    }

                    $complaint_id = $complaints->insert_complaint($citizen_id, $category_id, $subject, $description, $purok, $street, $landmark);

                    // Save each photo with a random file name, then record it.
                    foreach($photo_fields as $field){
                        if(isset($_FILES[$field]) && $_FILES[$field]["error"] === UPLOAD_ERR_OK){
                            $info = getimagesize($_FILES[$field]["tmp_name"]);
                            $mime_type = $info["mime"];
                            $stored_name = bin2hex(random_bytes(16)) . "." . $photo_types[$mime_type];
                            $original_name = mb_substr(basename($_FILES[$field]["name"]), 0, 255);

                            if(move_uploaded_file($_FILES[$field]["tmp_name"], "../uploads/evidence/" . $stored_name)){
                                $complaints->insert_evidence($complaint_id, $citizen_id, $stored_name, $original_name, $mime_type, $_FILES[$field]["size"]);
                            }
                        }
                    }

                    $logs = new ActivityLogs($pdo);
                    $logs->insert_data($citizen_id, "complaint_submitted", "complaints", $complaint_id, "Complaint submitted");

                    header("Location: complaints.php?id=" . $complaint_id . "&msg=submitted");
                    exit();
                }
            }catch(PDOException $e){
                error_log("Complaint submission error: " . $e->getMessage());
                $message = "Unable to submit the complaint. Please try again.";
            }
        }
    }

    $categories = [];

    try{
        $categories = $complaints->show_active_categories();
    }catch(PDOException $e){
        error_log("Category list error: " . $e->getMessage());
        $message = "Unable to load complaint categories.";
    }

    $page_title = "Submit a Complaint";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>citizen/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro">
        <p class="eyebrow">New concern</p>
        <h1>Submit a complaint</h1>
        <p>Tell us what happened. We will send your concern to the right department.</p>
    </div>

    <section class="card wide-form">
        <form method="POST" enctype="multipart/form-data">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="category_id">1. What is the problem?</label>
                <select id="category_id" name="category_id" required>
                    <option value="">Choose a complaint category</option>
                    <?php
                        foreach($categories as $category){
                    ?>
                        <option value="<?php echo htmlspecialchars($category["id"]);?>" <?php if($category_id == $category["id"]){ echo "selected"; } ?>>
                            <?php echo htmlspecialchars($category["name"]);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <div class="form-group">
                <label for="subject">2. Subject</label>
                <input type="text" id="subject" name="subject" value="<?php echo htmlspecialchars($subject);?>" maxlength="150" placeholder="Example: Streetlight not working" required>
            </div>

            <div class="form-group">
                <label for="description">3. Describe your concern</label>
                <textarea id="description" name="description" rows="5" maxlength="2000" placeholder="Please tell us what happened and what help you need." required><?php echo htmlspecialchars($description);?></textarea>
                <span class="form-hint">At least 20 characters. Say what happened, when, and who is affected.</span>
            </div>

            <div class="form-group">
                <label for="purok">4. Where is the problem? (Purok / Zone)</label>
                <input type="text" id="purok" name="purok" value="<?php echo htmlspecialchars($purok);?>" maxlength="50" placeholder="Example: Purok 3" required>
            </div>

            <div class="field-pair">
                <div class="form-group">
                    <label for="street">Street <span class="optional">Optional</span></label>
                    <input type="text" id="street" name="street" value="<?php echo htmlspecialchars($street ?? "");?>" maxlength="150">
                </div>

                <div class="form-group">
                    <label for="landmark">Nearest landmark <span class="optional">Optional</span></label>
                    <input type="text" id="landmark" name="landmark" value="<?php echo htmlspecialchars($landmark ?? "");?>" maxlength="150">
                </div>
            </div>

            <div class="form-group">
                <label for="photo1">5. Photo evidence <span class="optional">Optional, up to 3 photos</span></label>
                <?php
                    foreach($photo_fields as $field){
                ?>
                    <input class="file-input" type="file" id="<?php echo htmlspecialchars($field);?>" name="<?php echo htmlspecialchars($field);?>" accept="image/jpeg,image/png,image/webp">
                <?php
                    }
                ?>
                <span class="form-hint">A clear photo can help us understand the problem. JPG, PNG, or WEBP. Each photo must be <?php echo htmlspecialchars($max_mb);?> MB or smaller.</span>
            </div>

            <div class="button-row">
                <button name="submit" class="btn btn-primary">Submit my complaint</button>
                <a href="complaints.php" class="btn">Cancel</a>
            </div>
        </form>
    </section>

<?php require_once "../includes/footer.php"; ?>