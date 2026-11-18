-- ============================================================
-- EMR UPGRADE MIGRATIONS
-- Run this file against your clinic_prm database
-- ============================================================

-- 1. Prescriptions table (fixes silent data loss bug)
CREATE TABLE IF NOT EXISTS prescriptions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    visit_id    INT NOT NULL,
    patient_id  INT NOT NULL,
    doctor_id   INT NOT NULL,
    drug_name   VARCHAR(100) NOT NULL,
    dosage      VARCHAR(50)  NULL,
    frequency   VARCHAR(50)  NULL,
    status      ENUM('pending','dispensed','cancelled') DEFAULT 'pending',
    dispensed_by INT NULL,
    dispensed_at TIMESTAMP NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (visit_id)      REFERENCES visits(id)   ON DELETE CASCADE,
    FOREIGN KEY (patient_id)    REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id)     REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (dispensed_by)  REFERENCES users(id)    ON DELETE SET NULL
);

-- 2. Lab orders table
CREATE TABLE IF NOT EXISTS lab_orders (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    queue_id    INT NOT NULL,
    patient_id  INT NOT NULL,
    doctor_id   INT NOT NULL,
    test_name   VARCHAR(100) NOT NULL,
    status      ENUM('ordered','sample_collected','resulted') DEFAULT 'ordered',
    result_notes TEXT NULL,
    ordered_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resulted_at TIMESTAMP NULL,
    FOREIGN KEY (queue_id)   REFERENCES queues(id)   ON DELETE CASCADE,
    FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id)  REFERENCES users(id)    ON DELETE CASCADE
);

-- 3. Audit logs table
CREATE TABLE IF NOT EXISTS audit_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    action      VARCHAR(100) NOT NULL,
    target_type VARCHAR(50)  NOT NULL,
    target_id   INT          NOT NULL,
    ip_address  VARCHAR(45)  NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 4. Patient attachments table
CREATE TABLE IF NOT EXISTS patient_attachments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    patient_id  INT NOT NULL,
    uploaded_by INT NOT NULL,
    file_name   VARCHAR(255) NOT NULL,
    file_path   VARCHAR(500) NOT NULL,
    file_type   ENUM('xray','lab_result','referral','prescription','other') DEFAULT 'other',
    file_size   INT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id)  REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)    ON DELETE CASCADE
);

-- 5. Add summary_pdf column to visits if not already present (MySQL 5.7 compatible)
DROP PROCEDURE IF EXISTS add_col_summary_pdf;
DELIMITER //
CREATE PROCEDURE add_col_summary_pdf()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'visits'
          AND COLUMN_NAME  = 'summary_pdf'
    ) THEN
        ALTER TABLE visits ADD COLUMN summary_pdf VARCHAR(500) NULL AFTER clinical_notes;
    END IF;
END //
DELIMITER ;
CALL add_col_summary_pdf();
DROP PROCEDURE IF EXISTS add_col_summary_pdf;

-- ============================================================
-- END OF MIGRATIONS
-- ============================================================
