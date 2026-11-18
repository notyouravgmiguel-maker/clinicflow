<?php
/**
 * Specialty-pack clinical blocks inside the doctor's consultation form.
 * Expects: $conn, $activePatient, $hasDental, $specialtyForms (from doctor/dashboard.php)
 *
 * - Every pack form (packs/<code>/pack.json → forms[]) renders as its own tab.
 *   Fields tagged with "soap" can be copied into the SOAP notes in one click.
 * - The dental pack adds an interactive FDI tooth chart; prior findings are
 *   shown so the dentist sees the patient's existing chart.
 * Data is collected by collectSpecialtyData() and saved by api/doctor_actions.php.
 */
use App\SpecialtyPacks;

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$fieldCls = 'w-full px-4 py-2.5 bg-surface-container-low border border-surface-variant rounded-lg focus:outline-none focus:border-primary focus:bg-surface transition-all text-base';

$priorTeeth = [];
if ($hasDental) {
    try {
        $st = $conn->prepare("SELECT d.tooth_number, d.condition_code, d.procedure_code, d.surface, d.notes, DATE_FORMAT(d.recorded_at, '%d %b %Y') AS dt
                              FROM dental_tooth_records d
                              JOIN (SELECT tooth_number, MAX(id) AS id FROM dental_tooth_records WHERE patient_id = ? GROUP BY tooth_number) last ON last.id = d.id");
        $st->execute([(int)$activePatient['patient_id']]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) $priorTeeth[$r['tooth_number']] = $r;
    } catch (\Throwable $ex) { $priorTeeth = []; }
}
$dentalPack = $hasDental ? SpecialtyPacks::get('dental') : null;
?>

<?php if ($hasDental): ?>
<div id="tab-content-dental" class="hidden mb-6 bg-surface p-6 rounded-xl border border-surface-variant shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined text-primary text-[24px]">dentistry</span> Dental Chart <span class="text-sm font-normal text-on-surface-variant">(FDI numbering)</span>
        </h3>
        <label class="text-sm flex items-center gap-2"><input type="checkbox" id="dc-primary-toggle" class="rounded text-primary"> Show primary (baby) teeth</label>
    </div>

    <div class="overflow-x-auto">
        <div id="dc-chart" class="min-w-[640px] space-y-1 select-none"></div>
    </div>

    <div class="flex flex-wrap gap-3 mt-4 text-xs">
        <?php foreach ($dentalPack['tooth_conditions'] as $c): ?>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm inline-block" style="background:<?php echo $e($c['color']); ?>"></span><?php echo $e($c['label']); ?></span>
        <?php endforeach; ?>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm inline-block border-2 border-dashed border-gray-400"></span>Recorded at an earlier visit</span>
    </div>

    <div id="dc-editor" class="hidden mt-5 rounded-xl border-2 border-primary/40 bg-primary/5 p-4">
        <div class="flex items-center justify-between mb-3">
            <p class="font-bold">Tooth <span id="dc-ed-num" class="font-mono"></span></p>
            <p id="dc-ed-prior" class="text-xs text-on-surface-variant"></p>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
            <label class="block text-sm font-semibold">Condition
                <select id="dc-ed-cond" class="<?php echo $fieldCls; ?> mt-1"><option value="">— none —</option>
                    <?php foreach ($dentalPack['tooth_conditions'] as $c): ?><option value="<?php echo $e($c['code']); ?>"><?php echo $e($c['label']); ?></option><?php endforeach; ?>
                </select></label>
            <label class="block text-sm font-semibold">Procedure (this visit / planned)
                <select id="dc-ed-proc" class="<?php echo $fieldCls; ?> mt-1"><option value="">— none —</option>
                    <?php foreach ($dentalPack['procedures'] as $p): ?><option value="<?php echo $e($p['code']); ?>"><?php echo $e($p['label']); ?></option><?php endforeach; ?>
                </select></label>
            <label class="block text-sm font-semibold">Surfaces
                <input id="dc-ed-surf" maxlength="10" class="<?php echo $fieldCls; ?> mt-1 uppercase" placeholder="e.g. MO, DOB"></label>
            <label class="block text-sm font-semibold">Notes
                <input id="dc-ed-notes" maxlength="500" class="<?php echo $fieldCls; ?> mt-1"></label>
        </div>
        <div class="flex gap-2 mt-3">
            <button type="button" onclick="dcSave()" class="bg-primary text-on-primary px-4 py-2 rounded-lg font-semibold">Save tooth</button>
            <button type="button" onclick="dcClear()" class="px-4 py-2 rounded-lg border border-surface-variant">Clear</button>
            <button type="button" onclick="document.getElementById('dc-editor').classList.add('hidden')" class="px-4 py-2 rounded-lg text-on-surface-variant ml-auto">Close</button>
        </div>
    </div>

    <div class="mt-5">
        <div class="flex items-center justify-between mb-2">
            <p class="font-semibold text-sm">Recorded this visit</p>
            <button type="button" onclick="dcToSoap()" class="text-sm bg-primary text-on-primary px-3 py-1.5 rounded-lg font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">auto_awesome</span>Add to SOAP</button>
        </div>
        <ul id="dc-list" class="text-sm space-y-1 text-on-surface-variant"><li>No teeth charted yet. Click a tooth above.</li></ul>
    </div>
</div>
<?php endif; ?>

<?php foreach ($specialtyForms as $code => $form): ?>
<div id="tab-content-sf-<?php echo $e($code); ?>" class="hidden mb-6 bg-surface p-6 rounded-xl border border-surface-variant shadow-sm space-y-6" data-sf-form="<?php echo $e($code); ?>">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined text-primary text-[24px]">assignment</span><?php echo $e($form['name']); ?>
        </h3>
        <button type="button" onclick="sfToSoap('<?php echo $e($code); ?>')" class="bg-primary text-on-primary px-4 py-2 rounded-lg font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[20px]">auto_awesome</span>Add to SOAP</button>
    </div>
    <?php foreach ($form['sections'] as $section): ?>
    <fieldset class="space-y-3">
        <legend class="text-sm font-bold uppercase tracking-wider text-on-surface-variant mb-2"><?php echo $e($section['title']); ?></legend>
        <div class="grid md:grid-cols-2 gap-4">
        <?php foreach ($section['fields'] as $f):
            $id = 'sf-' . $code . '-' . $f['key'];
            $attrs = 'id="' . $e($id) . '" data-sf-key="' . $e($f['key']) . '" data-sf-label="' . $e($f['label']) . '"' . (!empty($f['soap']) ? ' data-sf-soap="' . $e($f['soap']) . '"' : '');
            $wide = $f['type'] === 'textarea' ? 'md:col-span-2' : '';
        ?>
            <div class="<?php echo $wide; ?>">
            <?php if ($f['type'] === 'checkbox'): ?>
                <label class="flex items-center gap-2 text-base"><input type="checkbox" <?php echo $attrs; ?> class="rounded text-primary"> <?php echo $e($f['label']); ?></label>
            <?php else: ?>
                <label for="<?php echo $e($id); ?>" class="consult-label block mb-2"><?php echo $e($f['label']); ?></label>
                <?php if ($f['type'] === 'textarea'): ?>
                    <textarea <?php echo $attrs; ?> rows="3" class="<?php echo $fieldCls; ?>"></textarea>
                <?php elseif ($f['type'] === 'select'): ?>
                    <select <?php echo $attrs; ?> class="<?php echo $fieldCls; ?>"><option value="">—</option>
                        <?php foreach ($f['options'] as $o): ?><option><?php echo $e($o); ?></option><?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="<?php echo $f['type'] === 'number' ? 'number' : 'text'; ?>" step="any" <?php echo isset($f['min']) ? 'min="' . (float)$f['min'] . '"' : ''; ?> <?php echo isset($f['max']) ? 'max="' . (float)$f['max'] . '"' : ''; ?> <?php echo $attrs; ?> class="<?php echo $fieldCls; ?>">
                <?php endif; ?>
            <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    </fieldset>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>

<script>
(function () {
    // ── Generic specialty forms ─────────────────────────────────────────────
    function fieldValue(el) {
        if (el.type === 'checkbox') return el.checked ? 'Yes' : '';
        return (el.value || '').trim();
    }
    window.sfToSoap = function (code) {
        const box = document.querySelector('[data-sf-form="' + code + '"]');
        if (!box) return;
        const buckets = { subjective: [], objective: [], assessment: [], plan: [] };
        box.querySelectorAll('[data-sf-soap]').forEach(el => {
            const v = fieldValue(el);
            if (v) buckets[el.dataset.sfSoap].push(el.dataset.sfLabel + ': ' + v);
        });
        Object.keys(buckets).forEach(k => {
            const ta = document.getElementById('soap-' + k);
            if (ta && buckets[k].length) ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + buckets[k].join('\n');
        });
        if (typeof switchTab === 'function') switchTab('soap');
    };

    // ── Dental chart ────────────────────────────────────────────────────────
    const chartEl = document.getElementById('dc-chart');
    const prior = <?php echo json_encode($priorTeeth, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    const conditions = <?php echo json_encode($dentalPack ? array_column($dentalPack['tooth_conditions'], null, 'code') : new stdClass(), JSON_HEX_TAG); ?>;
    const procedures = <?php echo json_encode($dentalPack ? array_column($dentalPack['procedures'], 'label', 'code') : new stdClass(), JSON_HEX_TAG); ?>;
    const chart = {};   // tooth -> {condition, procedure, surface, notes}
    let current = null;

    const rows = {
        permanent: [[18,17,16,15,14,13,12,11], [21,22,23,24,25,26,27,28], [48,47,46,45,44,43,42,41], [31,32,33,34,35,36,37,38]],
        primary:   [[55,54,53,52,51], [61,62,63,64,65], [85,84,83,82,81], [71,72,73,74,75]]
    };

    function toothBtn(n) {
        const rec = chart[n] || null, old = prior[n] || null;
        const cond = rec ? rec.condition : (old ? old.condition_code : '');
        const color = cond && conditions[cond] ? conditions[cond].color : '';
        const style = color ? `background:${color};color:#fff;border-color:${color}` : '';
        const dashed = !rec && old ? 'border-dashed' : '';
        return `<button type="button" data-tooth="${n}" style="${style}" class="dc-tooth w-11 h-12 rounded-md border-2 border-gray-300 ${dashed} text-xs font-mono font-bold hover:ring-2 hover:ring-primary flex flex-col items-center justify-center ${rec ? 'ring-2 ring-offset-1 ring-primary' : ''}">${n}${rec && rec.procedure ? '<span class=\'material-symbols-outlined text-[14px]\'>build</span>' : ''}</button>`;
    }
    function renderRow(left, right) {
        return `<div class="flex justify-center gap-1"><div class="flex gap-1 pr-2 border-r-2 border-gray-400">${left.map(toothBtn).join('')}</div><div class="flex gap-1 pl-2">${right.map(toothBtn).join('')}</div></div>`;
    }
    function render() {
        if (!chartEl) return;
        const showPrimary = document.getElementById('dc-primary-toggle').checked;
        let html = '<p class="text-center text-xs text-on-surface-variant">Upper (patient right ← → left)</p>';
        if (showPrimary) html += renderRow(rows.primary[0], rows.primary[1]);
        html += renderRow(rows.permanent[0], rows.permanent[1]);
        html += '<div class="border-t-2 border-gray-400 my-2 mx-8"></div>';
        html += renderRow(rows.permanent[2], rows.permanent[3]);
        if (showPrimary) html += renderRow(rows.primary[2], rows.primary[3]);
        html += '<p class="text-center text-xs text-on-surface-variant">Lower</p>';
        chartEl.innerHTML = html;
        chartEl.querySelectorAll('.dc-tooth').forEach(b => b.addEventListener('click', () => openTooth(b.dataset.tooth)));
        renderList();
    }
    function openTooth(n) {
        current = n;
        const rec = chart[n] || {};
        document.getElementById('dc-ed-num').textContent = n;
        document.getElementById('dc-ed-cond').value = rec.condition || (prior[n] ? prior[n].condition_code || '' : '');
        document.getElementById('dc-ed-proc').value = rec.procedure || '';
        document.getElementById('dc-ed-surf').value = rec.surface || '';
        document.getElementById('dc-ed-notes').value = rec.notes || '';
        const p = prior[n];
        document.getElementById('dc-ed-prior').textContent = p ? `Last recorded ${p.dt}: ${(conditions[p.condition_code] || {}).label || p.condition_code || '—'}${p.procedure_code ? ' · ' + (procedures[p.procedure_code] || p.procedure_code) : ''}` : 'No earlier record';
        document.getElementById('dc-editor').classList.remove('hidden');
    }
    window.dcSave = function () {
        if (!current) return;
        const rec = {
            condition: document.getElementById('dc-ed-cond').value,
            procedure: document.getElementById('dc-ed-proc').value,
            surface: document.getElementById('dc-ed-surf').value.trim().toUpperCase(),
            notes: document.getElementById('dc-ed-notes').value.trim()
        };
        if (rec.condition || rec.procedure || rec.notes) chart[current] = rec; else delete chart[current];
        document.getElementById('dc-editor').classList.add('hidden');
        render();
    };
    window.dcClear = function () { if (current) delete chart[current]; document.getElementById('dc-editor').classList.add('hidden'); render(); };
    function describe(n, r) {
        return `Tooth ${n}${r.surface ? ' (' + r.surface + ')' : ''}: ` +
            [r.condition ? (conditions[r.condition] || {}).label || r.condition : '', r.procedure ? '→ ' + (procedures[r.procedure] || r.procedure) : '', r.notes].filter(Boolean).join(' ');
    }
    function renderList() {
        const ul = document.getElementById('dc-list');
        const keys = Object.keys(chart).sort();
        ul.innerHTML = keys.length ? keys.map(n => `<li class="text-on-surface">• ${describe(n, chart[n]).replace(/</g, '&lt;')}</li>`).join('') : '<li>No teeth charted yet. Click a tooth above.</li>';
    }
    window.dcToSoap = function () {
        const keys = Object.keys(chart).sort();
        if (!keys.length) return;
        const obj = document.getElementById('soap-objective'), plan = document.getElementById('soap-plan');
        const findings = keys.filter(n => chart[n].condition).map(n => describe(n, { ...chart[n], procedure: '' }));
        const procs = keys.filter(n => chart[n].procedure).map(n => `Tooth ${n}: ${procedures[chart[n].procedure] || chart[n].procedure}`);
        if (findings.length && obj) obj.value = (obj.value.trim() ? obj.value.trim() + '\n' : '') + 'Dental chart:\n' + findings.join('\n');
        if (procs.length && plan) plan.value = (plan.value.trim() ? plan.value.trim() + '\n' : '') + 'Dental procedures:\n' + procs.join('\n');
        if (typeof switchTab === 'function') switchTab('soap');
    };
    if (chartEl) {
        document.getElementById('dc-primary-toggle').addEventListener('change', render);
        render();
    }

    // ── Collected on submit by handleConsultationSubmit() ────────────────────
    window.collectSpecialtyData = function () {
        const forms = {};
        document.querySelectorAll('[data-sf-form]').forEach(box => {
            const data = {};
            box.querySelectorAll('[data-sf-key]').forEach(el => { const v = fieldValue(el); if (v) data[el.dataset.sfKey] = v; });
            if (Object.keys(data).length) forms[box.dataset.sfForm] = data;
        });
        return { forms, dental: chart };
    };
})();
</script>
