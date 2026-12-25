<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$success = '';
$error = '';
$warnings = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $user_type = post_str('user_type');
        $user_id = post_int('user_id');
        $warning_message = post_str('warning_message');
        $issued_by = current_user_id();

        if (!in_array($user_type, ['donor', 'recipient'], true) || $user_id <= 0 || $warning_message === '') {
            $error = 'All fields are required.';
        } elseif (strlen($warning_message) > 2000) {
            $error = 'The warning message must be 2000 characters or fewer.';
        } else {
            // Make sure the selected user actually exists before warning them.
            if ($user_type === 'donor') {
                $check = $pdo->prepare('SELECT donor_id FROM donor WHERE donor_id = ? LIMIT 1');
                $check->execute([$user_id]);
            } else {
                $check = $pdo->prepare('SELECT id FROM recipient WHERE id = ? LIMIT 1');
                $check->execute([$user_id]);
            }

            if (!$check->fetch()) {
                $error = 'The selected user does not exist.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO warning (user_type, user_id, warning_message, issued_by, issued_at) VALUES (?, ?, ?, ?, NOW())'
                );
                $stmt->execute([$user_type, $user_id, $warning_message, $issued_by]);
                security_log('admin_warning_issued', ['admin_id' => $issued_by, 'user_type' => $user_type, 'user_id' => $user_id]);
                $success = 'Warning issued successfully!';
            }
        }
    }

    $warnings = $pdo->query('SELECT * FROM warning ORDER BY issued_at DESC')->fetchAll();
} catch (PDOException $e) {
    security_log('admin_warning_error', ['message' => $e->getMessage()]);
    $error = 'We could not process the warning request right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Issue Warnings</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>

<body class="bg-gray-100">
    <div class="container mx-auto p-6">
        <!-- Header Section -->
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-gray-800">Issue Warnings</h1>
            <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
        </div>

        <!-- Display success or error messages -->
        <?php if (isset($success)) : ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)) : ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- Form to issue a warning -->
        <div class="bg-white p-6 rounded-lg shadow-md mb-8">
            <h2 class="text-2xl font-bold text-gray-800 mb-4">Issue a New Warning</h2>
            <form method="POST" action="<?= e(app_url('/Admin/warning.php')) ?>">
                <?= csrf_field() ?>
                <div class="mb-4">
                    <label for="user_type" class="block text-gray-700 font-semibold mb-2">User Type</label>
                    <select name="user_type" id="user_type" class="w-full px-4 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" required>
                        <option value="" disabled selected>Select user type</option>
                        <option value="donor">Donor</option>
                        <option value="recipient">Recipient</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label for="user_id" class="block text-gray-700 font-semibold mb-2">User ID</label>
                    <input type="number" name="user_id" id="user_id" class="w-full px-4 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Enter user ID" required>
                </div>

                <div class="mb-4">
                    <label for="warning_message" class="block text-gray-700 font-semibold mb-2">Warning Message</label>
                    <textarea name="warning_message" id="warning_message" class="w-full px-4 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" rows="4" placeholder="Enter warning message" required></textarea>
                </div>

                <button type="submit" class="w-full bg-red-600 text-white font-semibold px-4 py-2 rounded-lg hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500">
                    Issue Warning
                </button>
            </form>
        </div>

        <!-- Display all warnings -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h2 class="text-2xl font-bold text-gray-800 mb-4">All Warnings</h2>
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-200">
                        <th class="px-4 py-2">User Type</th>
                        <th class="px-4 py-2">User ID</th>
                        <th class="px-4 py-2">Warning Message</th>
                        <th class="px-4 py-2">Issued By</th>
                        <th class="px-4 py-2">Issued At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($warnings)) : ?>
                        <?php foreach ($warnings as $row) : ?>
                            <tr class="border-b">
                                <td class="px-4 py-2 text-center"><?= e(ucfirst((string) $row['user_type'])) ?></td>
                                <td class="px-4 py-2 text-center"><?= (int) $row['user_id'] ?></td>
                                <td class="px-4 py-2"><?= e($row['warning_message']) ?></td>
                                <td class="px-4 py-2 text-center">Admin #<?= (int) $row['issued_by'] ?></td>
                                <td class="px-4 py-2 text-center"><?= e($row['issued_at'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="5" class="px-4 py-2 text-center text-gray-500">No warnings issued yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>

</html>