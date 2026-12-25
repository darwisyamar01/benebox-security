<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$report_id = get_int('report_id');
if ($report_id <= 0) {
    abort(400, 'Invalid report.');
}

$success_message = '';
$error_message = '';
$report = null;

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $action = post_str('action');

        if ($action === '' || strlen($action) > 5000) {
            $error_message = 'An action description is required (maximum 5000 characters).';
        } else {
            $update = $pdo->prepare("UPDATE reports SET action = ?, status = 'resolved' WHERE report_id = ?");
            $update->execute([$action, $report_id]);
            $success_message = 'Action updated successfully and status set to resolved.';
            security_log('admin_report_resolved', ['admin_id' => current_user_id(), 'report_id' => $report_id]);
        }
    }

    $stmt = $pdo->prepare(
        "SELECT r.report_id, r.given_by, r.given_by_type, r.donor_id, r.item_id, r.report_reason,
                r.report_date, r.status, r.action, r.image,
                CASE
                    WHEN r.given_by_type = 'recipient' THEN re.name
                    WHEN r.given_by_type = 'donor' THEN d.name
                END AS reported_by_name,
                d.name AS donor_name,
                i.item_name
         FROM reports r
         LEFT JOIN recipient re ON r.given_by_type = 'recipient' AND r.given_by = re.id
         LEFT JOIN donor d ON r.donor_id = d.donor_id
         LEFT JOIN items i ON r.item_id = i.item_id
         WHERE r.report_id = ?
         LIMIT 1"
    );
    $stmt->execute([$report_id]);
    $report = $stmt->fetch();
} catch (PDOException $e) {
    security_log('admin_view_report_error', ['message' => $e->getMessage(), 'report_id' => $report_id]);
    $error_message = 'We could not load this report right now. Please try again later.';
}

if (!$report) {
    abort(404, 'Report not found.');
}

$statusClass = preg_replace('/[^a-z]/', '', strtolower((string) ($report['status'] ?? '')));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Report</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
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
                        <h2 class="text-2xl font-bold text-white">Admin Panel - View Report</h2>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <!-- Back Button -->
                    <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
                    <!-- Log Out Button -->
                    <form action="<?= e(app_url('/Admin/logout.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Report Details -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700 mb-4">Report Details</h3>

                <!-- Display success or error messages -->
                <?php if (isset($success_message)): ?>
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                        <span class="block sm:inline"><?= htmlspecialchars($success_message) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (isset($error_message)): ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                        <span class="block sm:inline"><?= htmlspecialchars($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Report Information -->
                <div class="space-y-4">
                    <div>
                        <label class="font-medium">Report ID:</label>
                        <p><?= htmlspecialchars($report['report_id']) ?></p>
                    </div>
                    <div>
                        <label class="font-medium">Reported By:</label>
                        <p><?= htmlspecialchars($report['reported_by_name']) ?> (<?= htmlspecialchars($report['given_by_type']) ?>)</p>
                    </div>
                    <div>
                        <label class="font-medium">Donor:</label>
                        <p><?= htmlspecialchars($report['donor_name'] ?? 'N/A') ?></p>
                    </div>
                    <div>
                        <label class="font-medium">Item:</label>
                        <p><?= htmlspecialchars($report['item_name']) ?></p>
                    </div>
                    <div>
                        <label class="font-medium">Reason:</label>
                        <p><?= nl2br(htmlspecialchars($report['report_reason'])) ?></p>
                    </div>
                    <div>
                        <label class="font-medium">Report Date:</label>
                        <p><?= htmlspecialchars($report['report_date']) ?></p>
                    </div>
                    <div>
                        <label class="font-medium">Status:</label>
                        <p class="status <?= e($statusClass) ?>">
                            <?= htmlspecialchars((string) ($report['status'] ?? '')) ?>
                        </p>
                    </div>
                    <!-- Display Image -->
                    <?php if (!empty($report['image'])): ?>
                        <div>
                            <label class="font-medium">Image:</label>
                            <img src="<?= e(image_url('Recipient/uploads', $report['image'])) ?>" alt="Report Image" class="mt-2 max-w-full h-auto rounded-md shadow-md">
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Action Form -->
                <form action="<?= e(app_url('/Admin/view_report.php?report_id=' . $report_id)) ?>" method="POST" class="mt-6">
                    <?= csrf_field() ?>
                    <div class="flex flex-col">
                        <label for="action" class="font-medium">Action Taken:</label>
                        <textarea name="action" id="action" rows="4" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required><?= htmlspecialchars($report['action'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="mt-4 px-4 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">Update Action</button>
                </form>
            </div>
        </div>
    </div>

</body>
</html>

