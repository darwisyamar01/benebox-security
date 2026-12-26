<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$monthly_limit = 5;

$error_message = '';
$available_items = [];
$completed_items = [];
$courier_details = null;
$courierStepNeeded = false;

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
// been taken by anyone and has no checkout date.
$isAvailable = static function (array $row): bool {
    return strcasecmp((string) ($row['given'] ?? ''), 'No') === 0
        && ($row['taken_by'] ?? null) === null
        && ($row['checkout_date'] ?? null) === null;
};

$etaFor = static function (array $row): string {
    if (($row['delivery_method'] ?? '') !== 'courier' || empty($row['checkout_date'])) {
        return '';
    }
    $ts = strtotime((string) $row['checkout_date']);
    return $ts === false ? '' : date('d/m/Y', $ts + 3 * 86400);
};

try {
    $pdo = db();

    // Checkout is a state change: accept it only from a POST carrying a valid
    // CSRF token. A GET request only renders the confirmation or summary.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (!isset($_POST['confirm_checkout'])) {
            redirect('/Donor/thankyoupage-donor-side.php');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT items_taken_this_month, last_taken_date FROM donor WHERE donor_id = ? FOR UPDATE');
            $stmt->execute([$donor_id]);
            $lockedDonor = $stmt->fetch();
            if (!$lockedDonor) {
                $pdo->rollBack();
                abort(404, 'Donor not found.');
            }

            $stmt = $pdo->prepare(
                "SELECT i.item_id, i.item_name, i.delivery_method, i.given, i.taken_by, i.checkout_date
                 FROM cart_donors c
                 JOIN items i ON c.item_id = i.item_id
                 WHERE c.donor_id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$donor_id]);
            $lockedRows = $stmt->fetchAll();

            $toCheckout = [];
            $needsCourier = false;
            $invalidMethod = false;
            foreach ($lockedRows as $lockedRow) {
                if ($isAvailable($lockedRow)) {
                    $toCheckout[] = $lockedRow;
                    $method = (string) ($lockedRow['delivery_method'] ?? '');
                    if (!in_array($method, ['pickup', 'courier'], true)) {
                        $invalidMethod = true;
                    } elseif ($method === 'courier') {
                        $needsCourier = true;
                    }
                }
            }

            if (!$toCheckout) {
                // Nothing available left to check out (for example a double
                // submission). Show the current state without changing data.
                $pdo->rollBack();
            } elseif ($invalidMethod) {
                $pdo->rollBack();
                $error_message = 'Please select a delivery method for all donors before checking out.';
            } elseif ($needsCourier && !is_array($_SESSION['courier_details'] ?? null)) {
                $pdo->rollBack();
                $error_message = 'Please complete the courier information step before confirming your donation.';
            } else {
                $currentCount = $currentMonthCount(
                    $lockedDonor['items_taken_this_month'] ?? 0,
                    $lockedDonor['last_taken_date'] ?? null
                );

                if ($currentCount + count($toCheckout) > $monthly_limit) {
                    $pdo->rollBack();
                    $error_message = 'You have exceeded your monthly limit of 5 items. Please remove some items from your cart.';
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE items i
                         JOIN cart_donors c ON c.item_id = i.item_id
                         SET i.status = 'Donated', i.taken_by = ?, i.checkout_date = NOW()
                         WHERE c.donor_id = ?
                           AND i.given IN ('No', 'no') AND i.taken_by IS NULL AND i.checkout_date IS NULL"
                    );
                    $stmt->execute([$donor_id, $donor_id]);
                    $checkedOut = $stmt->rowCount();

                    if ($checkedOut <= 0) {
                        $pdo->rollBack();
                        $error_message = 'There are no available items in your cart to check out.';
                    } else {
                        $newCount = $currentCount + $checkedOut;
                        $stmt = $pdo->prepare(
                            'UPDATE donor SET items_taken_this_month = ?, last_taken_date = NOW() WHERE donor_id = ?'
                        );
                        $stmt->execute([$newCount, $donor_id]);
                        $pdo->commit();

                        // Courier details belong to this order only.
                        unset($_SESSION['courier_details']);

                        security_log('donor_checkout_completed', [
                            'donor_id' => $donor_id,
                            'items'    => $checkedOut,
                        ]);

                        redirect('/Donor/thankyoupage-donor-side.php');
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // Load the donor's cart rows joined with the item's owner donor. The owner
    // donor is the one shown on the summary (the donor who donated the item).
    $stmt = $pdo->prepare(
        "SELECT c.id, i.item_id, i.item_name, i.item_description, i.item_category,
                i.pickup_location, i.donation_notes, i.delivery_method, i.status,
                i.checkout_date, i.given, i.taken_by, i.image,
                d.name AS donor_name, d.location AS donor_location,
                d.phone AS donor_phone, d.availability
         FROM cart_donors c
         JOIN items i ON c.item_id = i.item_id
         JOIN donor d ON i.donor_id = d.donor_id
         WHERE c.donor_id = ?
         ORDER BY i.item_id"
    );
    $stmt->execute([$donor_id]);
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        if ($isAvailable($row)) {
            $available_items[] = $row;
            if (($row['delivery_method'] ?? '') === 'courier') {
                $courierStepNeeded = true;
            }
        } elseif (
            ($row['taken_by'] ?? null) !== null
            && (int) $row['taken_by'] === $donor_id
            && ($row['checkout_date'] ?? null) !== null
            && strcasecmp((string) ($row['given'] ?? ''), 'No') === 0
        ) {
            $completed_items[] = $row;
        }
    }

    // Courier details collected by courierdummy-donor-side.php for this order.
    if (isset($_SESSION['courier_details']) && is_array($_SESSION['courier_details'])) {
        $details = $_SESSION['courier_details'];
        $courier_details = [
            'name'        => (string) ($details['name'] ?? ''),
            'address'     => (string) ($details['address'] ?? ''),
            'phone'       => (string) ($details['phone'] ?? ''),
            'biller_code' => (string) ($details['biller_code'] ?? ''),
        ];
    }
} catch (PDOException $e) {
    security_log('donor_thankyou_page_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $error_message = 'We could not load your order right now. Please try again later.';
}

$is_empty = empty($available_items) && empty($completed_items);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thank You - Donor Side</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f4f6f8;
            margin: 0;
            padding: 0;
        }

        .container {
            width: 60%;
            margin: 50px auto;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        h1 {
            text-align: center;
            color: #1e90ff; /* Light blue accent */
            font-size: 28px;
            margin-bottom: 30px;
        }

        .item-group {
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 20px;
        }

        .item-group:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #ddd;
        }

        .item-details {
            flex: 1;
        }

        .item-group h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #1e90ff; /* Light blue accent */
        }

        .item-group p {
            margin: 5px 0;
            color: #333;
        }

        .item-group strong {
            color: #000;
        }

        .button-group {
            text-align: center;
            margin-top: 30px;
        }

        .button-group button {
            padding: 12px 25px;
            background-color: #1e90ff; /* Light blue accent */
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .button-group button:hover {
            background-color: #0077cc; /* Darker blue on hover */
        }
    </style>
</head>
<body>

<div class="container">
    <h1><?= empty($completed_items) ? 'Confirm Your Checkout' : 'Thank You for Using Our System!' ?></h1>

    <?php if ($error_message !== ''): ?>
        <div role="alert" style="margin-bottom: 20px; padding: 12px 15px; border-radius: 5px; background-color: #fdecea; color: #b71c1c; border: 1px solid #f5c6cb;">
            <?= e($error_message) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($completed_items)): ?>
        <p style="text-align: center; color: #555; margin-bottom: 20px;">Your donation has been checked out successfully. Please review the details below.</p>

        <?php foreach ($completed_items as $row): ?>
            <?php
            $estimated_eta = $etaFor($row);
            $methodLabel = (string) ($row['delivery_method'] ?? '');
            ?>
            <div class="item-group">
                <!-- Display Item Image -->
                <?php if (!empty($row['image'])): ?>
                    <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="item-image">
                <?php else: ?>
                    <div class="item-image" style="display: flex; align-items: center; justify-content: center; background-color: #f3f4f6; color: #777; font-size: 13px; text-align: center;">No Image Available</div>
                <?php endif; ?>

                <div class="item-details">
                    <h3><?= e($row['item_name'] ?? '') ?></h3>
                    <p><strong>Description:</strong> <?= e($row['item_description'] ?? '') ?></p>
                    <p><strong>Category:</strong> <?= e($row['item_category'] ?? '') ?></p>
                    <p><strong>Delivery Method:</strong> <?= $methodLabel !== '' ? e(ucfirst($methodLabel)) : 'Not selected' ?></p>
                    <?php if ($methodLabel !== 'courier'): ?>
                        <p><strong>Pickup Location:</strong> <?= e($row['pickup_location'] ?? '') ?></p>
                    <?php endif; ?>
                    <p><strong>Donation Notes:</strong> <?= e($row['donation_notes'] ?? '') ?></p>
                    <p><strong>Donor:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                    <p><strong>Donor Location:</strong> <?= e($row['donor_location'] ?? '') ?></p>
                    <p><strong>Donor Phone:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                    <?php if ($methodLabel === 'pickup'): ?>
                        <p><strong>Donor Availability:</strong> <?= e($row['availability'] ?? '') ?></p>
                    <?php else: ?>
                        <p><strong>Estimated Time of Arrival (ETA):</strong> <?= e($estimated_eta) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Button to go to the homepage and clear the cart -->
        <div class="button-group">
            <form action="<?= e(app_url('/Donor/clear_cart-donor-side.php')) ?>" method="post">
                <?= csrf_field() ?>
                <button type="submit">Go to Homepage</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!empty($available_items)): ?>
        <div style="<?= empty($completed_items) ? '' : 'border-top: 1px solid #eee; margin-top: 30px; padding-top: 25px;' ?>">
            <h2 style="font-size: 22px; color: #1e90ff; text-align: center; margin-bottom: 10px;">Confirm Your Checkout</h2>
            <p style="text-align: center; color: #555; margin-bottom: 20px;">These items are ready to be checked out. Nothing has been changed yet.</p>

            <?php foreach ($available_items as $row): ?>
                <?php $methodLabel = (string) ($row['delivery_method'] ?? ''); ?>
                <div class="item-group">
                    <?php if (!empty($row['image'])): ?>
                        <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="Item Image" class="item-image">
                    <?php else: ?>
                        <div class="item-image" style="display: flex; align-items: center; justify-content: center; background-color: #f3f4f6; color: #777; font-size: 13px; text-align: center;">No Image Available</div>
                    <?php endif; ?>

                    <div class="item-details">
                        <h3><?= e($row['item_name'] ?? '') ?></h3>
                        <p><strong>Description:</strong> <?= e($row['item_description'] ?? '') ?></p>
                        <p><strong>Category:</strong> <?= e($row['item_category'] ?? '') ?></p>
                        <p><strong>Delivery Method:</strong> <?= $methodLabel !== '' ? e(ucfirst($methodLabel)) : 'Not selected' ?></p>
                        <p><strong>Donor:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                        <p><strong>Donor Location:</strong> <?= e($row['donor_location'] ?? '') ?></p>
                        <p><strong>Donor Phone:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if ($courierStepNeeded && $courier_details !== null): ?>
                <div style="background-color: #f9fbfd; border: 1px solid #e0f2ff; border-radius: 10px; padding: 15px; margin-bottom: 20px;">
                    <h3 style="font-size: 18px; color: #1e90ff; margin-bottom: 10px;">Courier Details</h3>
                    <p style="margin: 5px 0; color: #333;"><strong>Name:</strong> <?= e($courier_details['name']) ?></p>
                    <p style="margin: 5px 0; color: #333;"><strong>Address:</strong> <?= e($courier_details['address']) ?></p>
                    <p style="margin: 5px 0; color: #333;"><strong>Phone:</strong> <?= e($courier_details['phone']) ?></p>
                    <p style="margin: 5px 0; color: #333;"><strong>Biller Code:</strong> <?= e($courier_details['biller_code']) ?></p>
                </div>
            <?php endif; ?>

            <?php if ($courierStepNeeded && $courier_details === null): ?>
                <div style="text-align: center;">
                    <p style="color: #b71c1c; margin-bottom: 12px;">Some items use courier delivery. Please enter your courier information before confirming your donation.</p>
                    <a href="<?= e(app_url('/Donor/courierdummy-donor-side.php')) ?>" style="display: inline-block; padding: 12px 25px; background-color: #1e90ff; color: #ffffff; border-radius: 5px; text-decoration: none;">Enter Courier Information</a>
                </div>
            <?php else: ?>
                <div class="button-group" style="margin-top: 20px;">
                    <form action="<?= e(app_url('/Donor/thankyoupage-donor-side.php')) ?>" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="confirm_checkout" value="1">
                        <button type="submit">Confirm &amp; Complete Donation</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($is_empty): ?>
        <p style="text-align: center; color: #555; margin: 20px 0;">Your cart is empty or has no items waiting to be checked out.</p>
        <div class="button-group">
            <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" style="display: inline-block; padding: 12px 25px; background-color: #1e90ff; color: #ffffff; border-radius: 5px; text-decoration: none;">Back to Homepage</a>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
