<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'doctor' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$doctorId = $_SESSION['user_id'];

// Fetch Lab Orders for this doctor
$stmt = $conn->prepare("
    SELECT l.*, p.first_name, p.last_name, p.phone, p.dob 
    FROM lab_orders l
    JOIN patients p ON l.patient_id = p.id
    WHERE l.doctor_id = ?
    ORDER BY l.id DESC
");
$stmt->execute([$doctorId]);
$labOrders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Lab Results - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&amp;family=Inter:wght@400;500;600&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex antialiased">

    <?php require_once __DIR__ . '/../partials/doctor_nav.php'; ?>

    <!-- Main Content Area -->
    <main class="flex-1 flex flex-col md:ml-[280px] min-h-screen overflow-hidden bg-gray-50 relative">
        <div class="px-8 py-6 flex justify-between items-center bg-white border-b border-gray-200 shrink-0 shadow-sm">
            <div>
                <h1 class="font-display text-2xl font-bold text-gray-900">Lab Results</h1>
                <p class="text-sm text-gray-600 mt-1">Review pending and completed lab tests for your patients.</p>
            </div>
            <div class="relative w-72">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-[20px]">search</span>
                <input id="searchInput" class="w-full pl-10 pr-4 py-2 rounded-lg border border-gray-300 bg-gray-50 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition-all text-sm outline-none" placeholder="Search patient or test name..." type="text"/>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-8">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 uppercase text-xs tracking-wider font-semibold">
                        <tr>
                            <th class="px-6 py-4">Date Ordered</th>
                            <th class="px-6 py-4">Patient</th>
                            <th class="px-6 py-4">Test Name</th>
                            <th class="px-6 py-4">Status</th>
                            <th class="px-6 py-4">Result Notes</th>
                            <th class="px-6 py-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100" id="labTableBody">
                        <?php foreach($labOrders as $lo): ?>
                            <?php 
                                $status = strtolower($lo['status'] ?? 'pending');
                                $isPending = in_array($status, ['pending']);
                                $badgeClass = $isPending ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800';
                                $displayDate = date('M j, Y h:i A', strtotime($lo['created_at'] ?? $lo['ordered_at'] ?? 'now'));
                            ?>
                            <tr class="hover:bg-gray-50 transition-colors lab-row">
                                <td class="px-6 py-4 whitespace-nowrap text-gray-600 text-xs"><?php echo $displayDate; ?></td>
                                <td class="px-6 py-4">
                                    <p class="font-bold text-gray-900 search-name"><?php echo htmlspecialchars($lo['first_name'] . ' ' . $lo['last_name']); ?></p>
                                    <p class="text-xs text-gray-500">DOB: <?php echo htmlspecialchars($lo['dob'] ?? 'N/A'); ?></p>
                                </td>
                                <td class="px-6 py-4 font-semibold text-gray-800 search-test"><?php echo htmlspecialchars($lo['test_name']); ?></td>
                                <td class="px-6 py-4">
                                    <span class="px-2.5 py-1 rounded font-bold text-[10px] uppercase tracking-wider <?php echo $badgeClass; ?>">
                                        <?php echo $isPending ? 'Pending' : 'Resulted'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-gray-600 text-xs max-w-xs truncate" title="<?php echo htmlspecialchars($lo['result_notes'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($lo['result_notes'] ?? '—'); ?>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <a href="patients.php?patient_id=<?php echo $lo['patient_id']; ?>" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded font-semibold text-xs transition-colors">
                                        <span class="material-symbols-outlined text-[14px]">folder_shared</span> View Chart
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($labOrders)): ?>
                            <tr><td colspan="6" class="px-6 py-8 text-center text-gray-500">No lab results found for your patients.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
        document.getElementById('searchInput').addEventListener('keyup', function(e) {
            const filter = e.target.value.toLowerCase();
            document.querySelectorAll('.lab-row').forEach(row => {
                const text = row.querySelector('.search-name').textContent.toLowerCase() + ' ' + row.querySelector('.search-test').textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });
    </script>
</body>
</html>