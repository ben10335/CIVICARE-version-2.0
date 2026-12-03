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
            <!-- Who prepared the report and who notes it, with room to sign. -->
            <div class="print-only print-sign">

                <div class="print-sign-box">
                    <p class="print-sign-label">Prepared by:</p>
                    <p class="print-sign-name">
                        <?php
                            if(isset($print_user) && $print_user !== null){
                                echo htmlspecialchars($print_user["first_name"] . " " . $print_user["last_name"]);
                            }
                        ?>
                    </p>
                    <p class="print-sign-role">
                        <?php
                            if(isset($print_user) && $print_user !== null){
                                echo htmlspecialchars($auth->role_label($print_user["role"]));
                            }
                        ?>
                    </p>
                </div>

                <div class="print-sign-box">
                    <p class="print-sign-label">Noted by:</p>
                    <p class="print-sign-name">Allan Agbuya</p>
                    <p class="print-sign-role">Punong Barangay</p>
                </div>

            </div>

            <div class="print-only print-foot">
                End of report
                &middot; <?php echo htmlspecialchars($print_title);?>
                &middot; <?php echo htmlspecialchars($system_name);?>
                <?php
                    if($lgu_name !== ""){
                        echo " &middot; " . htmlspecialchars($lgu_name);
                    }
                ?>
                &middot; Printed <?php echo htmlspecialchars(date("m/d/Y g:i A"));?>
            </div>
        <?php
            }
        ?>
    </main>

    <script>
    // THE DATE BOXES
    //
    // Each one is plain text so it reads MM/DD/YYYY on every computer;
    // a browser draws its own date box in whatever order its own
    // language uses, which is not ours to choose. The calendar is ours
    // too: the browser's own is a cramped grid with the month buried in
    // a spinner, and the people filling these in are often elderly.
    // This one has large days, the month and the year on open lists,
    // and a Today button.
    (function () {

        var MONTHS = ["January", "February", "March", "April", "May", "June",
                      "July", "August", "September", "October", "November", "December"];

        var DAYS = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];

        var open_panel = null;

        function two(n) {
            return (n < 10 ? "0" : "") + n;
        }

        function written(d) {
            return two(d.getMonth() + 1) + "/" + two(d.getDate()) + "/" + d.getFullYear();
        }

        // What is in the box, if it is a whole date. Anything else is
        // treated as nothing typed yet.
        function read_box(box) {

            var parts = box.value.split("/");

            if (parts.length !== 3 || parts[2].length !== 4) {
                return null;
            }

            var d = new Date(Number(parts[2]), Number(parts[0]) - 1, Number(parts[1]));

            if (isNaN(d.getTime())) {
                return null;
            }

            return d;
        }

        function shut() {

            if (open_panel !== null) {
                open_panel.remove();
                open_panel = null;
            }
        }

        function build(box, wrap) {

            shut();

            var chosen = read_box(box);
            var today = new Date();
            var showing = chosen === null ? new Date(today.getFullYear(), today.getMonth(), 1)
                                          : new Date(chosen.getFullYear(), chosen.getMonth(), 1);

            var panel = document.createElement("div");
            panel.className = "dp";
            wrap.appendChild(panel);
            open_panel = panel;

            function draw() {

                panel.innerHTML = "";

                var head = document.createElement("div");
                head.className = "dp-head";
                panel.appendChild(head);

                var back = document.createElement("button");
                back.type = "button";
                back.className = "dp-step";
                back.setAttribute("aria-label", "Previous month");
                back.textContent = "‹";
                head.appendChild(back);

                // Each list says what it is above itself. A bare list
                // of twelve names and a bare list of numbers tell an
                // older clerk nothing until they open them.
                var month_pick = document.createElement("label");
                month_pick.className = "dp-pick";
                head.appendChild(month_pick);

                var month_word = document.createElement("span");
                month_word.className = "dp-pick-word";
                month_word.textContent = "Month";
                month_pick.appendChild(month_word);

                var month_list = document.createElement("select");
                month_list.className = "dp-month";

                MONTHS.forEach(function (name, i) {
                    var o = document.createElement("option");
                    o.value = i;
                    o.textContent = name;
                    if (i === showing.getMonth()) { o.selected = true; }
                    month_list.appendChild(o);
                });

                month_pick.appendChild(month_list);

                var year_pick = document.createElement("label");
                year_pick.className = "dp-pick";
                head.appendChild(year_pick);

                var year_word = document.createElement("span");
                year_word.className = "dp-pick-word";
                year_word.textContent = "Year";
                year_pick.appendChild(year_word);

                var year_list = document.createElement("select");
                year_list.className = "dp-year";

                // Far enough back for a birthdate, a little way forward
                // for a deadline.
                for (var y = today.getFullYear() + 5; y >= today.getFullYear() - 100; y--) {
                    var oy = document.createElement("option");
                    oy.value = y;
                    oy.textContent = y;
                    if (y === showing.getFullYear()) { oy.selected = true; }
                    year_list.appendChild(oy);
                }

                year_pick.appendChild(year_list);


                var names = document.createElement("div");
                names.className = "dp-names";
                panel.appendChild(names);

                DAYS.forEach(function (d) {
                    var span = document.createElement("span");
                    span.textContent = d;
                    names.appendChild(span);
                });

                var grid = document.createElement("div");
                grid.className = "dp-grid";
                panel.appendChild(grid);

                var first = new Date(showing.getFullYear(), showing.getMonth(), 1);
                var blanks = first.getDay();
                var length = new Date(showing.getFullYear(), showing.getMonth() + 1, 0).getDate();

                for (var b = 0; b < blanks; b++) {
                    grid.appendChild(document.createElement("span"));
                }

                for (var day = 1; day <= length; day++) {

                    var cell = document.createElement("button");
                    cell.type = "button";
                    cell.className = "dp-day";
                    cell.textContent = day;

                    var when = new Date(showing.getFullYear(), showing.getMonth(), day);
                    cell.setAttribute("aria-label", MONTHS[when.getMonth()] + " " + day + ", " + when.getFullYear());

                    if (written(when) === written(today)) {
                        cell.classList.add("is-today");
                    }

                    if (chosen !== null && written(when) === written(chosen)) {
                        cell.classList.add("is-chosen");
                    }

                    cell.addEventListener("click", function (picked) {
                        return function () {
                            box.value = written(picked);
                            box.dispatchEvent(new Event("change", { bubbles: true }));
                            shut();
                            box.focus();
                        };
                    }(when));

                    grid.appendChild(cell);
                }

                var foot = document.createElement("div");
                foot.className = "dp-foot";
                panel.appendChild(foot);

                var now_btn = document.createElement("button");
                now_btn.type = "button";
                now_btn.className = "dp-text";
                now_btn.textContent = "Today";
                foot.appendChild(now_btn);

                var clear_btn = document.createElement("button");
                clear_btn.type = "button";
                clear_btn.className = "dp-text";
                clear_btn.textContent = "Clear";
                foot.appendChild(clear_btn);

                back.addEventListener("click", function () {
                    showing = new Date(showing.getFullYear(), showing.getMonth() - 1, 1);
                    draw();
                });

                month_list.addEventListener("change", function () {
                    showing = new Date(showing.getFullYear(), Number(month_list.value), 1);
                    draw();
                });

                year_list.addEventListener("change", function () {
                    showing = new Date(Number(year_list.value), showing.getMonth(), 1);
                    draw();
                });

                now_btn.addEventListener("click", function () {
                    box.value = written(today);
                    box.dispatchEvent(new Event("change", { bubbles: true }));
                    shut();
                    box.focus();
                });

                clear_btn.addEventListener("click", function () {
                    box.value = "";
                    box.dispatchEvent(new Event("change", { bubbles: true }));
                    shut();
                    box.focus();
                });
            }

            draw();
        }

        document.querySelectorAll(".date-box").forEach(function (box) {

            // The slashes are put in while the person types, so nobody
            // has to reach for the key, and nothing but digits is kept.
            box.addEventListener("input", function () {

                var digits = box.value.replace(/[^0-9]/g, "").slice(0, 8);
                var out = digits.slice(0, 2);

                if (digits.length > 2) {
                    out = out + "/" + digits.slice(2, 4);
                }

                if (digits.length > 4) {
                    out = out + "/" + digits.slice(4, 8);
                }

                box.value = out;
            });

            // Built here rather than in the pages, so one box or twenty
            // are treated the same and no page had to be edited.
            var wrap = document.createElement("span");
            wrap.className = "date-wrap";

            box.parentNode.insertBefore(wrap, box);
            wrap.appendChild(box);

            var open = document.createElement("button");
            open.type = "button";
            open.className = "date-open";
            open.setAttribute("aria-label", "Open the calendar");
            open.title = "Open the calendar";
            open.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' +
                             '<rect x="3.5" y="5" width="17" height="15" rx="2"/>' +
                             '<path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';
            wrap.appendChild(open);

            open.addEventListener("click", function (e) {

                e.stopPropagation();

                if (open_panel !== null && open_panel.parentNode === wrap) {
                    shut();
                    return;
                }

                build(box, wrap);
            });
        });

        // Anywhere else on the page, and the Escape key, close it.
        document.addEventListener("click", function (e) {

            if (open_panel !== null && !open_panel.contains(e.target)) {
                shut();
            }
        });

        document.addEventListener("keydown", function (e) {

            if (e.key === "Escape") {
                shut();
            }
        });

    })();
    </script>

<?php if($current_user === null || $current_user["role"] === "citizen"){ ?>
    <script>
        (() => {
            const textFields = "input:not([type]), input[type=text], input[type=email], input[type=tel], input[type=search], textarea";

            function trimField(field){
                if(!field.readOnly && !field.disabled){
                    field.value = field.value.trim();
                }
            }

            document.addEventListener("focusout", (event) => {
                if(event.target.matches(textFields)){
                    trimField(event.target);
                }
            });

            document.addEventListener("submit", (event) => {
                event.target.querySelectorAll(textFields).forEach(trimField);
            });
        })();
    </script>
<?php } ?>

</body>
</html>
