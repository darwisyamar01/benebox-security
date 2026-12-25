<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$error = '';
$recipient = null;

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (post_str('delete_profile') !== '') {
            $stmt = $pdo->prepare('DELETE FROM recipient WHERE id = ?');
            $stmt->execute([$recipient_id]);
            security_log('recipient_profile_deleted', ['recipient_id' => $recipient_id]);
            logout_user();
            redirect('/Enter/login-recipient.php');
        }

        $error = 'Invalid request. Please try again.';
    }

    $stmt = $pdo->prepare('SELECT id, name, email, address, phone_number, password FROM recipient WHERE id = ? LIMIT 1');
    $stmt->execute([$recipient_id]);
    $recipient = $stmt->fetch();
} catch (PDOException $e) {
    security_log('recipient_profile_load_error', ['message' => $e->getMessage()]);
    $error = 'We could not load your profile right now. Please try again later.';
}

if (!$recipient && $error === '') {
    abort(404, 'Recipient profile not found.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recipient Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <script>
        function confirmDeletion() {
            var result = confirm("Are you sure you want to delete your profile? This action cannot be undone.");
            if (result) {
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</head>
<body class="bg-gray-100">

    <!-- Header -->
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <div>
            <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-3xl font-bold text-green-500">Benebox</a>
        </div>
        <div class="flex items-center space-x-4">
            <!-- Navigation Buttons -->
            <a href="<?= e(app_url('/Recipient/report.php')) ?>" class="flex items-center bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600">Report to Admin</a> 
            <a href="<?= e(app_url('/Recipient/notification.php')) ?>" class="flex items-center bg-yellow-500 text-white font-bold py-2 px-4 rounded-md hover:bg-purple-600">
                Resolved Report & Warning 
                </a>
            <form action="<?= e(app_url('/Recipient/logout.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-red-600">Logout</button>
            </form>
        </div>
    </div>

    <!-- Main Content -->
    <div class="py-12 bg-gray-100">
        <div class="max-w-5xl mx-auto bg-white shadow-md rounded-md p-6">
            <h2 class="text-2xl font-bold text-center text-green-500 mb-8">Recipient Profile</h2>
            <?php if ($error !== ''): ?><p class="text-red-600 mb-4 text-center"><?= e($error) ?></p><?php endif; ?>

            <!-- Profile Details Section -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="space-y-4">
                    <div class="flex flex-col">
                        <label for="name" class="text-sm font-semibold text-gray-700">Name</label>
                        <span class="text-lg text-gray-800"><?= e($recipient['name'] ?? '') ?></span>
                    </div>

                    <div class="flex flex-col">
                        <label for="address" class="text-sm font-semibold text-gray-700">Address</label>
                        <span class="text-lg text-gray-800"><?= e(($recipient['address'] ?? '') !== '' ? $recipient['address'] : 'No address available') ?></span>
                    </div>

                    <div class="flex flex-col">
                        <label for="phone_number" class="text-sm font-semibold text-gray-700">Phone Number</label>
                        <span class="text-lg text-gray-800"><?= e(($recipient['phone_number'] ?? '') !== '' ? $recipient['phone_number'] : 'No phone number available') ?></span>
                    </div>
                </div>

                <div class="space-y-4">
                    <div class="flex flex-col">
                        <label for="email" class="text-sm font-semibold text-gray-700">Email</label>
                        <span class="text-lg text-gray-800"><?= e($recipient['email'] ?? '') ?></span>
                    </div>

                    <div class="flex flex-col">
                        <label for="password" class="text-sm font-semibold text-gray-700">Password</label>
                        <span class="text-lg text-gray-800">******</span>
                    </div>
                </div>
            </div>

            <!-- Buttons Section -->
            <div class="flex justify-center space-x-6 mt-8">
                <a href="<?= e(app_url('/Recipient/edit-recipient-profile.php')) ?>" class="bg-blue-500 text-white font-bold py-2 px-6 rounded-md hover:bg-blue-600">
                    Edit Profile
                </a>
                <button type="button" onclick="confirmDeletion()" class="bg-red-500 text-white font-bold py-2 px-6 rounded-md hover:bg-red-600">
                    Delete Profile
                </button>
            </div>
        </div>
    </div>

    <!-- Hidden Form for Profile Deletion -->
    <form id="deleteForm" action="<?= e(app_url('/Recipient/recipient-profile.php')) ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
        <input type="hidden" name="delete_profile" value="1">
    </form>

</body>
</html>
