-- =====================================================================
-- Civicare: Public Complaint, Citizen Feedback, and
-- Government Service Monitoring System
-- Database script for XAMPP (MariaDB 10.4 / MySQL)
--
-- HOW TO USE
--   phpMyAdmin > Import > choose this file > Import.
--   It creates the database "civicare_db" with 12 tables and
--   default settings, departments, categories, and one System Admin.
--
-- WARNING
--   Importing this file again DELETES all tables and their data,
--   then creates them fresh. Use it only during development.
--
-- FIRST LOGIN (change the password right after logging in)
--   Email:    admin@civicare.local
--   Password: Admin@1234
-- =====================================================================

CREATE DATABASE IF NOT EXISTS civicare_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_general_ci;

USE civicare_db;

-- Remove old tables so the import always starts clean
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS census_records;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS announcements;
DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS complaint_status_history;
DROP TABLE IF EXISTS complaint_assignments;
DROP TABLE IF EXISTS complaint_evidence;
DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS complaint_categories;
DROP TABLE IF EXISTS citizen_profiles;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS departments;
SET FOREIGN_KEY_CHECKS = 1;


-- ---------------------------------------------------------------------
-- 1. departments  (Module 3: government departments)
-- ---------------------------------------------------------------------
CREATE TABLE departments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 2. users  (all 5 roles share one table)
--    department_id is used only by dept_head.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- secretary  takes every complaint in, assigns the committee, and
    --            may forward a complaint up to the kapitan
    -- kapitan    signs off the work: the only role that may close a
    --            complaint as Resolved
    -- dept_head  the committee that does the work
    role           ENUM('system_admin','secretary','kapitan','dept_head','citizen') NOT NULL,
    first_name     VARCHAR(50)  NOT NULL,
    middle_name    VARCHAR(50)  NULL,
    last_name      VARCHAR(50)  NOT NULL,
    email          VARCHAR(100) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    contact_number VARCHAR(20)  NULL,

    department_id  INT UNSIGNED NULL,
    position       VARCHAR(100) NULL,
    account_status ENUM('Active','Inactive','Deleted') NOT NULL DEFAULT 'Active',
    last_login_at  DATETIME     NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role),
    CONSTRAINT fk_users_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 3. citizen_profiles  (Module 1: resident details + verification)
--    One row per citizen user (1-to-1 with users).
-- ---------------------------------------------------------------------
CREATE TABLE citizen_profiles (
    user_id              INT UNSIGNED NOT NULL,
    birthdate            DATE         NOT NULL,
    house_street         VARCHAR(150) NOT NULL,
    purok                VARCHAR(50)  NOT NULL,
    -- Verified by default. Residents do not sign themselves up: the
    -- barangay office makes the account from the records it already
    -- holds, so the person has been identified before the row exists.
    -- Pending and Rejected are kept because an account can still be
    -- turned away or put back under review by the Barangay Secretary.
    verification_status  ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Verified',
    verification_remarks VARCHAR(255) NULL,
    verified_by          INT UNSIGNED NULL,
    verified_at          DATETIME     NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_citizen_verification (verification_status),
    CONSTRAINT fk_citizen_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_citizen_verified_by
        FOREIGN KEY (verified_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 4. complaint_categories  (Module 2: managed by Barangay Secretary)
--    default_department_id is only a suggestion when assigning.
-- ---------------------------------------------------------------------
CREATE TABLE complaint_categories (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                  VARCHAR(100) NOT NULL,
    description           VARCHAR(255) NULL,
    default_department_id INT UNSIGNED NULL,
    is_active             TINYINT(1)   NOT NULL DEFAULT 1,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name),
    CONSTRAINT fk_categories_department
        FOREIGN KEY (default_department_id) REFERENCES departments (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 5. complaints  (Modules 2, 3, 4, 6, 8)
--    Holds the CURRENT department, personnel, priority, and deadline.
--    Full history is kept in complaint_assignments and
--    complaint_status_history.
--    reference_no is filled right after insert (CMP-2026-000001).
--    first_response_at = time of the first staff action.
--    resolved_at       = time the status became Resolved.
-- ---------------------------------------------------------------------
CREATE TABLE complaints (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reference_no          VARCHAR(20)  NULL,
    citizen_id            INT UNSIGNED NOT NULL,
    category_id           INT UNSIGNED NOT NULL,
    subject               VARCHAR(150) NOT NULL,
    description           TEXT         NOT NULL,
    purok                 VARCHAR(50)  NOT NULL,
    street                VARCHAR(150) NULL,
    landmark              VARCHAR(150) NULL,
    latitude              DECIMAL(10,7) NULL,
    longitude             DECIMAL(10,7) NULL,
    status                ENUM('Pending','Under Investigation','Action Taken','Resolved','Rejected') NOT NULL DEFAULT 'Pending',
    priority              ENUM('Low','Medium','High','Urgent') NULL,
    department_id         INT UNSIGNED NULL,
    assigned_personnel_id INT UNSIGNED NULL,
    deadline_at           DATETIME     NULL,
    rejection_reason      TEXT         NULL,
    resolution_details    TEXT         NULL,
    first_response_at     DATETIME     NULL,
    resolved_at           DATETIME     NULL,

    -- Set when the Secretary passes the complaint up to the Kapitan.
    -- The complaint stays on the Secretary's list either way; these
    -- only record that it was passed up, by whom, and why.
    forwarded_at          DATETIME     NULL,
    forwarded_by          INT UNSIGNED NULL,
    forward_note          VARCHAR(255) NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_complaints_reference (reference_no),
    KEY idx_complaints_status (status),
    KEY idx_complaints_created (created_at),
    KEY idx_complaints_deadline (deadline_at),
    KEY idx_complaints_forwarded (forwarded_at),
    CONSTRAINT fk_complaints_forwarded_by
        FOREIGN KEY (forwarded_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_citizen
        FOREIGN KEY (citizen_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_category
        FOREIGN KEY (category_id) REFERENCES complaint_categories (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_personnel
        FOREIGN KEY (assigned_personnel_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 6. complaint_evidence  (Module 2: photo evidence)
--    stored_name is a random file name inside uploads/evidence/.
-- ---------------------------------------------------------------------
CREATE TABLE complaint_evidence (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id  INT UNSIGNED NOT NULL,
    uploaded_by   INT UNSIGNED NOT NULL,

    -- Which part of the story a photo belongs to.
    --   Report  a photo the resident sent with the complaint
    --   Before  what the place looked like when the work started
    --   After   what it looks like now the work is done
    -- Report is the default, so every row that already exists keeps
    -- the meaning it had before this column was added.
    photo_stage   ENUM('Report','Before','After') NOT NULL DEFAULT 'Report',

    stored_name   VARCHAR(64)  NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type     VARCHAR(50)  NOT NULL,
    file_size     INT UNSIGNED NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_evidence_stored_name (stored_name),
    KEY idx_evidence_stage (complaint_id, photo_stage),
    CONSTRAINT fk_evidence_complaint
        FOREIGN KEY (complaint_id) REFERENCES complaints (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_evidence_uploaded_by
        FOREIGN KEY (uploaded_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 7. complaint_assignments  (Module 3: assignment history)
--    One row every time a complaint is assigned or reassigned.
--    'Department' rows: Barangay Secretary assigns a department.
--    'Personnel'  rows: Department Head assigns a staff member.
-- ---------------------------------------------------------------------
CREATE TABLE complaint_assignments (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id    INT UNSIGNED NOT NULL,
    assignment_type ENUM('Department','Personnel') NOT NULL,
    department_id   INT UNSIGNED NOT NULL,
    personnel_id    INT UNSIGNED NULL,
    priority        ENUM('Low','Medium','High','Urgent') NULL,
    deadline_at     DATETIME     NULL,
    remarks         VARCHAR(255) NULL,
    assigned_by     INT UNSIGNED NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_assignments_created (created_at),
    CONSTRAINT fk_assignments_complaint
        FOREIGN KEY (complaint_id) REFERENCES complaints (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_personnel
        FOREIGN KEY (personnel_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 8. complaint_status_history  (Module 4: every status change)
--    old_status is NULL for the first row (submission).
--    When old_status = new_status the row is a progress note.
--    public_remarks: citizen can see.  internal_notes: staff only.
-- ---------------------------------------------------------------------
CREATE TABLE complaint_status_history (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id   INT UNSIGNED NOT NULL,
    old_status     ENUM('Pending','Under Investigation','Action Taken','Resolved','Rejected') NULL,
    new_status     ENUM('Pending','Under Investigation','Action Taken','Resolved','Rejected') NOT NULL,
    public_remarks TEXT         NULL,
    internal_notes TEXT         NULL,
    updated_by     INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_history_created (created_at),
    CONSTRAINT fk_history_complaint
        FOREIGN KEY (complaint_id) REFERENCES complaints (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_history_updated_by
        FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 9. feedback  (Module 5)
--    'Complaint': rating for one resolved complaint (only once,
--                 enforced by UNIQUE complaint_id).
--    'Service':   general evaluation of a department.
--    All ratings are 1 to 5.
-- ---------------------------------------------------------------------
CREATE TABLE feedback (
    id                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    citizen_id        INT UNSIGNED     NOT NULL,
    feedback_type     ENUM('Complaint','Service') NOT NULL,
    complaint_id      INT UNSIGNED     NULL,
    department_id     INT UNSIGNED     NULL,
    rating_overall    TINYINT UNSIGNED NOT NULL,
    rating_timeliness TINYINT UNSIGNED NOT NULL,
    rating_courtesy   TINYINT UNSIGNED NOT NULL,
    rating_quality    TINYINT UNSIGNED NOT NULL,
    comment           TEXT             NULL,
    created_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_feedback_complaint (complaint_id),
    KEY idx_feedback_created (created_at),
    CONSTRAINT fk_feedback_citizen
        FOREIGN KEY (citizen_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_feedback_complaint
        FOREIGN KEY (complaint_id) REFERENCES complaints (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_feedback_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_feedback_ratings CHECK (
        rating_overall    BETWEEN 1 AND 5 AND
        rating_timeliness BETWEEN 1 AND 5 AND
        rating_courtesy   BETWEEN 1 AND 5 AND
        rating_quality    BETWEEN 1 AND 5
    ),
    CONSTRAINT chk_feedback_type CHECK (
        (feedback_type = 'Complaint' AND complaint_id IS NOT NULL) OR
        (feedback_type = 'Service'   AND complaint_id IS NULL AND department_id IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 10. announcements  (Module 7)
--     Only status = 'Published' AND publish_at <= NOW() are public.
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title             VARCHAR(150) NOT NULL,
    content           TEXT         NOT NULL,
    announcement_type ENUM('Service Advisory','Public Announcement','Community Update') NOT NULL,
    status            ENUM('Draft','Published','Archived') NOT NULL DEFAULT 'Draft',
    publish_at        DATETIME     NULL,
    created_by        INT UNSIGNED NOT NULL,
    updated_by        INT UNSIGNED NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_announcements_public (status, publish_at),
    CONSTRAINT fk_announcements_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_announcements_updated_by
        FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 11. system_settings  (System Admin: key/value configuration)
-- ---------------------------------------------------------------------
CREATE TABLE system_settings (
    setting_key   VARCHAR(50)  NOT NULL,
    setting_value VARCHAR(255) NOT NULL,
    description   VARCHAR(255) NULL,
    updated_by    INT UNSIGNED NULL,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key),
    CONSTRAINT fk_settings_updated_by
        FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ---------------------------------------------------------------------
-- 12. census_records  (RBI Form B: one row per barangay inhabitant)
--
-- Kept by the Barangay Secretary. A row needs no Civicare account:
-- infants, the elderly and everyone who never registered still have to
-- be counted. Age is never stored - it is worked out from birth_date
-- every time, so it cannot go stale.
-- ---------------------------------------------------------------------
CREATE TABLE census_records (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- I. PERSONAL INFORMATION ------------------------------------------
    last_name           VARCHAR(80)  NOT NULL,
    first_name          VARCHAR(80)  NOT NULL,
    middle_name         VARCHAR(80)  NULL,
    name_ext            VARCHAR(20)  NULL,     -- Jr., Sr., III

    birth_date          DATE         NOT NULL, -- age is computed from this
    birth_place         VARCHAR(150) NULL,

    sex                 ENUM('Male','Female') NOT NULL,

    civil_status        ENUM('Single','Married','Widowed','Separated',
                             'Annulled','Live-in') NOT NULL,

    -- Where a list would be far too long to put in a dropdown, the
    -- choices cover what is actually common here and the rest goes in
    -- the matching _other column. The form says "Others: ____" and this
    -- is that blank.
    citizenship         VARCHAR(60)  NOT NULL DEFAULT 'Filipino',
    citizenship_other   VARCHAR(60)  NULL,

    -- The paper asks for months OR years, whichever the person answers
    -- in, so the number and its unit are kept separately. Forcing one
    -- unit means "lived here 40 years" has to be encoded as 480, and
    -- that is encoded wrongly more often than not.
    stay_in_barangay    SMALLINT UNSIGNED NULL,
    stay_unit           ENUM('Months','Years') NULL,

    occupation          VARCHAR(100) NULL,

    -- "Private: ___ Public: ___" on the paper is two separate blanks,
    -- so it is two tick boxes here rather than one dropdown.
    sector_private      TINYINT(1)   NOT NULL DEFAULT 0,
    sector_public       TINYINT(1)   NOT NULL DEFAULT 0,

    residential_address VARCHAR(200) NOT NULL,
    purok               VARCHAR(60)  NULL,

    education           ENUM('No formal education',
                             'Elementary undergraduate','Elementary graduate',
                             'High school undergraduate','High school graduate',
                             'Senior high school','Vocational',
                             'College undergraduate','College graduate',
                             'Post-graduate') NULL,

    language            VARCHAR(60)  NULL,
    language_other      VARCHAR(60)  NULL,

    religion            VARCHAR(80)  NULL,
    religion_other      VARCHAR(80)  NULL,

    ethnicity           VARCHAR(60)  NULL,
    ethnicity_other     VARCHAR(60)  NULL,

    solo_parent         TINYINT(1)   NOT NULL DEFAULT 0,

    -- THE HOUSE --------------------------------------------------------
    -- RBI Form B asks these of every person, even though a household
    -- shares them. The form is copied as it is, so the same answers
    -- repeat for people under one roof. That is the paper's doing, not
    -- a mistake here.
    dwelling_type       ENUM('Concrete','Semi-concrete','Wood','Others') NULL,
    dwelling_other      VARCHAR(60)  NULL,

    house_ownership     ENUM('Owned','Renting','Caretaker','Free use') NULL,
    lot_ownership       ENUM('Owned','Renting','Caretaker','Free use') NULL,

    water_source        ENUM('Spring','Deepwell (public)','Deepwell (private)',
                             'Public faucet','Piped (in house)','Piped (public)') NULL,

    toilet_facility     ENUM('Flush with septic tank','Flush with sewer system',
                             'Pit privy','None') NULL,

    -- COMMUNICATION AND TRANSPORT --------------------------------------
    -- Tick-all-that-apply on the paper, so one column each rather than
    -- one column holding a list. A list in a single column cannot be
    -- counted without taking it apart again.
    has_telephone       TINYINT(1)   NOT NULL DEFAULT 0,
    has_cellphone       TINYINT(1)   NOT NULL DEFAULT 0,
    has_internet        TINYINT(1)   NOT NULL DEFAULT 0,
    has_postal          TINYINT(1)   NOT NULL DEFAULT 0,

    uses_pub            TINYINT(1)   NOT NULL DEFAULT 0,
    uses_puj            TINYINT(1)   NOT NULL DEFAULT 0,
    uses_taxi           TINYINT(1)   NOT NULL DEFAULT 0,
    uses_private_car    TINYINT(1)   NOT NULL DEFAULT 0,
    transport_other     VARCHAR(60)  NULL,

    -- HEALTH -----------------------------------------------------------
    iodized_salt        TINYINT(1)   NOT NULL DEFAULT 0,
    is_pwd              TINYINT(1)   NOT NULL DEFAULT 0,
    pwd_type            VARCHAR(100) NULL,

    dead_children       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    dead_adults         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    death_causes        VARCHAR(255) NULL,

    -- PETS -------------------------------------------------------------
    has_pets            TINYINT(1)   NOT NULL DEFAULT 0,
    pet_count           SMALLINT UNSIGNED NULL,
    pet_type            VARCHAR(100) NULL,
    pet_type_other      VARCHAR(100) NULL,

    -- THE RECORD ITSELF ------------------------------------------------
    -- The paper is signed by whoever filled it in. Here that is the
    -- staff account that encoded it, so a questionable row can always be
    -- traced back to a person.
    recorded_by         INT UNSIGNED NOT NULL,
    date_accomplished   DATE         NOT NULL,

    -- An inhabitant who has moved away or died stays in the table and is
    -- switched off instead. Deleting would quietly change last year's
    -- counts, and a census you cannot compare across years is useless.
    is_active           TINYINT(1)   NOT NULL DEFAULT 1,
    inactive_reason     VARCHAR(255) NULL,

    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                     ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    -- Searching by name and narrowing by sex or birth date are the two
    -- things this table is asked to do, so those carry indexes.
    KEY idx_census_name (last_name, first_name),
    KEY idx_census_sex (sex),
    KEY idx_census_birth (birth_date),
    KEY idx_census_active (is_active),
    KEY idx_census_purok (purok),

    CONSTRAINT fk_census_recorded_by
        FOREIGN KEY (recorded_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------
-- 12. activity_logs  (System Admin: audit trail)
--     user_id is NULL for actions by unknown visitors
--     (for example, a failed login with a wrong email).
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(50)  NOT NULL,
    entity_type VARCHAR(50)  NULL,
    entity_id   INT UNSIGNED NULL,
    details     VARCHAR(255) NULL,
    ip_address  VARCHAR(45)  NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_logs_created (created_at),
    KEY idx_logs_action (action),
    CONSTRAINT fk_logs_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- DEFAULT DATA (configuration only; no fake complaints)
-- =====================================================================

-- Departments (generic barangay; edit or add more in the system)
-- The seven standing committees of the barangay council. The table is
-- still called departments: renaming a table means renaming it in
-- every class, every page and every foreign key, and the word a person
-- reads on the screen is set by the pages, not by the schema.
INSERT INTO departments (name, description) VALUES
('Education and Tourism',     'Schools, scholarships, youth programs, and local tourism'),
('Peace and Order',           'Barangay tanod, disturbances, and public safety'),
('Appropriation and Finance', 'Barangay budget, spending, and financial records'),
('Social Services',           'Assistance for families, senior citizens, and persons with disabilities'),
('Health and Nutrition',      'Barangay health center, feeding programs, and medical concerns'),
('Health and Sanitation',     'Garbage collection, cleanliness, drainage health risks, and stray animals'),
('Infrastructure',            'Roads, sidewalks, streetlights, and public facilities');

-- Each category carries the committee a complaint of that kind should
-- normally go to. It is a suggestion the Barangay Secretary can change
-- on any single complaint, which is why Others is allowed to have none.
INSERT INTO complaint_categories (name, description, default_department_id) VALUES
('Uncollected Garbage',          'Missed garbage collection or overflowing bins',      6),
('Illegal Dumping',              'Trash dumped in vacant lots, rivers, or streets',    6),
('Clogged Drainage or Flooding', 'Blocked canals and flooding after rain',             7),
('Road or Sidewalk Damage',      'Potholes, cracks, and unsafe walkways',              7),
('Broken Streetlight',           'Streetlights that are off or damaged',               7),
('Noise Disturbance',            'Loud music, karaoke, or other noise at night',       2),
('Illegal Parking or Obstruction','Vehicles or items blocking roads and sidewalks',    2),
('Stray Animals',                'Stray dogs or cats causing danger or nuisance',      6),
('Public Health Concern',        'Stagnant water, pests, or other health risks',       5),
('Others',                       'Concerns that do not fit the categories above',      NULL);

-- First System Administrator
-- Password: Admin@1234  (hashed with PHP password_hash, PASSWORD_DEFAULT)
INSERT INTO users (role, first_name, last_name, email, password_hash, position) VALUES
('system_admin', 'System', 'Administrator', 'admin@civicare.local',
 '$2y$10$QcrYNjSK1l86WYCTfmRtUODc1prN3hpUjwVD4wVDg5MAjPcmknFmm', 'System Administrator');

-- System settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('system_name',          'Civicare',                 'Name shown in the header and page titles'),
('lgu_name',             'Barangay Lopez Jaena',     'Name of the barangay or LGU using the system'),
('lgu_address',          '',                         'Office address shown in the footer'),
('lgu_contact',          '',                         'Office phone or email shown in the footer'),
('deadline_days_urgent', '1',                        'Days to resolve an Urgent complaint'),
('deadline_days_high',   '3',                        'Days to resolve a High priority complaint'),
('deadline_days_medium', '7',                        'Days to resolve a Medium priority complaint'),
('deadline_days_low',    '14',                       'Days to resolve a Low priority complaint'),
('max_evidence_files',   '3',                        'Maximum photos per complaint'),
('max_evidence_size_mb', '8',                        'Maximum size of one photo in megabytes');