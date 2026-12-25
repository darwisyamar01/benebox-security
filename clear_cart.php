<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

// Clearing the cart is a state change: only accept POST with a valid CSRF token.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('/Recipient/view-cart.php');
}

require_csrf();

$recipient_id = current_user_id();

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM cart WHERE recipient_id = ?');
    $stmt->execute([$recipient_id]);
    security_log('recipient_cart_cleared', ['recipient_id' => $recipient_id]);
} catch (PDOException $e) {
    security_log('recipient_clear_cart_error', ['message' => $e->getMessage()]);
}

redirect('/Recipient/view-cart.php');
