<?php
namespace App;

use PDO;

/**
 * Connection to the platform (tenant registry) database.
 * Never put clinical data here — see Tenant / Database for clinic data.
 */
class Platform
{
    private static ?PDO $conn = null;

    public static function db(): PDO
    {
        if (self::$conn === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . CF_PLATFORM_DB . ';charset=utf8mb4';
            self::$conn = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        return self::$conn;
    }

    /** Server-level connection (no database selected) — used only for provisioning. */
    public static function server(): PDO
    {
        return new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    public static function audit(?int $tenantId, string $actor, string $action, array $details = []): void
    {
        try {
            self::db()->prepare(
                'INSERT INTO platform_audit_logs (tenant_id, actor, action, details, ip_address) VALUES (?,?,?,?,?)'
            )->execute([$tenantId, $actor, $action, $details ? json_encode($details) : null, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
        } catch (\Throwable $e) {
            // never break a request because of audit logging
        }
    }
}
