<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$event_id = get_int('event_id');
if ($event_id <= 0) {
    abort(400, 'Invalid event ID.');
}

$event = null;

try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM event WHERE id = ? LIMIT 1');
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();
} catch (PDOException $e) {
    security_log('recipient_event_details_load_error', [
        'event_id' => $event_id,
        'message'  => $e->getMessage(),
    ]);
    abort(500, 'We could not load this event right now. Please try again later.');
}

if (!$event) {
    abort(404, 'Event not found.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Details</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .map-container {
            height: 400px;
            border-radius: 8px;
            overflow: hidden;
            margin-left: 20px;
        }
        .flex-container {
            display: flex;
            gap: 20px;
        }
        .left-column {
            flex: 1;
        }
        .right-column {
            flex: 1;
        }
    </style>
</head>
<body class="bg-gray-100">

    <!-- Header -->
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-3xl font-bold text-green-500">Benebox</a>
    </div>

    <!-- Event Details Section -->
    <div class="max-w-7xl mx-auto py-12">
        <div class="flex-container">
            <!-- Left Column: Event Details -->
            <div class="left-column">
                <div class="bg-white p-6 rounded-lg shadow-md">
                    <?php
                    $eventName = (string) ($event['event_name'] ?? '');
                    $eventLocation = (string) ($event['location'] ?? '');
                    $startTs = !empty($event['event_start_date']) ? strtotime((string) $event['event_start_date']) : false;
                    $endTs = !empty($event['event_end_date']) ? strtotime((string) $event['event_end_date']) : false;
                    $startText = $startTs !== false ? date('F j, Y, g:i a', $startTs) : (string) ($event['event_start_date'] ?? 'N/A');
                    $endText = $endTs !== false ? date('F j, Y, g:i a', $endTs) : (string) ($event['event_end_date'] ?? 'N/A');
                    ?>
                    <h2 class="text-2xl font-bold text-blue-800 mb-4"><?= e($eventName) ?></h2>
                    <?php if (!empty($event['event_image'])): ?>
                        <img src="<?= e(image_url('uploads', $event['event_image'])) ?>" alt="<?= e($eventName) ?>" class="w-full h-64 object-cover rounded-lg mb-4">
                    <?php endif; ?>
                    <div class="space-y-4">
                        <p><strong>Description:</strong> <?= nl2br(e((string) ($event['event_description'] ?? ''))) ?></p>
                        <p><strong>Location:</strong> <?= e($eventLocation) ?></p>
                        <p><strong>Organizer:</strong> <?= e($event['organizer_name'] ?? '') ?> (<?= e($event['organizer_contact'] ?? '') ?>)</p>
                        <p><strong>Start Date:</strong> <?= e($startText) ?></p>
                        <p><strong>End Date:</strong> <?= e($endText) ?></p>
                        <p><strong>Advertised by:</strong> <?= e($event['person_advertise'] ?? '') ?></p>
                        <?php if (!empty($event['donor_id'])): ?>
                            <p><strong>Donor:</strong> <a href="<?= e(app_url('/Recipient/donor-profile.php?donor_id=' . (int) $event['donor_id'])) ?>" class="text-blue-600 hover:text-blue-800">View Donor Profile</a></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Location Map Link -->
            <div class="right-column">
                <div class="map-container bg-white p-6 rounded-lg shadow-md flex flex-col items-center justify-center text-center">
                    <h3 class="text-lg font-bold text-gray-700 mb-2">Event Location</h3>
                    <p class="text-gray-600 mb-4"><?= e($eventLocation !== '' ? $eventLocation : 'Location not provided') ?></p>
                    <?php if ($eventLocation !== ''): ?>
                        <a href="https://www.google.com/maps/search/?api=1&amp;query=<?= e(rawurlencode($eventLocation)) ?>" target="_blank" rel="noopener noreferrer" class="bg-blue-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600">
                            Open in Google Maps
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="footer bg-gray-100 py-6 text-center">
        <p>&copy; 2025 BeneBox. All Rights Reserved.</p>
    </div>

</body>
</html>