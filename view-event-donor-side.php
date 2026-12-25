<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$event_id = get_int('id');
if ($event_id <= 0) {
    $event_id = get_int('event_id');
}
if ($event_id <= 0) {
    abort(400, 'Invalid event ID.');
}

try {
    $pdo = db();

    $stmt = $pdo->prepare('SELECT * FROM event WHERE id = ?');
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();

    if (!$event) {
        abort(404, 'Event not found.');
    }
} catch (PDOException $e) {
    security_log('donor_view_event_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this event right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_view_event_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this event right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Event - Donor Side</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>

<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Event Details Section -->
            <div class="bg-white shadow-md rounded-md p-6">
                <h1 class="text-2xl font-bold text-gray-700 mb-4">Event Details</h1>

                <?php if (!empty($event['event_image'])): ?>
                    <div class="mb-4">
                        <img src="<?= e(image_url('uploads', $event['event_image'])) ?>" alt="<?= e($event['event_name'] ?? 'Event Image') ?>" class="w-full max-h-80 object-cover rounded-md">
                    </div>
                <?php endif; ?>

                <!-- Event Name -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Event Name</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e($event['event_name'] ?? '') ?></p>
                </div>

                <!-- Event Description -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Event Description</label>
                    <p class="mt-1 text-sm text-gray-900"><?= nl2br(e($event['event_description'] ?? '')) ?></p>
                </div>

                <!-- Event Start Date -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Start Date</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e($event['event_start_date'] ?? '') ?></p>
                </div>

                <!-- Event End Date -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">End Date</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e($event['event_end_date'] ?? '') ?></p>
                </div>

                <!-- Event Location -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Location</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e($event['location'] ?? '') ?></p>
                </div>

                <!-- Event Organizer -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Organizer</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e(($event['organizer_name'] ?? '') !== '' ? $event['organizer_name'] : ($event['person_advertise'] ?? '')) ?></p>
                </div>

                <!-- Event Status -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Status</label>
                    <p class="mt-1 text-sm text-gray-900"><?= e($event['event_status'] ?? '') ?></p>
                </div>

                <!-- Action Buttons -->
                <div class="flex space-x-4 mt-6 items-center">
                    <form action="<?= e(app_url('/Donor/delete-event.php')) ?>" method="POST" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
                        <button type="submit" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none" onclick="return confirm('Are you sure you want to delete this event?');">Delete Event</button>
                    </form>
                    <a href="<?= e(app_url('/Donor/edit-event.php?id=' . (int) $event['id'])) ?>" class="px-4 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">Edit Event</a>
                    <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="px-4 py-2 bg-gray-600 text-white font-semibold rounded-md hover:bg-gray-500 focus:outline-none">Back to Profile</a>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
