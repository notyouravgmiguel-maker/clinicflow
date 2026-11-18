<?php
namespace App;

/**
 * The clinic (tenant) the current request runs as.
 *
 * Isolation model: database-per-tenant. Once resolved, every App\Database
 * connection points at the tenant's own database, so a query can never read
 * another clinic's rows, regardless of how it is written.
 *
 * Resolution order:
 *   1. Logged-in session  ($_SESSION['tenant_slug']) — cannot be overridden by request params
 *   2. CLI flag           (--tenant=<slug>)
 *   3. Request param      (?clinic=<slug>) — kiosk / public pages; remembered in a cookie
 *   4. Cookie             (cf_clinic)
 *   5. CF_DEFAULT_TENANT  (single-clinic installs)
 */
class Tenant
{
    private static ?array $current = null;
    private static ?array $specialties = null;
    private static ?array $modules = null;

    /** Modules every new clinic gets unless switched off. */
    public const DEFAULT_MODULES = ['billing', 'pharmacy', 'lab'];

    /** All modules the platform knows about (code => label). */
    public const MODULES = [
        'billing'      => 'Billing & Payments',
        'pharmacy'     => 'Pharmacy & Dispensing',
        'lab'          => 'Laboratory & Diagnostics',
        'inventory'    => 'Inventory & Procurement',
        'insurance'    => 'Insurance & HMO Claims',
        'portal'       => 'Patient Portal',
        'telemedicine' => 'Telemedicine',
        'marketing'    => 'Campaigns & Engagement',
    ];

    public static function validSlug(string $slug): bool
    {
        return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $slug);
    }

    public static function resolve(): ?array
    {
        if (self::$current !== null) return self::$current;

        $slug = null;
        $fromRequest = false;
        if (!empty($_SESSION['tenant_slug'])) {
            $slug = $_SESSION['tenant_slug'];
        } elseif (PHP_SAPI === 'cli') {
            foreach ($GLOBALS['argv'] ?? [] as $a) {
                if (strpos($a, '--tenant=') === 0) $slug = substr($a, 9);
            }
        } elseif (!empty($_REQUEST['clinic'])) {
            $slug = strtolower(trim((string)$_REQUEST['clinic']));
            $fromRequest = true;
        } elseif (!empty($_COOKIE['cf_clinic'])) {
            $slug = $_COOKIE['cf_clinic'];
        }
        if (!$slug && defined('CF_DEFAULT_TENANT') && CF_DEFAULT_TENANT !== '') {
            $slug = CF_DEFAULT_TENANT;
        }
        if (!$slug || !self::validSlug($slug)) return null;

        $t = self::findBySlug($slug);
        if (!$t || $t['status'] !== 'active') {
            if (!empty($_SESSION['tenant_slug'])) session_unset();
            return null;
        }
        if ($fromRequest && PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie('cf_clinic', $slug, ['expires' => time() + 86400 * 180, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        }
        if (!empty($t['timezone'])) @date_default_timezone_set($t['timezone']);
        return self::$current = $t;
    }

    public static function findBySlug(string $slug): ?array
    {
        $st = Platform::db()->prepare('SELECT * FROM tenants WHERE slug = ?');
        $st->execute([$slug]);
        return $st->fetch() ?: null;
    }

    public static function current(): ?array { return self::$current; }
    public static function id(): ?int        { return self::$current ? (int)self::$current['id'] : null; }
    public static function slug(): ?string   { return self::$current['slug'] ?? null; }

    /** Bind the logged-in user to this tenant (call right after password check). */
    public static function bindSession(array $tenant): void
    {
        session_regenerate_id(true);
        $_SESSION['tenant_slug'] = $tenant['slug'];
        $_SESSION['tenant_id']   = (int)$tenant['id'];
        self::$current = $tenant;
    }

    /** @return array<string,array> specialty_code => row (enabled only) */
    public static function specialties(): array
    {
        if (self::$specialties !== null) return self::$specialties;
        self::$specialties = [];
        if (!self::$current) return self::$specialties;
        $st = Platform::db()->prepare('SELECT * FROM tenant_specialties WHERE tenant_id = ? AND is_enabled = 1 ORDER BY is_primary DESC, id');
        $st->execute([self::id()]);
        foreach ($st->fetchAll() as $r) self::$specialties[$r['specialty_code']] = $r;
        return self::$specialties;
    }

    public static function hasSpecialty(string $code): bool
    {
        return isset(self::specialties()[$code]);
    }

    public static function primarySpecialty(): ?string
    {
        foreach (self::specialties() as $code => $r) if ($r['is_primary']) return $code;
        return array_key_first(self::specialties());
    }

    /** @return array<string,bool> module_code => enabled */
    public static function modules(): array
    {
        if (self::$modules !== null) return self::$modules;
        self::$modules = [];
        if (!self::$current) return self::$modules;
        $st = Platform::db()->prepare('SELECT module_code, is_enabled FROM tenant_modules WHERE tenant_id = ?');
        $st->execute([self::id()]);
        foreach ($st->fetchAll() as $r) self::$modules[$r['module_code']] = (bool)$r['is_enabled'];
        return self::$modules;
    }

    public static function hasModule(string $code): bool
    {
        return !empty(self::modules()[$code]);
    }

    /** Stop the request if a module is off for this clinic (server-side guard, not just hidden menus). */
    public static function requireModule(string $code): void
    {
        if (!self::hasModule($code)) {
            http_response_code(403);
            $isJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'json') !== false || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false;
            if ($isJson) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => "The {$code} module is not enabled for this clinic."]);
            } else {
                echo "<p style='font-family:sans-serif;padding:2rem'>The <b>" . htmlspecialchars($code) . "</b> module is not enabled for this clinic. An administrator can enable it under Settings → Specialties &amp; Modules.</p>";
            }
            exit;
        }
    }

    /** Clear cached specialty/module lists (after settings change). */
    public static function refresh(): void
    {
        self::$specialties = null;
        self::$modules = null;
    }
}
