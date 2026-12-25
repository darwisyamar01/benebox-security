<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

// Legacy endpoint: it used to delete the cart on any request (including GET).
// Clearing the cart is a state change, so only accept POST with a valid CSRF token.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('/Donor/view-cart-donor-side.php');
}
require_csrf();

$donor_id = current_user_id();

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM cart_donors WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    security_log('donor_cart_cleared', ['donor_id' => $donor_id, 'rows' => $stmt->rowCount()]);
} catch (PDOException $e) {
    security_log('donor_clear_cart_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
}

// Go back to the donor homepage after the cart has been cleared.
redirect('/Donor/homepage-donor.php');
