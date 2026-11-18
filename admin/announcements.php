<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$announcements = [];
try {
    $announcements = $conn->query("SELECT id, title, body, is_active, created_at FROM announcements ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $announcements = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Announcements - Admin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold">Announcements</h1>
                <p class="text-sm text-gray-600">Create and manage announcements shown on Staff dashboard</p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-6">
                <h2 class="font-bold mb-4">Create Announcement</h2>
                <form method="POST" action="../api/admin_announcements.php" class="space-y-3">
                    <input type="hidden" name="action" value="create" />
                    <input name="title" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="Title" required />
                    <textarea name="body" class="w-full px-3 py-2 border border-gray-300 rounded-lg" rows="3" placeholder="Message" required></textarea>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" checked /> Active</label>
                    <div class="flex justify-end">
                        <button class="px-4 py-2 bg-emerald-700 text-white rounded-lg font-semibold" type="submit">Publish</button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-4">Title</div>
                    <div class="col-span-5">Body</div>
                    <div class="col-span-1">Active</div>
                    <div class="col-span-2">Actions</div>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach($announcements as $a): ?>
                        <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center">
                            <div class="col-span-4 font-semibold"><?php echo htmlspecialchars($a['title']); ?></div>
                            <div class="col-span-5 text-sm text-gray-700 truncate"><?php echo htmlspecialchars($a['body']); ?></div>
                            <div class="col-span-1">
                                <span class="text-xs font-semibold px-2 py-1 rounded <?php echo $a['is_active'] ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'; ?>"><?php echo $a['is_active'] ? 'Yes' : 'No'; ?></span>
                            </div>
                            <div class="col-span-2 flex gap-2">
                                <form method="POST" action="../api/admin_announcements.php">
                                    <input type="hidden" name="action" value="toggle" />
                                    <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>" />
                                    <button class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm" type="submit"><?php echo $a['is_active'] ? 'Disable' : 'Enable'; ?></button>
                                </form>
                                <form method="POST" action="../api/admin_announcements.php" onsubmit="return confirm('Delete this announcement?');">
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>" />
                                    <button class="px-3 py-1.5 rounded-lg border border-red-300 text-red-700 text-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($announcements)): ?>
                        <div class="px-6 py-8 text-center text-gray-500">No announcements yet.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
