<?php
    // =================================================================
    // accessibility.php  -  text size and contrast control (Member 5)
    //
    // A small tab at the bottom right of every page. It lets the person
    // reading make the writing larger and the colours stronger, which
    // matters for older residents and anyone with weak eyesight.
    //
    // The choice is kept in the browser itself (localStorage), not in
    // the database, so it needs no account and no new table. It stays
    // put on that device until the person changes it again.
    // =================================================================
?>

<!-- The saved choice is put back before the page is drawn, so the
     writing never flashes small and then jump to large. -->
<script>
    (function () {
        try {
            var size = localStorage.getItem("civicare_text_size");
            var contrast = localStorage.getItem("civicare_contrast");

            if (size) {
                document.documentElement.setAttribute("data-text-size", size);
            }

            if (contrast === "high") {
                document.documentElement.setAttribute("data-contrast", "high");
            }
        } catch (e) {
            // Some browsers block storage. The page still works, the
            // choice simply is not remembered.
        }
    })();
</script>

<!-- The tab itself -->
<button type="button" class="a11y-tab" id="a11y-tab"
        aria-expanded="false" aria-controls="a11y-panel"
        title="Text size and contrast" aria-label="Text size and contrast">

    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M4 19L9 5l5 14M5.5 15h7"/>
        <path d="M16 19l3.5-9 3.5 9M17 16.5h5"/>
    </svg>

    <span>Text size</span>

</button>

<!-- The panel it opens -->
<div class="a11y-panel" id="a11y-panel" hidden>

    <div class="a11y-head">
        <h2>Reading comfort</h2>
        <button type="button" class="a11y-close" id="a11y-close" aria-label="Close">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>
    </div>

    <p class="muted">Your choice is kept on this device.</p>

    <div class="a11y-group">

        <span class="a11y-label">Size of the writing</span>

        <div class="a11y-choices" role="group" aria-label="Size of the writing">
            <button type="button" class="a11y-choice" data-size="normal">
                <span class="a11y-sample a11y-sample-1">A</span>
                Normal
            </button>

            <button type="button" class="a11y-choice" data-size="large">
                <span class="a11y-sample a11y-sample-2">A</span>
                Large
            </button>

            <button type="button" class="a11y-choice" data-size="xlarge">
                <span class="a11y-sample a11y-sample-3">A</span>
                Largest
            </button>
        </div>

    </div>

    <div class="a11y-group">

        <span class="a11y-label">Stronger colours</span>

        <div class="a11y-choices" role="group" aria-label="Stronger colours">
            <button type="button" class="a11y-choice" data-contrast="normal">Normal</button>
            <button type="button" class="a11y-choice" data-contrast="high">High contrast</button>
        </div>

    </div>

    <button type="button" class="btn a11y-reset" id="a11y-reset">Back to normal</button>

</div>

<script>
    (function () {

        var tab = document.getElementById("a11y-tab");
        var panel = document.getElementById("a11y-panel");
        var closeButton = document.getElementById("a11y-close");
        var resetButton = document.getElementById("a11y-reset");
        var root = document.documentElement;

        if (!tab || !panel) {
            return;
        }

        // Remembers a setting, quietly doing nothing where the browser
        // will not allow it.
        function remember(key, value) {
            try {
                if (value === null) {
                    localStorage.removeItem(key);
                } else {
                    localStorage.setItem(key, value);
                }
            } catch (e) {
                // Nothing to do; the page still works.
            }
        }

        // Marks the button that matches what is in force now.
        function showCurrent() {

            var size = root.getAttribute("data-text-size") || "normal";
            var contrast = root.getAttribute("data-contrast") || "normal";

            panel.querySelectorAll("[data-size]").forEach(function (button) {
                var on = button.getAttribute("data-size") === size;
                button.classList.toggle("chosen", on);
                button.setAttribute("aria-pressed", on ? "true" : "false");
            });

            panel.querySelectorAll("[data-contrast]").forEach(function (button) {
                var on = button.getAttribute("data-contrast") === contrast;
                button.classList.toggle("chosen", on);
                button.setAttribute("aria-pressed", on ? "true" : "false");
            });
        }

        function openPanel() {
            panel.hidden = false;
            tab.setAttribute("aria-expanded", "true");
            showCurrent();
            closeButton.focus({ preventScroll: true });
        }

        function closePanel() {
            panel.hidden = true;
            tab.setAttribute("aria-expanded", "false");
            tab.focus({ preventScroll: true });
        }

        tab.addEventListener("click", function () {
            if (panel.hidden) {
                openPanel();
            } else {
                closePanel();
            }
        });

        closeButton.addEventListener("click", closePanel);

        document.addEventListener("DOMContentLoaded", function () {
            var mobileHeader = document.querySelector(".appbar ~ .mobile-header");

            if (!mobileHeader) {
                return;
            }

            var menuButton = mobileHeader.querySelector(".menu-button");
            var desktopPosition = tab.nextSibling;
            var mobile = window.matchMedia("(max-width: 900px)");

            function placeTab() {
                var hadFocus = document.activeElement === tab;

                if (mobile.matches) {
                    mobileHeader.insertBefore(tab, menuButton);
                } else {
                    desktopPosition.before(tab);
                }

                if (hadFocus) {
                    tab.focus({ preventScroll: true });
                }
            }

            mobile.addEventListener("change", placeTab);
            placeTab();
        });

        // Escape closes the panel, as people expect.
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape" && !panel.hidden) {
                closePanel();
            }
        });

        panel.addEventListener("click", function (event) {

            var button = event.target.closest("[data-size], [data-contrast]");

            if (!button) {
                return;
            }

            if (button.hasAttribute("data-size")) {

                var size = button.getAttribute("data-size");

                if (size === "normal") {
                    root.removeAttribute("data-text-size");
                    remember("civicare_text_size", null);
                } else {
                    root.setAttribute("data-text-size", size);
                    remember("civicare_text_size", size);
                }
            }

            if (button.hasAttribute("data-contrast")) {

                var contrast = button.getAttribute("data-contrast");

                if (contrast === "high") {
                    root.setAttribute("data-contrast", "high");
                    remember("civicare_contrast", "high");
                } else {
                    root.removeAttribute("data-contrast");
                    remember("civicare_contrast", null);
                }
            }

            showCurrent();
        });

        resetButton.addEventListener("click", function () {
            root.removeAttribute("data-text-size");
            root.removeAttribute("data-contrast");
            remember("civicare_text_size", null);
            remember("civicare_contrast", null);
            showCurrent();
        });

        showCurrent();
    })();
</script>


<!-- =================================================================
     SHOW A PASSWORD WHILE IT IS TYPED (Member 5)

     Every password box on every page gets a small eye beside it.
     Nothing has to be added to the forms themselves, so this works on
     the login page, the register page, and the staff account form
     alike. It matters most for older residents, who often cannot tell
     whether they have typed their password correctly.
     ================================================================= -->

<script>
    document.addEventListener("DOMContentLoaded", function () {

        var eyeOpen =
            '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' +
            '<path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/>' +
            '<circle cx="12" cy="12" r="3"/></svg>';

        var eyeShut =
            '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' +
            '<path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/>' +
            '<circle cx="12" cy="12" r="3"/><path d="M3 3l18 18"/></svg>';

        document.querySelectorAll('input[type="password"]').forEach(function (input) {

            // The box is put inside a wrapper so the eye can sit on
            // top of its right hand end.
            var wrap = document.createElement("div");
            wrap.className = "pw-wrap";

            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);

            var button = document.createElement("button");
            button.type = "button";
            button.className = "pw-toggle";
            button.title = "Show password";
            button.setAttribute("aria-label", "Show password");
            button.innerHTML = eyeOpen;

            button.addEventListener("click", function () {

                var hidden = input.type === "password";

                input.type = hidden ? "text" : "password";
                button.innerHTML = hidden ? eyeShut : eyeOpen;
                button.title = hidden ? "Hide password" : "Show password";
                button.setAttribute("aria-label", button.title);

                // The cursor goes back where it was, so typing carries on.
                input.focus();
            });

            wrap.appendChild(button);
        });
    });
</script>