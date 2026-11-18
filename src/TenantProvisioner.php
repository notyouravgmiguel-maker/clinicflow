<?php
namespace App;

use PDO;

/**
 * Creates and upgrades clinic databases.
 *
 *   createTenant()  — new clinic: registry row + own database + schema + seed data
 *   migrate()       — apply pending database/tenant/*.sql files to one clinic DB
 *   registerExisting() — adopt an existing single-clinic database (e.g. the original eye clinic)
 */
class TenantProvisioner
{
    public static function platformInstall(): void
    {
        $srv = Platform::server();
        $srv->exec('CREATE DATABASE IF NOT EXISTS `' . CF_PLATFORM_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . CF_PLATFORM_DB . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (glob(__DIR__ . '/../database/platform/*.sql') as $f) {
            self::runSqlFile($db, $f);
        }
    }

    /**
     * @param array $data name, slug, clinic_type, specialties[], modules[], admin_name, admin_email, admin_password,
     *                    currency?, timezone?, contact_phone?
     * @return array tenant row
     */
    public static function createTenant(array $data): array
    {
        $slug = strtolower(trim($data['slug']));
        if (!Tenant::validSlug($slug)) throw new \InvalidArgumentException('Clinic code must be 3-50 characters: lowercase letters, numbers and dashes.');
        if (Tenant::findBySlug($slug)) throw new \InvalidArgumentException('That clinic code is already taken.');

        $specialties = array_values(array_filter($data['specialties'] ?? [], [SpecialtyPacks::class, 'exists']));
        if (!$specialties) throw new \InvalidArgumentException('Choose at least one specialty.');
        $primary = in_array($data['clinic_type'], $specialties, true) ? $data['clinic_type'] : $specialties[0];
        $isMulti = count($specialties) > 1 || $data['clinic_type'] === 'multi_specialty';

        $modules = array_values(array_intersect($data['modules'] ?? Tenant::DEFAULT_MODULES, array_keys(Tenant::MODULES)));

        $dbName = CF_TENANT_DB_PREFIX . str_replace('-', '_', $slug);
        $p = Platform::db();
        $p->beginTransaction();
        try {
            $p->prepare('INSERT INTO tenants (name, slug, db_name, clinic_type, is_multi_specialty, currency, timezone, contact_email, contact_phone)
                         VALUES (?,?,?,?,?,?,?,?,?)')
              ->execute([
                  trim($data['name']), $slug, $dbName, $isMulti ? 'multi_specialty' : $primary, $isMulti ? 1 : 0,
                  $data['currency'] ?? 'NGN', $data['timezone'] ?? 'Africa/Lagos',
                  $data['admin_email'] ?? null, $data['contact_phone'] ?? null,
              ]);
            $tenantId = (int)$p->lastInsertId();
            self::saveSpecialtiesAndModules($tenantId, $specialties, $primary, $modules);
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }

        try {
            Platform::server()->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $t = self::tenantDb($dbName);
            self::runSqlFile($t, __DIR__ . '/../database/tenant/000_base_schema.sql');
            self::migrate($t);
            self::seed($t, $data, $specialties);
        } catch (\Throwable $e) {
            // roll the registry back so a half-built clinic is never reachable
            $p->prepare('DELETE FROM tenant_specialties WHERE tenant_id = ?')->execute([$tenantId]);
            $p->prepare('DELETE FROM tenant_modules WHERE tenant_id = ?')->execute([$tenantId]);
            $p->prepare('DELETE FROM tenants WHERE id = ?')->execute([$tenantId]);
            try { Platform::server()->exec("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable $ignored) {}
            throw $e;
        }

        Platform::audit($tenantId, 'signup', 'tenant_created', ['specialties' => $specialties, 'modules' => $modules]);
        return Tenant::findBySlug($slug);
    }

    /** Adopt an existing clinic database (keeps all its data; only additive migrations run). */
    public static function registerExisting(string $name, string $slug, string $dbName, array $specialties, array $modules): array
    {
        if (!Tenant::validSlug($slug)) throw new \InvalidArgumentException('Invalid slug');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) throw new \InvalidArgumentException('Invalid database name');
        $p = Platform::db();
        $p->prepare('INSERT INTO tenants (name, slug, db_name, clinic_type, is_multi_specialty) VALUES (?,?,?,?,?)')
          ->execute([$name, $slug, $dbName, count($specialties) > 1 ? 'multi_specialty' : $specialties[0], count($specialties) > 1 ? 1 : 0]);
        $tenantId = (int)$p->lastInsertId();
        self::saveSpecialtiesAndModules($tenantId, $specialties, $specialties[0], $modules);
        $t = self::tenantDb($dbName);
        self::migrate($t);
        self::seedFormTemplates($t, $specialties);
        Platform::audit($tenantId, 'cli', 'tenant_registered_existing', ['db' => $dbName]);
        return Tenant::findBySlug($slug);
    }

    public static function saveSpecialtiesAndModules(int $tenantId, array $specialties, string $primary, array $modules): void
    {
        $p = Platform::db();
        $p->prepare('UPDATE tenant_specialties SET is_enabled = 0, is_primary = 0 WHERE tenant_id = ?')->execute([$tenantId]);
        $st = $p->prepare('INSERT INTO tenant_specialties (tenant_id, specialty_code, is_primary, is_enabled) VALUES (?,?,?,1)
                           ON DUPLICATE KEY UPDATE is_enabled = 1, is_primary = VALUES(is_primary)');
        foreach ($specialties as $s) $st->execute([$tenantId, $s, $s === $primary ? 1 : 0]);

        $st = $p->prepare('INSERT INTO tenant_modules (tenant_id, module_code, is_enabled, enabled_at) VALUES (?,?,?,IF(?=1,NOW(),NULL))
                           ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), enabled_at = IF(VALUES(is_enabled)=1, COALESCE(enabled_at, NOW()), enabled_at)');
        foreach (array_keys(Tenant::MODULES) as $m) {
            $on = in_array($m, $modules, true) ? 1 : 0;
            $st->execute([$tenantId, $m, $on, $on]);
        }
        $p->prepare('UPDATE tenants SET is_multi_specialty = ?, clinic_type = ? WHERE id = ?')
          ->execute([count($specialties) > 1 ? 1 : 0, count($specialties) > 1 ? 'multi_specialty' : $primary, $tenantId]);
    }

    public static function tenantDb(string $dbName): PDO
    {
        return new PDO('mysql:host=' . DB_HOST . ';dbname=' . $dbName . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    /** Apply database/tenant/NNN_*.sql (excluding 000 base) not yet recorded in schema_migrations. */
    public static function migrate(PDO $t): array
    {
        $t->exec('CREATE TABLE IF NOT EXISTS schema_migrations (filename VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $done = $t->query('SELECT filename FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $applied = [];
        foreach (glob(__DIR__ . '/../database/tenant/*.sql') as $f) {
            $name = basename($f);
            if (strpos($name, '000_') === 0 || in_array($name, $done, true)) continue;
            self::runSqlFile($t, $f);
            $t->prepare('INSERT INTO schema_migrations (filename) VALUES (?)')->execute([$name]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** Run a ;-separated SQL file one statement at a time. Idempotency errors (dup column/key) are ignored. */
    public static function runSqlFile(PDO $db, string $file): void
    {
        $sql = file_get_contents($file);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        $sql = preg_replace('#/\*!?\d*.*?\*/;?#s', '', $sql);
        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') continue;
            try {
                $db->exec($stmt);
            } catch (\PDOException $e) {
                // 1060 duplicate column, 1061 duplicate key, 1050 table exists
                if (!in_array((int)($e->errorInfo[1] ?? 0), [1060, 1061, 1050], true)) throw $e;
            }
        }
    }

    private static function seed(PDO $t, array $data, array $specialties): void
    {
        $t->prepare("INSERT INTO users (role, name, email, password, is_active, is_system) VALUES ('admin', ?, ?, ?, 1, 0)")
          ->execute([trim($data['admin_name']), strtolower(trim($data['admin_email'])), password_hash($data['admin_password'], PASSWORD_DEFAULT)]);

        $settings = [
            'clinic_name'     => trim($data['name']),
            'currency_symbol' => $data['currency_symbol'] ?? '₦',
            'opening_time'    => '08:00',
            'closing_time'    => '18:00',
            'total_rooms'     => '3',
            'clinic_phone'    => $data['contact_phone'] ?? '',
            'clinic_email'    => $data['admin_email'] ?? '',
        ];
        $st = $t->prepare('INSERT INTO clinic_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($settings as $k => $v) $st->execute([$k, $v]);

        $st = $t->prepare('INSERT INTO services (name, category, price) VALUES (?,?,?)');
        foreach ($specialties as $code) {
            foreach (SpecialtyPacks::get($code)['services'] ?? [] as $svc) {
                $st->execute([$svc['name'], $svc['category'] ?? 'other', $svc['price'] ?? 0]);
            }
        }
        self::seedFormTemplates($t, $specialties);
    }

    public static function seedFormTemplates(PDO $t, array $specialties): void
    {
        $st = $t->prepare("INSERT INTO clinical_form_templates (code, specialty_code, name, version, schema_definition, source)
                           VALUES (?,?,?,?,?,'pack') ON DUPLICATE KEY UPDATE name = VALUES(name), schema_definition = VALUES(schema_definition), is_active = 1");
        foreach ($specialties as $code) {
            foreach (SpecialtyPacks::get($code)['forms'] ?? [] as $form) {
                $st->execute([$form['code'], $code, $form['name'], (int)($form['version'] ?? 1), json_encode($form)]);
            }
        }
    }
}
