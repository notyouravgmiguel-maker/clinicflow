-- ============================================================
-- Phase 2 Migrations — Analytics, Settings, Billing, Triage
-- ============================================================

-- 1. Services/price list
CREATE TABLE IF NOT EXISTS services (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    category    ENUM('consultation','lab','procedure','vaccination','other') DEFAULT 'consultation',
    price       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_active   BOOLEAN DEFAULT TRUE,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Billing records (billed vs paid)
CREATE TABLE IF NOT EXISTS billing (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    patient_id  INT NOT NULL,
    visit_id    INT NULL,
    service_id  INT NULL,
    amount      DECIMAL(10,2) NOT NULL,
    status      ENUM('billed','paid','waived','overdue') DEFAULT 'billed',
    paid_at     TIMESTAMP NULL,
    created_by  INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id)  REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (visit_id)    REFERENCES visits(id)   ON DELETE SET NULL,
    FOREIGN KEY (service_id)  REFERENCES services(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by)  REFERENCES users(id)    ON DELETE CASCADE
);

-- 3. Clinic settings (key-value store)
CREATE TABLE IF NOT EXISTS clinic_settings (
    setting_key   VARCHAR(100) PRIMARY KEY,
    setting_value TEXT         NULL,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Default settings
INSERT IGNORE INTO clinic_settings (setting_key, setting_value) VALUES
('clinic_name',         'Central Health Clinic'),
('opening_time',        '08:00'),
('closing_time',        '18:00'),
('total_rooms',         '5'),
('emergency_contact',   ''),
('currency_symbol',     'GHS');

-- 4. Default service list
INSERT IGNORE INTO services (name, category, price) VALUES
('General Consultation',    'consultation', 50.00),
('Specialist Consultation', 'consultation', 120.00),
('Full Blood Count (FBC)',   'lab',          30.00),
('Malaria RDT',             'lab',          20.00),
('Urinalysis',              'lab',          25.00),
('Blood Glucose (Fasting)', 'lab',          20.00),
('HbA1c',                   'lab',          60.00),
('Lipid Profile',           'lab',          80.00),
('Chest X-Ray',             'procedure',    150.00),
('ECG / 12-Lead',           'procedure',    200.00),
('Vaccination',             'vaccination',  40.00);

-- ============================================================
-- END PHASE 2 MIGRATIONS
-- ============================================================
