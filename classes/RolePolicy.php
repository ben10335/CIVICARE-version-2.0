<?php
    // RolePolicy.php
    //
    // One place that answers "is this role allowed to do this?", so every
    // page, every form, and every download gives the same answer.
    //
    // The two administrator roles are split by purpose, not by how much
    // of the same screen each one sees:
    //
    //   System Administrator  looks after the system and its accounts.
    //                         Accounts, technical settings, security,
    //                         and the audit trail. Nothing else.
    //
    //   LGU Administrator     runs the barangay. Complaints, residents,
    //                         departments, categories, announcements,
    //                         monitoring, reports, and satisfaction.
    //
    // Barangay work is closed to the System Administrator completely:
    // not the records, and not the counts and averages drawn from them
    // either. A complaint total is still barangay information.
    //
    // This class only answers questions and masks text. It never reads
    // or writes a complaint, so it cannot change how the other roles
    // work.
    class RolePolicy{

        // The only settings the System Administrator may see and change:
        // the two limits on the photos residents attach, which are a
        // technical matter. Everything else in system_settings, the name
        // of the system included, belongs to the LGU Administrator.
        const SYSTEM_ADMIN_SETTINGS = ["max_evidence_files", "max_evidence_size_mb"];

        // How far back the dashboard counts failed sign-ins.
        const FAILED_LOGIN_DAYS = 7;

        // A freshly made password is this many characters long. The
        // account owner is expected to change it at once.
        const TEMP_PASSWORD_LENGTH = 12;

        function __construct(private PDO $pdo){}

        public function is_system_admin($role){
            return $role === "system_admin";
        }

        // ---------------------------------------------------------------
        // Barangay operations
        //
        // One question covers every operational page, because the answer
        // is the same for all of them: complaints and their details,
        // evidence, feedback, service monitoring, department
        // performance, unresolved complaints, reports and analytics,
        // resident satisfaction, announcements, departments, and
        // complaint categories. Summaries of these count as operational
        // information too, so there is no softer "summary only" answer.
        // ---------------------------------------------------------------
        public function can_open_operations($role){
            return in_array($role, ["lgu_admin", "dept_head", "personnel"]);
        }

        // Opening one complaint: the subject, the description, the place,
        // the resident behind it, and the photos.
        public function can_view_complaint_records($role){
            return $this->can_open_operations($role);
        }

        // The uploaded photos follow the complaint record.
        public function can_view_evidence($role){
            return $this->can_open_operations($role);
        }

        // One resident's rating, their words, and the complaint it
        // belongs to.
        public function can_view_individual_feedback($role){
            return $this->can_open_operations($role);
        }

        // Any report, summarised or detailed, and any CSV or print of it.
        public function can_view_reports($role){
            return $this->can_open_operations($role);
        }

        public function can_manage_announcements($role){
            return $role === "lgu_admin";
        }

        public function can_manage_departments($role){
            return $role === "lgu_admin";
        }

        public function can_manage_categories($role){
            return $role === "lgu_admin";
        }

        // ---------------------------------------------------------------
        // Residents
        // ---------------------------------------------------------------

        // Approving or rejecting a resident account.
        public function can_verify_citizens($role){
            return $role === "lgu_admin";
        }

        // Seeing a resident's real name and contact number.
        public function can_view_citizen_details($role){
            return $role === "lgu_admin";
        }

        // Seeing the email address on a resident's account.
        //
        // The email is what a resident signs in with, so the barangay
        // office needs it: to tell two residents apart, and to reach the
        // person about a verification. The System Administrator does
        // not. Turning an account off, giving it a new password, and
        // reading the log are all done by account number and by role,
        // and none of that needs to know whose account it is.
        public function can_view_account_email($role){
            return $role === "lgu_admin";
        }

        // Seeing the name on a resident's account.
        //
        // Same reasoning as the email. Making the account moved to the
        // LGU Administrator, who already verifies it, so nothing the
        // System Administrator still does needs a real name attached.
        // That role sees "x*** l***" and a status, which is enough for
        // the technical work, and the rest of the resident's record
        // stays closed to it: the contact number, the birthdate, the
        // address, the verification papers, their complaints and their
        // photos.
        public function can_view_account_name($role){
            return $role === "lgu_admin";
        }

        // ---------------------------------------------------------------
        // Accounts
        // ---------------------------------------------------------------

        public function can_manage_accounts($role){
            return in_array($role, ["system_admin", "lgu_admin"]);
        }

        // Making a new password for somebody else.
        //
        // Only the System Administrator may do this, and never for an
        // LGU Administrator or for another System Administrator. A new
        // password for an LGU Administrator would be a way into the
        // complaints, the residents' records, and the photos through the
        // front door, which is exactly what this separation is for.
        //
        // The project has no approval workflow and no second approver,
        // so this refusal is the safeguard. See the delivered notes:
        // an LGU Administrator who is locked out has to be helped
        // directly in the database.
        public function can_reset_password($actor_role, $target_role){
            if($actor_role !== "system_admin"){
                return false;
            }

            return in_array($target_role, ["citizen", "dept_head", "personnel"]);
        }

        // The System Administrator may change the two photo limits only.
        // The LGU Administrator keeps every setting it already had.
        public function can_change_setting($role, $setting_key){
            if($role === "lgu_admin"){
                return true;
            }

            if($role === "system_admin"){
                return in_array($setting_key, self::SYSTEM_ADMIN_SETTINGS);
            }

            return false;
        }

        // Which settings a role is shown at all. The System
        // Administrator is not given a read-only list of the barangay's
        // settings; they are simply not its business.
        public function visible_settings($role){
            if($role === "system_admin"){
                return self::SYSTEM_ADMIN_SETTINGS;
            }

            return [];
        }

        // ---------------------------------------------------------------
        // Refusals
        // ---------------------------------------------------------------

        // Writes the refused attempt to the activity log, then sends the
        // user back to their own dashboard. Call this instead of
        // printing anything, so no part of the restricted page is ever
        // built and nothing about it leaks into the answer.
        public function block($user_id, $what){
            $logs = new ActivityLogs($this->pdo);
            $logs->insert_data($user_id, "access_denied", "pages", null, "Not allowed: " . $what);

            header("Location: " . BASE_URL . "staff/dashboard.php?msg=access_denied");
            exit();
        }

        // Same refusal for something that is not a page: a download, a
        // file, an action handler. Answers with 403 and a short line
        // that says nothing about what is behind it.
        public function block_request($user_id, $what){
            $logs = new ActivityLogs($this->pdo);
            $logs->insert_data($user_id, "access_denied", "pages", null, "Not allowed: " . $what);

            http_response_code(403);
            echo "You do not have permission to do that.";
            exit();
        }

        // ---------------------------------------------------------------
        // Masking
        //
        // Used where an account has to be recognised for technical work
        // but the person behind it does not have to be identified.
        // ---------------------------------------------------------------

        // "Juan Dela Cruz" becomes "J*** D*** C***".
        public function mask_name($name){
            $parts = explode(" ", trim((string) $name));
            $masked = [];

            foreach($parts as $part){
                if($part !== ""){
                    $masked[] = mb_substr($part, 0, 1) . "***";
                }
            }

            if(count($masked) === 0){
                return "***";
            }

            return implode(" ", $masked);
        }

        // "juan@example.com" becomes "j***@example.com".
        public function mask_email($email){
            $email = (string) $email;
            $at = mb_strpos($email, "@");

            if($at === false || $at < 1){
                return "***";
            }

            return mb_substr($email, 0, 1) . "***" . mb_substr($email, $at);
        }

        // "09171234512" becomes "09*******12".
        public function mask_contact($number){
            $number = (string) $number;

            if($number === ""){
                return "Not recorded";
            }

            $length = mb_strlen($number);

            if($length <= 4){
                return str_repeat("*", $length);
            }

            return mb_substr($number, 0, 2) . str_repeat("*", $length - 4) . mb_substr($number, -2);
        }

        // A spreadsheet treats a cell that starts with = + - or @ as a
        // formula, so text typed by a user is given a leading quote
        // first. Used by the LGU Administrator's downloads.
        public function csv_safe($value){
            $text = (string) $value;

            if($text === ""){
                return $text;
            }

            $first = mb_substr($text, 0, 1);

            if($first === "=" || $first === "+" || $first === "-" || $first === "@" || $first === "\t" || $first === "\r"){
                return "'" . $text;
            }

            return $text;
        }

        // A new password made by the system. Letters and digits only, so
        // it can be read out over the phone without confusion, and from
        // random_int, so it cannot be guessed from the time it was made.
        public function make_temp_password(){
            $letters = "abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789";
            $password = "";

            for($i = 0; $i < self::TEMP_PASSWORD_LENGTH; $i++){
                $password = $password . $letters[random_int(0, strlen($letters) - 1)];
            }

            return $password;
        }
    }