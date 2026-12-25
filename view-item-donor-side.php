<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$item_id = get_int('id');
if ($item_id <= 0) {
    $item_id = get_int('item_id');
}
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

try {
    $pdo = db();

    // Only the owning donor may view this page
    $stmt = $pdo->prepare('SELECT * FROM items WHERE item_id = ? AND donor_id = ?');
    $stmt->execute([$item_id, $donor_id]);
    $item = $stmt->fetch();

    if (!$item) {
        abort(404, 'Item not found or you are not authorized to view this item.');
    }
} catch (PDOException $e) {
    security_log('donor_view_item_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_view_item_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Item - Donor Side</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <div class="container mx-auto p-6 mt-6 bg-white rounded-lg shadow-lg max-w-4xl">
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-semibold text-gray-800">View Item Details</h2>
        </div>

        <!-- Item Details -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Left Column: Image -->
            <div class="md:col-span-1">
                <label for="image" class="block text-sm font-medium text-gray-700">Image</label>
                <?php if (!empty($item['image'])): ?>
                    <img src="<?= e(image_url('Donor/uploads', $item['image'])) ?>" alt="Item Image" class="mt-2 w-full max-w-[200px] h-auto rounded-md">
                <?php else: ?>
                    <p class="text-gray-500 mt-2">No image available.</p>
                <?php endif; ?>
            </div>

            <!-- Right Column: Item Details -->
            <div class="md:col-span-1 space-y-4">
                <!-- Item Name -->
                <div>
                    <label for="item_name" class="block text-sm font-medium text-gray-700">Item Name</label>
                    <p id="item_name" class="mt-1 text-lg font-semibold text-gray-900"><?= e($item['item_name'] ?? '') ?></p>
                </div>

                <!-- Item Description -->
                <div>
                    <label for="item_description" class="block text-sm font-medium text-gray-700">Item Description</label>
                    <p id="item_description" class="mt-1 text-gray-700"><?= nl2br(e($item['item_description'] ?? '')) ?></p>
                </div>

                <!-- Item Category -->
                <div>
                    <label for="item_category" class="block text-sm font-medium text-gray-700">Item Category</label>
                    <p id="item_category" class="mt-1 text-gray-700"><?= e($item['item_category'] ?? '') ?></p>
                </div>

                <!-- Condition -->
                <div>
                    <label for="condition" class="block text-sm font-medium text-gray-700">Condition</label>
                    <p id="condition" class="mt-1 text-gray-700"><?= e($item['condition'] ?? '') ?></p>
                </div>

                <!-- Pickup Location -->
                <div>
                    <label for="pickup_location" class="block text-sm font-medium text-gray-700">Pickup Location</label>
                    <p id="pickup_location" class="mt-1 text-gray-700"><?= e($item['pickup_location'] ?? '') ?></p>
                </div>

                <!-- Donation Notes -->
                <div>
                    <label for="donation_notes" class="block text-sm font-medium text-gray-700">Donation Notes</label>
                    <p id="donation_notes" class="mt-1 text-gray-700"><?= nl2br(e($item['donation_notes'] ?? '')) ?></p>
                </div>

                <!-- Status -->
                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700">Status</label>
                    <p id="status" class="mt-1 text-gray-700"><?= e($item['status'] ?? '') ?></p>
                </div>

                <!-- Given -->
                <div>
                    <label for="given" class="block text-sm font-medium text-gray-700">Given</label>
                    <p id="given" class="mt-1 text-gray-700"><?= e($item['given'] ?? '') ?></p>
                </div>
            </div>
        </div>

        <!-- Back Button -->
        <div class="mt-6 flex justify-end">
            <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="px-4 py-2 bg-gray-300 text-black rounded-md hover:bg-gray-200 focus:outline-none">Back to Profile</a>
        </div>
    </div>

</body>
</html>
