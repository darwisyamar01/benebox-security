<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$not_approved_events = [];
$approved_events = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (isset($_POST['approve_event_id'])) {
            $eventId = post_int('approve_event_id');
            if ($eventId > 0) {
                $stmt = $pdo->prepare("UPDATE event SET approved_by_admin = 'Yes' WHERE id = ?");
                $stmt->execute([$eventId]);
                security_log('admin_event_approved', ['admin_id' => current_user_id(), 'event_id' => $eventId]);
                redirect('/Admin/manage-events.php');
            }
            $error = 'Invalid event.';
        } elseif (isset($_POST['delete_event_id'])) {
            $eventId = post_int('delete_event_id');
            if ($eventId > 0) {
                $stmt = $pdo->prepare('DELETE FROM event WHERE id = ?');
                $stmt->execute([$eventId]);
                security_log('admin_event_deleted', ['admin_id' => current_user_id(), 'event_id' => $eventId]);
                redirect('/Admin/manage-events.php');
            }
            $error = 'Invalid event.';
        } else {
            $error = 'Invalid request.';
        }
    }

    // Fetch all events together with the donating donor's name.
    $stmt = $pdo->prepare(
        'SELECT e.*, d.name AS donor_name FROM event e LEFT JOIN donor d ON e.donor_id = d.donor_id ORDER BY e.approved_by_admin ASC'
    );
    $stmt->execute();
    $events = $stmt->fetchAll();

    $not_approved_events = array_filter($events, static function (array $event): bool {
        return ($event['approved_by_admin'] ?? '') !== 'Yes';
    });
    $approved_events = array_filter($events, static function (array $event): bool {
        return ($event['approved_by_admin'] ?? '') === 'Yes';
    });
} catch (PDOException $e) {
    security_log('admin_manage_events_error', ['message' => $e->getMessage()]);
    $error = 'The requested action could not be completed. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Events</title>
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
                        <p class="text-sm text-white">Admin Panel</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
                    <form method="POST" action="<?= e(app_url('/Admin/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Event List -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <?php if ($error !== ''): ?><p class="text-red-600 mb-4"><?= e($error) ?></p><?php endif; ?>
                <!-- Not Approved Events -->
                <h3 class="text-2xl font-bold text-gray-700 mb-4">Not Approved Events</h3>
                <table class="min-w-full table-auto border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">Event Name</th>
                            <th class="py-2 px-4 border">Location</th>
                            <th class="py-2 px-4 border">Organizer</th>
                            <th class="py-2 px-4 border">Advertiser</th>
                            <th class="py-2 px-4 border">Status</th>
                            <th class="py-2 px-4 border">Approved</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($not_approved_events as $event) : ?>
                            <tr>
                                <td class="py-2 px-4 border"><?= e($event['event_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['location']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['organizer_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['person_advertise']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['event_status']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['approved_by_admin']) ?></td>
                                <td class="py-2 px-4 border">
                                    <!-- Approve button (only if not approved yet) -->
                                    <form method="POST" action="<?= e(app_url('/Admin/manage-events.php')) ?>" class="inline-block">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="approve_event_id" value="<?= (int) $event['id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Approve</button>
                                    </form>

                                    <!-- Update Event Form (Trigger Modal or Redirect) -->
                                    <form method="GET" action="<?= e(app_url('/Admin/update-event.php')) ?>" class="inline-block">
                                        <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-yellow-600 text-white font-semibold rounded-md hover:bg-yellow-500 focus:outline-none">Edit</button>
                                    </form>

                                    <!-- Delete Event -->
                                    <form method="POST" action="<?= e(app_url('/Admin/manage-events.php')) ?>" class="inline-block" onsubmit="return confirm('Delete this event permanently?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="delete_event_id" value="<?= (int) $event['id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Approved Events -->
                <h3 class="text-2xl font-bold text-gray-700 mt-8 mb-4">Approved Events</h3>
                <table class="min-w-full table-auto border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">Event Name</th>
                            <th class="py-2 px-4 border">Location</th>
                            <th class="py-2 px-4 border">Organizer</th>
                            <th class="py-2 px-4 border">Advertiser</th>
                            <th class="py-2 px-4 border">Status</th>
                            <th class="py-2 px-4 border">Approved</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved_events as $event) : ?>
                            <tr>
                                <td class="py-2 px-4 border"><?= e($event['event_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['location']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['organizer_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['person_advertise']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['event_status']) ?></td>
                                <td class="py-2 px-4 border"><?= e($event['approved_by_admin']) ?></td>
                                <td class="py-2 px-4 border">
                                    <!-- Update Event Form (Trigger Modal or Redirect) -->
                                    <form method="GET" action="<?= e(app_url('/Admin/update-event.php')) ?>" class="inline-block">
                                        <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-yellow-600 text-white font-semibold rounded-md hover:bg-yellow-500 focus:outline-none">Edit</button>
                                    </form>

                                    <!-- Delete Event -->
                                    <form method="POST" action="<?= e(app_url('/Admin/manage-events.php')) ?>" class="inline-block" onsubmit="return confirm('Delete this event permanently?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="delete_event_id" value="<?= (int) $event['id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>

</html>