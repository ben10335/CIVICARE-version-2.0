<?php
    // Shared bottom part of every page. Uses $settings from header.php.
    $lgu_address = $settings->get("lgu_address", "");
    $lgu_contact = $settings->get("lgu_contact", "");
?>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <div>
                <strong><?php echo htmlspecialchars($lgu_name);?></strong>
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
            </div>
            <div class="footer-note">
                &copy; <?php echo date("Y");?> <?php echo htmlspecialchars($system_name);?>
                &middot; Public Complaint and Service Monitoring System
            </div>
        </div>
    </footer>
</body>
</html>
