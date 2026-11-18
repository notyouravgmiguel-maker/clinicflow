<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) { header("Location: ../login.php"); exit; }
$db = new Database(); $conn = $db->getConnection();

$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 50;
$offset   = ($page - 1) * $perPage;
$search   = trim($_GET['q'] ?? '');

$where = $search ? "WHERE u.name LIKE ? OR al.action LIKE ? OR al.target_type LIKE ?" : "";
$params = $search ? ["%$search%", "%$search%", "%$search%"] : [];

$total = 0;
try {
    $countSql = "SELECT COUNT(*) FROM audit_logs al JOIN users u ON u.id = al.user_id $where";
    $cs = $conn->prepare($countSql); $cs->execute($params); $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}

$logs = [];
try {
    $sql = "SELECT al.id, al.action, al.target_type, al.target_id, al.details, al.ip_address, al.created_at, u.name, u.role
            FROM audit_logs al JOIN users u ON u.id = al.user_id
            $where ORDER BY al.created_at DESC LIMIT $perPage OFFSET $offset";
    $stmt = $conn->prepare($sql); $stmt->execute($params);
    $logs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$totalPages = max(1, ceil($total / $perPage));

function actionColor(string $action): string {
    if (str_contains($action,'dispense'))     return 'bg-secondary-container/30 text-secondary';
    if (str_contains($action,'complete'))     return 'bg-primary/10 text-primary';
    if (str_contains($action,'view'))         return 'bg-surface-container-high text-on-surface-variant';
    if (str_contains($action,'start'))        return 'bg-tertiary-fixed/40 text-tertiary';
    if (str_contains($action,'upload'))       return 'bg-tertiary-fixed/40 text-tertiary';
    if (str_contains($action,'order'))        return 'bg-tertiary-fixed/60 text-tertiary';
    return 'bg-surface-variant text-on-surface-variant';
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/><meta content="width=device-width,initial-scale=1.0" name="viewport"/>
<title>Audit Logs — ClinicFlow Admin</title>
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
<script>tailwind.config={theme:{extend:{colors:{"primary":"#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb","surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42","secondary-container":"#6df5e1","secondary":"#006b5f","surface-container-low":"#f2f4f6","surface-container-high":"#e6e8ea","surface-bright":"#ffffff","tertiary-fixed":"#d3e4fe","tertiary":"#505f76"},fontFamily:{body:["Inter"],display:["Manrope"]}}}}</script>
<style>.material-symbols-outlined{font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24;}</style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex">
<?php require_once __DIR__.'/../partials/admin_nav.php'; ?>
<div class="flex-1 md:ml-[280px] p-8">
<div class="max-w-[1400px] mx-auto space-y-6">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div>
      <h1 class="text-3xl font-display font-bold">Audit Log</h1>
      <p class="text-on-surface-variant mt-1"><?php echo number_format($total); ?> total events recorded</p>
    </div>
    <form method="GET" class="flex gap-2">
      <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>"
             placeholder="Search by user, action…"
             class="px-4 py-2 border border-surface-variant rounded-lg text-sm bg-surface focus:outline-none focus:border-primary w-64">
      <button class="px-4 py-2 bg-primary text-on-primary rounded-lg text-sm font-semibold hover:bg-primary/90">Search</button>
      <?php if($search): ?>
      <a href="audit_logs.php" class="px-4 py-2 bg-surface-variant text-on-surface-variant rounded-lg text-sm font-semibold">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="bg-surface border border-surface-variant rounded-xl overflow-hidden shadow-sm">
    <div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
      <thead class="bg-surface-container-low text-xs text-on-surface-variant uppercase font-bold border-b border-surface-variant">
        <tr>
          <th class="px-5 py-3">Time</th>
          <th class="px-5 py-3">User</th>
          <th class="px-5 py-3">Role</th>
          <th class="px-5 py-3">Action</th>
          <th class="px-5 py-3">Target</th>
          <th class="px-5 py-3">Details</th>
          <th class="px-5 py-3">IP</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-surface-variant">
      <?php if(empty($logs)): ?>
        <tr><td colspan="6" class="px-5 py-10 text-center text-on-surface-variant">
          <?php echo $search ? 'No results for your search.' : 'No audit events recorded yet. Events will appear here as users interact with the system.'; ?>
        </td></tr>
      <?php else: ?>
      <?php foreach($logs as $log): ?>
      <tr class="hover:bg-secondary-container/5 transition-colors">
        <td class="px-5 py-3 text-xs text-on-surface-variant whitespace-nowrap"><?php echo date('M j, H:i:s', strtotime($log['created_at'])); ?></td>
        <td class="px-5 py-3 font-semibold"><?php echo htmlspecialchars($log['name']); ?></td>
        <td class="px-5 py-3"><span class="text-xs px-2 py-0.5 rounded bg-surface-variant font-medium capitalize"><?php echo $log['role']; ?></span></td>
        <td class="px-5 py-3">
          <span class="px-2 py-1 rounded text-xs font-semibold <?php echo actionColor($log['action']); ?>">
            <?php echo str_replace('_',' ', $log['action']); ?>
          </span>
        </td>
        <td class="px-5 py-3 text-on-surface-variant"><?php echo htmlspecialchars($log['target_type']); ?> #<?php echo $log['target_id']; ?></td>
        <td class="px-5 py-3 text-xs text-on-surface-variant max-w-xs truncate" title="<?php echo htmlspecialchars($log['details'] ?? ''); ?>">
          <?php 
            if (!empty($log['details'])) {
              $d = json_decode($log['details'], true);
              if ($d && is_array($d)) {
                $out = [];
                foreach($d as $k=>$v) $out[] = is_scalar($v) ? "$k: $v" : "$k: ".json_encode($v);
                echo htmlspecialchars(implode(', ', $out));
              } else {
                echo htmlspecialchars($log['details']);
              }
            } else {
              echo '—';
            }
          ?>
        </td>
        <td class="px-5 py-3 text-xs text-on-surface-variant"><?php echo htmlspecialchars($log['ip_address'] ?? '—'); ?></td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <!-- Pagination -->
  <?php if($totalPages > 1): ?>
  <div class="flex items-center justify-between text-sm">
    <p class="text-on-surface-variant">Page <?php echo $page; ?> of <?php echo $totalPages; ?></p>
    <div class="flex gap-2">
      <?php if($page>1): ?><a href="?page=<?php echo $page-1; ?>&q=<?php echo urlencode($search); ?>" class="px-4 py-2 bg-surface border border-surface-variant rounded-lg hover:bg-surface-variant font-semibold">← Prev</a><?php endif; ?>
      <?php if($page<$totalPages): ?><a href="?page=<?php echo $page+1; ?>&q=<?php echo urlencode($search); ?>" class="px-4 py-2 bg-primary text-on-primary rounded-lg hover:bg-primary/90 font-semibold">Next →</a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
</div>
</body>
</html>
