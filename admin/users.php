<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;
$search = trim($_GET['q'] ?? '');

$where = $search ? "WHERE is_system = 0 AND (name LIKE ? OR email LIKE ?)" : "WHERE is_system = 0";
$params = $search ? ["%$search%", "%$search%"] : [];

$total = 0;
try {
    $cs = $conn->prepare("SELECT COUNT(*) FROM users $where");
    $cs->execute($params);
    $total = (int)$cs->fetchColumn();
} catch (\Exception $e) {}

$users = [];
try {
    $stmt = $conn->prepare("SELECT id, role, name, email, is_active, created_at FROM users $where ORDER BY role ASC, name ASC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}

$totalPages = max(1, ceil($total / $perPage));
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Admin Users - ClinicFlow</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=Manrope:wght@600;700&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">Users</h1>
                    <p class="text-sm text-gray-600">Manage doctors, staff and admin accounts</p>
                </div>
                <form method="GET" class="flex gap-2">
                    <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search name or email..." class="px-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-emerald-500 w-64">
                    <button type="submit" class="px-4 py-2 bg-emerald-700 text-white rounded-lg text-sm font-semibold">Search</button>
                    <?php if($search): ?>
                        <a href="users.php" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm font-semibold">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-6">
                <h2 class="font-bold mb-4">Add User</h2>
                <form method="POST" action="../api/admin_actions.php" class="grid grid-cols-1 md:grid-cols-5 gap-3">
                    <input type="hidden" name="action" value="add_user" />
                    <select name="role" class="px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="doctor">doctor</option>
                        <option value="staff">staff</option>
                        <option value="admin">admin</option>
                    </select>
                    <input name="name" placeholder="Name" class="px-3 py-2 border border-gray-300 rounded-lg" required />
                    <input name="email" type="email" placeholder="Email" class="px-3 py-2 border border-gray-300 rounded-lg" required />
                    <input name="phone" placeholder="Phone (for SMS OTP)" class="px-3 py-2 border border-gray-300 rounded-lg" />
                    <input name="password" placeholder="Temp password" class="px-3 py-2 border border-gray-300 rounded-lg" />
                    <label class="flex items-center gap-2 text-sm mt-2">
                        <input type="checkbox" name="is_active" checked /> Active
                    </label>
                    <div class="md:col-span-5 flex justify-end">
                        <button class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold" type="submit">Create</button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-3">Name</div>
                    <div class="col-span-3">Email</div>
                    <div class="col-span-2">Role</div>
                    <div class="col-span-2">Status</div>
                    <div class="col-span-2">Actions</div>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach($users as $u): ?>
                        <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center">
                            <div class="col-span-3 font-semibold"><?php echo htmlspecialchars($u['name']); ?></div>
                            <div class="col-span-3 text-sm text-gray-700"><?php echo htmlspecialchars($u['email']); ?></div>
                            <div class="col-span-2 text-sm text-gray-700"><?php echo htmlspecialchars($u['role']); ?></div>
                            <div class="col-span-2">
                                <span class="text-xs font-semibold px-2 py-1 rounded <?php echo $u['is_active'] ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'; ?>">
                                    <?php echo $u['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </div>
                            <div class="col-span-2 flex gap-2">
                                <form method="POST" action="../api/admin_actions.php">
                                    <input type="hidden" name="action" value="toggle_user" />
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>" />
                                    <button class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm" type="submit">
                                        <?php echo $u['is_active'] ? 'Disable' : 'Enable'; ?>
                                    </button>
                                </form>
                                <button class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm" type="button" onclick="openReset(<?php echo (int)$u['id']; ?>)">Reset PW</button>
                                <?php if((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                <form method="POST" action="../api/admin_actions.php" onsubmit="return confirm('WARNING: Deleting this user will remove them permanently. Are you sure?');">
                                    <input type="hidden" name="action" value="delete_user" />
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>" />
                                    <button class="px-3 py-1.5 rounded-lg border border-red-300 text-red-700 hover:bg-red-50 text-sm" type="submit">Delete</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($users)): ?>
                        <div class="px-6 py-8 text-center text-gray-500">No users found.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pagination -->
            <?php if($totalPages > 1): ?>
            <div class="flex justify-between items-center text-sm">
                <span class="text-gray-600">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
                <div class="flex gap-2">
                    <?php if($page > 1): ?>
                        <a href="?page=<?php echo $page-1; ?>&q=<?php echo urlencode($search); ?>" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">Previous</a>
                    <?php endif; ?>
                    <?php if($page < $totalPages): ?>
                        <a href="?page=<?php echo $page+1; ?>&q=<?php echo urlencode($search); ?>" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">Next</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div id="resetModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-xl shadow-2xl p-6 max-w-sm w-full">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-bold">Reset Password</h3>
                    <button onclick="closeReset()" class="text-gray-500 hover:text-gray-900"><span class="material-symbols-outlined">close</span></button>
                </div>
                <form method="POST" action="../api/admin_actions.php" class="space-y-3">
                    <input type="hidden" name="action" value="reset_password" />
                    <input type="hidden" name="user_id" id="resetUserId" value="" />
                    <input name="password" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="New password" />
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="closeReset()" class="px-4 py-2 border border-gray-300 rounded-lg">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openReset(id) {
                document.getElementById('resetUserId').value = id;
                const m = document.getElementById('resetModal');
                m.classList.remove('hidden');
                m.classList.add('flex');
            }
            function closeReset() {
                const m = document.getElementById('resetModal');
                m.classList.add('hidden');
                m.classList.remove('flex');
            }
        </script>
    </main>
</body>
</html>
