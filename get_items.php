<?php
require_once __DIR__ . '/../security.php';
require_role('recipient', true);
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    json_error(405, 'Method not allowed.');
}

$donor_id = get_int('donor_id');
if ($donor_id <= 0) {
    json_error(400, 'Invalid donor ID.');
}

try {
    $pdo = db();
    // Items donated by the selected donor where 'given' = 'yes'
    $stmt = $pdo->prepare("SELECT item_id, item_name FROM items WHERE donor_id = ? AND given = 'yes'");
    $stmt->execute([$donor_id]);
    $items = $stmt->fetchAll();
} catch (Throwable $e) {
    security_log('get_items_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    json_error(500, 'Could not load items right now.');
}

echo json_encode($items);
exit;
