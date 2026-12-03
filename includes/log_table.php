<?php
    // log_table.php
    //
    // The filter, the table and the page numbers shared by the Activity
    // log and Login monitoring. The page that includes this sets:
    //
    //   $log_page        the page's own file name, for the links
    //   $filter_name     the name of the filter in the address (show, group)
    //   $filter_value    the filter chosen now, "" for everything
    //   $filter_options  [value => label], the first one being "" for everything
    //   $log_rows        [["what", "who", "role", "when", "details"], ...]

    $per_page = 25;

    $page_count = max(1, (int) ceil(count($log_rows) / $per_page));

    $page_no = (int) ($_GET["page"] ?? 1);

    if($page_no < 1){
        $page_no = 1;
    }

    if($page_no > $page_count){
        $page_no = $page_count;
    }

    $shown_rows = array_slice($log_rows, ($page_no - 1) * $per_page, $per_page);

    // The address of one page of the list, with the filter kept.
    $page_link = function($number) use ($log_page, $filter_name, $filter_value){
        $query = [];

        if($filter_value !== ""){
            $query[$filter_name] = $filter_value;
        }

        if($number > 1){
            $query["page"] = $number;
        }

        return $log_page . (count($query) > 0 ? "?" . http_build_query($query) : "");
    };
?>

    <form method="get" class="card filter-card">

        <div class="filter-grid">

            <div class="form-group wide">

                <label for="log_filter">Show</label>

                <select id="log_filter" name="<?php echo m1h($filter_name);?>" onchange="this.form.submit()">
                    <?php
                        foreach($filter_options as $option_value => $option_label){
                    ?>
                        <option value="<?php echo m1h($option_value);?>" <?php if((string) $option_value === $filter_value){ echo "selected"; } ?>>
                            <?php echo m1h($option_label);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>

            </div>

            <div class="filter-buttons">
                <!-- For a browser with no script. The list submits
                     itself everywhere else. -->
                <button class="btn btn-primary">Show</button>
            </div>

        </div>

    </form>

    <?php
        if(count($log_rows) === 0){
    ?>
        <section class="card">
            <p class="muted">There is nothing to show here yet.</p>
        </section>
    <?php
        }else{
    ?>

        <div class="table-wrap log-table">
            <table>
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Who</th>
                        <th>Role</th>
                        <th>When</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        foreach($shown_rows as $one_log){
                    ?>
                        <tr>
                            <td><strong><?php echo m1h($one_log["what"]);?></strong></td>
                            <td><?php echo m1h($one_log["who"]);?></td>
                            <td><?php echo m1h($one_log["role"]);?></td>
                            <td class="log-when"><?php echo m1h($one_log["when"]);?></td>
                            <td class="log-details"><?php echo $one_log["details"] === "" ? "&mdash;" : m1h($one_log["details"]);?></td>
                        </tr>
                    <?php
                        }
                    ?>
                </tbody>
            </table>
        </div>

        <?php
            if($page_count > 1){
        ?>
            <nav class="pager" aria-label="Pages">

                <?php
                    if($page_no > 1){
                ?>
                    <a class="btn btn-small" href="<?php echo m1h($page_link($page_no - 1));?>">&larr; Previous</a>
                <?php
                    }

                    for($number = 1; $number <= $page_count; $number++){
                ?>
                    <a class="btn btn-small <?php if($number === $page_no){ echo "btn-primary"; } ?>"
                       href="<?php echo m1h($page_link($number));?>"
                       <?php if($number === $page_no){ echo 'aria-current="page"'; } ?>><?php echo $number;?></a>
                <?php
                    }

                    if($page_no < $page_count){
                ?>
                    <a class="btn btn-small" href="<?php echo m1h($page_link($page_no + 1));?>">Next &rarr;</a>
                <?php
                    }
                ?>

            </nav>
        <?php
            }
        ?>

    <?php
        }
    ?>
