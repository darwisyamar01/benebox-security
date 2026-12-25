<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$item_id = get_int('item_id');
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

$item = null;

try {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT
            i.item_id,
            i.donor_id,
            i.item_name,
            i.item_description,
            i.item_category,
            i.`condition`,
            i.image,
            i.pickup_location,
            i.donation_notes,
            i.status,
            d.name AS donor_name,
            d.phone AS donor_phone
        FROM items i
        JOIN donor d ON i.donor_id = d.donor_id
        WHERE i.item_id = ?
        LIMIT 1"
    );
    $stmt->execute([$item_id]);
    $item = $stmt->fetch();
} catch (PDOException $e) {
    security_log('recipient_item_details_load_error', [
        'item_id' => $item_id,
        'message' => $e->getMessage(),
    ]);
    abort(500, 'We could not load this item right now. Please try again later.');
}

if (!$item) {
    abort(404, 'Item not found.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Item Detail</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Back Button -->
            <div class="mb-4">
                <a href="javascript:history.back()" class="inline-block bg-blue-600 text-white px-6 py-2 rounded-md text-lg hover:bg-blue-700 transition duration-300">
                    ← Back
                </a>
            </div>

            <!-- Item Details Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <!-- Item Image -->
                    <div class="w-32 h-32 bg-gray-300 rounded-md overflow-hidden">
                        <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="Item Image" class="w-full h-full object-cover">
                    </div>
                    <!-- Item Info -->
                    <div>
                        <h2 class="text-2xl font-bold text-white"><?= e($item['item_name'] ?? '') ?></h2>
                        <p class="text-sm text-white"><?= e(($item['status'] ?? '') !== '' ? $item['status'] : 'Status not available') ?></p>
                    </div>
                </div>
            </div>

            <!-- Item Details and Image Side by Side -->
            <div class="mt-6 p-6 bg-white rounded-md shadow-md grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Item Image -->
                <div class="flex justify-center">
                    <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="Item Image" class="w-full max-w-md h-auto rounded-md shadow-lg">
                </div>

                <!-- Item Details -->
                <div class="space-y-4">
                    <p class="font-semibold text-gray-700">Category: 
                        <span class="font-normal text-gray-500"><?= e(($item['item_category'] ?? '') !== '' ? $item['item_category'] : 'N/A') ?></span>
                    </p>
                    <p class="font-semibold text-gray-700">Description: 
                        <span class="font-normal text-gray-500"><?= e(($item['item_description'] ?? '') !== '' ? $item['item_description'] : 'N/A') ?></span>
                    </p>
                    <p class="font-semibold text-gray-700">Condition: 
                        <span class="font-normal text-gray-500"><?= e(($item['condition'] ?? '') !== '' ? $item['condition'] : 'N/A') ?></span>
                    </p>
                    <p class="font-semibold text-gray-700">Pickup Location: 
                        <span class="font-normal text-gray-500"><?= e(($item['pickup_location'] ?? '') !== '' ? $item['pickup_location'] : 'N/A') ?></span>
                    </p>
                    <p class="font-semibold text-gray-700">Donation Notes: 
                        <span class="font-normal text-gray-500"><?= e(($item['donation_notes'] ?? '') !== '' ? $item['donation_notes'] : 'N/A') ?></span>
                    </p>
                    <p class="font-semibold text-gray-700">Donor Name: 
                        <span class="font-normal text-gray-500">
                            <?php if (!empty($item['donor_id'])): ?>
                                <a href="<?= e(app_url('/Recipient/donor-profile.php?donor_id=' . (int) $item['donor_id'])) ?>" class="text-blue-500 hover:text-blue-700"><?= e(($item['donor_name'] ?? '') !== '' ? $item['donor_name'] : 'N/A') ?></a>
                            <?php else: ?>
                                <?= e(($item['donor_name'] ?? '') !== '' ? $item['donor_name'] : 'N/A') ?>
                            <?php endif; ?>
                        </span>
                    </p>
                    <p class="font-semibold text-gray-700">Donor Phone: 
                        <span class="font-normal text-gray-500"><?= e(($item['donor_phone'] ?? '') !== '' ? $item['donor_phone'] : 'N/A') ?></span>
                    </p>
                </div>
            </div>

            <!-- Add to Cart Button -->
            <div class="mt-6 text-center">
                <a href="<?= e(app_url('/Recipient/cart-confirmation.php?item_id=' . (int) $item['item_id'])) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md text-lg hover:bg-green-700 transition duration-300">
                    Add to Cart
                </a>
            </div>
        </div>
    </div>
</body>
</html>