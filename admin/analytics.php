<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) { header("Location: ../login.php"); exit; }
$db = new Database(); $conn = $db->getConnection();

$stmt=$conn->query("SELECT HOUR(created_at) AS hr,COUNT(*) AS cnt FROM queues WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY hr ORDER BY hr ASC");
$hourlyRaw=$stmt->fetchAll(\PDO::FETCH_ASSOC);
$hourlyData=array_fill(0,24,0);
foreach($hourlyRaw as $r) $hourlyData[(int)$r['hr']]=(int)$r['cnt'];

$billed=$paid=$overdue=0;
try {
    $r = $conn->query("SELECT SUM(total) as billed FROM invoices WHERE DATE(created_at) = CURRENT_DATE()")->fetch(\PDO::FETCH_ASSOC);
    $billed = number_format((float)($r['billed'] ?? 0), 2);

    $p = $conn->query("SELECT SUM(amount) as paid FROM payments WHERE DATE(payment_date) = CURRENT_DATE()")->fetch(\PDO::FETCH_ASSOC);
    $paid = number_format((float)($p['paid'] ?? 0), 2);

    $o = $conn->query("SELECT SUM(total - COALESCE((SELECT SUM(amount) FROM payments p WHERE p.invoice_id = i.id), 0)) as overdue FROM invoices i WHERE status IN ('unpaid', 'partial') AND DATE(created_at) = CURRENT_DATE()")->fetch(\PDO::FETCH_ASSOC);
    $overdue = number_format((float)($o['overdue'] ?? 0), 2);
} catch(\Exception $e) {}

$docPerf=[];
try{
    $stmt=$conn->query("
        SELECT u.id, u.name,
               COUNT(v.id) as total_seen,
               ROUND(AVG(TIMESTAMPDIFF(MINUTE,q.created_at,v.created_at)),1) as avg_mins,
               (SELECT COUNT(*) FROM prescriptions rx WHERE rx.doctor_id = u.id AND rx.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as rx_written,
               (SELECT COUNT(*) FROM lab_orders lo WHERE lo.doctor_id = u.id AND lo.ordered_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as labs_ordered
        FROM visits v 
        JOIN users u ON u.id=v.doctor_id 
        JOIN queues q ON q.patient_id=v.patient_id AND q.doctor_id=v.doctor_id AND DATE(q.created_at)=DATE(v.visit_date) 
        WHERE v.visit_date>=DATE_SUB(NOW(),INTERVAL 30 DAY) 
        GROUP BY v.doctor_id 
        ORDER BY total_seen DESC LIMIT 10
    ");
    $docPerf=$stmt->fetchAll(\PDO::FETCH_ASSOC);
}catch(\Exception $e){}

$weeklyTrend=[];
try{$stmt=$conn->query("SELECT DATE_FORMAT(MIN(created_at),'%b %d') wk,COUNT(*) cnt FROM queues WHERE created_at>=DATE_SUB(NOW(),INTERVAL 8 WEEK) GROUP BY YEARWEEK(created_at) ORDER BY YEARWEEK(created_at) ASC");$weeklyTrend=$stmt->fetchAll(\PDO::FETCH_ASSOC);}catch(\Exception $e){}

// --- New Analytics ---
$ageGroups = ['<18' => 0, '18-35' => 0, '36-50' => 0, '51+' => 0];
try {
    $stmt = $conn->query("SELECT dob FROM patients WHERE dob IS NOT NULL");
    while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
        $age = date_diff(date_create($r['dob']), date_create('today'))->y;
        if ($age < 18) $ageGroups['<18']++;
        elseif ($age <= 35) $ageGroups['18-35']++;
        elseif ($age <= 50) $ageGroups['36-50']++;
        else $ageGroups['51+']++;
    }
} catch (\Exception $e) {}

$payMethods = [];
try {
    $stmt = $conn->query("SELECT payment_method, SUM(amount) as total FROM payments GROUP BY payment_method");
    $payMethods = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
} catch (\Exception $e) {}

$topServices = [];
try {
    $stmt = $conn->query("SELECT description, COUNT(*) as cnt, SUM(total_price) as rev FROM invoice_items GROUP BY description ORDER BY rev DESC LIMIT 5");
    $topServices = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$revTrend = [];
try {
    $stmt = $conn->query("SELECT DATE_FORMAT(payment_date, '%b %Y') as mth, SUM(amount) as rev FROM payments WHERE payment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY YEAR(payment_date), MONTH(payment_date) ORDER BY YEAR(payment_date) ASC, MONTH(payment_date) ASC");
    $revTrend = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$totalDebt = 0;
try {
    $o = $conn->query("SELECT SUM(total - COALESCE((SELECT SUM(amount) FROM payments p WHERE p.invoice_id = i.id), 0)) as debt FROM invoices i WHERE status IN ('unpaid', 'partial')")->fetch(\PDO::FETCH_ASSOC);
    $totalDebt = number_format((float)($o['debt'] ?? 0), 2);
} catch(\Exception $e) {}

$totalRev30 = 0;
try {
    $p = $conn->query("SELECT SUM(amount) as paid FROM payments WHERE payment_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch(\PDO::FETCH_ASSOC);
    $totalRev30 = number_format((float)($p['paid'] ?? 0), 2);
} catch(\Exception $e) {}

$staffPerf = [];
try {
    $stmt = $conn->query("
        SELECT 
            u.name,
            (SELECT COUNT(*) FROM payments p WHERE p.recorded_by = u.id AND p.payment_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as total_payments,
            (SELECT SUM(amount) FROM payments p WHERE p.recorded_by = u.id AND p.payment_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as total_revenue,
            (SELECT COUNT(*) FROM prescriptions rx WHERE rx.dispensed_by = u.id AND rx.status = 'dispensed' AND rx.dispensed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as total_dispensed,
            (SELECT COUNT(*) FROM patient_attachments a WHERE a.uploaded_by = u.id AND a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as total_uploads
        FROM users u
        WHERE u.role = 'staff' AND u.is_active = 1
        ORDER BY total_payments DESC, total_revenue DESC
        LIMIT 10
    ");
    $staffPerf = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$currency='GHS';
try{$r=$conn->query("SELECT setting_value FROM clinic_settings WHERE setting_key='currency_symbol'")->fetch();$currency=$r['setting_value']??'GHS';}catch(\Exception $e){}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/><meta content="width=device-width,initial-scale=1.0" name="viewport"/>
<title>Clinic Analytics — ClinicFlow</title>
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
<script>tailwind.config={theme:{extend:{colors:{"primary":"#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb","surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42","secondary-container":"#6df5e1","error-container":"#ffdad6","error":"#ba1a1a","surface-container-low":"#f2f4f6","surface-container-high":"#e6e8ea","surface-bright":"#ffffff","tertiary-fixed":"#d3e4fe","tertiary":"#505f76","secondary":"#006b5f"},fontFamily:{body:["Inter"],display:["Manrope"]}}}}</script>
<style>.material-symbols-outlined{font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24;}</style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex">
<?php require_once __DIR__.'/../partials/admin_nav.php'; ?>
<div class="flex-1 md:ml-[280px] p-8">
<div class="max-w-[1400px] mx-auto space-y-8">
  <div>
    <h1 class="text-3xl font-display font-bold">Clinic Analytics</h1>
    <p class="text-on-surface-variant mt-1">Last 30 days — <?php echo date('F j, Y'); ?></p>
  </div>

  <!-- Billing KPIs -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex items-center gap-5">
      <div class="w-12 h-12 rounded-full bg-tertiary-fixed flex items-center justify-center text-tertiary shrink-0"><span class="material-symbols-outlined">receipt_long</span></div>
      <div><p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Billed Today</p><p class="text-2xl font-display font-bold mt-0.5"><?php echo $currency.' '.$billed; ?></p></div>
    </div>
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex items-center gap-5">
      <div class="w-12 h-12 rounded-full bg-secondary-container/30 flex items-center justify-center text-primary shrink-0"><span class="material-symbols-outlined">payments</span></div>
      <div><p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Collected Today</p><p class="text-2xl font-display font-bold text-primary mt-0.5"><?php echo $currency.' '.$paid; ?></p></div>
    </div>
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex items-center gap-5">
      <div class="w-12 h-12 rounded-full bg-error-container flex items-center justify-center text-error shrink-0"><span class="material-symbols-outlined">warning</span></div>
      <div><p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Overdue Today</p><p class="text-2xl font-display font-bold text-error mt-0.5"><?php echo $currency.' '.$overdue; ?></p></div>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex items-center gap-5">
      <div class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center text-primary shrink-0"><span class="material-symbols-outlined">account_balance</span></div>
      <div><p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Total Revenue (Last 30 Days)</p><p class="text-2xl font-display font-bold text-primary mt-0.5"><?php echo $currency.' '.$totalRev30; ?></p></div>
    </div>
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex items-center gap-5">
      <div class="w-12 h-12 rounded-full bg-error/10 flex items-center justify-center text-error shrink-0"><span class="material-symbols-outlined">money_off</span></div>
      <div><p class="text-xs text-on-surface-variant uppercase font-bold tracking-wider">Total Outstanding Debt</p><p class="text-2xl font-display font-bold text-error mt-0.5"><?php echo $currency.' '.$totalDebt; ?></p></div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Peak Hours -->
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">schedule</span> Peak Hours (Last 30 Days)
      </h2>
      <div class="relative h-64 w-full">
        <canvas id="peakHoursChart"></canvas>
      </div>
      <p class="text-xs text-on-surface-variant mt-3">Use this to plan staffing. Darker bars = busier periods.</p>
    </div>
    <!-- Weekly Trend -->
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">show_chart</span> Weekly Patient Volume
      </h2>
      <div class="relative h-64 w-full">
        <canvas id="weeklyChart"></canvas>
      </div>
    </div>
    <!-- Demographics -->
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">groups</span> Patient Demographics (Age)
      </h2>
      <div class="relative h-64 w-full">
        <canvas id="demographicsChart"></canvas>
      </div>
    </div>
    <!-- Payment Methods -->
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">credit_card</span> Revenue by Payment Method
      </h2>
      <div class="relative h-64 w-full">
        <canvas id="paymentMethodsChart"></canvas>
      </div>
    </div>
  </div>
  
  <!-- Advanced Billing: Revenue Trend & Top Services -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">trending_up</span> 6-Month Revenue Trend
      </h2>
      <div class="relative h-64 w-full">
        <canvas id="revenueTrendChart"></canvas>
      </div>
    </div>
    <div class="bg-surface border border-surface-variant rounded-xl p-6 shadow-sm flex flex-col">
      <h2 class="text-lg font-display font-bold flex items-center gap-2 mb-4">
        <span class="material-symbols-outlined text-primary">star</span> Top Revenue Services
      </h2>
      <div class="flex-1 overflow-y-auto">
        <?php if(empty($topServices)): ?>
        <p class="text-on-surface-variant text-center mt-10">No billing data yet.</p>
        <?php else: ?>
        <ul class="space-y-4">
          <?php foreach($topServices as $ts): ?>
          <li class="flex justify-between items-center bg-surface-container-low p-3 rounded-lg border border-surface-variant">
            <div>
              <p class="font-bold text-sm text-on-surface"><?php echo htmlspecialchars($ts['description']); ?></p>
              <p class="text-xs text-on-surface-variant"><?php echo $ts['cnt']; ?> times billed</p>
            </div>
            <div class="text-primary font-bold font-display">
              <?php echo $currency.' '.number_format((float)$ts['rev'], 2); ?>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Staff and Doctor Performance -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm self-start">
      <div class="px-6 py-4 border-b border-surface-variant bg-surface-bright">
        <h2 class="text-lg font-display font-bold flex items-center gap-2">
          <span class="material-symbols-outlined text-primary">stethoscope</span> Doctor Performance (Last 30 Days)
        </h2>
      </div>
      <?php if(empty($docPerf)): ?>
      <div class="p-10 text-center text-on-surface-variant">No consultation data yet. Data appears once doctors complete consultations.</div>
      <?php else: ?>
      <div class="overflow-x-auto">
      <table class="w-full text-left">
        <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
          <tr><th class="px-5 py-3">Doctor</th><th class="px-5 py-3 text-center">Patients</th><th class="px-5 py-3 text-center">Avg Mins</th><th class="px-5 py-3 text-center">Rx</th><th class="px-5 py-3 text-center">Labs</th><th class="px-5 py-3">Perf.</th></tr>
        </thead>
        <tbody class="divide-y divide-surface-variant">
        <?php foreach($docPerf as $d):
          $mins=(float)$d['avg_mins'];
          $color=$mins>30?'text-error':($mins>20?'text-yellow-600':'text-primary');
          $bar=min(100,($d['total_seen']/max(1,max(array_column($docPerf,'total_seen'))))*100);
        ?>
        <tr class="hover:bg-secondary-container/5">
          <td class="px-5 py-4 font-semibold text-sm"><?php echo htmlspecialchars($d['name']); ?></td>
          <td class="px-5 py-4 text-center font-bold text-lg"><?php echo $d['total_seen']; ?></td>
          <td class="px-5 py-4 text-center font-bold <?php echo $color; ?>"><?php echo $mins?:'-'; ?></td>
          <td class="px-5 py-4 text-center text-sm font-semibold text-primary bg-primary/5 rounded-lg"><?php echo $d['rx_written']; ?></td>
          <td class="px-5 py-4 text-center text-sm font-semibold text-tertiary bg-tertiary/5 rounded-lg"><?php echo $d['labs_ordered']; ?></td>
          <td class="px-5 py-4 w-1/5">
            <div class="w-full bg-surface-variant rounded-full h-2">
              <div class="bg-primary h-2 rounded-full transition-all" style="width:<?php echo $bar; ?>%"></div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Staff Performance -->
    <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm self-start">
      <div class="px-6 py-4 border-b border-surface-variant bg-surface-bright">
        <h2 class="text-lg font-display font-bold flex items-center gap-2">
          <span class="material-symbols-outlined text-primary">badge</span> Staff Performance (Last 30 Days)
        </h2>
      </div>
      <?php if(empty($staffPerf)): ?>
      <div class="p-10 text-center text-on-surface-variant">No staff activity recorded yet.</div>
      <?php else: ?>
      <div class="overflow-x-auto">
      <table class="w-full text-left">
        <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
          <tr><th class="px-5 py-3">Staff Member</th><th class="px-5 py-3 text-center">Files Up.</th><th class="px-5 py-3 text-center">Payments</th><th class="px-5 py-3 text-center">Rev. Processed</th><th class="px-5 py-3 text-center">Rx Dispensed</th></tr>
        </thead>
        <tbody class="divide-y divide-surface-variant">
        <?php foreach($staffPerf as $s): ?>
        <tr class="hover:bg-secondary-container/5">
          <td class="px-5 py-4 font-semibold text-sm"><?php echo htmlspecialchars($s['name']); ?></td>
          <td class="px-5 py-4 text-center font-bold text-sm text-tertiary bg-tertiary/5 rounded-lg"><?php echo $s['total_uploads']; ?></td>
          <td class="px-5 py-4 text-center font-bold text-lg"><?php echo $s['total_payments']; ?></td>
          <td class="px-5 py-4 text-center font-bold text-primary"><?php echo $currency.' '.number_format((float)$s['total_revenue'], 2); ?></td>
          <td class="px-5 py-4 text-center font-bold text-lg"><?php echo $s['total_dispensed']; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</div>
<script>
const hourlyData=<?php echo json_encode(array_values($hourlyData)); ?>;
const peakMax=Math.max(...hourlyData,1);
const hourLabels=Array.from({length:24},(_,i)=>i===0?'12am':(i<12?i+'am':(i===12?'12pm':(i-12)+'pm')));
new Chart(document.getElementById('peakHoursChart'),{type:'bar',data:{labels:hourLabels,datasets:[{label:'Patients',data:hourlyData,backgroundColor:hourlyData.map(v=>`rgba(0,108,73,${0.15+(v/peakMax)*0.75})`),borderRadius:4}]},options:{responsive:true, maintainAspectRatio: false, plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:'rgba(0,0,0,0.04)'}},x:{grid:{display:false}}}}});

new Chart(document.getElementById('weeklyChart'),{type:'line',data:{labels:<?php echo json_encode(array_column($weeklyTrend,'wk')); ?>,datasets:[{label:'Patients',data:<?php echo json_encode(array_map('intval',array_column($weeklyTrend,'cnt'))); ?>,borderColor:'#006c49',backgroundColor:'rgba(0,108,73,0.08)',fill:true,tension:0.4,pointRadius:5}]},options:{responsive:true, maintainAspectRatio: false, plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}},x:{grid:{display:false}}}}});

// Demographics Chart (Doughnut)
new Chart(document.getElementById('demographicsChart'),{
  type: 'doughnut',
  data: {
    labels: <?php echo json_encode(array_keys($ageGroups)); ?>,
    datasets: [{
      data: <?php echo json_encode(array_values($ageGroups)); ?>,
      backgroundColor: ['#006c49', '#6df5e1', '#505f76', '#e6e8ea'],
      borderWidth: 0
    }]
  },
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right' } } }
});

// Payment Methods Chart (Pie)
new Chart(document.getElementById('paymentMethodsChart'),{
  type: 'pie',
  data: {
    labels: <?php echo json_encode(array_keys($payMethods)); ?>,
    datasets: [{
      data: <?php echo json_encode(array_values($payMethods)); ?>,
      backgroundColor: ['#006c49', '#10b981', '#6df5e1', '#505f76', '#ba1a1a'],
      borderWidth: 0
    }]
  },
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right' } } }
});

// 6-Month Revenue Trend (Bar)
new Chart(document.getElementById('revenueTrendChart'),{
  type: 'bar',
  data: {
    labels: <?php echo json_encode(array_column($revTrend,'mth')); ?>,
    datasets: [{
      label: 'Revenue',
      data: <?php echo json_encode(array_map('floatval', array_column($revTrend,'rev'))); ?>,
      backgroundColor: '#006c49',
      borderRadius: 4
    }]
  },
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.04)' } }, x: { grid: { display: false } } } }
});
</script>
</body>
</html>
