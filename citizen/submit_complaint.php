<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    function looks_like_words($text){
        if(preg_match("/[aeiou]/iu", $text) === 0){
            return false;
        }

        if(preg_match("/(.)\\1{3,}/u", $text) === 1){
            return false;
        }

        // Laughter typed out, and nothing else. The test used to look
        // for "haha" anywhere in the text, which threw out ordinary
        // Tagalog: naghahalungkat, naghihintay, nagtatanim. It has to
        // be the whole word now, and three syllables of it, so a
        // resident writing in their own language is not told their
        // report is nonsense.
        if(preg_match("/\\b(?:ha|he|hi|ja|ja){3,}\\b|\\blol\\b|\\bhehe\\b|\\bhaha\\b/iu", $text) === 1){
            return false;
        }

        if(preg_match("/(\\p{L}{2,4})\\1{2,}/iu", $text) === 1){
            return false;
        }

        if(preg_match("/[bcdfghjklmnpqrstvwxyz]{5,}/iu", $text) === 1){
            return false;
        }

        if(mb_strlen(trim($text)) >= 10 && preg_match("/\\s/u", $text) === 0){
            return false;
        }

        $words = preg_split("/\\s+/u", trim($text));

        foreach($words as $word){
            if(mb_strlen($word) > 18){
                return false;
            }
        }

        $letters = preg_match_all("/\\p{L}/u", $text);
        $vowels = preg_match_all("/[aeiou]/iu", $text);

        if($letters > 0 && ($vowels / $letters) < 0.2){
            return false;
        }

        return true;
    }

    function point_in_barangay($lat, $lng, $points){
        $inside = false;
        $total = count($points);
        $previous = $total - 1;

        for($current = 0; $current < $total; $current++){
            $lng_a = $points[$current][0];
            $lat_a = $points[$current][1];
            $lng_b = $points[$previous][0];
            $lat_b = $points[$previous][1];

            if(($lat_a > $lat) !== ($lat_b > $lat)){
                $crossing = ($lng_b - $lng_a) * ($lat - $lat_a) / ($lat_b - $lat_a) + $lng_a;

                if($lng < $crossing){
                    $inside = !$inside;
                }
            }

            $previous = $current;
        }

        return $inside;
    }

    $auth = new Auth($pdo);

    $auth->require_role(["citizen"]);

    $complaints = new Complaints($pdo);
    $settings = new SystemSettings($pdo);
    $message = "";
    $message_type = "error";

    $citizen_id = $auth->user()["id"];

    $max_files = $settings->get("max_evidence_files", "3");

    $photos = [];

    if(isset($_FILES["photos"]) && is_array($_FILES["photos"]["name"])){
        foreach($_FILES["photos"]["name"] as $index => $name){
            if($_FILES["photos"]["error"][$index] !== UPLOAD_ERR_NO_FILE){
                $photos[] = [
                    "name"     => $name,
                    "type"     => $_FILES["photos"]["type"][$index],
                    "tmp_name" => $_FILES["photos"]["tmp_name"][$index],
                    "error"    => $_FILES["photos"]["error"][$index],
                    "size"     => $_FILES["photos"]["size"][$index],
                ];
            }
        }
    }

    $photo_types = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
    ];

    $max_mb = $settings->get("max_evidence_size_mb", "8");
    $max_size = $max_mb * 1024 * 1024;

    $area_file = "../assets/barangay_area.json";
    $area = json_decode(file_get_contents($area_file), true);
    $area_points = $area["coordinates"][0];

    $map_south = 16.4250575;
    $map_west  = 120.6027065;
    $map_north = 16.4264144;
    $map_east  = 120.6059753;

    $start_lat = 16.4252815;
    $start_lng = 120.6044614;

    $category_id = "";
    $subject = "";
    $description = "";
    $purok = "";
    $landmark = "";
    $latitude = "";
    $longitude = "";

    if(isset($_POST["submit"])){
        $auth->check_csrf();

        $category_id = trim($_POST["category_id"] ?? "");
        $subject     = trim($_POST["subject"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $purok       = trim($_POST["purok"] ?? "");
        $landmark    = trim($_POST["landmark"] ?? "");
        $latitude    = trim($_POST["latitude"] ?? "");
        $longitude   = trim($_POST["longitude"] ?? "");

        $photo_error = "";

        if(count($photos) > $max_files){
            $photo_error = "Please choose " . $max_files . " photos or fewer.";
        }

        foreach($photos as $photo){
            if($photo["error"] !== UPLOAD_ERR_OK){
                $photo_error = "A photo could not be uploaded. It may be too large.";
            }elseif($photo["size"] > $max_size){
                $photo_error = "Each photo must be " . $max_mb . " MB or smaller.";
            }else{
                $info = getimagesize($photo["tmp_name"]);

                if($info === false || !isset($photo_types[$info["mime"]])){
                    $photo_error = "Photos must be JPG, PNG, or WEBP images.";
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
        }elseif(!looks_like_words($subject)){
            $message = "Please write the subject in real words.";
        }elseif(!looks_like_words($description)){
            $message = "Please describe your concern in real words, not random letters.";
        }elseif(mb_strlen($purok) > 50){
            $message = "Location details are too long.";
        }elseif(mb_strlen($landmark) > 150){
            $message = "The extra directions must be 150 characters or fewer.";
        }elseif($landmark !== "" && mb_strlen($landmark) < 5){
            $message = "Please write the extra directions in full, or leave the box empty.";
        }elseif($landmark !== "" && !preg_match("/^[\p{L}\p{N} .,\-\/#'()]+$/u", $landmark)){
            $message = "The extra directions may only have letters, numbers, spaces, and the marks . , - / # ' ( )";
        }elseif($landmark !== "" && !preg_match("/\p{L}/u", $landmark)){
            $message = "Please write the extra directions in words.";
        }elseif($landmark !== "" && preg_match("/(http|www\.|\.com|\.net|\.ph\b)/iu", $landmark)){
            $message = "Please do not put links in the extra directions. Write the place only.";
        }elseif($landmark !== "" && !looks_like_words($landmark)){
            $message = "Please write the extra directions in real words.";
        }elseif($latitude === "" || $longitude === ""){
            $message = "Please tap the map to show where the problem is.";
        }elseif(!is_numeric($latitude) || !is_numeric($longitude)){
            $message = "Please tap the map to show where the problem is.";
        }elseif(!point_in_barangay($latitude, $longitude, $area_points)){
            $message = "The place you marked is outside Barangay Lopez Jaena. Please move the pin inside the outlined area.";
        }elseif($photo_error !== ""){
            $message = $photo_error;
        }else{
            try{
                $rows = $complaints->show_category($category_id);

                if(count($rows) === 0 || $rows[0]["is_active"] != 1){
                    $message = "Invalid complaint category.";
                }else{
                    $save_landmark = $landmark;

                    if($save_landmark === ""){
                        $save_landmark = null;
                    }

                    $complaint_id = $complaints->insert_complaint($citizen_id, $category_id, $subject, $description, $purok, null, $save_landmark);

                    $complaints->update_location($latitude, $longitude, $complaint_id);

                    foreach($photos as $photo){
                        if($photo["error"] === UPLOAD_ERR_OK){
                            $info = getimagesize($photo["tmp_name"]);
                            $mime_type = $info["mime"];
                            $stored_name = bin2hex(random_bytes(16)) . "." . $photo_types[$mime_type];
                            $original_name = mb_substr(basename($photo["name"]), 0, 255);

                            if(move_uploaded_file($photo["tmp_name"], "../uploads/evidence/" . $stored_name)){
                                $complaints->insert_evidence($complaint_id, $citizen_id, $stored_name, $original_name, $mime_type, $photo["size"]);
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

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">


    <form class="sb" method="POST" enctype="multipart/form-data">

        <?php echo $auth->csrf_field();?>

        <h1 class="sb-title">Report a problem</h1>

        <section class="sb-card">

            <h2 class="sb-head"><span class="sb-step">1</span> What happened</h2>

            <div class="sb-row">
                <label for="category_id">Kind of problem</label>
                <div class="sb-field">
                    <select id="category_id" name="category_id" required>
                        <option value="">Choose one</option>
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
            </div>

            <div class="sb-row">
                <label for="subject">Short title</label>
                <div class="sb-field">
                    <input type="text" id="subject" name="subject" value="<?php echo htmlspecialchars($subject);?>" maxlength="150" placeholder="Streetlight not working" required>
                </div>
            </div>

            <div class="sb-row">
                <label for="description">What happened</label>
                <div class="sb-field">
                    <textarea id="description" name="description" rows="5" maxlength="2000" placeholder="Tell us what happened and what help you need." required><?php echo htmlspecialchars($description);?></textarea>
                    <span class="form-hint">At least 20 characters. Say what happened, when, and who is affected.</span>
                </div>
            </div>

        </section>

        <section class="sb-card">

            <h2 class="sb-head"><span class="sb-step">2</span> Where it is</h2>

            <div class="sb-row">
                <label for="purok">Purok or zone</label>
                <div class="sb-field">
                    <input type="text" id="purok" name="purok" value="<?php echo htmlspecialchars($purok);?>" maxlength="50" placeholder="Purok 3" required>
                </div>
            </div>

            <div class="sb-row wide">
                <label for="map">Point to the place</label>
                <div class="sb-field">
                    <span class="form-hint">The yellow area is Barangay Lopez Jaena. Hold the blue pin and drag it to the exact place, or tap any spot inside the yellow area.</span>

                    <div id="map" class="map-pick"></div>

                    <div class="map-tools">
                        <button type="button" id="locate_btn" class="btn btn-block">Use my location</button>
                    </div>

                    <p id="map_note" class="map-note">Drag the blue pin to the exact place of the problem.</p>

                    <input type="hidden" id="latitude" name="latitude" value="<?php echo htmlspecialchars($latitude);?>">
                    <input type="hidden" id="longitude" name="longitude" value="<?php echo htmlspecialchars($longitude);?>">
                </div>
            </div>

            <div class="sb-row">
                <label for="landmark">Extra directions <span class="optional">Optional</span></label>
                <div class="sb-field">
                    <input type="text" id="landmark" name="landmark" value="<?php echo htmlspecialchars($landmark);?>" maxlength="150" placeholder="Beside the blue gate, second house from the corner">
                    <span class="form-hint">A gate, a store, a house colour, a corner. No links.</span>
                </div>
            </div>

        </section>

        <section class="sb-card">

            <h2 class="sb-head"><span class="sb-step">3</span> Photos <span class="optional">Optional</span></h2>

            <div class="sb-row wide">
                <label for="photos">Up to <?php echo htmlspecialchars($max_files);?> photos</label>
                <div class="sb-field">

                    <label class="drop-zone" id="drop_zone" for="photos">
                        <span class="drop-main">Tap here to choose photos</span>
                        <span class="drop-sub">On a phone this opens your gallery or camera. On a computer you may also drag photos into this box.</span>
                    </label>

                    <input class="sr-only" type="file" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>

                    <p id="photo_list" class="photo-names">No photos chosen yet.</p>

                    <!-- A small picture of every photo chosen -->
                    <div id="photo_previews" class="photo-previews"></div>

                    <span class="form-hint">JPG, PNG or WEBP. Each photo must be <?php echo htmlspecialchars($max_mb);?> MB or smaller.</span>

                </div>
            </div>

        </section>

        <div class="sb-bar">
            <a href="complaints.php" class="btn">Cancel</a>
            <button name="submit" class="btn btn-primary">Submit my complaint</button>
        </div>

    </form>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        var areaPoints = <?php echo json_encode($area_points);?>;

        var areaLatLngs = [];

        for(var i = 0; i < areaPoints.length; i++){
            areaLatLngs.push([areaPoints[i][1], areaPoints[i][0]]);
        }

        var areaBounds = L.latLngBounds(areaLatLngs);
        var viewBounds = L.latLngBounds(
            [areaBounds.getSouth() - 0.0006, areaBounds.getWest() - 0.0008],
            [areaBounds.getNorth() + 0.0006, areaBounds.getEast() + 0.0008]
        );

        var map = L.map("map", {
            maxBounds: viewBounds,
            maxBoundsViscosity: 1.0,
            zoomControl: false,
            zoomSnap: 0.25,
            zoomDelta: 0.5
        });

        L.control.zoom({ position: "topright" }).addTo(map);

        L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
            minZoom: 14,
            maxZoom: 19,
            attribution: "&copy; OpenStreetMap contributors"
        }).addTo(map);

        map.fitBounds(areaBounds);

        function lockZoomOut(){
            var fillZoom = map.getBoundsZoom(viewBounds, true);
            map.setMinZoom(fillZoom);

            if(map.getZoom() < fillZoom){
                map.setZoom(fillZoom);
            }
        }

        lockZoomOut();
        window.addEventListener("resize", lockZoomOut);

        L.polygon(areaLatLngs, {
            color: "#1b4332",
            weight: 4,
            fillColor: "#ffd600",
            fillOpacity: 0.18
        }).addTo(map);

        var latField = document.getElementById("latitude");
        var lngField = document.getElementById("longitude");
        var noteBox = document.getElementById("map_note");
        var locateBtn = document.getElementById("locate_btn");
        var pin = null;

        var bigPin = L.icon({
            iconUrl: "https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png",
            shadowUrl: "https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png",
            iconSize: [38, 62],
            iconAnchor: [19, 62],
            shadowSize: [62, 62],
            shadowAnchor: [19, 62]
        });

        function insideBarangay(latlng){
            var inside = false;
            var total = areaLatLngs.length;
            var previous = total - 1;

            for(var i = 0; i < total; i++){
                var latA = areaLatLngs[i][0];
                var lngA = areaLatLngs[i][1];
                var latB = areaLatLngs[previous][0];
                var lngB = areaLatLngs[previous][1];

                if((latA > latlng.lat) !== (latB > latlng.lat)){
                    var crossing = (lngB - lngA) * (latlng.lat - latA) / (latB - latA) + lngA;

                    if(latlng.lng < crossing){
                        inside = !inside;
                    }
                }

                previous = i;
            }

            return inside;
        }

        function setNote(text, kind){
            noteBox.textContent = text;
            noteBox.className = "map-note " + kind;
        }

        function markPlace(latlng){
            if(!insideBarangay(latlng)){
                setNote("That place is outside Barangay Lopez Jaena. Please put the pin inside the yellow area.", "warn");

                if(pin !== null && latField.value !== ""){
                    pin.setLatLng(L.latLng(parseFloat(latField.value), parseFloat(lngField.value)));
                }

                return;
            }

            if(pin === null){
                pin = L.marker(latlng, { draggable: true, icon: bigPin, autoPan: true }).addTo(map);

                pin.on("dragend", function(){
                    markPlace(pin.getLatLng());
                });
            }else{
                pin.setLatLng(latlng);
            }

            latField.value = latlng.lat.toFixed(7);
            lngField.value = latlng.lng.toFixed(7);
            setNote("Place marked. Drag the pin again if it is not the right spot.", "done");
        }

        map.on("click", function(event){
            markPlace(event.latlng);
        });

        locateBtn.addEventListener("click", function(){
            setNote("Looking for your location. Please wait.", "");
            map.locate({ setView: false, enableHighAccuracy: true, timeout: 10000 });
        });

        map.on("locationfound", function(event){
            if(!insideBarangay(event.latlng)){
                setNote("You are outside Barangay Lopez Jaena right now. Please drag the pin to the place instead.", "warn");
                return;
            }

            markPlace(event.latlng);
        });

        map.on("locationerror", function(){
            setNote("We could not get your location. Please drag the pin to the place instead.", "warn");
        });

        if(latField.value !== "" && lngField.value !== ""){
            markPlace(L.latLng(parseFloat(latField.value), parseFloat(lngField.value)));
        }else{
            markPlace(L.latLng(<?php echo $start_lat;?>, <?php echo $start_lng;?>));
            setNote("Drag the blue pin to the exact place of the problem.", "");
        }

    </script>

    <script>
        var dropZone = document.getElementById("drop_zone");
        var photoInput = document.getElementById("photos");
        var photoList = document.getElementById("photo_list");
        var maxFiles = <?php echo (int) $max_files;?>;
        var photoPreviews = document.getElementById("photo_previews");

        function showPreviews(){
            var old = photoPreviews.querySelectorAll("img");

            for(var j = 0; j < old.length; j++){
                URL.revokeObjectURL(old[j].src);
            }

            photoPreviews.innerHTML = "";

            for(var k = 0; k < photoInput.files.length; k++){
                var thumb = document.createElement("img");
                thumb.src = URL.createObjectURL(photoInput.files[k]);
                thumb.alt = photoInput.files[k].name;
                photoPreviews.appendChild(thumb);
            }
        }

        function showChosen(){
            showPreviews();

            if(photoInput.files.length === 0){
                photoList.textContent = "No photos chosen yet.";
                photoList.className = "photo-names";
                return;
            }

            if(photoInput.files.length > maxFiles){
                photoList.textContent = "You chose " + photoInput.files.length + " photos. Please choose " + maxFiles + " or fewer.";
                photoList.className = "photo-names warn";
                return;
            }

            var names = [];

            for(var i = 0; i < photoInput.files.length; i++){
                names.push(photoInput.files[i].name);
            }

            photoList.textContent = "Chosen: " + names.join(", ");
            photoList.className = "photo-names done";
        }

        photoInput.addEventListener("change", showChosen);

        dropZone.addEventListener("dragover", function(event){
            event.preventDefault();
            dropZone.classList.add("dragging");
        });

        dropZone.addEventListener("dragleave", function(){
            dropZone.classList.remove("dragging");
        });

        dropZone.addEventListener("drop", function(event){
            event.preventDefault();
            dropZone.classList.remove("dragging");

            var holder = new DataTransfer();
            var files = event.dataTransfer.files;

            for(var i = 0; i < files.length && i < maxFiles; i++){
                if(files[i].type.indexOf("image/") === 0){
                    holder.items.add(files[i]);
                }
            }

            photoInput.files = holder.files;
            showChosen();
        });

        showChosen();
    </script>

<?php require_once "../includes/footer.php"; ?>