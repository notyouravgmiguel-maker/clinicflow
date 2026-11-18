<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    header('Location: ../login.php');
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$messages = [];
try {
    $messages = $conn->query("SELECT m.id, m.created_at, m.body, s.name as sender_name, r.name as recipient_name FROM messages m JOIN users s ON m.sender_id=s.id JOIN users r ON m.recipient_id=r.id ORDER BY m.created_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $messages = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Chat Admin - Admin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex">
    <?php require_once __DIR__ . '/../partials/admin_nav.php'; ?>

    <main class="flex-1 md:ml-[280px] p-8">
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold">Chat Admin</h1>
                <p class="text-sm text-gray-600">Review and moderate internal messages</p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="grid grid-cols-12 gap-4 px-6 py-3 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase">
                    <div class="col-span-2">When</div>
                    <div class="col-span-2">From</div>
                    <div class="col-span-2">To</div>
                    <div class="col-span-5">Message</div>
                    <div class="col-span-1">Act</div>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach($messages as $m): ?>
                        <div class="grid grid-cols-12 gap-4 px-6 py-4 items-center">
                            <div class="col-span-2 text-xs text-gray-500"><?php echo htmlspecialchars($m['created_at']); ?></div>
                            <div class="col-span-2 text-sm"><?php echo htmlspecialchars($m['sender_name']); ?></div>
                            <div class="col-span-2 text-sm"><?php echo htmlspecialchars($m['recipient_name']); ?></div>
                            <div class="col-span-5 text-sm text-gray-700"><?php echo htmlspecialchars($m['body']); ?></div>
                            <div class="col-span-1">
                                <form method="POST" action="../api/admin_messages.php" onsubmit="return confirm('Delete this message?');">
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>" />
                                    <button type="submit" class="px-2 py-1 border border-red-300 text-red-700 rounded-lg text-xs">Del</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($messages)): ?>
                        <div class="px-6 py-8 text-center text-gray-500">No messages found.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
