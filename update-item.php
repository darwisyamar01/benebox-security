<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

// This endpoint only accepts POST requests; never mutate state on GET.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('/Donor/profile.php');
}
require_csrf();

$donor_id = current_user_id();

$item_id = post_int('item_id');
if ($item_id <= 0) {
    $item_id = get_int('id');
}
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

$item_name = post_str('item_name');
$item_description = post_str('item_description');
$item_category = post_str('item_category');
$condition = post_str('condition');
$pickup_location = post_str('pickup_location');
$donation_notes = post_str('donation_notes');

$errors = [];
if ($item_name === '' || strlen($item_name) > 255) {
    $errors[] = 'Please enter a valid item name (maximum 255 characters).';
}
if (strlen($item_description) > 2000) {
    $errors[] = 'Description is too long (maximum 2000 characters).';
}
if ($item_category === '' || strlen($item_category) > 100) {
    $errors[] = 'Please enter a valid item category (maximum 100 characters).';
}
if (!in_array($condition, ['New', 'Good', 'Fair', 'Worn'], true)) {
    $errors[] = 'Please choose a valid condition.';
}
if (strlen($pickup_location) > 255) {
    $errors[] = 'Pickup location is too long (maximum 255 characters).';
}
if (strlen($donation_notes) > 1000) {
    $errors[] = 'Donation notes are too long (maximum 1000 characters).';
}

if ($errors) {
    abort(400, implode(' ', $errors));
}

try {
    $pdo = db();

    // Ownership check
    $stmt = $pdo->prepare('SELECT item_id FROM items WHERE item_id = ? AND donor_id = ?');
    $stmt->execute([$item_id, $donor_id]);
    if (!$stmt->fetch()) {
        abort(404, 'Item not found or you do not have permission to update this item.');
    }

    $stmt = $pdo->prepare(
        'UPDATE items
         SET item_name = ?, item_description = ?, item_category = ?, `condition` = ?,
             pickup_location = ?, donation_notes = ?
         WHERE item_id = ? AND donor_id = ?'
    );
    $stmt->execute([
        $item_name,
        $item_description,
        $item_category,
        $condition,
        $pickup_location,
        $donation_notes,
        $item_id,
        $donor_id,
    ]);

    security_log('donor_item_updated', ['donor_id' => $donor_id, 'item_id' => $item_id]);
    redirect('/Donor/manage-item-donor-side.php?id=' . $item_id);
} catch (PDOException $e) {
    security_log('donor_item_update_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not update this item right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_item_update_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not update this item right now. Please try again later.');
}
