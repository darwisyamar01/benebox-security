<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$monthly_limit = 5;

$error = '';
$reports = [];
$warnings = [];
$items_taken_this_month = 0;
$limit_reached = false;

try {
    $pdo = db();

    // Current month's usage only (the count is treated as 0 once the stored
    // last_taken_date belongs to a previous month or year). Read-only: this
    // page never changes state.
    $stmt = $pdo->prepare('SELECT items_taken_this_month, last_taken_date FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donorRow = $stmt->fetch() ?: [];
    $lastTaken = $donorRow['last_taken_date'] ?? null;
    $taken = (int) ($donorRow['items_taken_this_month'] ?? 0);
    if ($lastTaken === null || $lastTaken === '' || date('Y-m', strtotime((string) $lastTaken)) !== date('Y-m')) {
        $taken = 0;
    }
    $items_taken_this_month = $taken;
    $limit_reached = $items_taken_this_month >= $monthly_limit;

    // Resolved reports submitted by the logged-in donor (given_by = session donor).
    $stmt = $pdo->prepare(
        "SELECT
             r.report_id,
             r.report_reason,
             r.report_date,
             r.status,
             r.action,
             r.image,
             d.name AS reported_donor_name,
             i.item_name
         FROM reports r
         LEFT JOIN donor d ON d.donor_id = r.donor_id
         LEFT JOIN items i ON i.item_id = r.item_id
         WHERE r.status = 'resolved'
           AND r.given_by = ?
           AND r.given_by_type = 'donor'
         ORDER BY r.report_date DESC"
    );
    $stmt->execute([$donor_id]);
    $reports = $stmt->fetchAll();

    // Warnings issued to the logged-in donor.
    $stmt = $pdo->prepare(
        "SELECT warning_message, issued_at
         FROM warning
         WHERE user_type = 'donor' AND user_id = ?
         ORDER BY issued_at DESC"
    );
    $stmt->execute([$donor_id]);
    $warnings = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('donor_notifications_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $error = 'We could not load your notifications right now. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <!-- Header with BeneBox Link -->
    <div class="absolute top-0 left-0 p-4">
        <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="text-2xl font-bold text-blue-500 hover:text-blue-700">Profile</a>
    </div>

    <!-- Main Content -->
    <div class="container mx-auto p-6 mt-16">
        <!-- Page Title -->
        <h1 class="text-2xl font-bold text-blue-500 mb-6">Notifications</h1>

        <?php if ($error !== ''): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-6" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- Warnings Section -->
        <div class="mb-8 border-2 border-red-500 rounded-lg p-4 bg-red-50">
            <h2 class="text-xl font-bold text-red-600 mb-4">Warnings Given to You</h2>

            <?php if ($limit_reached): ?>
                <div class="bg-red-100 border border-red-300 text-red-700 px-4 py-3 rounded mb-4" role="status">
                    You have reached your monthly limit of <?= (int) $monthly_limit ?> items. You cannot take more items this month.
                </div>
            <?php endif; ?>

            <?php if (!empty($warnings)): ?>
                <div class="bg-white shadow-md rounded-lg overflow-hidden">
                    <table class="min-w-full">
                        <thead class="bg-red-100">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-red-600 uppercase tracking-wider">Warning Message</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-red-600 uppercase tracking-wider">Issued At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($warnings as $warning): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($warning['warning_message'] ?? '') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($warning['issued_at'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-center text-gray-600">No warnings found.</p>
            <?php endif; ?>
        </div>

        <!-- Resolved Reports Section -->
        <div>
            <h2 class="text-xl font-bold text-blue-500 mb-4">Resolved Reports</h2>
            <?php if (!empty($reports)): ?>
                <div class="bg-white shadow-md rounded-lg overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="bg-gray-200">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reported Donor Name</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Item Name</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Report Reason</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Report Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action Taken</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Proof Image</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($reports as $row): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['reported_donor_name'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['item_name'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['report_reason'] ?? '') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['report_date'] ?? '') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        <span class="px-2 py-1 text-xs font-semibold bg-green-100 text-green-800 rounded-full">
                                            <?= e($row['status'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e(($row['action'] ?? '') !== '' ? $row['action'] : 'No action taken') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        <?php if (!empty($row['image'])): ?>
                                            <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Report proof image" class="w-16 h-16 object-cover rounded-md">
                                        <?php else: ?>
                                            <span class="text-gray-500">No image</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-center text-gray-600">No resolved reports found.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
