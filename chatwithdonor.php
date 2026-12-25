<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$search_query = get_str('search');
if (strlen($search_query) > 100) {
    $search_query = substr($search_query, 0, 100);
}

$donors = [];
$error = '';

try {
    $pdo = db();

    if ($search_query !== '') {
        $like = '%' . $search_query . '%';
        $stmt = $pdo->prepare(
            'SELECT donor_id, name, donation_type AS category, image
             FROM donor
             WHERE name LIKE ? OR donation_type LIKE ?
             ORDER BY name ASC'
        );
        $stmt->execute([$like, $like]);
    } else {
        $stmt = $pdo->query('SELECT donor_id, name, donation_type AS category, image FROM donor ORDER BY name ASC');
    }
    $donors = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_chat_donors_error', ['message' => $e->getMessage()]);
    $error = 'We could not load the donor list right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat with Donor</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <!-- Header -->
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <h1 class="text-3xl font-bold text-green-500">Chat with Donors</h1>
        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-blue-500">Back to Homepage</a>
    </div>

    <!-- Search Bar -->
    <div class="max-w-7xl mx-auto py-6">
        <form method="GET" action="<?= e(app_url('/Recipient/chatwithdonor.php')) ?>" class="flex items-center">
            <input type="text" name="search" value="<?= e($search_query) ?>" maxlength="100" placeholder="Search donors..." class="border rounded-md p-2 w-64 focus:ring-2 focus:ring-blue-400">
            <button type="submit" class="bg-blue-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600 ml-2">Search</button>
        </form>
    </div>

    <!-- Donor List -->
    <div class="max-w-7xl mx-auto py-6 grid grid-cols-1 gap-4">
        <?php if ($error !== ''): ?>
            <p class="text-red-600"><?= e($error) ?></p>
        <?php endif; ?>
        <?php if (count($donors) > 0): ?>
            <?php foreach ($donors as $donor): ?>
                <div class="flex items-center border rounded-md p-4 bg-white shadow-md hover:bg-gray-50">
                    <div class="w-24 h-24 bg-gray-300 rounded-md flex items-center justify-center text-gray-600 overflow-hidden">
                        <?php if (!empty($donor['image'])): ?>
                            <img src="<?= e(image_url('Donor/uploads', $donor['image'])) ?>" alt="<?= e($donor['name']) ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <span class="text-xs text-gray-700">No image</span>
                        <?php endif; ?>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-bold text-green-500"><?= e($donor['name']) ?></h3>
                        <p class="text-sm text-gray-700">Categories: <?= e($donor['category'] ?? '') ?></p>
                        <a href="<?= e(app_url('/Recipient/start-chat.php?donor_id=' . (int) $donor['donor_id'])) ?>" class="text-blue-500 hover:text-blue-700">Start Chat</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php elseif ($error === ''): ?>
            <p class="text-gray-700">No donors found.</p>
        <?php endif; ?>
    </div>

</body>
</html>
