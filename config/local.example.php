<?php
// Copy to config/local.php and fill in. config/local.php is git-ignored.

// Base URL path where ClinicFlow is served (no trailing slash), e.g. '/clinicflow' or ''.
define('CF_BASE_URL', '/clinicflow');

// MySQL server. Each clinic gets its own database: CF_TENANT_DB_PREFIX . slug
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('CF_PLATFORM_DB', 'clinicflow_platform');
define('CF_TENANT_DB_PREFIX', 'cf_');

// Clinic used when none is chosen (single-clinic installs). Leave '' for multi-tenant.
define('CF_DEFAULT_TENANT', '');

// Allow public self-service clinic signup at /onboarding.php
define('CF_ALLOW_SIGNUP', true);

// SMTP
define('SMTP_HOST', '');
define('SMTP_PORT', 587);
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('SMTP_FROM', '');
define('SMTP_FROM_NAME', 'ClinicFlow');
