<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$searchTerm = get_str('search');
if (strlen($searchTerm) > 100) {
    $searchTerm = function_exists('mb_substr') ? mb_substr($searchTerm, 0, 100, 'UTF-8') : substr($searchTerm, 0, 100);
}

$donors = [];
$items = [];
$events = [];
$error = '';

try {
    $pdo = db();

    if ($searchTerm !== '') {
        // Escape LIKE wildcards so the user's search is treated literally.
        $like = '%' . addcslashes($searchTerm, '%_\\') . '%';

        // Donor search - case insensitive on name or donation type.
        $stmt = $pdo->prepare(
            "SELECT donor_id, name, donation_type AS category, image FROM donor
             WHERE LOWER(name) LIKE LOWER(?) OR LOWER(donation_type) LIKE LOWER(?)"
        );
        $stmt->execute([$like, $like]);
        $donors = $stmt->fetchAll();

        // Available items matching name or category, grouped by category.
        $stmt = $pdo->prepare(
            "SELECT * FROM items
             WHERE status = 'Available'
               AND (LOWER(item_name) LIKE LOWER(?) OR LOWER(item_category) LIKE LOWER(?))"
        );
        $stmt->execute([$like, $like]);
        foreach ($stmt->fetchAll() as $row) {
            $category = (string) ($row['item_category'] ?? '');
            $items[$category][] = $row;
        }

        // Upcoming events matching name or description.
        $stmt = $pdo->prepare(
            "SELECT * FROM event
             WHERE event_end_date >= CURDATE()
               AND (LOWER(event_name) LIKE LOWER(?) OR LOWER(event_description) LIKE LOWER(?))"
        );
        $stmt->execute([$like, $like]);
        $events = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("SELECT donor_id, name, donation_type AS category, image FROM donor");
        $donors = $stmt->fetchAll();

        $stmt = $pdo->query("SELECT * FROM items WHERE status = 'Available'");
        foreach ($stmt->fetchAll() as $row) {
            $category = (string) ($row['item_category'] ?? '');
            $items[$category][] = $row;
        }

        $stmt = $pdo->query(
            "SELECT * FROM event
             WHERE event_end_date >= CURDATE()
               AND approved_by_admin = 'Yes'
             ORDER BY event_start_date ASC"
        );
        $events = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    security_log('recipient_homepage_load_error', ['message' => $e->getMessage()]);
    $error = 'We could not load listings right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benebox</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <div class="flex items-center space-x-4">
            <h2 class="text-2xl font-bold text-blue-500">Explore BeneBox Here</h2>
            <form action="<?= e(app_url('/Recipient/homepage.php')) ?>" method="GET">
                <input 
                    type="text" 
                    name="search" 
                    placeholder="Search donors, items, or events..." 
                    class="border rounded-md p-2 w-64 focus:ring-2 focus:ring-blue-400"
                    value="<?= e($searchTerm) ?>"
                >
            </form>
        </div>

        <div>
            <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-3xl font-bold text-green-500">Benebox</a>
        </div>

        <!-- Adjusted Flexbox for buttons -->
        <div class="flex space-x-3">
            <a href="<?= e(app_url('/Recipient/recipient-profile.php')) ?>" class="flex items-center bg-blue-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600">
                Profile
            </a>
            <a href="<?= e(app_url('/Recipient/view-cart.php')) ?>" class="flex items-center bg-blue-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600">
                Cart
            </a>
            <a href="<?= e(app_url('/Recipient/CheckYourItems.php')) ?>" class="flex items-center bg-blue-500 text-white font-bold py-2 px-4 rounded-md hover:bg-blue-600">Check Your Items</a>
            <form action="<?= e(app_url('/Recipient/logout.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-red-600">
                    Logout
                </button>
            </form>
        </div>
    </div>

    <!-- Main Content -->
    <div class="py-12 bg-gray-100">
        <div class="max-w-7xl mx-auto">
            <?php if ($error !== ''): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-md mb-6"><?= e($error) ?></div>
            <?php endif; ?>
            <!-- Donors Section -->
            <div class="bg-white shadow-md p-4 rounded-md mb-6">
                <h2 class="text-xl font-bold text-green-500 mb-4">Donors</h2>
                <?php if (count($donors) > 0): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($donors as $donor): ?>
                            <div class="flex items-center border rounded-md p-4 bg-white shadow-md hover:bg-gray-50">
                                <div class="w-24 h-24 bg-gray-300 rounded-md flex items-center justify-center text-gray-600">
                                    <img src="<?= e(image_url('Donor/uploads', $donor['image'] ?? '')) ?>" alt="<?= e($donor['name'] ?? '') ?>" class="w-full h-full object-cover">
                                </div>
                                <div class="ml-4">
                                    <h3 class="text-lg font-bold text-green-500"><?= e($donor['name'] ?? '') ?></h3>
                                    <p class="text-sm text-gray-700">Categories: <?= e($donor['category'] ?? '') ?></p>
                                    <a href="<?= e(app_url('/Recipient/donor-profile.php?donor_id=' . (int) $donor['donor_id'])) ?>" class="text-blue-500 hover:text-blue-700">
                                        View Profile
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-center text-gray-600">No donors found for your search.</p>
                <?php endif; ?>
            </div>

           <!-- Items Section -->
<div class="bg-white shadow-md p-4 rounded-md mb-6">
    <h2 class="text-xl font-bold text-yellow-500 mb-4">Available Items</h2>
    <?php if (count($items) > 0): ?>
        <?php foreach ($items as $category => $category_items): ?>
            <div class="mb-6">
                <h3 class="text-lg font-semibold text-green-500"><?= e($category) ?></h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($category_items as $item): ?>
                        <div class="border rounded-md p-4 bg-white shadow-md hover:bg-gray-50">
                            <!-- Image Container -->
                            <div class="w-full h-48 flex items-center justify-center bg-gray-200 rounded-md overflow-hidden">
                                <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" 
                                     alt="<?= e($item['item_name'] ?? '') ?>" 
                                     class="w-full h-full object-contain">
                            </div>
                            <!-- Item Details -->
                            <h4 class="mt-2 text-lg font-bold text-blue-500"><?= e($item['item_name'] ?? '') ?></h4>
                            <p class="text-sm text-gray-700">Condition: <?= e($item['condition'] ?? '') ?></p>
                            <p class="text-sm text-gray-700">Location: <?= e($item['pickup_location'] ?? '') ?></p>
                            <a href="<?= e(app_url('/Recipient/item-details.php?item_id=' . (int) $item['item_id'])) ?>" 
                               class="text-blue-500 hover:text-blue-700">
                                View Details
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p class="text-center text-gray-600">No available items found.</p>
    <?php endif; ?>
</div>

            <!-- Events Section -->
            <div class="bg-white shadow-md p-4 rounded-md">
                <h2 class="text-xl font-bold text-orange-500 mb-4">Upcoming Events</h2>
                <?php if (count($events) > 0): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($events as $event): ?>
                            <div class="border rounded-md p-4 bg-white shadow-md hover:bg-gray-50">
                                <h3 class="text-lg font-semibold text-blue-500"><?= e($event['event_name'] ?? '') ?></h3>
                                <p class="text-sm text-gray-700">Date: <?= e($event['event_start_date'] ?? '') ?></p>
                                <a href="<?= e(app_url('/Recipient/event-details.php?event_id=' . (int) ($event['id'] ?? 0))) ?>" class="text-blue-500 hover:text-blue-700 block">
                                    View Event Details
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-center text-gray-600">No upcoming events found.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Help Button -->
    <a href="<?= e(app_url('/Recipient/chatbot.php')) ?>" class="fixed bottom-6 right-6 bg-blue-500 text-white font-bold py-3 px-6 rounded-full shadow-lg hover:bg-blue-600">
        Do you need help?
    </a>
</body>
</html>