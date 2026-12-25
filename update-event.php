<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$event_id = get_int('event_id');
$event = null;

try {
    $pdo = db();

    if ($event_id <= 0) {
        redirect('/Admin/manage-events.php');
    }

    // Load the event (also after a failed POST so the form stays populated).
    $stmt = $pdo->prepare('SELECT * FROM event WHERE id = ? LIMIT 1');
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();
    if (!$event) {
        redirect('/Admin/manage-events.php');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $event_name = post_str('event_name');
        $event_description = post_str('event_description');
        $location = post_str('location');
        $organizer_name = post_str('organizer_name');
        $organizer_contact = post_str('organizer_contact');
        $event_status = post_str('event_status');

        if ($event_name === '' || strlen($event_name) > 255
            || $event_description === '' || strlen($event_description) > 5000
            || $location === '' || strlen($location) > 255
            || $organizer_name === '' || strlen($organizer_name) > 255
            || $organizer_contact === '' || strlen($organizer_contact) > 255
            || !in_array($event_status, ['Upcoming', 'Ongoing', 'Completed'], true)
        ) {
            $error = 'Please fill in all fields with valid values.';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE event SET event_name = ?, event_description = ?, location = ?, organizer_name = ?, organizer_contact = ?, event_status = ? WHERE id = ?'
            );
            $stmt->execute([$event_name, $event_description, $location, $organizer_name, $organizer_contact, $event_status, $event_id]);
            security_log('admin_event_updated', ['admin_id' => current_user_id(), 'event_id' => $event_id]);
            redirect('/Admin/manage-events.php');
        }
    }
} catch (PDOException $e) {
    security_log('admin_update_event_error', ['message' => $e->getMessage()]);
    $error = 'We could not update this event right now. Please try again later.';
}

if (!$event) {
    $event = [
        'event_name' => '', 'event_description' => '', 'location' => '',
        'organizer_name' => '', 'organizer_contact' => '', 'event_status' => 'Upcoming',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Event</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>

<body class="bg-gray-100">

    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <!-- Admin profile picture -->
                        <img src="path/to/admin/profile.jpg" alt="Admin Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Update Event Details</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <form method="POST" action="<?= e(app_url('/Admin/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Update Event Form -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700 mb-4">Update Event - <?= htmlspecialchars($event['event_name']) ?></h3>

                <?php if ($error !== ''): ?><p class="text-red-600 mb-4"><?= e($error) ?></p><?php endif; ?>
                <!-- Event Update Form -->
                <form method="POST" action="<?= e(app_url('/Admin/update-event.php?event_id=' . $event_id)) ?>" class="space-y-4">
                    <?= csrf_field() ?>
                    <div>
                        <label for="event_name" class="block text-sm font-medium text-gray-700">Event Name</label>
                        <input type="text" id="event_name" name="event_name" value="<?= htmlspecialchars($event['event_name']) ?>" class="w-full p-2 border border-gray-300 rounded-md" required>
                    </div>

                    <div>
                        <label for="event_description" class="block text-sm font-medium text-gray-700">Event Description</label>
                        <textarea id="event_description" name="event_description" class="w-full p-2 border border-gray-300 rounded-md" required><?= htmlspecialchars($event['event_description']) ?></textarea>
                    </div>

                    <div>
                        <label for="location" class="block text-sm font-medium text-gray-700">Location</label>
                        <input type="text" id="location" name="location" value="<?= htmlspecialchars($event['location']) ?>" class="w-full p-2 border border-gray-300 rounded-md" required>
                    </div>

                    <div>
                        <label for="organizer_name" class="block text-sm font-medium text-gray-700">Organizer Name</label>
                        <input type="text" id="organizer_name" name="organizer_name" value="<?= htmlspecialchars($event['organizer_name']) ?>" class="w-full p-2 border border-gray-300 rounded-md" required>
                    </div>

                    <div>
                        <label for="organizer_contact" class="block text-sm font-medium text-gray-700">Organizer Contact</label>
                        <input type="text" id="organizer_contact" name="organizer_contact" value="<?= htmlspecialchars($event['organizer_contact']) ?>" class="w-full p-2 border border-gray-300 rounded-md" required>
                    </div>

                    <div>
                        <label for="event_status" class="block text-sm font-medium text-gray-700">Event Status</label>
                        <select id="event_status" name="event_status" class="w-full p-2 border border-gray-300 rounded-md" required>
                            <option value="Upcoming" <?= $event['event_status'] == 'Upcoming' ? 'selected' : '' ?>>Upcoming</option>
                            <option value="Ongoing" <?= $event['event_status'] == 'Ongoing' ? 'selected' : '' ?>>Ongoing</option>
                            <option value="Completed" <?= $event['event_status'] == 'Completed' ? 'selected' : '' ?>>Completed</option>
                        </select>
                    </div>

                    <div>
                        <button type="submit" name="update_event" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">Update Event</button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</body>

</html>