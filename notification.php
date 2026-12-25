<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$monthly_limit = 5;
$limit_warning_message = 'You have reached your monthly limit of 5 items. You cannot take more items this month.';

$error = '';
$success = '';
$warnings = [];
$reports = [];
$items_taken_this_month = 0;
$limit_warning_logged = false;

// One-time flash message after redirect (PRG).
if (isset($_SESSION['notification_flash']) && is_string($_SESSION['notification_flash'])) {
    $success = $_SESSION['notification_flash'];
    unset($_SESSION['notification_flash']);
}

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $action = post_str('action');

        if ($action !== 'record_limit_warning') {
            abort(400, 'Invalid request.');
        }

        $stmt = $pdo->prepare('SELECT items_taken_this_month FROM recipient WHERE id = ?');
        $stmt->execute([$recipient_id]);
        $taken = (int) ($stmt->fetchColumn() ?: 0);

        if ($taken < $monthly_limit) {
            $error = 'You have not reached your monthly limit yet.';
        } else {
            // Avoid recording the same system warning more than once.
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM warning
                 WHERE user_type = 'recipient' AND user_id = ? AND warning_message = ?"
            );
            $stmt->execute([$recipient_id, $limit_warning_message]);
            $already = (int) $stmt->fetchColumn();

            if ($already > 0) {
                $_SESSION['notification_flash'] = 'This limit warning has already been recorded.';
            } else {
                // issued_by = 1 is the system/admin account used by the original code.
                $stmt = $pdo->prepare(
                    "INSERT INTO warning (user_type, user_id, warning_message, issued_by, issued_at)
                     VALUES ('recipient', ?, ?, ?, NOW())"
                );
                $stmt->execute([$recipient_id, $limit_warning_message, 1]);
                security_log('recipient_limit_warning_recorded', ['recipient_id' => $recipient_id]);
                $_SESSION['notification_flash'] = 'The monthly limit warning has been recorded.';
            }
            redirect('/Recipient/notification.php');
        }
    }

    $stmt = $pdo->prepare('SELECT items_taken_this_month FROM recipient WHERE id = ?');
    $stmt->execute([$recipient_id]);
    $items_taken_this_month = (int) ($stmt->fetchColumn() ?: 0);

    // Warnings issued to this recipient.
    $stmt = $pdo->prepare(
        "SELECT warning_message, issued_at
         FROM warning
         WHERE user_type = 'recipient' AND user_id = ?
         ORDER BY issued_at DESC"
    );
    $stmt->execute([$recipient_id]);
    $warnings = $stmt->fetchAll();

    foreach ($warnings as $warning) {
        if (($warning['warning_message'] ?? '') === $limit_warning_message) {
            $limit_warning_logged = true;
            break;
        }
    }

    // Resolved reports made by this recipient.
    $stmt = $pdo->prepare(
        "SELECT r.report_id, r.report_reason, r.report_date, r.status, r.action,
                d.name AS donor_name, i.item_name
         FROM reports r
         LEFT JOIN donor d ON r.donor_id = d.donor_id
         LEFT JOIN items i ON r.item_id = i.item_id
         WHERE r.status = 'resolved' AND r.given_by = ? AND r.given_by_type = 'recipient'
         ORDER BY r.report_date DESC"
    );
    $stmt->execute([$recipient_id]);
    $reports = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_notifications_error', ['message' => $e->getMessage()]);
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
    <!-- Header with Profile Link -->
    <div class="absolute top-0 left-0 p-4">
        <a href="<?= e(app_url('/Recipient/recipient-profile.php')) ?>" class="text-2xl font-bold text-blue-500 hover:text-blue-700">Profile</a>
    </div>

    <!-- Main Content -->
    <div class="container mx-auto p-6 mt-16">
        <!-- Page Title -->
        <h1 class="text-2xl font-bold text-blue-500 mb-6">Notifications</h1>

        <?php if ($success !== ''): ?>
            <div class="bg-green-500 text-white p-4 mb-4 rounded-md"><?= e($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md"><?= e($error) ?></div>
        <?php endif; ?>

        <!-- Monthly Limit Notice -->
        <?php if ($items_taken_this_month >= $monthly_limit): ?>
            <div class="mb-8 border border-yellow-400 rounded-lg p-4 bg-yellow-50">
                <h2 class="text-xl font-bold text-yellow-800 mb-2">Monthly Limit Reached</h2>
                <p class="text-yellow-800 mb-3">You have taken <?= (int) $items_taken_this_month ?> items this month. You cannot take more items until next month.</p>
                <?php if (!$limit_warning_logged): ?>
                    <form action="<?= e(app_url('/Recipient/notification.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="record_limit_warning">
                        <button type="submit" class="bg-yellow-600 text-white font-semibold px-4 py-2 rounded-md hover:bg-yellow-700">Acknowledge Monthly Limit Warning</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Warnings Section -->
        <div class="mb-8 border-2 border-red-500 rounded-lg p-4 bg-red-50">
            <h2 class="text-xl font-bold text-red-600 mb-4">Warnings Given to You</h2>
            <?php if (count($warnings) > 0): ?>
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
            <?php if (count($reports) > 0): ?>
                <div class="bg-white shadow-md rounded-lg overflow-hidden">
                    <table class="min-w-full">
                        <thead class="bg-gray-200">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Donor Name</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Item Name</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Report Reason</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Report Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action Taken</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($reports as $row): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['donor_name'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['item_name'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['report_reason'] ?? '') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e($row['report_date'] ?? '') ?></td>
                                    <td class="px-6 py-4 text-sm text-gray-900">
                                        <span class="px-2 py-1 text-xs font-semibold bg-green-100 text-green-800 rounded-full">
                                            <?= e($row['status'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900"><?= e(($row['action'] ?? '') !== '' ? $row['action'] : 'No action taken') ?></td>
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
