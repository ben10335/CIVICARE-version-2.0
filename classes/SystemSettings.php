<?php
    // Table: system_settings
    // Key/value settings such as the barangay name and deadline days.
    class SystemSettings{
        private $cache = null;

        function __construct(private PDO $pdo){}

        public function show_data(){
            $fetch = "SELECT * FROM system_settings ORDER BY setting_key";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // Returns one setting. Settings are read from the database once per page.
        public function get($key, $default = ""){
            if($this->cache === null){
                $this->cache = [];
                foreach($this->show_data() as $row){
                    $this->cache[$row["setting_key"]] = $row["setting_value"];
                }
            }

            if(isset($this->cache[$key])){
                return $this->cache[$key];
            }
            return $default;
        }

        public function update_data($setting_key, $setting_value, $updated_by){
            $update = "UPDATE system_settings SET setting_value = :setting_value, updated_by = :updated_by
                    WHERE setting_key = :setting_key";
            $prep = $this->pdo->prepare($update);
            $this->cache = null;
            return $prep->execute([
                ":setting_value" => $setting_value,
                ":updated_by"    => $updated_by,
                ":setting_key"   => $setting_key,
            ]);
        }
    }
