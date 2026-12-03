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
        $latest = array_slice((new Announcements($pdo))->show_public_announcements("", ""), 0, 30);
    }catch(PDOException $e){
        error_log("Home announcement error: " . $e->getMessage());
    }

    // The categories shown above the list, with the short names used on
    // the Announcements page.
    $news_types = [
        "Service Advisory"    => "Advisory",
        "Public Announcement" => "Announcement",
        "Community Update"    => "Update",
    ];

    $page_title = "Home";
    $is_home = true;
    $hide_message = true;
    require_once "includes/header.php";
?>

    <div class="intro-band split">

        <section class="split-login">

            <div class="split-login-inner">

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
                <p class="login-system-title">Public Complaint and Service Monitoring System</p>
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

                    <details class="forgot-password"><summary>Forgot password?</summary><p>Residents: visit the barangay office with a valid ID. The Barangay Secretary can reset your password after verifying your identity. Staff: contact the authorized system administrator or designated account recovery officer.</p></details>
                    <button name="login" class="btn btn-primary btn-block">Log in</button>
                </form>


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

        </section>

        <section class="split-news">

            <div class="intro-news" role="region" aria-labelledby="news-title">

                <div class="intro-news-head">
                    <h2 id="news-title">Announcements</h2>
                    <p class="news-sub">Advisories and updates from the barangay.</p>
                </div>

                <?php
                    if(count($latest) > 0){
                ?>
                    <div class="news-chips" role="group" aria-label="Choose a category">
                        <button type="button" class="news-chip on" data-type="" aria-pressed="true">All</button>
                        <?php
                            foreach($news_types as $full_name => $short_name){
                        ?>
                            <button type="button" class="news-chip" data-type="<?php echo m1h($full_name);?>" aria-pressed="false"><?php echo m1h($short_name);?></button>
                        <?php
                            }
                        ?>
                    </div>
                <?php
                    }
                ?>

                <div class="intro-news-list">

    <?php
        if(count($latest) === 0){
    ?>
        <p class="muted intro-news-empty">Nothing has been posted yet.</p>
    <?php
        }

        foreach($latest as $row){
            $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
            $plain = strip_tags($row["content"]);
    ?>
        <article class="post <?php echo m1h($type_class);?>" data-type="<?php echo m1h($row["announcement_type"]);?>">

            <div class="post-head">
                <div class="post-who">
                    <span class="post-time"><?php echo m1h(date("m/d/Y g:i A", strtotime($row["publish_at"])));?></span>
                </div>

                <span class="post-type"><?php echo m1h($row["announcement_type"]);?></span>
            </div>

            <h3 class="post-title"><?php echo m1h($row["title"]);?></h3>

            <p class="post-text"><?php echo nl2br(m1h($plain));?></p>

        </article>
    <?php
        }
    ?>

                    <p class="muted intro-news-empty is-off" id="news_empty">Nothing has been posted in this category yet.</p>

                </div>

            </div>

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

        var chips = document.querySelectorAll(".news-chip");
        var newsList = document.querySelector(".intro-news-list");

        if(chips.length > 0 && newsList !== null){
            var newsPosts = newsList.querySelectorAll(".post");
            var newsEmpty = document.getElementById("news_empty");

            var showType = function(type){
                var shown = 0;

                for(var a = 0; a < newsPosts.length; a++){
                    var match = (type === "" || newsPosts[a].getAttribute("data-type") === type);

                    newsPosts[a].classList.toggle("is-off", !match);

                    if(match){
                        shown++;
                    }
                }

                if(newsEmpty !== null){
                    newsEmpty.classList.toggle("is-off", shown > 0);
                }

                newsList.scrollTop = 0;
            };

            for(var c = 0; c < chips.length; c++){
                chips[c].addEventListener("click", function(){
                    for(var d = 0; d < chips.length; d++){
                        chips[d].classList.remove("on");
                        chips[d].setAttribute("aria-pressed", "false");
                    }

                    this.classList.add("on");
                    this.setAttribute("aria-pressed", "true");
                    showType(this.getAttribute("data-type"));
                });
            }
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
