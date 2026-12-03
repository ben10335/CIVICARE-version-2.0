<?php
    // =================================================================
    // print_header.php
    //
    // The letterhead of a printed report. It is not shown on the screen
    // at all: the stylesheet only brings it out inside @media print, so
    // the pages look exactly as they did before.
    //
    // A page sets these before it includes this file:
    //
    //   $print_title        the report name, for example "Service Monitoring"
    //   $print_subtitle     one line saying what the report covers
    //   $print_orientation  "portrait" or "landscape"  (default portrait)
    //   $print_filters      ["Committee" => "Peace and Order", ...]
    //                       the filters the user actually chose, so the
    //                       paper says what it is a report of
    //   $print_compact      one compact letterhead and title
    //
    // $pdo and $auth already exist on every page that includes this.
    // =================================================================

    if(!isset($print_title)){
        $print_title = "Report";

        if(isset($page_title)){
            $print_title = $page_title;
        }
    }

    if(!isset($print_subtitle)){
        $print_subtitle = "";
    }

    if(!isset($print_orientation) || $print_orientation !== "landscape"){
        $print_orientation = "portrait";
    }

    if(!isset($print_filters)){
        $print_filters = [];
    }

    $print_settings = new SystemSettings($pdo);

    $print_system  = $print_settings->get("system_name", "Civicare");
    $print_lgu     = $print_settings->get("lgu_name", "");
    $print_address = $print_settings->get("lgu_address", "");
    $print_contact = $print_settings->get("lgu_contact", "");

    $print_user = $auth->user();

    // Filters with nothing chosen are left off the paper, so the header
    // does not fill up with "All committees, all statuses, all dates".
    $print_shown_filters = [];

    foreach($print_filters as $filter_label => $filter_value){
        if($filter_value !== "" && $filter_value !== null){
            $print_shown_filters[$filter_label] = $filter_value;
        }
    }
?>

<!-- The paper size itself is set in includes/header.php, because an
     @page rule has to be inside the document head. -->

<div class="print-only print-head<?php if(!empty($print_compact)){ echo " print-head-compact"; } ?>">

    <!-- The letterhead: the seal on the left, the barangay in the
         middle, the way an official barangay paper is headed. -->
    <div class="print-letterhead">

        <img class="print-seal" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">

        <div class="print-letterhead-text">
            <p class="print-republic">Republic of the Philippines</p>
            <p class="print-republic">City of Baguio</p>
            <p class="print-org">
                <?php
                    if($print_lgu !== ""){
                        echo htmlspecialchars($print_lgu);
                    }else{
                        echo htmlspecialchars($print_system);
                    }
                ?>
            </p>

    <?php
        if($print_address !== "" || $print_contact !== ""){
    ?>
        <p class="print-org-line">
            <?php
                echo htmlspecialchars($print_address);

                if($print_address !== "" && $print_contact !== ""){
                    echo " &middot; ";
                }

                echo htmlspecialchars($print_contact);
            ?>
        </p>
    <?php
        }
    ?>
        </div>

    </div>

    <h1 class="print-title"><?php echo htmlspecialchars($print_title);?></h1>

    <?php
        if(empty($print_compact) && $print_subtitle !== ""){
    ?>
        <p class="print-subtitle"><?php echo htmlspecialchars($print_subtitle);?></p>
    <?php
        }
    ?>

    <?php if(empty($print_compact)){ ?>
    <dl class="print-meta">

        <dt>Generated on</dt>
        <dd><?php echo htmlspecialchars(date("m/d/Y g:i A"));?></dd>

        <dt>Prepared by</dt>
        <dd>
            <?php
                if($print_user === null){
                    echo "Not recorded";
                }else{
                    echo htmlspecialchars($print_user["first_name"] . " " . $print_user["last_name"]);
                    echo " (" . htmlspecialchars($auth->role_label($print_user["role"])) . ")";
                }
            ?>
        </dd>

        <dt>Covers</dt>
        <dd>
            <?php
                if(count($print_shown_filters) === 0){
                    echo "Every record, no filter applied";
                }else{
                    $print_pieces = [];

                    foreach($print_shown_filters as $filter_label => $filter_value){
                        $print_pieces[] = htmlspecialchars($filter_label) . ": " . htmlspecialchars($filter_value);
                    }

                    echo implode(" &middot; ", $print_pieces);
                }
            ?>
        </dd>

    </dl>
    <?php } ?>

</div>
