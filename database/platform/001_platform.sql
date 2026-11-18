-- ============================================================
-- ClinicFlow PLATFORM database (one per installation)
-- Holds the tenant registry. Clinical data never lives here:
-- every clinic has its own database (see database/tenant/).
-- ============================================================

CREATE TABLE IF NOT EXISTS tenants (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    name               VARCHAR(200) NOT NULL,
    slug               VARCHAR(100) NOT NULL UNIQUE,
    db_name            VARCHAR(64)  NOT NULL UNIQUE,
    clinic_type        VARCHAR(50)  NOT NULL,           -- ophthalmology | dental | general_practice | multi_specialty
    is_multi_specialty TINYINT(1)   NOT NULL DEFAULT 0,
    country            VARCHAR(2)   NOT NULL DEFAULT 'NG',
    timezone           VARCHAR(50)  NOT NULL DEFAULT 'Africa/Lagos',
    currency           VARCHAR(10)  NOT NULL DEFAULT 'NGN',
    contact_email      VARCHAR(150) NULL,
    contact_phone      VARCHAR(30)  NULL,
    status             ENUM('active','suspended','archived') NOT NULL DEFAULT 'active',
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_specialties (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id      INT NOT NULL,
    specialty_code VARCHAR(50) NOT NULL,                -- matches packs/<code>/pack.json
    is_primary     TINYINT(1) NOT NULL DEFAULT 0,
    is_enabled     TINYINT(1) NOT NULL DEFAULT 1,
    config         JSON NULL,
    enabled_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_tenant_specialty (tenant_id, specialty_code),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_modules (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT NOT NULL,
    module_code VARCHAR(50) NOT NULL,                   -- pharmacy | lab | billing | inventory | telemedicine | insurance | portal | marketing
    is_enabled  TINYINT(1) NOT NULL DEFAULT 0,
    config      JSON NULL,
    enabled_at  DATETIME NULL,
    UNIQUE KEY unique_tenant_module (tenant_id, module_code),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Platform-level audit trail (tenant created / suspended / modules changed)
CREATE TABLE IF NOT EXISTS platform_audit_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT NULL,
    actor       VARCHAR(150) NOT NULL,                  -- "tenant:<slug>:user:<id>" or "cli"
    action      VARCHAR(100) NOT NULL,
    details     JSON NULL,
    ip_address  VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
