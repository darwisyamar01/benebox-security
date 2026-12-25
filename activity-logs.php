<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$action_taken = [];
$no_action_yet = [];

try {
    $pdo = db();

    // Activity log = reports with the reporting party, donor and item names.
    $stmt = $pdo->query(
        "SELECT r.report_id, r.given_by, r.given_by_type, r.donor_id, r.item_id, r.report_reason,
                r.report_date, r.status, r.action,
                CASE
                    WHEN r.given_by_type = 'recipient' THEN re.name
                    WHEN r.given_by_type = 'donor' THEN d.name
                END AS reported_by_name,
                d.name AS donor_name,
                i.item_name,
                CASE
                    WHEN r.action IS NULL OR r.action = '' THEN 'No Action Yet'
                    ELSE 'Action Taken'
                END AS action_status
         FROM reports r
         LEFT JOIN recipient re ON r.given_by_type = 'recipient' AND r.given_by = re.id
         LEFT JOIN donor d ON r.donor_id = d.donor_id
         LEFT JOIN items i ON r.item_id = i.item_id
         ORDER BY r.report_date DESC"
    );

    foreach ($stmt->fetchAll() as $row) {
        if (($row['action_status'] ?? '') === 'Action Taken') {
            $action_taken[] = $row;
        } else {
            $no_action_yet[] = $row;
        }
    }
} catch (PDOException $e) {
    security_log('admin_activity_logs_error', ['message' => $e->getMessage()]);
    $error = 'Activity logs could not be loaded right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <style>
        .status {
            font-weight: bold;
            text-transform: capitalize;
        }
        .pending {
            color: #f97316; /* Tailwind orange-500 */
        }
        .resolved {
            color: #22c55e; /* Tailwind green-500 */
        }
        .dismissed {
            color: #ef4444; /* Tailwind red-500 */
        }
    </style>
</head>
<body class="bg-gray-100">

    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <!-- Admin profile picture -->
                        <img src="path/to/admin/profile.jpg" alt="Admin Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Admin Panel - Activity Logs</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
                    <form action="<?= e(app_url('/Admin/logout.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Activity Logs Table -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700 mb-4">Activity Logs</h3>
                <?php if ($error !== ''): ?><p class="text-red-600 mb-4"><?= e($error) ?></p><?php endif; ?>

                <?php if (!empty($action_taken) || !empty($no_action_yet)): ?>
                    <!-- Display "Action Taken" Reports -->
                    <h4 class="text-xl font-bold text-gray-700 mb-2">Action Taken</h4>
                    <?php if (!empty($action_taken)): ?>
                        <table class="min-w-full table-auto border-collapse mb-8">
                            <thead>
                                <tr class="bg-gray-200">
                                    <th class="py-2 px-4 border">Report ID</th>
                                    <th class="py-2 px-4 border">Reported By</th>
                                    <th class="py-2 px-4 border">Donor</th>
                                    <th class="py-2 px-4 border">Item</th>
                                    <th class="py-2 px-4 border">Reason</th>
                                    <th class="py-2 px-4 border">Report Date</th>
                                    <th class="py-2 px-4 border">Status</th>
                                    <th class="py-2 px-4 border">Action Taken</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($action_taken as $row): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['report_id']) ?></td>
                                        <td class="py-2 px-4 border">
                                            <?= htmlspecialchars($row['reported_by_name']) ?> (<?= htmlspecialchars($row['given_by_type']) ?>)
                                        </td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['donor_name'] ?? 'N/A') ?></td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['item_name']) ?></td>
                                        <td class="py-2 px-4 border"><?= nl2br(htmlspecialchars($row['report_reason'])) ?></td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['report_date']) ?></td>
                                        <td class="py-2 px-4 border">
                                            <span class="status <?= e(preg_replace('/[^a-z]/', '', strtolower((string) $row['status']))) ?>">
                                                <?= e($row['status']) ?>
                                            </span>
                                        </td>
                                        <td class="py-2 px-4 border">
                                            <?= htmlspecialchars($row['action']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="text-center text-gray-600">No reports with action taken.</p>
                    <?php endif; ?>

                    <!-- Display "No Action Yet" Reports -->
                    <h4 class="text-xl font-bold text-gray-700 mb-2">No Action Yet</h4>
                    <?php if (!empty($no_action_yet)): ?>
                        <table class="min-w-full table-auto border-collapse">
                            <thead>
                                <tr class="bg-gray-200">
                                    <th class="py-2 px-4 border">Report ID</th>
                                    <th class="py-2 px-4 border">Reported By</th>
                                    <th class="py-2 px-4 border">Donor</th>
                                    <th class="py-2 px-4 border">Item</th>
                                    <th class="py-2 px-4 border">Reason</th>
                                    <th class="py-2 px-4 border">Report Date</th>
                                    <th class="py-2 px-4 border">Status</th>
                                    <th class="py-2 px-4 border">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($no_action_yet as $row): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['report_id']) ?></td>
                                        <td class="py-2 px-4 border">
                                            <?= htmlspecialchars($row['reported_by_name']) ?> (<?= htmlspecialchars($row['given_by_type']) ?>)
                                        </td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['donor_name'] ?? 'N/A') ?></td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['item_name']) ?></td>
                                        <td class="py-2 px-4 border"><?= nl2br(htmlspecialchars($row['report_reason'])) ?></td>
                                        <td class="py-2 px-4 border"><?= htmlspecialchars($row['report_date']) ?></td>
                                        <td class="py-2 px-4 border">
                                            <span class="status <?= e(preg_replace('/[^a-z]/', '', strtolower((string) $row['status']))) ?>">
                                                <?= e($row['status']) ?>
                                            </span>
                                        </td>
                                        <td class="py-2 px-4 border">
                                            <a href="<?= e(app_url('/Admin/view_report.php?report_id=' . (int) $row['report_id'])) ?>" class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">View</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="text-center text-gray-600">No reports with no action yet.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-center text-gray-600">No activity logs found.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>
</html>

