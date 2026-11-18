<?php
namespace App;

use PDO;

/**
 * Persists specialty-pack data captured during a consultation.
 * Only forms belonging to the clinic's *enabled* specialties are accepted, and
 * only fields declared in the form schema are stored (no arbitrary JSON).
 */
class SpecialtyFormService
{
    public static function saveVisitData(PDO $conn, int $visitId, int $patientId, int $userId, string $formsJson, string $dentalJson, bool $hadOcular): void
    {
        $specialtyUsed = $hadOcular ? 'ophthalmology' : null;

        // 1. Configurable forms
        $forms = json_decode($formsJson, true);
        if (is_array($forms) && $forms) {
            $allowed = SpecialtyPacks::enabledForms();
            $tpl = $conn->prepare('SELECT id FROM clinical_form_templates WHERE code = ? AND is_active = 1 ORDER BY version DESC LIMIT 1');
            $ins = $conn->prepare('INSERT INTO clinical_form_submissions (patient_id, visit_id, template_id, form_data, created_by) VALUES (?,?,?,?,?)');
            foreach ($forms as $code => $data) {
                if (!isset($allowed[$code]) || !is_array($data)) continue;
                $keys = [];
                foreach ($allowed[$code]['sections'] as $s) foreach ($s['fields'] as $f) $keys[$f['key']] = true;
                $clean = [];
                foreach ($data as $k => $v) {
                    if (isset($keys[$k]) && is_scalar($v) && trim((string)$v) !== '') $clean[$k] = mb_substr(trim((string)$v), 0, 5000);
                }
                if (!$clean) continue;
                $tpl->execute([$code]);
                $templateId = (int)$tpl->fetchColumn();
                if (!$templateId) continue;
                $ins->execute([$patientId, $visitId, $templateId, json_encode($clean, JSON_UNESCAPED_UNICODE), $userId]);
                $specialtyUsed = $specialtyUsed ?? $allowed[$code]['specialty_code'];
            }
        }

        // 2. Dental chart (relational: one row per tooth — supports per-tooth billing & history)
        $teeth = json_decode($dentalJson, true);
        if (is_array($teeth) && $teeth && SpecialtyPacks::featureEnabled('dental_chart')) {
            $pack  = SpecialtyPacks::get('dental');
            $conds = array_column($pack['tooth_conditions'], 'code');
            $procs = array_column($pack['procedures'], 'code');
            $ins = $conn->prepare('INSERT INTO dental_tooth_records (visit_id, patient_id, tooth_number, surface, condition_code, procedure_code, notes, recorded_by) VALUES (?,?,?,?,?,?,?,?)');
            foreach ($teeth as $tooth => $r) {
                if (!preg_match('/^[1-8][1-8]$/', (string)$tooth) || !is_array($r)) continue;
                $cond = in_array($r['condition'] ?? '', $conds, true) ? $r['condition'] : null;
                $proc = in_array($r['procedure'] ?? '', $procs, true) ? $r['procedure'] : null;
                $surf = preg_replace('/[^MODBLIF]/', '', strtoupper((string)($r['surface'] ?? ''))) ?: null;
                $notes = trim((string)($r['notes'] ?? '')) ?: null;
                if (!$cond && !$proc && !$notes) continue;
                $ins->execute([$visitId, $patientId, (string)$tooth, $surf ? substr($surf, 0, 10) : null, $cond, $proc, $notes ? mb_substr($notes, 0, 500) : null, $userId]);
            }
            $specialtyUsed = $specialtyUsed ?? 'dental';
        }

        $specialtyUsed = $specialtyUsed ?? Tenant::primarySpecialty();
        if ($specialtyUsed) {
            try {
                $conn->prepare('UPDATE visits SET specialty_code = ? WHERE id = ?')->execute([$specialtyUsed, $visitId]);
            } catch (\Throwable $e) { /* column missing on un-migrated DB */ }
        }
    }

    /** Specialty data for one visit (used by visit summary / patient timeline). */
    public static function forVisit(PDO $conn, int $visitId): array
    {
        $out = ['forms' => [], 'dental' => []];
        try {
            $st = $conn->prepare('SELECT t.code, t.name, t.schema_definition, s.form_data FROM clinical_form_submissions s JOIN clinical_form_templates t ON t.id = s.template_id WHERE s.visit_id = ?');
            $st->execute([$visitId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $schema = json_decode($r['schema_definition'], true);
                $labels = [];
                foreach ($schema['sections'] ?? [] as $s) foreach ($s['fields'] as $f) $labels[$f['key']] = $f['label'];
                $rows = [];
                foreach (json_decode($r['form_data'], true) ?: [] as $k => $v) $rows[] = ['label' => $labels[$k] ?? $k, 'value' => $v];
                $out['forms'][] = ['code' => $r['code'], 'name' => $r['name'], 'fields' => $rows];
            }
            $st = $conn->prepare('SELECT tooth_number, surface, condition_code, procedure_code, notes FROM dental_tooth_records WHERE visit_id = ? ORDER BY tooth_number');
            $st->execute([$visitId]);
            $out['dental'] = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {}
        return $out;
    }
}
