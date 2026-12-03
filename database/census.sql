-- =====================================================================
-- Civicare - Census (RBI Form B)
--
-- Run this ONCE on a database that already has data in it. A database
-- imported fresh from database/civicare_db.sql already has this table.
--
-- phpMyAdmin: pick civicare_db on the left, open the SQL tab, paste
-- this in, press Go.
--
-- Run database/upgrade_roles.sql BEFORE this one. The census belongs to
-- the Barangay Secretary, and that role has to exist first.
--
-- WHAT THIS IS
--
-- One row is one inhabitant, taken straight from RBI Form B. A row does
-- NOT need a Civicare account: most of the barangay has none - infants,
-- the elderly, anyone who never registered - and all of them still have
-- to be counted. That is why nothing here points at the users table.
--
-- AGE IS NOT STORED
--
-- The paper form asks for date of birth AND age. Only the date of birth
-- is kept. Age is worked out from it every time the record is opened, so
-- it is never out of date; a stored age is wrong the day after the next
-- birthday, and a census that is re-encoded every year is a census
-- nobody trusts.
-- =====================================================================

USE civicare_db;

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
