<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$error_message = '';
$pickup_items = [];
$courier_items = [];

try {
    $pdo = db();

    // Handle "Receive" button click: only the logged-in donor may confirm receipt
    // of an item that was checked out by them.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $item_id = post_int('receive_item_id');
        if ($item_id <= 0) {
            $error_message = 'Invalid item.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT item_id, donor_id, given, taken_by FROM items WHERE item_id = ? AND taken_by = ? LIMIT 1'
            );
            $stmt->execute([$item_id, $donor_id]);
            $item = $stmt->fetch();

            if (!$item) {
                $error_message = 'That item could not be found in your received items.';
            } elseif (strcasecmp((string) $item['given'], 'No') !== 0) {
                $error_message = 'This item has already been marked as received.';
            } else {
                $update = $pdo->prepare(
                    "UPDATE items SET given = 'Yes' WHERE item_id = ? AND taken_by = ? AND given IN ('No', 'no')"
                );
                $update->execute([$item_id, $donor_id]);

                if ($update->rowCount() > 0) {
                    security_log('donor_item_received', [
                        'donor_id' => $donor_id,
                        'item_id' => $item_id,
                        'item_donor_id' => (int) $item['donor_id'],
                    ]);
                    // The reviewed donor is taken from the database, never from the request.
                    redirect('/Donor/review_form-donor-side.php?item_id=' . $item_id . '&donor_id=' . (int) $item['donor_id']);
                }
                $error_message = 'This item has already been marked as received.';
            }
        }
    }

    // Items available for pickup, taken by the current donor, and not yet given.
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.item_name, i.item_category, i.image, i.pickup_location, i.checkout_date,
                d.name AS donor_name, d.phone AS donor_phone, d.availability AS donor_availability, d.donor_id
         FROM items i
         LEFT JOIN donor d ON i.donor_id = d.donor_id
         WHERE i.given IN ('No', 'no') AND i.delivery_method = 'pickup' AND i.taken_by = ?
         ORDER BY i.item_id"
    );
    $stmt->execute([$donor_id]);
    $pickup_items = $stmt->fetchAll();

    // Items delivered by courier, taken by the current donor, and not yet given.
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.item_name, i.item_category, i.image, i.checkout_date,
                d.name AS donor_name, d.phone AS donor_phone, d.availability AS donor_availability, d.donor_id
         FROM items i
         LEFT JOIN donor d ON i.donor_id = d.donor_id
         WHERE i.given IN ('No', 'no') AND i.delivery_method = 'courier' AND i.taken_by = ?
         ORDER BY i.item_id"
    );
    $stmt->execute([$donor_id]);
    $courier_items = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('donor_check_items_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $error_message = 'We could not load your items right now. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Donated Items</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .item-card {
            transition: transform 0.2s ease-in-out;
        }
        .item-card:hover {
            transform: translateY(-5px);
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Header -->
    <div class="bg-white shadow-md">
        <div class="max-w-7xl mx-auto px-4 py-6 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-blue-500">Have You Received Your Items?</h1>
            <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">Back to Homepage</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto py-8">
        <?php if ($error_message !== ''): ?>
            <div class="bg-red-500 text-white p-4 mb-6 rounded-md mx-4 md:mx-0" role="alert">
                <?= e($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- Pickup Items Section -->
        <div class="bg-white shadow-md rounded-lg p-6 mb-8">
            <h2 class="text-xl font-bold text-green-500 mb-4">Items for Pickup</h2>
            <?php if (empty($pickup_items)): ?>
                <p class="text-gray-600">No pickup items are awaiting confirmation.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach ($pickup_items as $row): ?>
                        <div class="item-card bg-gray-50 p-4 rounded-lg shadow-sm">
                            <h3 class="text-lg font-semibold text-blue-500"><?= e($row['item_name'] ?? '') ?></h3>
                            <p class="text-sm text-gray-600"><strong>Category:</strong> <?= e($row['item_category'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Pickup Location:</strong> <?= e($row['pickup_location'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Name:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Phone:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Availability:</strong> <?= e($row['donor_availability'] ?? '') ?></p>
                            <?php if (!empty($row['image'])): ?>
                                <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="w-full h-40 object-cover mt-2 rounded-md">
                            <?php else: ?>
                                <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                    No Image Available
                                </div>
                            <?php endif; ?>

                            <!-- Button to mark item as received -->
                            <form action="<?= e(app_url('/Donor/checkyouritem-donor-side.php')) ?>" method="post" class="mt-4"
                                  onsubmit="return confirm('Have you received this item? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="receive_item_id" value="<?= (int) $row['item_id'] ?>">
                                <button type="submit" class="bg-green-500 text-white px-4 py-2 rounded-md hover:bg-green-600 w-full">
                                    Receive
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Courier Items Section -->
        <div class="bg-white shadow-md rounded-lg p-6">
            <h2 class="text-xl font-bold text-yellow-500 mb-4">Items for Courier</h2>
            <?php if (empty($courier_items)): ?>
                <p class="text-gray-600">No courier items are awaiting confirmation.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach ($courier_items as $row): ?>
                        <?php
                        // Calculate ETA for courier items if checkout_date is not null
                        $eta = 'N/A';
                        if (!empty($row['checkout_date'])) {
                            try {
                                $checkout_date = new DateTime((string) $row['checkout_date']);
                                $random_days = rand(3, 5); // A random number between 3 and 5
                                $checkout_date->modify("+{$random_days} days");
                                $eta = $checkout_date->format('Y-m-d H:i:s');
                            } catch (Throwable $e) {
                                $eta = 'N/A';
                            }
                        }
                        ?>
                        <div class="item-card bg-gray-50 p-4 rounded-lg shadow-sm">
                            <h3 class="text-lg font-semibold text-blue-500"><?= e($row['item_name'] ?? '') ?></h3>
                            <p class="text-sm text-gray-600"><strong>Category:</strong> <?= e($row['item_category'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Estimated Time of Arrival (ETA):</strong> <?= e($eta) ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Name:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Phone:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Availability:</strong> <?= e($row['donor_availability'] ?? '') ?></p>
                            <?php if (!empty($row['image'])): ?>
                                <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="w-full h-40 object-cover mt-2 rounded-md">
                            <?php else: ?>
                                <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                    No Image Available
                                </div>
                            <?php endif; ?>

                            <!-- Button to mark item as received -->
                            <form action="<?= e(app_url('/Donor/checkyouritem-donor-side.php')) ?>" method="post" class="mt-4"
                                  onsubmit="return confirm('Have you received this item? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="receive_item_id" value="<?= (int) $row['item_id'] ?>">
                                <button type="submit" class="bg-green-500 text-white px-4 py-2 rounded-md hover:bg-green-600 w-full">
                                    Receive
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Footer -->
    <div class="bg-white shadow-md mt-8">
        <div class="max-w-7xl mx-auto px-4 py-4 text-center text-gray-600">
            <p>&copy; 2025 Benebox. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
