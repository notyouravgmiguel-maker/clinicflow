<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->query("SELECT p.*, DATE_FORMAT(p.last_visit, '%b %d, %Y') as last_visit_fmt FROM patients p ORDER BY p.last_visit DESC, p.created_at DESC");
$patients = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Admin Patients - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold">Patients</h1>
                    <p class="text-sm text-gray-600">Search and open patient records</p>
                </div>
                <div class="w-80 max-w-full">
                    <input id="search" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Search name, phone or email..." />
                </div>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-4">Name</div>
                    <div class="col-span-3">Phone</div>
                    <div class="col-span-3">Email</div>
                    <div class="col-span-2">Last Visit</div>
                </div>
                <div id="rows" class="divide-y divide-gray-100">
                    <?php foreach($patients as $p): ?>
                        <a href="patient_view.php?id=<?php echo (int)$p['id']; ?>" class="grid grid-cols-12 gap-4 px-6 py-4 items-center hover:bg-gray-50 patient-row">
                            <div class="col-span-4 font-semibold name"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></div>
                            <div class="col-span-3 text-sm text-gray-700 phone"><?php echo htmlspecialchars($p['phone'] ?? ''); ?></div>
                            <div class="col-span-3 text-sm text-gray-700 email"><?php echo htmlspecialchars($p['email'] ?? ''); ?></div>
                            <div class="col-span-2 text-sm text-gray-700"><?php echo htmlspecialchars($p['last_visit_fmt'] ?? ''); ?></div>
                        </a>
                    <?php endforeach; ?>
                    <?php if(empty($patients)): ?>
                        <div class="px-6 py-8 text-center text-gray-500">No patients found.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <script>
            document.getElementById('search').addEventListener('input', (e) => {
                const v = e.target.value.toLowerCase();
                document.querySelectorAll('.patient-row').forEach(r => {
                    const name = r.querySelector('.name').textContent.toLowerCase();
                    const phone = r.querySelector('.phone').textContent.toLowerCase();
                    const email = r.querySelector('.email').textContent.toLowerCase();
                    r.style.display = (name.includes(v) || phone.includes(v) || email.includes(v)) ? 'grid' : 'none';
                });
            });
        </script>
    </main>
</body>
</html>
