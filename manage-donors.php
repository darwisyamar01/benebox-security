<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$donors = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $donorId = post_int('donor_id');
        $action = post_str('action');

        if ($donorId <= 0 || !in_array($action, ['deactivate', 'ban', 'warn'], true)) {
            $error = 'Invalid request. Please try again.';
        } else {
            if ($action === 'deactivate') {
                $stmt = $pdo->prepare('DELETE FROM donor WHERE donor_id = ?');
                $stmt->execute([$donorId]);
                security_log('admin_donor_deactivated', ['admin_id' => current_user_id(), 'donor_id' => $donorId]);
            } elseif ($action === 'ban') {
                $stmt = $pdo->prepare("UPDATE donor SET status = 'banned' WHERE donor_id = ?");
                $stmt->execute([$donorId]);
                security_log('admin_donor_banned', ['admin_id' => current_user_id(), 'donor_id' => $donorId]);
            } else {
                // "warning" is the table used by warning.php, notification.php
                // and resolved-reports-donor-side.php.
                $stmt = $pdo->prepare(
                    "INSERT INTO warning (user_type, user_id, warning_message, issued_by, issued_at)
                     VALUES ('donor', ?, ?, ?, NOW())"
                );
                $stmt->execute([$donorId, 'Warning issued by admin', current_user_id()]);
                security_log('admin_donor_warned', ['admin_id' => current_user_id(), 'donor_id' => $donorId]);
            }
            redirect('/Admin/manage-donors.php');
        }
    }

    $stmt = $pdo->query('SELECT * FROM donor ORDER BY donor_id ASC');
    $donors = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('admin_manage_donors_error', ['message' => $e->getMessage()]);
    $error = 'The requested action could not be completed. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Donors</title>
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
                        <p class="text-sm text-white">Admin Panel - Manage Donors</p>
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

            <!-- Donor List Table -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700">Donor List</h3>
                <?php if ($error !== ''): ?><p class="text-red-600 mb-2"><?= e($error) ?></p><?php endif; ?>
                <table class="min-w-full mt-4 border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">Name</th>
                            <th class="py-2 px-4 border">Email</th>
                            <th class="py-2 px-4 border">Location</th>
                            <th class="py-2 px-4 border">Donation Type</th>
                            <th class="py-2 px-4 border">Status</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($donors as $donor): ?>
                            <tr>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($donor['name']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($donor['email']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($donor['location']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($donor['donation_type']) ?></td>
                                <td class="py-2 px-4 border"><?= htmlspecialchars($donor['status'] ?? 'Active') ?></td>
                                <td class="py-2 px-4 border">
                                    <form action="<?= e(app_url('/Admin/manage-donors.php')) ?>" method="POST" class="inline-block">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="donor_id" value="<?= (int) $donor['donor_id'] ?>">
                                        <button type="submit" name="action" value="deactivate" class="px-4 py-2 bg-yellow-600 text-white font-semibold rounded-md hover:bg-yellow-500 focus:outline-none" onclick="return confirm('Delete this donor account permanently?');">Deactivate</button>
                                    </form>
                                    <form action="<?= e(app_url('/Admin/manage-donors.php')) ?>" method="POST" class="inline-block ml-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="donor_id" value="<?= (int) $donor['donor_id'] ?>">
                                        <button type="submit" name="action" value="warn" class="px-4 py-2 bg-orange-600 text-white font-semibold rounded-md hover:bg-orange-500 focus:outline-none">Warn</button>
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