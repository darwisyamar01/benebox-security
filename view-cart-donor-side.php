<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$monthly_limit = 5;

$error_message = '';
$donors = [];
$unavailable_items = [];
$items_taken_this_month = 0;
$cart_count = 0;
$total_items = 0;
$remaining_limit = 0;
$is_cart_empty = true;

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

// A cart item is still available only when it has not been given away, has not
// been taken by anyone and has no checkout date.
$isAvailable = static function (array $row): bool {
    return strcasecmp((string) ($row['given'] ?? ''), 'No') === 0
        && ($row['taken_by'] ?? null) === null
        && ($row['checkout_date'] ?? null) === null;
};

$allowedMethods = ['pickup', 'courier'];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (isset($_POST['remove_item'])) {
            $cartRowId = post_int('id');
            if ($cartRowId <= 0) {
                $error_message = 'Invalid cart item.';
            } else {
                // Only rows belonging to the logged-in donor can be removed.
                $stmt = $pdo->prepare('DELETE FROM cart_donors WHERE id = ? AND donor_id = ?');
                $stmt->execute([$cartRowId, $donor_id]);
                redirect('/Donor/view-cart-donor-side.php');
            }
        } elseif (isset($_POST['proceed'])) {
            // Handled below once the current cart state has been loaded.
        } elseif (isset($_POST['donor_id']) || isset($_POST['delivery_method'])) {
            // Delivery method may only be changed for items owned by a donor
            // that is actually present in the logged-in donor's cart.
            $targetDonorId = post_int('donor_id');
            $deliveryMethod = post_str('delivery_method');
            if ($targetDonorId <= 0) {
                $error_message = 'Invalid donor selection.';
            } elseif (!in_array($deliveryMethod, $allowedMethods, true)) {
                $error_message = 'Please select a valid delivery method.';
            } else {
                $stmt = $pdo->prepare(
                    "SELECT 1
                     FROM cart_donors c
                     JOIN items i ON c.item_id = i.item_id
                     WHERE c.donor_id = ? AND i.donor_id = ?
                       AND i.given IN ('No', 'no') AND i.taken_by IS NULL AND i.checkout_date IS NULL
                     LIMIT 1"
                );
                $stmt->execute([$donor_id, $targetDonorId]);

                if ($stmt->fetchColumn() === false) {
                    $error_message = 'That donor is not part of your cart.';
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE items i
                         JOIN cart_donors c ON c.item_id = i.item_id
                         SET i.delivery_method = ?
                         WHERE c.donor_id = ? AND i.donor_id = ?
                           AND i.given IN ('No', 'no') AND i.taken_by IS NULL AND i.checkout_date IS NULL"
                    );
                    $stmt->execute([$deliveryMethod, $donor_id, $targetDonorId]);
                    redirect('/Donor/view-cart-donor-side.php');
                }
            }
        } else {
            redirect('/Donor/view-cart-donor-side.php');
        }
    }

    // Logged-in donor's current-month usage.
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

    // Cart rows always belong to the logged-in donor. The donor joined through
    // the item is the owner of the donated item, used for grouping in the UI.
    $stmt = $pdo->prepare(
        "SELECT c.id, i.item_id, i.item_name, i.item_description, i.item_category, i.image,
                i.delivery_method, i.checkout_date, i.given, i.taken_by, i.status,
                d.name AS donor_name, d.donor_id AS item_donor_id
         FROM cart_donors c
         JOIN items i ON c.item_id = i.item_id
         JOIN donor d ON i.donor_id = d.donor_id
         WHERE c.donor_id = ?
         ORDER BY d.donor_id, c.id"
    );
    $stmt->execute([$donor_id]);
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        if (!$isAvailable($row)) {
            $unavailable_items[] = (string) ($row['item_name'] ?? '');
            continue;
        }

        $ownerId = (int) $row['item_donor_id'];
        if (!isset($donors[$ownerId])) {
            $donors[$ownerId] = [
                'donor_name' => (string) ($row['donor_name'] ?? ''),
                'items' => [],
                'delivery_method' => '',
                'has_available_items' => true,
                'missing_method' => false,
            ];
        }

        $method = (string) ($row['delivery_method'] ?? '');
        if (!in_array($method, $allowedMethods, true)) {
            $donors[$ownerId]['missing_method'] = true;
        }
        $donors[$ownerId]['items'][] = $row;
    }

    foreach ($donors as &$group) {
        $firstMethod = (string) ($group['items'][0]['delivery_method'] ?? '');
        $group['delivery_method'] = in_array($firstMethod, $allowedMethods, true) ? $firstMethod : '';
    }
    unset($group);

    $cart_count = 0;
    foreach ($donors as $group) {
        $cart_count += count($group['items']);
    }

    $total_items = $items_taken_this_month + $cart_count;
    $remaining_limit = max(0, $monthly_limit - $total_items);

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['proceed'])) {
        if ($cart_count === 0) {
            $error_message = 'Your cart is empty. Add some items before proceeding.';
        } elseif ($total_items > $monthly_limit) {
            $error_message = 'You have exceeded your monthly limit of 5 items. Please remove some items from your cart.';
        } else {
            $missingMethods = false;
            $hasCourier = false;

            foreach ($donors as $group) {
                if ($group['missing_method']) {
                    $missingMethods = true;
                }
                foreach ($group['items'] as $item) {
                    if (($item['delivery_method'] ?? '') === 'courier') {
                        $hasCourier = true;
                    }
                }
            }

            if ($missingMethods) {
                $error_message = 'Please select a delivery method for all donors before proceeding.';
            } elseif ($hasCourier) {
                redirect('/Donor/courierdummy-donor-side.php');
            } else {
                redirect('/Donor/thankyoupage-donor-side.php');
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_view_cart_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $error_message = 'We could not load your cart right now. Please try again later.';
}

$is_cart_empty = empty($donors);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Cart</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .item-card {
            transition: transform 0.2s ease-in-out;
        }
        .item-card:hover {
            transform: translateY(-5px);
        }

        /* Custom Radio Button Styling */
        .custom-radio {
            display: inline-flex;
            align-items: center;
            cursor: pointer;
            margin-right: 1rem;
        }
        .custom-radio input[type="radio"] {
            display: none; /* Hide the default radio button */
        }
        .custom-radio .radio-dot {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #3b82f6; /* Blue border */
            border-radius: 50%;
            margin-right: 0.5rem;
            position: relative;
            transition: border-color 0.2s ease-in-out;
        }
        .custom-radio input[type="radio"]:checked + .radio-dot {
            border-color: #3b82f6; /* Blue border when selected */
        }
        .custom-radio .radio-dot::after {
            content: '';
            width: 0.75rem;
            height: 0.75rem;
            background-color: #3b82f6; /* Blue fill when selected */
            border-radius: 50%;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            opacity: 0;
            transition: opacity 0.2s ease-in-out;
        }
        .custom-radio input[type="radio"]:checked + .radio-dot::after {
            opacity: 1; /* Show the dot when selected */
        }
        .custom-radio:hover .radio-dot {
            border-color: #2563eb; /* Darker blue on hover */
        }

        /* Highlight section if delivery method is not selected */
        .delivery-method-required {
            border: 2px solid #ef4444; /* Red border */
            padding: 1rem;
            border-radius: 0.5rem;
            margin-top: 1rem;
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Header -->
    <div class="bg-white shadow-md">
        <div class="max-w-7xl mx-auto px-4 py-6 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-blue-500">Your Cart</h1>
            <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">Back to Homepage</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto py-8">
        <!-- Display error message if any -->
        <?php if ($error_message !== ''): ?>
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md">
                <?= e($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- Display remaining limit -->
        <div class="bg-blue-100 p-4 mb-4 rounded-md">
            <?php $month_name = date('F'); ?>
            <?php if ($items_taken_this_month >= $monthly_limit): ?>
                <p class='text-blue-800'>You have taken <?= (int) $items_taken_this_month ?> items this month. You cannot add more items this month (<?= e($month_name) ?>).</p>
            <?php else: ?>
                <p class='text-blue-800'>You have taken <?= (int) $items_taken_this_month ?> items this month. You have <?= (int) $cart_count ?> items in your cart. You can take up to <?= (int) $remaining_limit ?> more items.</p>
            <?php endif; ?>
        </div>

        <?php if ($is_cart_empty): ?>
            <!-- Display message if cart is empty -->
            <div class="text-center">
                <p class="text-xl text-gray-600 mb-4">No items in the cart, start browsing now.</p>
                <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="bg-blue-500 text-white px-6 py-3 rounded-md hover:bg-blue-600">Browse Items</a>
            </div>
        <?php else: ?>
            <!-- Display cart items if cart is not empty -->
            <?php foreach ($donors as $ownerDonorId => $donor): ?>
                <div class="bg-white shadow-md rounded-lg p-6 mb-8">
                    <h2 class="text-xl font-bold text-green-500 mb-4">Donor: <?= e($donor['donor_name']) ?></h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($donor['items'] as $item): ?>
                            <div class="item-card bg-gray-50 p-4 rounded-lg shadow-sm">
                                <h3 class="text-lg font-semibold text-blue-500"><?= e($item['item_name']) ?></h3>
                                <p class="text-sm text-gray-600"><strong>Description:</strong> <?= e($item['item_description'] ?? '') ?></p>
                                <p class="text-sm text-gray-600"><strong>Category:</strong> <?= e($item['item_category'] ?? '') ?></p>
                                <?php if (!empty($item['image'])): ?>
                                    <img src="<?= e(image_url('Donor/uploads', $item['image'])) ?>" alt="Item Image" class="w-full h-40 object-cover mt-2 rounded-md">
                                <?php else: ?>
                                    <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                        No Image Available
                                    </div>
                                <?php endif; ?>
                                <!-- Remove Item Button -->
                                <form action="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" method="post" class="mt-4">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" name="remove_item" class="bg-red-500 text-white px-4 py-2 rounded-md hover:bg-red-600">
                                        Remove Item
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Delivery Method Selection (Only show if donor has available items) -->
                    <?php if ($donor['has_available_items']): ?>
                        <form action="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" method="post" class="mt-4 js-delivery-form" data-donor-name="<?= e($donor['donor_name']) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="donor_id" value="<?= (int) $ownerDonorId ?>">
                            <div class="flex items-center space-x-4">
                                <label class="custom-radio">
                                    <input type="radio" name="delivery_method" value="pickup" class="form-radio" <?= $donor['delivery_method'] === 'pickup' ? 'checked' : '' ?> required>
                                    <span class="radio-dot"></span>
                                    <span class="ml-2">Pickup</span>
                                </label>
                                <label class="custom-radio">
                                    <input type="radio" name="delivery_method" value="courier" class="form-radio" <?= $donor['delivery_method'] === 'courier' ? 'checked' : '' ?> required>
                                    <span class="radio-dot"></span>
                                    <span class="ml-2">Courier</span>
                                </label>
                                <button type="submit" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">
                                    Update Delivery Method
                                </button>
                            </div>
                        </form>

                        <!-- Highlight if delivery method is not selected -->
                        <?php if (empty($donor['delivery_method'])): ?>
                            <div class="delivery-method-required mt-4">
                                <p class="text-red-500 font-semibold">Please select a delivery method for this donor.</p>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="mt-4">
                            <p class="text-red-500 font-semibold">All items from this donor have been checked out by another user.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <!-- Proceed Button -->
            <div class="text-center mt-8">
                <form action="<?= e(app_url('/Donor/view-cart-donor-side.php')) ?>" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" name="proceed" class="bg-green-500 text-white px-6 py-3 rounded-md hover:bg-green-600 <?= $is_cart_empty ? 'opacity-50 cursor-not-allowed' : '' ?>" <?= $is_cart_empty ? 'disabled' : '' ?>>
                        Proceed
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- JavaScript to show alert for unavailable items -->
    <?php if (!empty($unavailable_items)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const unavailableItems = <?= js($unavailable_items) ?>;
                if (unavailableItems.length > 0) {
                    alert("The following items have been checked out by another user and are no longer available:\n\n" + unavailableItems.join("\n"));
                }
            });
        </script>
    <?php endif; ?>

    <!-- JavaScript to show confirmation box for selected delivery method -->
    <script>
        document.querySelectorAll('.js-delivery-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const donorName = form.getAttribute('data-donor-name') || 'this donor';
                const checked = form.querySelector('input[name="delivery_method"]:checked');
                const deliveryMethod = checked ? checked.value : '';
                if (!window.confirm('You have selected ' + deliveryMethod + ' as the delivery method for ' + donorName + '. Is this correct?')) {
                    event.preventDefault();
                }
            });
        });
    </script>
</body>
</html>
