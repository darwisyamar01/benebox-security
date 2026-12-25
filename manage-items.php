<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$items = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $itemId = post_int('item_id');
        $action = post_str('action');
        if ($action !== 'delete' || $itemId <= 0) {
            $error = 'Invalid request. Please try again.';
        } else {
            $stmt = $pdo->prepare('DELETE FROM items WHERE item_id = ?');
            $stmt->execute([$itemId]);
            security_log('admin_item_deleted', ['admin_id' => current_user_id(), 'item_id' => $itemId]);
            redirect('/Admin/manage-items.php');
        }
    }

    $stmt = $pdo->prepare(
        'SELECT i.*, d.name AS donor_name FROM items i LEFT JOIN donor d ON i.donor_id = d.donor_id ORDER BY i.item_id DESC'
    );
    $stmt->execute();
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('admin_manage_items_error', ['message' => $e->getMessage()]);
    $error = 'The requested action could not be completed. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Items</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <img src="path/to/admin/profile.jpg" alt="Admin Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Admin Panel - Manage Items</p>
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

            <!-- Item List Table -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700">Item List</h3>
                <?php if ($error !== ''): ?><p class="text-red-600 mb-2"><?= e($error) ?></p><?php endif; ?>
                <table class="min-w-full mt-4 border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">Item Name</th>
                            <th class="py-2 px-4 border">Category</th>
                            <th class="py-2 px-4 border">Condition</th>
                            <th class="py-2 px-4 border">Pickup Location</th>
                            <th class="py-2 px-4 border">Status</th>
                            <th class="py-2 px-4 border">Donor</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['item_name']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['item_category']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['condition']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['pickup_location']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['status'] ?? 'Available') ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($item['donor_name']) ?></td>
                                <td class="py-2 px-4 border">
                                    <!-- Delete Button -->
                                    <form action="<?= e(app_url('/Admin/manage-items.php')) ?>" method="POST" class="inline-block">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                        <button type="submit" name="action" value="delete" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none" onclick="return confirm('Delete this item permanently?');">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>