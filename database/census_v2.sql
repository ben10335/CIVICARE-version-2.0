-- =====================================================================
-- Civicare - Census, second pass
--
-- Run this ONCE, and only on a database where database/census.sql has
-- already been run. A database imported fresh from civicare_db.sql
-- already has everything in this file.
--
-- phpMyAdmin: pick civicare_db, open the SQL tab, paste, press Go.
--
-- WHY
--
-- Two fields did not match RBI Form B.
--
--   1. The paper asks for "No. of Month(s)/Year(s) in the Barangay" -
--      either unit, whichever the person answers in. The first version
--      forced months, so "lived here 40 years" had to be encoded as
--      480, which nobody does correctly.
--
--   2. The paper has "Private: ___ Public: ___" - two separate blanks.
--      The first version made that one dropdown and quietly invented
--      two extra answers, Self-employed and None, that are not on the
--      form at all.
--
-- Nothing is lost. Whatever was already encoded is carried across
-- before the old columns are dropped.
-- =====================================================================

USE civicare_db;

-- ---------------------------------------------------------------------
-- 1. Months OR years in the barangay
-- ---------------------------------------------------------------------
ALTER TABLE census_records
    ADD COLUMN stay_in_barangay SMALLINT UNSIGNED NULL AFTER months_in_barangay,
    ADD COLUMN stay_unit ENUM('Months','Years') NULL AFTER stay_in_barangay;

-- Anything already encoded was in months, so it is carried across as
-- months and keeps its meaning.
UPDATE census_records
    SET stay_in_barangay = months_in_barangay,
        stay_unit = 'Months'
    WHERE months_in_barangay IS NOT NULL;

ALTER TABLE census_records
    DROP COLUMN months_in_barangay;

-- ---------------------------------------------------------------------
-- 2. Private and Public as the two tick boxes the paper has
-- ---------------------------------------------------------------------
ALTER TABLE census_records
    ADD COLUMN sector_private TINYINT(1) NOT NULL DEFAULT 0 AFTER occupation,
    ADD COLUMN sector_public  TINYINT(1) NOT NULL DEFAULT 0 AFTER sector_private;

UPDATE census_records SET sector_private = 1 WHERE employment_sector = 'Private';
UPDATE census_records SET sector_public  = 1 WHERE employment_sector = 'Public';

ALTER TABLE census_records
    DROP COLUMN employment_sector;

-- ---------------------------------------------------------------------
-- 3. Check it worked
--
-- The first should list stay_in_barangay and stay_unit and no
-- months_in_barangay. The second should list sector_private and
-- sector_public and no employment_sector.
-- ---------------------------------------------------------------------
-- SHOW COLUMNS FROM census_records LIKE '%barangay%';
-- SHOW COLUMNS FROM census_records LIKE 'sector%';
-- SHOW COLUMNS FROM census_records LIKE 'employment%';
