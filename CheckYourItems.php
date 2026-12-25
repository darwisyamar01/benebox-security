<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$error = '';
$pickup_items = [];
$courier_items = [];

try {
    $pdo = db();

    // Handle "Receive" button click
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $item_id = post_int('receive_item_id');
        if ($item_id <= 0) {
            $error = 'Invalid request. Please try again.';
        } else {
            // Only the recipient who has taken the item may mark it as received.
            $stmt = $pdo->prepare(
                "SELECT item_id, donor_id
                 FROM items
                 WHERE item_id = ? AND taken_by = ? AND given = 'No'
                   AND delivery_method IN ('pickup', 'courier')
                 LIMIT 1"
            );
            $stmt->execute([$item_id, $recipient_id]);
            $ownedItem = $stmt->fetch();

            if (!$ownedItem) {
                $error = 'That item is not available to be marked as received.';
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE items SET given = 'Yes'
                     WHERE item_id = ? AND taken_by = ? AND given = 'No'"
                );
                $stmt->execute([$item_id, $recipient_id]);
                security_log('recipient_item_received', [
                    'recipient_id' => $recipient_id,
                    'item_id'      => $item_id,
                ]);
                redirect(
                    '/Recipient/review_form.php?item_id=' . (int) $ownedItem['item_id']
                    . '&donor_id=' . (int) $ownedItem['donor_id']
                    . '&recipient_id=' . (int) $recipient_id
                );
            }
        }
    }

    // Items for pickup
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.item_name, i.item_category, i.image, i.pickup_location,
                i.checkout_date, d.name AS donor_name, d.phone AS donor_phone,
                d.availability AS donor_availability, d.donor_id
         FROM items i
         LEFT JOIN donor d ON i.donor_id = d.donor_id
         WHERE i.given = 'No' AND i.taken_by = ? AND i.delivery_method = 'pickup'"
    );
    $stmt->execute([$recipient_id]);
    $pickup_items = $stmt->fetchAll();

    // Items for courier
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.item_name, i.item_category, i.image, i.checkout_date,
                d.name AS donor_name, d.phone AS donor_phone,
                d.availability AS donor_availability, d.donor_id
         FROM items i
         LEFT JOIN donor d ON i.donor_id = d.donor_id
         WHERE i.given = 'No' AND i.taken_by = ? AND i.delivery_method = 'courier'"
    );
    $stmt->execute([$recipient_id]);
    $courier_items = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_check_items_error', ['message' => $e->getMessage()]);
    $error = 'We could not load your items right now. Please try again later.';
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
            <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">Back to Homepage</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto py-8">
        <?php if ($error !== ''): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-md mb-6"><?= e($error) ?></div>
        <?php endif; ?>
        <!-- Pickup Items Section -->
        <div class="bg-white shadow-md rounded-lg p-6 mb-8">
            <h2 class="text-xl font-bold text-green-500 mb-4">Items for Pickup</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if (count($pickup_items) > 0): ?>
                    <?php foreach ($pickup_items as $row): ?>
                        <div class="item-card bg-gray-50 p-4 rounded-lg shadow-sm">
                            <h3 class="text-lg font-semibold text-blue-500"><?= e($row['item_name'] ?? '') ?></h3>
                            <p class="text-sm text-gray-600"><strong>Category:</strong> <?= e($row['item_category'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Pickup Location:</strong> <?= e($row['pickup_location'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Name:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Phone:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                            <p class="text-sm text-gray-600"><strong>Donor Availability:</strong> <?= e($row['donor_availability'] ?? '') ?></p>
                            <?php if (!empty($row['image'])): ?>
                                <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="w-full h-32 object-contain mt-2 rounded-md">
                            <?php else: ?>
                                <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                    No Image Available
                                </div>
                            <?php endif; ?>

                            <!-- Button to mark item as received -->
                            <form action="<?= e(app_url('/Recipient/CheckYourItems.php')) ?>" method="post" class="mt-4">
                                <?= csrf_field() ?>
                                <input type="hidden" name="receive_item_id" value="<?= (int) ($row['item_id'] ?? 0) ?>">
                                <button type="submit" class="bg-green-500 text-white px-4 py-2 rounded-md hover:bg-green-600 w-full">
                                    Receive
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-gray-600">No item yet</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Courier Items Section -->
        <div class="bg-white shadow-md rounded-lg p-6">
            <h2 class="text-xl font-bold text-yellow-500 mb-4">Items for Courier</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if (count($courier_items) > 0): ?>
                    <?php foreach ($courier_items as $row): ?>
                        <?php
                        $eta = 'N/A';
                        if (!empty($row['checkout_date'])) {
                            try {
                                $checkout_date = new DateTime((string) $row['checkout_date']);
                                $random_days = rand(3, 5);
                                $checkout_date->modify("+$random_days days");
                                $eta = $checkout_date->format('Y-m-d H:i:s');
                            } catch (Throwable $ex) {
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
                                <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="w-full h-32 object-contain mt-2 rounded-md">
                            <?php else: ?>
                                <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                    No Image Available
                                </div>
                            <?php endif; ?>

                            <!-- Button to mark item as received -->
                            <form action="<?= e(app_url('/Recipient/CheckYourItems.php')) ?>" method="post" class="mt-4">
                                <?= csrf_field() ?>
                                <input type="hidden" name="receive_item_id" value="<?= (int) ($row['item_id'] ?? 0) ?>">
                                <button type="submit" class="bg-green-500 text-white px-4 py-2 rounded-md hover:bg-green-600 w-full">
                                    Receive
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-gray-600">No item yet</p>
                <?php endif; ?>
            </div>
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