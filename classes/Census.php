<?php

    // =================================================================
    // Census - RBI Form B
    //
    // One row is one inhabitant of the barangay. A row needs no Civicare
    // account: most of the barangay has none, and all of them still have
    // to be counted.
    //
    // Two things live in this class besides the queries:
    //
    //   1. The age categories. Age is worked out from the date of birth
    //      every time, never stored, so it cannot go stale.
    //
    //   2. The choices behind every dropdown on the form. They are here
    //      rather than typed into the page so the form, the filters and
    //      the validation all read the same list. A choice added here
    //      appears in all three at once.
    // =================================================================
    class Census {

        private $pdo;

        public function __construct(PDO $pdo){
            $this->pdo = $pdo;
        }

        // -------------------------------------------------------------
        // AGE CATEGORIES
        //
        // The five the barangay asked for, plus Infant. The list they
        // gave starts at 1 year old, which leaves a newborn belonging to
        // nothing - and a census that cannot count newborns is a census
        // that is wrong about the youngest people in the barangay. So
        // under 1 has a group of its own rather than being dropped.
        //
        // Each entry is [label, lowest age, highest age]. A highest age
        // of null means "and above".
        // -------------------------------------------------------------
        public function age_categories(){
            return [
                "infant"     => ["Infant: under 1 year old",      0,  0],
                "child"      => ["Child: 1 to 9 years old",       1,  9],
                "adolescent" => ["Adolescent: 10 to 17 years old", 10, 17],
                "youth"      => ["Youth: 18 to 30 years old",     18, 30],
                "adult"      => ["Adult: 31 to 59 years old",     31, 59],
                "senior"     => ["Senior: 60 years old and above", 60, null],
            ];
        }

        // How old the person is today, from their date of birth.
        public function age_from_birth_date($birth_date){
            if($birth_date === null || $birth_date === ""){
                return null;
            }

            $born = new DateTime($birth_date);
            $today = new DateTime("today");

            if($born > $today){
                return null;
            }

            return (int) $born->diff($today)->y;
        }

        // Which group that age falls in. Returns the key, or "" when the
        // date of birth is missing or in the future.
        public function category_from_age($age){
            if($age === null){
                return "";
            }

            foreach($this->age_categories() as $key => $row){
                $low  = $row[1];
                $high = $row[2];

                if($age >= $low && ($high === null || $age <= $high)){
                    return $key;
                }
            }

            return "";
        }

        // The words for that group, for printing on the page.
        public function category_label($key){
            $categories = $this->age_categories();

            if(!isset($categories[$key])){
                return "Unknown";
            }

            return $categories[$key][0];
        }

        // -------------------------------------------------------------
        // THE CHOICES BEHIND EVERY DROPDOWN
        //
        // Where the real answer could be almost anything - citizenship,
        // religion, ethnicity, language - the list holds what is common
        // in this barangay and ends with "Others". Choosing Others opens
        // a text box, and what is typed there is kept in the matching
        // _other column. That is the "Others: ____" blank on the paper.
        // -------------------------------------------------------------
        public function sexes(){
            return ["Male", "Female"];
        }

        public function civil_statuses(){
            return ["Single", "Married", "Widowed", "Separated", "Annulled", "Live-in"];
        }

        // Baguio and the Cordillera first, since that is where the
        // barangay is, then the rest.
        public function citizenships(){
            return ["Filipino", "American", "Chinese", "Japanese", "Korean", "Indian", "Others"];
        }

        public function religions(){
            return ["Roman Catholic", "Iglesia ni Cristo", "Born Again Christian",
                    "Protestant", "Seventh-day Adventist", "Islam", "Aglipay",
                    "Jehovah's Witness", "None", "Others"];
        }

        public function ethnicities(){
            return ["Ibaloi", "Kankanaey", "Ifugao", "Kalinga", "Bontoc", "Applai",
                    "Ilocano", "Tagalog", "Pangasinense", "Others"];
        }

        public function languages(){
            return ["Ilocano", "Tagalog", "English", "Kankanaey", "Ibaloi",
                    "Ifugao", "Kapampangan", "Others"];
        }

        public function educations(){
            return ["No formal education",
                    "Elementary undergraduate", "Elementary graduate",
                    "High school undergraduate", "High school graduate",
                    "Senior high school", "Vocational",
                    "College undergraduate", "College graduate",
                    "Post-graduate"];
        }

        // The paper asks for months OR years, so the unit is chosen
        // beside the number rather than assumed.
        public function stay_units(){
            return ["Months", "Years"];
        }

        public function dwelling_types(){
            return ["Concrete", "Semi-concrete", "Wood", "Others"];
        }

        public function ownership_types(){
            return ["Owned", "Renting", "Caretaker", "Free use"];
        }

        public function water_sources(){
            return ["Spring", "Deepwell (public)", "Deepwell (private)",
                    "Public faucet", "Piped (in house)", "Piped (public)"];
        }

        // Typed free-hand, one animal is spelled five ways and cannot
        // be counted afterwards. Both the Filipino and the English word
        // are shown, because whoever is encoding may know either.
        public function pet_types(){
            return ["Aso (dog)", "Pusa (cat)", "Manok (chicken)", "Ibon (bird)",
                    "Isda (fish)", "Pagong (turtle)", "Kuneho (rabbit)",
                    "Baboy (pig)", "Kambing (goat)", "Baka (cow)", "Others"];
        }

        public function toilet_facilities(){
            return ["Flush with septic tank", "Flush with sewer system",
                    "Pit privy", "None"];
        }

        // -------------------------------------------------------------
        // READING
        // -------------------------------------------------------------

        // The list, narrowed by sex, by age group, by purok, and by a
        // typed search.
        //
        // The age group is turned into a range of birth dates rather
        // than working out everyone's age in SQL. A date range can use
        // the index on birth_date; an age worked out per row cannot, and
        // the page would slow down as the barangay grows.
        public function show_records($sex, $category, $purok, $search, $include_inactive){
            $fetch = "SELECT census_records.*,
                        users.first_name AS recorder_first_name,
                        users.last_name AS recorder_last_name
                    FROM census_records
                    LEFT JOIN users ON users.id = census_records.recorded_by
                    WHERE 1 = 1";

            $values = [];

            if(!$include_inactive){
                $fetch .= " AND census_records.is_active = 1";
            }

            if($sex !== ""){
                $fetch .= " AND census_records.sex = :sex";
                $values[":sex"] = $sex;
            }

            if($purok !== ""){
                $fetch .= " AND census_records.purok = :purok";
                $values[":purok"] = $purok;
            }

            $range = $this->birth_date_range($category);

            if($range !== null){
                // Oldest possible birth date for this group.
                if($range[0] !== null){
                    $fetch .= " AND census_records.birth_date >= :born_from";
                    $values[":born_from"] = $range[0];
                }

                // Youngest possible birth date for this group.
                if($range[1] !== null){
                    $fetch .= " AND census_records.birth_date <= :born_to";
                    $values[":born_to"] = $range[1];
                }
            }

            if($search !== ""){
                $fetch .= " AND (census_records.last_name LIKE :search
                             OR census_records.first_name LIKE :search2
                             OR census_records.residential_address LIKE :search3)";
                $values[":search"]  = "%" . $search . "%";
                $values[":search2"] = "%" . $search . "%";
                $values[":search3"] = "%" . $search . "%";
            }

            $fetch .= " ORDER BY census_records.last_name ASC, census_records.first_name ASC";

            $prep = $this->pdo->prepare($fetch);
            $prep->execute($values);
            return $prep->fetchAll();
        }

        // Turns an age group into the earliest and latest date of birth
        // a person in that group could have.
        //
        // Someone in the "18 to 30" group was born no earlier than 31
        // years ago plus a day, and no later than 18 years ago today.
        // Returns [born_from, born_to], either of which may be null.
        public function birth_date_range($category){
            $categories = $this->age_categories();

            if($category === "" || !isset($categories[$category])){
                return null;
            }

            $low  = $categories[$category][1];
            $high = $categories[$category][2];

            $born_to = null;
            $born_from = null;

            // To be at least $low years old, they must have been born on
            // or before today minus $low years.
            $date = new DateTime("today");
            $date->modify("-" . $low . " years");
            $born_to = $date->format("Y-m-d");

            // To be no older than $high, they must have been born after
            // today minus ($high + 1) years. One day after, so the person
            // who turns $high + 1 today is left out.
            if($high !== null){
                $date = new DateTime("today");
                $date->modify("-" . ($high + 1) . " years");
                $date->modify("+1 day");
                $born_from = $date->format("Y-m-d");
            }

            return [$born_from, $born_to];
        }

        public function show_record($id){
            $fetch = "SELECT census_records.*,
                        users.first_name AS recorder_first_name,
                        users.last_name AS recorder_last_name
                    FROM census_records
                    LEFT JOIN users ON users.id = census_records.recorded_by
                    WHERE census_records.id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([":id" => $id]);
            return $prep->fetchAll();
        }

        // How many people fall in each age group, and how many are male
        // and female. One query per group would mean seven trips to the
        // database; this counts everyone once in PHP instead.
        public function show_counts(){
            $fetch = "SELECT sex, birth_date FROM census_records WHERE is_active = 1";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            $rows = $prep->fetchAll();

            $counts = [
                "total"  => count($rows),
                "Male"   => 0,
                "Female" => 0,
            ];

            foreach($this->age_categories() as $key => $row){
                $counts[$key] = 0;
            }

            foreach($rows as $row){
                if(isset($counts[$row["sex"]])){
                    $counts[$row["sex"]]++;
                }

                $category = $this->category_from_age($this->age_from_birth_date($row["birth_date"]));

                if($category !== ""){
                    $counts[$category]++;
                }
            }

            return $counts;
        }

        // The puroks that actually appear in the census, for the filter.
        public function show_puroks(){
            $fetch = "SELECT DISTINCT purok FROM census_records
                    WHERE purok IS NOT NULL AND purok <> ''
                    ORDER BY purok ASC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // Two people with the same name and the same date of birth are
        // almost certainly one person entered twice. Used to warn before
        // saving, not to refuse: the barangay really can hold two Juan
        // Dela Cruzes born on the same day, and a census that refuses to
        // record the second one is worse than a duplicate.
        public function show_possible_duplicate($last_name, $first_name, $birth_date, $ignore_id){
            $fetch = "SELECT id, first_name, last_name FROM census_records
                    WHERE last_name = :last_name
                      AND first_name = :first_name
                      AND birth_date = :birth_date
                      AND id <> :ignore_id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":last_name"  => $last_name,
                ":first_name" => $first_name,
                ":birth_date" => $birth_date,
                ":ignore_id"  => $ignore_id,
            ]);
            return $prep->fetchAll();
        }

        // -------------------------------------------------------------
        // WRITING
        //
        // The form has far too many fields to pass one by one, so the
        // page hands over one array and the names in it match the column
        // names exactly. Anything not in the list below is ignored, so a
        // stray field in the POST cannot reach the table.
        // -------------------------------------------------------------
        public function columns(){
            return [
                "last_name", "first_name", "middle_name", "name_ext",
                "birth_date", "birth_place", "sex", "civil_status",
                "citizenship", "citizenship_other",
                "stay_in_barangay", "stay_unit",
                "occupation", "sector_private", "sector_public",
                "residential_address", "purok", "education",
                "language", "language_other",
                "religion", "religion_other",
                "ethnicity", "ethnicity_other",
                "solo_parent",
                "dwelling_type", "dwelling_other",
                "house_ownership", "lot_ownership",
                "water_source", "toilet_facility",
                "has_telephone", "has_cellphone", "has_internet", "has_postal",
                "uses_pub", "uses_puj", "uses_taxi", "uses_private_car",
                "transport_other",
                "iodized_salt", "is_pwd", "pwd_type",
                "dead_children", "dead_adults", "death_causes",
                "has_pets", "pet_count", "pet_type", "pet_type_other",
                "date_accomplished",
            ];
        }

        // The tick-box columns the table refuses to hold NULL in. An
        // unticked box sends nothing at all, so anything missing here
        // means "not ticked", which is 0. Without this, one tick box
        // left out of a form is not a blank answer - it is a failed
        // save, and the user loses everything they typed.
        public function tick_columns(){
            return ["solo_parent", "sector_private", "sector_public",
                    "has_telephone", "has_cellphone", "has_internet", "has_postal",
                    "uses_pub", "uses_puj", "uses_taxi", "uses_private_car",
                    "iodized_salt", "is_pwd", "has_pets",
                    "dead_children", "dead_adults"];
        }

        // Fills in the 0s before a write, so neither caller has to.
        public function with_defaults($data){
            foreach($this->tick_columns() as $column){
                if(!isset($data[$column]) || $data[$column] === ""){
                    $data[$column] = 0;
                }
            }

            return $data;
        }

        public function insert_record($data, $recorded_by){
            $data = $this->with_defaults($data);
            $columns = $this->columns();

            $names = implode(", ", $columns);
            $holders = ":" . implode(", :", $columns);

            $insert = "INSERT INTO census_records (" . $names . ", recorded_by)
                    VALUES (" . $holders . ", :recorded_by)";

            $values = [];

            foreach($columns as $column){
                $values[":" . $column] = $data[$column] ?? null;
            }

            $values[":recorded_by"] = $recorded_by;

            $prep = $this->pdo->prepare($insert);
            $prep->execute($values);

            return $this->pdo->lastInsertId();
        }

        public function update_record($data, $id){
            $data = $this->with_defaults($data);

            $columns = $this->columns();

            $pairs = [];

            foreach($columns as $column){
                $pairs[] = $column . " = :" . $column;
            }

            $update = "UPDATE census_records SET " . implode(", ", $pairs) . " WHERE id = :id";

            $values = [];

            foreach($columns as $column){
                $values[":" . $column] = $data[$column] ?? null;
            }

            $values[":id"] = $id;

            $prep = $this->pdo->prepare($update);
            return $prep->execute($values);
        }

        // Switching a record off instead of deleting it. Someone who
        // moved away or died stays in the table, so last year's counts
        // stay the same as they were last year.
        public function set_record_status($is_active, $inactive_reason, $id){
            $update = "UPDATE census_records
                        SET is_active = :is_active,
                            inactive_reason = :inactive_reason
                        WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":is_active"       => $is_active,
                ":inactive_reason" => $inactive_reason,
                ":id"              => $id,
            ]);
        }
    }
