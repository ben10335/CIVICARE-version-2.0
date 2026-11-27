<?php
    // Shared bottom part of every page. Uses $settings from header.php.
    $lgu_address = $settings->get("lgu_address", "");
    $lgu_contact = $settings->get("lgu_contact", "");
?>
        <footer class="site-footer">
            <img src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">
            <div>
                <strong><?php echo htmlspecialchars($system_name);?></strong> &middot; <?php echo htmlspecialchars($lgu_name);?>
                <?php
                    if($lgu_address !== ""){
                ?>
                    <br><?php echo htmlspecialchars($lgu_address);?>
                <?php
                    }
                    if($lgu_contact !== ""){
                ?>
                    <br><?php echo htmlspecialchars($lgu_contact);?>
                <?php
                    }
                ?>
                <br>&copy; <?php echo date("Y");?> Public Complaint and Service Monitoring System
            </div>
        </footer>

        <?php
            // The closing line of a printed report. It is written once,
            // at the end of the document, because a box fixed to the
            // foot of every page prints on top of the last row of the
            // table: a fixed element takes no room in the page flow.
            // Page numbers come from the browser's own footer instead.
            if(isset($print_title)){
        ?>
            <div class="print-only print-foot">
                End of report
                &middot; <?php echo htmlspecialchars($print_title);?>
                &middot; <?php echo htmlspecialchars($system_name);?>
                <?php
                    if($lgu_name !== ""){
                        echo " &middot; " . htmlspecialchars($lgu_name);
                    }
                ?>
                &middot; Printed <?php echo htmlspecialchars(date("Y-m-d H:i"));?>
            </div>
        <?php
            }
        ?>
    </main>
</body>
</html>
