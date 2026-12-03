<?php $chosen = $complaint["department_id"] ?? $complaint["default_department_id"]; ?>
<section class="card assign-card">

    <h2 id="assign-committee-title"><?php echo $complaint["department_id"] === null ? "Assign a committee" : "Change the committee";?></h2>

    <form method="POST">

        <?php echo $auth->csrf_field();?>

        <input type="hidden" name="assign_committee" value="1">

        <div class="form-row cols-2">

            <div class="form-group">
                <label for="department_id">Committee</label>
                <div class="req-field has-icon">
                <select id="department_id" name="department_id" required>
                    <option value="">Choose a committee</option>
                    <?php
                        foreach($departments as $department){
                    ?>
                        <option value="<?php echo htmlspecialchars($department["id"]);?>" <?php if($chosen == $department["id"]){ echo "selected"; } ?>>
                            <?php echo htmlspecialchars($department["name"]);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
                <span class="req">*</span>
                </div>

            </div>

            <div class="form-group">
                <label for="assign_priority">Priority</label>
                <div class="req-field has-icon">
                <select id="assign_priority" name="priority" required>
                    <option value="">Choose a priority</option>
                    <?php
                        foreach($priorities as $level){
                            $days = $settings->get("deadline_days_" . strtolower($level), "7");
                    ?>
                        <option value="<?php echo htmlspecialchars($level);?>" <?php if($complaint["priority"] === $level){ echo "selected"; } ?>>
                            <?php echo htmlspecialchars($level . ": within " . $days . " day" . ($days == 1 ? "" : "s"));?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
                <span class="req">*</span>
                </div>
            </div>

        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="assign_remarks">Note to the committee <span class="optional">Optional</span></label>
                <input type="text" id="assign_remarks" name="remarks" maxlength="255">
            </div>
        </div>

        <div class="button-row">
            <button name="save_complaint" class="btn btn-primary"
                    data-confirm="<?php echo $complaint["department_id"] === null ? "Assign this committee?" : "Change the committee?";?>"
                    data-confirm-note="The committee will see this complaint in its list, and you will be taken back to the complaint list."
                    data-confirm-yes="Yes, assign"><?php echo $complaint["department_id"] === null ? "Assign committee" : "Save committee";?></button>
            <?php if(!empty($assignment_in_dialog)){ ?>
                <button type="button" class="btn" data-close-assignment>Cancel</button>
            <?php } ?>
        </div>

    </form>

</section>
