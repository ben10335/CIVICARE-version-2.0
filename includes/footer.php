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
    </main>
</body>
</html>
