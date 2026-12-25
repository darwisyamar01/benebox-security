<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

// Legacy GET deletions are no longer performed; deletion requires a POST with CSRF.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('/Donor/profile.php');
}
require_csrf();

$donor_id = current_user_id();

$event_id = post_int('id');
if ($event_id <= 0) {
    $event_id = post_int('event_id');
}
if ($event_id <= 0) {
    abort(400, 'Invalid event ID.');
}

try {
    $pdo = db();

    // Ownership check: only the donor who owns the event may delete it
    $stmt = $pdo->prepare('SELECT id, event_image FROM event WHERE id = ? AND donor_id = ?');
    $stmt->execute([$event_id, $donor_id]);
    $event = $stmt->fetch();

    if (!$event) {
        abort(404, 'Event not found or you do not have permission to delete it.');
    }

    $stmt = $pdo->prepare('DELETE FROM event WHERE id = ? AND donor_id = ?');
    $stmt->execute([$event_id, $donor_id]);

    if ($stmt->rowCount() < 1) {
        abort(404, 'Event not found or you do not have permission to delete it.');
    }

    // Best-effort removal of the event image (restricted to the root uploads/ directory)
    if (!empty($event['event_image'])) {
        $base = basename(str_replace('\\', '/', $event['event_image']));
        if ($base !== '' && $base !== '.' && $base !== '..') {
            @unlink(__DIR__ . '/../uploads/' . $base);
        }
    }

    security_log('donor_event_deleted', ['donor_id' => $donor_id, 'event_id' => $event_id]);
    redirect('/Donor/profile.php');
} catch (PDOException $e) {
    security_log('donor_event_delete_error', ['donor_id' => $donor_id, 'event_id' => $event_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not delete this event right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_event_delete_error', ['donor_id' => $donor_id, 'event_id' => $event_id, 'message' => $e->getMessage()]);
    abort(500, 'We could not delete this event right now. Please try again later.');
}
