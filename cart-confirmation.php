<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$monthly_limit = 5;
$is_post = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

if ($is_post) {
    require_csrf();
}

// item_id may arrive via GET from item-details.php or via the POST form.
$item_id = get_int('item_id');
if ($is_post && post_int('item_id') > 0) {
    $item_id = post_int('item_id');
}
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

$error_message = '';
$success_message = '';
$item = null;
$item_in_cart = false;
$item_available = false;
$items_taken_this_month = 0;
$cart_count = 0;
$total_items = 0;
$remaining_limit = 0;

try {
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT item_id, item_name, item_description, image, checkout_date
         FROM items WHERE item_id = ?'
    );
    $stmt->execute([$item_id]);
    $item = $stmt->fetch();
    if (!$item) {
        abort(404, 'Item not found.');
    }
    $item_available = ($item['checkout_date'] === null);

    // Monthly usage counts only items the recipient already has taken plus
    // available items currently in the cart.
    $stmt = $pdo->prepare('SELECT items_taken_this_month FROM recipient WHERE id = ?');
    $stmt->execute([$recipient_id]);
    $items_taken_this_month = (int) ($stmt->fetchColumn() ?: 0);

    $cart_count_sql = "SELECT COUNT(*)
                       FROM cart c
                       JOIN items i ON c.item_id = i.item_id
                       WHERE c.recipient_id = ? AND i.checkout_date IS NULL";
    $stmt = $pdo->prepare($cart_count_sql);
    $stmt->execute([$recipient_id]);
    $cart_count = (int) $stmt->fetchColumn();

    $total_items = $items_taken_this_month + $cart_count;
    $remaining_limit = max(0, $monthly_limit - $total_items);

    if ($is_post) {
        if (!$item_available) {
            $error_message = 'This item is no longer available.';
        } elseif ($total_items >= $monthly_limit) {
            $error_message = 'You have reached your monthly limit of 5 items. You cannot add more items to your cart.';
        } else {
            $pdo->beginTransaction();

            // Lock the recipient row so concurrent requests cannot exceed the limit.
            $stmt = $pdo->prepare('SELECT items_taken_this_month FROM recipient WHERE id = ? FOR UPDATE');
            $stmt->execute([$recipient_id]);
            $takenLocked = (int) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare($cart_count_sql);
            $stmt->execute([$recipient_id]);
            $cartCountLocked = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare('SELECT 1 FROM cart WHERE item_id = ? AND recipient_id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$item_id, $recipient_id]);
            $alreadyInCart = (bool) $stmt->fetchColumn();

            if ($alreadyInCart) {
                $pdo->rollBack();
                $item_in_cart = true;
            } elseif (($takenLocked + $cartCountLocked) >= $monthly_limit) {
                $pdo->rollBack();
                $error_message = 'You have reached your monthly limit of 5 items. You cannot add more items to your cart.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO cart (item_id, recipient_id, quantity) VALUES (?, ?, ?)');
                $stmt->execute([$item_id, $recipient_id, 1]);
                $pdo->commit();
                $success_message = 'Item added to cart successfully!';
                $item_in_cart = true;
                security_log('recipient_cart_item_added', [
                    'recipient_id' => $recipient_id,
                    'item_id'      => $item_id,
                ]);
            }
        }
    } else {
        if (!$item_available) {
            $error_message = 'This item is no longer available.';
        } elseif ($total_items >= $monthly_limit) {
            $error_message = 'You have reached your monthly limit of 5 items. You cannot add more items to your cart.';
        } else {
            $stmt = $pdo->prepare('SELECT 1 FROM cart WHERE item_id = ? AND recipient_id = ? LIMIT 1');
            $stmt->execute([$item_id, $recipient_id]);
            $item_in_cart = (bool) $stmt->fetchColumn();
        }
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    security_log('recipient_cart_confirmation_error', ['message' => $e->getMessage()]);
    $error_message = 'We could not update your cart right now. Please try again later.';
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
                        <a href="<?= e(app_url('/Recipient/view-cart.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php elseif ($error_message !== ''): ?>
                <!-- Error Message -->
                <div class="bg-red-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold"><?= e($error_message) ?></h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Recipient/view-cart.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
                    </div>
                </div>
            <?php elseif ($item_in_cart): ?>
                <!-- Item Already in Cart Message -->
                <div class="bg-blue-600 p-4 rounded-md text-center text-white">
                    <h2 class="text-2xl font-bold">The item is already in your cart.</h2>
                    <div class="mt-4">
                        <a href="<?= e(app_url('/Recipient/view-cart.php')) ?>" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">View Cart</a>
                        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">Back to Homepage</a>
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
                        <form method="POST" action="<?= e(app_url('/Recipient/cart-confirmation.php?item_id=' . (int) $item_id)) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="item_id" value="<?= (int) $item_id ?>">
                            <button type="submit" name="confirm" value="1" class="inline-block bg-green-600 text-white px-6 py-3 rounded-md">Yes, Add to Cart</button>
                            <a href="<?= e(app_url('/Recipient/item-details.php?item_id=' . (int) $item_id)) ?>" class="inline-block bg-gray-600 text-white px-6 py-3 rounded-md">No, Go Back</a>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
