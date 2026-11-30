<?php
    // Login, logout, role checks, and CSRF protection.
    // The logged-in user is kept in $_SESSION.
    class Auth{
        const STAFF_ROLES = ["system_admin", "lgu_admin", "dept_head", "personnel"];

        const ROLE_LABELS = [
            "system_admin" => "System Administrator",
            "lgu_admin"    => "LGU Administrator",
            "dept_head"    => "Department Head",
            "personnel"    => "Government Personnel",
            "citizen"      => "Resident",
        ];

        // Log out automatically after 30 minutes without any page visit.
        const IDLE_LIMIT = 1800;

        function __construct(private PDO $pdo){}

        // Returns "" when login succeeds, or an error message when it fails.
        public function login($email, $password){
            $users = new Users($this->pdo);
            $logs  = new ActivityLogs($this->pdo);

            $rows = $users->show_by_email($email);

            // Same message for a wrong email and a wrong password, so nobody
            // can use the login form to find out which emails are registered.
            if(count($rows) === 0 || !password_verify($password, $rows[0]["password_hash"])){
                $user_id = null;
                if(count($rows) > 0){
                    $user_id = $rows[0]["id"];
                }
                $logs->insert_data($user_id, "login_failed", "users", $user_id, "Failed login for " . $email);
                return "Incorrect email or password.";
            }

            $user = $rows[0];

            if($user["account_status"] !== "Active"){
                $logs->insert_data($user["id"], "login_blocked", "users", $user["id"], "Inactive account tried to log in");
                return "This account is inactive. Please contact the barangay office.";
            }

            // New session ID after login prevents session fixation attacks.
            session_regenerate_id(true);
            $this->set_session_user($user);
            $_SESSION["last_activity"] = time();

            $users->update_last_login($user["id"]);
            $logs->insert_data($user["id"], "login", "users", $user["id"], "Logged in");

            return "";
        }

        public function logout($reason = "logout"){
            if(isset($_SESSION["user_id"])){
                $logs = new ActivityLogs($this->pdo);
                $logs->insert_data($_SESSION["user_id"], $reason, "users", $_SESSION["user_id"], "Logged out");
            }

            $_SESSION = [];

            if(ini_get("session.use_cookies")){
                $params = session_get_cookie_params();
                setcookie(session_name(), "", time() - 3600, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
            }

            session_destroy();
        }

        // Returns the logged-in user as an array, or null for visitors.
        public function user(){
            if(!isset($_SESSION["user_id"])){
                return null;
            }

            return [
                "id"            => $_SESSION["user_id"],
                "role"          => $_SESSION["role"],
                "first_name"    => $_SESSION["first_name"],
                "last_name"     => $_SESSION["last_name"],
                "department_id" => $_SESSION["department_id"],
            ];
        }

        public function role_label($role){
            if(isset(self::ROLE_LABELS[$role])){
                return self::ROLE_LABELS[$role];
            }
            return $role;
        }

        // Each role has one dashboard. Returned path is relative to BASE_URL.
        public function dashboard_url(){
            if(isset($_SESSION["role"]) && $_SESSION["role"] === "citizen"){
                return "citizen/dashboard.php";
            }
            return "staff/dashboard.php";
        }

        // Use at the top of every page that needs a logged-in user.
        public function require_login(){
            if(!isset($_SESSION["user_id"])){
                header("Location: " . BASE_URL . "login.php?msg=login_required");
                exit();
            }

            if(time() - $_SESSION["last_activity"] > self::IDLE_LIMIT){
                $this->logout("session_timeout");
                header("Location: " . BASE_URL . "login.php?msg=timeout");
                exit();
            }

            // Re-check the database on every page so a deactivated account
            // or a changed role takes effect immediately.
            $users = new Users($this->pdo);
            $rows = $users->show_update_data($_SESSION["user_id"]);

            if(count($rows) === 0 || $rows[0]["account_status"] !== "Active"){
                $this->logout("forced_logout");
                header("Location: " . BASE_URL . "login.php?msg=login_required");
                exit();
            }

            $this->set_session_user($rows[0]);
            $_SESSION["last_activity"] = time();
        }

        // Use at the top of every protected page, for example:
        //     $auth->require_role(["lgu_admin"]);
        // This is the real backend check. Hiding menu links is not enough.
        public function require_role($roles){
            $this->require_login();

            if(!in_array($_SESSION["role"], $roles)){

                $target = $this->dashboard_url();

                // If the page that refused is itself the dashboard this
                // role is sent to, redirecting there again would bounce
                // the browser between the same two addresses until it
                // gave up with ERR_TOO_MANY_REDIRECTS. The home page is
                // the way out, and it never refuses anybody.
                if(str_ends_with($_SERVER["SCRIPT_NAME"], "/" . $target)){
                    header("Location: " . BASE_URL . "index.php?msg=access_denied");
                    exit();
                }

                header("Location: " . BASE_URL . $target . "?msg=access_denied");
                exit();
            }
        }

        // Call from Member 2 complaint submission POST handler; a citizen may
        // log in while Pending but cannot submit until an LGU admin verifies them.
        public function require_verified_citizen(){
            $this->require_role(["citizen"]);
            require_once __DIR__ . "/MemberAccounts.php";
            $accounts = new MemberAccounts($this->pdo);
            if(!$accounts->requireVerified((int)$_SESSION["user_id"])){
                header("Location: " . BASE_URL . "citizen/profile.php?msg=verification_required");
                exit();
            }
        }

        // ---------- CSRF protection ----------
        // Every POST form includes a secret token from the session.
        // A form submitted from another website will not have it.

        public function csrf_token(){
            if(!isset($_SESSION["csrf_token"])){
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            }
            return $_SESSION["csrf_token"];
        }

        // Prints the hidden input. Put it inside every POST form.
        public function csrf_field(){
            return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($this->csrf_token()) . '">';
        }

        // Call first in every POST handler.
        public function check_csrf(){
            $sent = $_POST["csrf_token"] ?? "";

            if(!isset($_SESSION["csrf_token"]) || !is_string($sent) || !hash_equals($_SESSION["csrf_token"], $sent)){
                http_response_code(400);
                echo "Invalid or expired form. Please go back, refresh the page, and try again.";
                exit();
            }
        }

        private function set_session_user($user){
            $_SESSION["user_id"]       = $user["id"];
            $_SESSION["role"]          = $user["role"];
            $_SESSION["first_name"]    = $user["first_name"];
            $_SESSION["last_name"]     = $user["last_name"];
            $_SESSION["department_id"] = $user["department_id"];
        }
    }
