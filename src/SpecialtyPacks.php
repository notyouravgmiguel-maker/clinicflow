<?php
namespace App;

/**
 * Specialty packs = configuration, not code forks.
 *
 * Each pack lives in packs/<code>/pack.json and declares:
 *   - name, icon, description
 *   - features      : built-in UI blocks the pack switches on (e.g. "ocular_exam", "dental_chart")
 *   - forms         : clinical form templates (rendered by partials/specialty_forms.php)
 *   - services      : default price-list entries seeded at onboarding
 *   - default_modules
 *
 * Adding a specialty = adding a folder with a pack.json. No schema change needed
 * unless the pack needs a high-value relational table (like dental_tooth_records).
 */
class SpecialtyPacks
{
    private static ?array $packs = null;

    public static function all(): array
    {
        if (self::$packs !== null) return self::$packs;
        self::$packs = [];
        foreach (glob(__DIR__ . '/../packs/*/pack.json') as $file) {
            $pack = json_decode(file_get_contents($file), true);
            if (!is_array($pack) || empty($pack['code'])) continue;
            self::$packs[$pack['code']] = $pack;
        }
        uasort(self::$packs, fn($a, $b) => ($a['order'] ?? 99) <=> ($b['order'] ?? 99));
        return self::$packs;
    }

    public static function get(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function exists(string $code): bool
    {
        return isset(self::all()[$code]);
    }

    /** Is a built-in feature switched on by any enabled specialty of the current tenant? */
    public static function featureEnabled(string $feature): bool
    {
        foreach (array_keys(Tenant::specialties()) as $code) {
            if (in_array($feature, self::get($code)['features'] ?? [], true)) return true;
        }
        return false;
    }

    /** Forms for the tenant's enabled specialties, keyed by form code. */
    public static function enabledForms(): array
    {
        $out = [];
        foreach (array_keys(Tenant::specialties()) as $code) {
            foreach (self::get($code)['forms'] ?? [] as $form) {
                $form['specialty_code'] = $code;
                $out[$form['code']] = $form;
            }
        }
        return $out;
    }
}
