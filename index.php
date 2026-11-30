<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";
    require_once "classes/Announcements.php";

    $auth = new Auth($pdo);
    $user = $auth->user();

    if($user !== null){
        header("Location: " . BASE_URL . $auth->dashboard_url());
        exit();
    }

    $message = "";
    $message_type = "error";
    $email = "";

    if($user === null && isset($_POST["login"])){
        $auth->check_csrf();

        $email    = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";

        if($email === "" || $password === ""){
            $message = "Email and password are required.";
        }elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
            $message = "Please enter a valid email address.";
        }else{
            try{
                $message = $auth->login($email, $password);

                if($message === ""){
                    header("Location: " . BASE_URL . $auth->dashboard_url());
                    exit();
                }
            }catch(PDOException $e){
                error_log("Login error: " . $e->getMessage());
                $message = "Unable to log in right now. Please try again.";
            }
        }
    }

    $latest = [];

    try{
        $latest = array_slice((new Announcements($pdo))->show_public_announcements("", ""), 0, 3);
    }catch(PDOException $e){
        error_log("Home announcement error: " . $e->getMessage());
    }

    $page_title = "Home";
    $is_home = true;
    $hide_message = true;
    require_once "includes/header.php";
?>

    <div class="intro-band">

    <div class="intro-inner">

        <div class="masthead">
            <img class="masthead-seal" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="Official seal of the barangay">

            <div class="masthead-text">
                <span class="masthead-republic">Republic of the Philippines &middot; City of Baguio</span>
                <span class="masthead-name"><?php echo htmlspecialchars($lgu_name);?></span>
                <span class="masthead-system">Public Complaint and Service Monitoring System</span>
            </div>
        </div>

        <p class="intro-line">Report garbage, broken streetlights, clogged canals, stray dogs and noise at night. The barangay office keeps you updated until it is fixed.</p>

        <?php
            if($message !== ""){
        ?>
            <div class="intro-notice alert alert-<?php echo htmlspecialchars($message_type);?>" role="alert">
                <?php echo htmlspecialchars($message);?>
            </div>
        <?php
            }
        ?>

        <div class="intro-login">
            <?php
                if($user === null){
            ?>
                <h2>Log in</h2>

                <form method="POST" action="<?php echo BASE_URL;?>index.php">
                    <?php echo $auth->csrf_field();?>

                    <div class="form-group">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email);?>" autocomplete="email" required>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>

                        <span class="pw-wrap">
                            <input type="password" id="password" name="password" autocomplete="current-password" required>

                            <button type="button" class="pw-toggle" id="pw_toggle" title="Show or hide the password" aria-label="Show or hide the password">
                                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </span>
                    </div>

                    <button name="login" class="btn btn-primary btn-block">Log in</button>
                </form>

                <p class="center-link">
                    No account yet? <a href="<?php echo BASE_URL;?>register.php">Create one</a>
                </p>

                <p class="login-help">Accounts are made at the barangay office. Bring a valid ID and proof of address.</p>
            <?php
                }else{
            ?>
                <h2>Welcome back</h2>
                <p class="muted"><?php echo htmlspecialchars($user["first_name"] . " " . $user["last_name"]);?></p>

                <a href="<?php echo BASE_URL . $auth->dashboard_url();?>" class="btn btn-primary btn-block">Go to my home page</a>
            <?php
                }
            ?>
        </div>

    </div>

    </div>

    <div class="page-wrap">

    <div class="section-heading with-action">
        <h2>Announcements</h2>
        <a href="<?php echo BASE_URL;?>announcements.php" class="btn btn-small">All announcements</a>
    </div>

    <?php
        if(count($latest) === 0){
    ?>
        <section class="card">
            <p class="muted">Nothing has been posted yet.</p>
        </section>
    <?php
        }

        foreach($latest as $row){
            $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
            $plain = strip_tags($row["content"]);
    ?>
        <article class="post <?php echo m1h($type_class);?>">

            <div class="post-head">
                <img class="post-avatar" src="<?php echo BASE_URL;?>assets/img/barangay-seal.png" alt="">

                <div class="post-who">
                    <span class="post-author"><?php echo htmlspecialchars($lgu_name);?></span>
                    <span class="post-time"><?php echo m1h(date("M d, Y g:i A", strtotime($row["publish_at"])));?></span>
                </div>

                <span class="post-type"><?php echo m1h($row["announcement_type"]);?></span>
            </div>

            <h3 class="post-title"><?php echo m1h($row["title"]);?></h3>

            <p class="post-text"><?php echo m1h(mb_strimwidth($plain, 0, 220, "..."));?></p>

            <a class="post-more" href="<?php echo BASE_URL;?>announcement_view.php?id=<?php echo m1h($row["id"]);?>">Read the full post</a>

        </article>
    <?php
        }
    ?>

    <section class="steps">
        <h2>How to report</h2>

        <ol class="how-list">
            <li>
                <span class="how-no">1</span>
                <div class="how-text">
                    <strong>Create an account</strong>
                    <span>Once only. The barangay office checks your details first.</span>
                </div>
            </li>
            <li>
                <span class="how-no">2</span>
                <div class="how-text">
                    <strong>Send your report</strong>
                    <span>Say what the problem is, mark the place on the map, add photos.</span>
                </div>
            </li>
            <li>
                <span class="how-no">3</span>
                <div class="how-text">
                    <strong>Follow it up</strong>
                    <span>You get a reference number and see every update until it is done.</span>
                </div>
            </li>
        </ol>
    </section>

    </div>

    <button type="button" id="to_top" class="to-top" aria-label="Back to top" title="Back to top">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M12 19V5M5 12l7-7 7 7"/>
        </svg>
    </button>

    <script>
        var page = document.querySelector(".main-content.public");

        if(page !== null){
            var waiting = false;

            var fadeBackdrop = function(){
                var done = Math.min(window.scrollY / (window.innerHeight * 0.85), 1);
                page.style.setProperty("--band-fade", (1 - done).toFixed(3));
                waiting = false;
            };

            var queueFade = function(){
                if(waiting === false){
                    waiting = true;
                    window.requestAnimationFrame(fadeBackdrop);
                }
            };

            window.addEventListener("scroll", queueFade, { passive: true });
            window.addEventListener("resize", queueFade);
            fadeBackdrop();
        }

        var notice = document.querySelector(".intro-notice");

        if(notice !== null){
            notice.title = "Click to hide";

            var hideNotice = function(){
                notice.classList.add("hide");

                window.setTimeout(function(){
                    notice.remove();
                }, 400);
            };

            notice.addEventListener("click", hideNotice);
            window.setTimeout(hideNotice, 3000);
        }

        var blocks = document.querySelectorAll(".page-wrap > *");

        if(blocks.length > 0 && "IntersectionObserver" in window){
            for(var i = 0; i < blocks.length; i++){
                blocks[i].classList.add("reveal");
            }

            var watcher = new IntersectionObserver(function(entries){
                for(var j = 0; j < entries.length; j++){
                    if(entries[j].isIntersecting){
                        entries[j].target.classList.add("in");
                        watcher.unobserve(entries[j].target);
                    }
                }
            }, { threshold: 0.12 });

            for(var k = 0; k < blocks.length; k++){
                watcher.observe(blocks[k]);
            }
        }

        var toTop = document.getElementById("to_top");

        if(toTop !== null){
            var showTop = function(){
                if(window.scrollY > 400){
                    toTop.classList.add("show");
                }else{
                    toTop.classList.remove("show");
                }
            };

            window.addEventListener("scroll", showTop, { passive: true });
            showTop();

            var calmMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

            toTop.addEventListener("click", function(){
                if(calmMotion.matches){
                    window.scrollTo(0, 0);
                    return;
                }

                var start = window.scrollY;
                var began = null;
                var span = 600;

                var step = function(now){
                    if(began === null){
                        began = now;
                    }

                    var part = Math.min((now - began) / span, 1);
                    var eased = 1 - Math.pow(1 - part, 3);

                    window.scrollTo(0, Math.round(start * (1 - eased)));

                    if(part < 1){
                        window.requestAnimationFrame(step);
                    }
                };

                window.requestAnimationFrame(step);
            });
        }

        var pwToggle = document.getElementById("pw_toggle");

        if(pwToggle !== null){
            pwToggle.addEventListener("click", function(){
                var field = document.getElementById("password");

                if(field.type === "password"){
                    field.type = "text";
                }else{
                    field.type = "password";
                }
            });
        }
    </script>

<?php require_once "includes/footer.php"; ?>