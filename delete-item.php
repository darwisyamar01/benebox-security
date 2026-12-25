<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

// Legacy GET deletions are no longer performed; deletion requires a POST with CSRF.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('/Donor/profile.php');
}
require_csrf();

$donor_id = current_user_id();

$item_id = post_int('id');
if ($item_id <= 0) {
    $item_id = post_int('item_id');
}
if ($item_id <= 0) {
    abort(400, 'Invalid item ID.');
}

try {
    $pdo = db();

    // Ownership check: the item must belong to the logged-in donor
    $stmt = $pdo->prepare('SELECT item_id, image FROM items WHERE item_id = ? AND donor_id = ?');
    $stmt->execute([$item_id, $donor_id]);
    $item = $stmt->fetch();

    if (!$item) {
        abort(404, 'Item not found or you do not have permission to delete it.');
    }

    $pdo->beginTransaction();

    // Remove cart entries that reference this item
    $stmt = $pdo->prepare('DELETE FROM cart_donors WHERE item_id = ?');
    $stmt->execute([$item_id]);

    // Delete the item itself (owner-scoped)
    $stmt = $pdo->prepare('DELETE FROM items WHERE item_id = ? AND donor_id = ?');
    $stmt->execute([$item_id, $donor_id]);
    $deleted = $stmt->rowCount();

    $pdo->commit();

    if ($deleted < 1) {
        abort(404, 'Item not found or you do not have permission to delete it.');
    }

    // Best-effort removal of the item image (restricted to Donor/uploads)
    if (!empty($item['image'])) {
        $base = basename(str_replace('\\', '/', $item['image']));
        if ($base !== '' && $base !== '.' && $base !== '..') {
            @unlink(__DIR__ . '/uploads/' . $base);
        }
    }

    security_log('donor_item_deleted', ['donor_id' => $donor_id, 'item_id' => $item_id]);
    redirect('/Donor/manage-item-donor-side.php');
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    security_log('donor_item_delete_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not delete this item right now. Please try again later.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    security_log('donor_item_delete_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not delete this item right now. Please try again later.');
}
