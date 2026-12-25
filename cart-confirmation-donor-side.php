<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$monthly_limit = 5;

$error_message = '';
$success_message = '';
$item = null;
$item_in_cart = false;
$items_taken_this_month = 0;
$cart_count = 0;
$remaining_limit = 0;

$item_id = get_int('item_id');
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

// The stored counter only belongs to the current period when last_taken_date is
// in the same calendar month AND year as today; otherwise it is treated as zero.
$currentMonthCount = static function ($count, $lastTaken): int {
    if ($lastTaken === null || $lastTaken === '') {
        return 0;
    }
    $ts = strtotime((string) $lastTaken);
    if ($ts === false || date('Y-m', $ts) !== date('Y-m')) {
        return 0;
    }
    return (int) $count;
};

// A cart item can only be checked out when it has not been given yet, has not
// been taken by another person and has no checkout date.
$isAvailableItem = static function ($row): bool {
    return is_array($row)
        && strcasecmp((string) ($row['given'] ?? ''), 'No') === 0
        && ($row['taken_by'] ?? null) === null
        && ($row['checkout_date'] ?? null) === null;
};

try {
    $pdo = db();

    // Fetch item details
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.donor_id, i.item_name, i.item_description, i.image,
                i.given, i.taken_by, i.checkout_date, d.name AS donor_name
         FROM items i
         LEFT JOIN donor d ON d.donor_id = i.donor_id
         WHERE i.item_id = ?
         LIMIT 1"
    );
    $stmt->execute([$item_id]);
    $item = $stmt->fetch() ?: null;

    // Fetch the donor's current-month usage.
    $stmt = $pdo->prepare('SELECT items_taken_this_month, last_taken_date FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donorRow = $stmt->fetch();
    if (!$donorRow) {
        abort(404, 'Donor not found.');
    }
    $items_taken_this_month = $currentMonthCount(
        $donorRow['items_taken_this_month'] ?? 0,
        $donorRow['last_taken_date'] ?? null
    );

    // Number of available items currently in the donor's cart.
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM cart_donors c
         JOIN items i ON i.item_id = c.item_id
         WHERE c.donor_id = ? AND i.given IN ('No', 'no') AND i.taken_by IS NULL AND i.checkout_date IS NULL"
    );
    $stmt->execute([$donor_id]);
    $cart_count = (int) $stmt->fetchColumn();

    $total_items = $items_taken_this_month + $cart_count;
    $remaining_limit = max(0, $monthly_limit - $total_items);

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (!$item) {
            $error_message = 'Item not found.';
        } elseif ((int) $item['donor_id'] === $donor_id) {
            $error_message = 'You cannot add your own item to your cart.';
        } elseif (!$isAvailableItem($item)) {
            $error_message = 'This item is no longer available.';
        } elseif ($total_items >= $monthly_limit) {
            $error_message = 'You have reached your monthly limit of 5 items. You cannot add more items to your cart.';
        } else {
            // Check if the item is already in the donor's cart.
            $stmt = $pdo->prepare('SELECT id FROM cart_donors WHERE item_id = ? AND donor_id = ? LIMIT 1');
            $stmt->execute([$item_id, $donor_id]);
            $item_in_cart = $stmt->fetchColumn() !== false;

            // Only the explicit "Yes, Add to Cart" confirmation inserts the row.
            if (!$item_in_cart && isset($_POST['confirm'])) {
                $pdo->beginTransaction();
                try {
                    // Re-check the monthly limit and item availability under lock so
                    // the limit cannot be bypassed by concurrent requests.
                    $lockDonor = $pdo->prepare(
                        'SELECT items_taken_this_month, last_taken_date FROM donor WHERE donor_id = ? FOR UPDATE'
                    );
                    $lockDonor->execute([$donor_id]);
                    $lockedDonor = $lockDonor->fetch();
                    if (!$lockedDonor) {
                        throw new RuntimeException('donor_missing');
                    }
                    $lockedTaken = $currentMonthCount(
                        $lockedDonor['items_taken_this_month'] ?? 0,
                        $lockedDonor['last_taken_date'] ?? null
                    );

                    $lockCart = $pdo->prepare(
                        "SELECT c.id
                         FROM cart_donors c
                         JOIN items i ON i.item_id = c.item_id
                         WHERE c.donor_id = ? AND i.given IN ('No', 'no') AND i.taken_by IS NULL AND i.checkout_date IS NULL
                         FOR UPDATE"
                    );
                    $lockCart->execute([$donor_id]);
                    $lockedCartCount = count($lockCart->fetchAll());

                    if ($lockedTaken + $lockedCartCount >= $monthly_limit) {
                        $pdo->rollBack();
                        $error_message = 'You have reached your monthly limit of 5 items. You cannot add more items to your cart.';
                    } else {
                        $lockItem = $pdo->prepare(
                            'SELECT item_id, donor_id, given, taken_by, checkout_date FROM items WHERE item_id = ? FOR UPDATE'
                        );
                        $lockItem->execute([$item_id]);
                        $lockedItem = $lockItem->fetch();

                        if (!$isAvailableItem($lockedItem) || (int) $lockedItem['donor_id'] === $donor_id) {
                            $pdo->rollBack();
                            $error_message = 'This item is no longer available.';
                        } else {
                            $dup = $pdo->prepare(
                                'SELECT id FROM cart_donors WHERE item_id = ? AND donor_id = ? LIMIT 1 FOR UPDATE'
                            );
                            $dup->execute([$item_id, $donor_id]);

                            if ($dup->fetchColumn() !== false) {
                                $pdo->rollBack();
                                $item_in_cart = true;
                            } else {
                                // Cart rows always belong to the session donor.
                                $insert = $pdo->prepare(
                                    'INSERT INTO cart_donors (item_id, donor_id, quantity) VALUES (?, ?, ?)'
                                );
                                $insert->execute([$item_id, $donor_id, 1]);
                                $pdo->commit();

                                security_log('donor_cart_item_added', [
                                    'donor_id' => $donor_id,
                                    'item_id' => $item_id,
                                ]);
                                $success_message = 'Item added to cart successfully!';
                            }
                        }
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    security_log('donor_cart_add_error', [
                        'donor_id' => $donor_id,
                        'item_id' => $item_id,
                        'message' => $e->getMessage(),
                    ]);
                    $error_message = 'We could not add this item to your cart right now. Please try again later.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    security_log('donor_cart_add_error', [
                        'donor_id' => $donor_id,
                        'item_id' => $item_id,
                        'message' => $e->getMessage(),
                    ]);
                    $error_message = 'We could not add this item to your cart right now. Please try again later.';
                }
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_cart_confirmation_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
    $error_message = 'We could not load this item right now. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cart Confirmation</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <?php if ($success_message !== ''): ?>
                <!-- Success Message -->
                <div class="bg-blue-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold"><?= e($success_message) ?></h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php elseif ($error_message !== ''): ?>
                <!-- Error Message -->
                <div class="bg-red-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold"><?= e($error_message) ?></h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php elseif ($item_in_cart): ?>
                <!-- Item Already in Cart Message -->
                <div class="bg-blue-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold">The item is already in your cart.</h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php elseif (!$item): ?>
                <!-- Item Not Found -->
                <div class="bg-red-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold">Item not found.</h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php else: ?>
                <!-- Confirmation Prompt -->
                <div class="bg-blue-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold">Are you sure you want to add this item to your cart?</h2>
                    <p class="mt-4">Item: <?= e($item['item_name'] ?? '') ?></p>
                    <p class="mt-4">You have <?= (int) $cart_count ?> items in your cart and have taken <?= (int) $items_taken_this_month ?> items this month.</p>
                    <p class="mt-4">You can add up to <?= (int) $remaining_limit ?> more items this month.</p>
                    <div class="mt-4">
                        <form method="post" action="<?= e(app_url('/Donor/cart-confirmation-donor-side.php?item_id=' . $item_id)) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" name="confirm" value="1" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">Yes, Add to Cart</button>
                            <a href="<?= e(app_url('/Donor/item-details-donor-side.php?item_id=' . $item_id)) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">No, Go Back</a>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
