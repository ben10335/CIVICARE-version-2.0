<?php
    // =================================================================
    // confirm.php  -  one question box for the whole system (Member 5)
    //
    // Any button or link that should ask first carries a data-confirm
    // attribute. Nothing else is needed:
    //
    //     <button name="add" class="btn btn-primary"
    //             data-confirm="Save this category?">Save</button>
    //
    //     <a href="x.php?delete=3" class="btn btn-danger"
    //        data-confirm="Delete this record?"
    //        data-confirm-yes="Yes, delete">Delete</a>
    //
    // Options:
    //     data-confirm        the question (required)
    //     data-confirm-note   a line of explanation under it
    //     data-confirm-yes    wording of the yes button (default "Yes")
    //     data-confirm-no     wording of the no button  (default "No")
    //
    // For a form, the browser checks the fields first. The question is
    // only asked once everything required has been filled in.
    // =================================================================
?>

<dialog id="confirm-box" class="confirm-dialog">

    <div class="confirm-body">

        <h2 id="confirm-title">Are you sure?</h2>

        <p class="muted" id="confirm-note"></p>

        <div class="button-row confirm-actions">
            <button type="button" class="btn btn-primary" id="confirm-yes">Yes</button>
            <button type="button" class="btn" id="confirm-no">No</button>
        </div>

    </div>

</dialog>

<script>
    (function () {

        var box = document.getElementById("confirm-box");
        var title = document.getElementById("confirm-title");
        var note = document.getElementById("confirm-note");
        var yes = document.getElementById("confirm-yes");
        var no = document.getElementById("confirm-no");

        if (!box) {
            return;
        }

        // What is waiting on the answer: either a link to follow or a
        // form to send.
        var pending = null;

        function ask(source) {

            title.textContent = source.getAttribute("data-confirm") || "Are you sure?";

            var noteText = source.getAttribute("data-confirm-note") || "";
            note.textContent = noteText;
            note.hidden = noteText === "";

            yes.textContent = source.getAttribute("data-confirm-yes") || "Yes";
            no.textContent = source.getAttribute("data-confirm-no") || "No";

            box.showModal();
        }

        // ---- A link that asks first ----------------------------------
        document.addEventListener("click", function (event) {

            var link = event.target.closest("a[data-confirm]");

            if (!link) {
                return;
            }

            event.preventDefault();

            pending = { kind: "link", href: link.getAttribute("href") };
            ask(link);
        });

        // ---- A form that asks first ----------------------------------
        // This runs after the browser has checked the fields, so a form
        // with something missing never reaches the question.
        document.addEventListener("submit", function (event) {

            var form = event.target;

            // The button that was pressed. A form sent by pressing Enter
            // has no submitter, so the form itself is looked at.
            var button = event.submitter;
            var source = null;

            if (button && button.hasAttribute("data-confirm")) {
                source = button;
            } else if (form.hasAttribute("data-confirm")) {
                source = form;
            }

            if (!source || form.dataset.confirmed === "yes") {
                return;
            }

            event.preventDefault();

            pending = { kind: "form", form: form, button: button };
            ask(source);
        }, true);

        // ---- The answer ----------------------------------------------
        yes.addEventListener("click", function () {

            box.close();

            if (!pending) {
                return;
            }

            if (pending.kind === "link") {
                window.location.href = pending.href;
                return;
            }

            var form = pending.form;
            var button = pending.button;

            // form.submit() leaves out the name of the button that was
            // pressed, and the pages read that name. It is put back as a
            // hidden field.
            if (button && button.name) {

                var hidden = document.createElement("input");
                hidden.type = "hidden";
                hidden.name = button.name;
                hidden.value = button.value || "";
                form.appendChild(hidden);
            }

            form.dataset.confirmed = "yes";
            form.submit();
        });

        no.addEventListener("click", function () {
            pending = null;
            box.close();
        });

        box.addEventListener("close", function () {
            pending = null;
        });
    })();
</script>