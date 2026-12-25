<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$recipients = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $recipientId = post_int('recipient_id');
        $action = post_str('action');
        if ($action !== 'delete' || $recipientId <= 0) {
            $error = 'Invalid request. Please try again.';
        } else {
            $stmt = $pdo->prepare('DELETE FROM recipient WHERE id = ?');
            $stmt->execute([$recipientId]);
            security_log('admin_recipient_deleted', ['admin_id' => current_user_id(), 'recipient_id' => $recipientId]);
            redirect('/Admin/manage-recipients.php');
        }
    }

    $stmt = $pdo->prepare('SELECT * FROM recipient ORDER BY id ASC');
    $stmt->execute();
    $recipients = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('admin_manage_recipients_error', ['message' => $e->getMessage()]);
    $error = 'The requested action could not be completed. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Recipients</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <!-- Admin profile picture (you can set an image here) -->
                        <img src="path/to/admin/profile.jpg" alt="Admin Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Admin Panel - Manage Recipients</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
                    <form method="POST" action="<?= e(app_url('/Admin/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Recipient List Table -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700">Recipient List</h3>
                <?php if ($error !== ''): ?><p class="text-red-600 mb-2"><?= e($error) ?></p><?php endif; ?>
                <table class="min-w-full mt-4 border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">ID</th>
                            <th class="py-2 px-4 border">Name</th>
                            <th class="py-2 px-4 border">Email</th>
                            <th class="py-2 px-4 border">Address</th>
                            <th class="py-2 px-4 border">Phone Number</th>
                            <th class="py-2 px-4 border">Created At</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($recipients) > 0): ?>
                            <?php foreach ($recipients as $recipient): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['id']) ?></td>
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['name']) ?></td>
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['email']) ?></td>
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['address']) ?></td>
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['phone_number']) ?></td>
                                    <td class="py-2 px-4 border"><?= htmlspecialchars($recipient['created_at']) ?></td>
                                    <td class="py-2 px-4 border">
                                        <form action="<?= e(app_url('/Admin/manage-recipients.php')) ?>" method="POST" class="inline-block" onsubmit="return confirmDelete();">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="recipient_id" value="<?= (int) $recipient['id'] ?>">
                                            <button type="submit" name="action" value="delete" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none">
                                                Deactivate
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="py-2 px-4 border text-center text-gray-500">No recipients found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- JavaScript for Confirmation Dialog -->
    <script>
        function confirmDelete() {
            return confirm("Are you sure you want to deactivate this recipient? This action cannot be undone.");
        }
    </script>
</body>
</html>