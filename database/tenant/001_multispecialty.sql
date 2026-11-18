-- ============================================================
-- Tenant migration 001 — multi-specialty foundation
-- Applied to every clinic database AFTER 000_base_schema.sql.
-- Purely additive: safe to run on an existing eye-clinic database.
-- Statements are separated by ";\n" and run one at a time by
-- src/TenantProvisioner.php, which ignores "duplicate column" errors.
-- ============================================================

-- Specialty tagging on the shared core (appointment = booking, visit = encounter)
ALTER TABLE visits       ADD COLUMN specialty_code VARCHAR(50) NULL;
ALTER TABLE appointments ADD COLUMN specialty_code VARCHAR(50) NULL;
ALTER TABLE users        ADD COLUMN specialty_code VARCHAR(50) NULL;

-- Soft deletes instead of hard deletes for clinical records
ALTER TABLE patients     ADD COLUMN deleted_at DATETIME NULL;
ALTER TABLE visits       ADD COLUMN deleted_at DATETIME NULL;
ALTER TABLE appointments ADD COLUMN deleted_at DATETIME NULL;

-- Configurable clinical forms (templates are seeded from packs/<code>/pack.json)
CREATE TABLE IF NOT EXISTS clinical_form_templates (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(100) NOT NULL,
    specialty_code    VARCHAR(50)  NULL,
    name              VARCHAR(150) NOT NULL,
    version           INT NOT NULL DEFAULT 1,
    schema_definition JSON NOT NULL,
    source            ENUM('pack','custom') NOT NULL DEFAULT 'pack',
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_code_version (code, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinical_form_submissions (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT NOT NULL,
    visit_id     INT NULL,
    template_id  INT NOT NULL,
    form_data    JSON NOT NULL,
    created_by   INT NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_patient (patient_id),
    KEY idx_visit (visit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dental pack: tooth-level charting (FDI numbering, e.g. 11..48, 51..85)
CREATE TABLE IF NOT EXISTS dental_tooth_records (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    visit_id       INT NOT NULL,
    patient_id     INT NOT NULL,
    tooth_number   VARCHAR(10) NOT NULL,
    surface        VARCHAR(10) NULL,                     -- M,O,D,B,L combos
    condition_code VARCHAR(50) NULL,
    procedure_code VARCHAR(50) NULL,
    notes          TEXT NULL,
    recorded_by    INT NULL,
    recorded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_patient_tooth (patient_id, tooth_number),
    KEY idx_visit (visit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Track which tenant migrations ran
CREATE TABLE IF NOT EXISTS schema_migrations (
    filename   VARCHAR(190) PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
