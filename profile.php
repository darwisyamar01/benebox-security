<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();
$donorName = (string) ($_SESSION['user_name'] ?? 'Donor');

try {
    $pdo = db();

    // Fetch donor data based on donor_id from session
    $stmt = $pdo->prepare('SELECT * FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donor = $stmt->fetch();

    if (!$donor) {
        security_log('donor_profile_missing', ['donor_id' => $donor_id]);
        abort(404, 'Donor profile not found.');
    }

    $donor_name = (string) ($donor['name'] ?? '');

    // All items belonging to this donor
    $stmt = $pdo->prepare('SELECT * FROM items WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $items = $stmt->fetchAll();

    // Reviews received by this donor, with reviewer names (donor or recipient)
    $stmt = $pdo->prepare(
        "SELECT r.*, COALESCE(d.name, rc.name) AS reviewer_name
         FROM reviews r
         LEFT JOIN donor d ON r.given_by = d.donor_id
         LEFT JOIN recipient rc ON r.given_by = rc.id
         WHERE r.donor_id = ?"
    );
    $stmt->execute([$donor_id]);
    $reviews = $stmt->fetchAll();

    // Events advertised by the logged-in donor
    $stmt = $pdo->prepare('SELECT e.* FROM event e WHERE e.person_advertise = ?');
    $stmt->execute([$donor_name]);
    $events = $stmt->fetchAll();

    // Dashboard counters
    $stmt = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM items WHERE donor_id = ?) AS total_donated_items,
            (SELECT COUNT(*) FROM reviews WHERE donor_id = ?) AS total_reviews,
            (SELECT COUNT(*) FROM event WHERE person_advertise = ?) AS total_events_advertised"
    );
    $stmt->execute([$donor_id, $donor_id, $donor_name]);
    $stats = $stmt->fetch() ?: [];

    // Average rating
    $stmt = $pdo->prepare('SELECT AVG(rating) AS average_rating FROM reviews WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $avgRow = $stmt->fetch();
    $average_rating = (isset($avgRow['average_rating']) && $avgRow['average_rating'] !== null)
        ? (float) $avgRow['average_rating']
        : null;
} catch (PDOException $e) {
    security_log('donor_profile_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load your profile right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_profile_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load your profile right now. Please try again later.');
}

$total_donated_items = (int) ($stats['total_donated_items'] ?? 0);
$total_reviews = (int) ($stats['total_reviews'] ?? 0);
$total_events_advertised = (int) ($stats['total_events_advertised'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donor Profile</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Profile Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <img src="<?= e(image_url('Donor/uploads', $donor['image'] ?? '')) ?>" alt="Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white"><?= e($donor['name'] ?? '') ?></h2>
                        <p class="text-sm text-white"><?= e($donor['location'] ?? '') ?> · Verified</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <a href="<?= e(app_url('/Donor/edit-details.php')) ?>">
                        <button class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">Edit Details</button>
                    </a>
                    <!-- Link to Donor's Homepage -->
                    <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>">
                        <button class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Start Browsing !</button>
                    </a>
                    <form action="<?= e(app_url('/Donor/logout.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Buttons -->
            <div class="mt-4 flex justify-between items-center">
                <div>
                    <a href="<?= e(app_url('/Donor/donate-item.php')) ?>">
                        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Add Item to Donate</button>
                    </a>
                    <a href="<?= e(app_url('/add-event.php')) ?>">
                        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Add Event</button>
                    </a>
                </div>
                <div class="flex space-x-2">
                    <a href="<?= e(app_url('/Donor/report-donor-side.php')) ?>">
                        <button class="px-6 py-2 bg-red-500 text-white font-semibold rounded-md hover:bg-red-600 focus:outline-none">Report</button>
                    </a>
                    <a href="<?= e(app_url('/Donor/resolved-reports-donor-side.php')) ?>">
                        <button class="px-6 py-2 bg-yellow-600 text-white font-semibold rounded-md hover:bg-yellow-500 focus:outline-none">Resolved Reports &amp; Warning</button>
                    </a>
                </div>
            </div>

            <!-- Listings and Tabs -->
            <div class="bg-white shadow-md rounded-md p-4 mt-4">
                <div class="flex space-x-8 border-b">
                    <button id="dashboard-tab" data-tab="dashboard" class="text-gray-500 font-bold pb-2 border-b-2 border-transparent focus:outline-none">Your Dashboard</button>
                    <button id="listings-tab" data-tab="listings" class="text-gray-500 hover:text-green-500 pb-2 border-b-2 border-transparent focus:outline-none">Listings</button>
                    <button id="reviews-tab" data-tab="reviews" class="text-gray-500 hover:text-green-500 pb-2 border-b-2 border-transparent focus:outline-none">Reviews</button>
                    <button id="events-tab" data-tab="events" class="text-gray-500 hover:text-green-500 pb-2 border-b-2 border-transparent focus:outline-none">Events</button>
                </div>

                <!-- Dashboard Section -->
                <div id="dashboard-section" class="mt-4">
                    <h3 class="font-semibold text-lg text-gray-700">Your Dashboard</h3>
                    <canvas id="dashboardChart" width="400" height="200"></canvas>
                </div>

                <!-- Listings Section -->
                <div id="listings-section" class="hidden mt-4">
                    <!-- Category Buttons -->
                    <div class="flex space-x-4 mb-4">
                        <button id="available-btn" class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Available</button>
                        <button id="pending-btn" class="px-4 py-2 bg-yellow-600 text-white font-semibold rounded-md hover:bg-yellow-500 focus:outline-none">Pending</button>
                        <button id="donated-btn" class="px-4 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Donated</button>
                    </div>

                    <!-- Available Items -->
                    <div id="available-items">
                        <h3 class="font-semibold text-lg text-gray-700">Available Items</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <?php foreach ($items as $item): ?>
                                <?php if (($item['status'] ?? '') === 'Available'): ?>
                                    <div class="relative group">
                                        <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="block border rounded-md overflow-hidden bg-gray-100 shadow-sm">
                                            <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="<?= e($item['item_name'] ?? '') ?>" class="w-full h-32 object-contain">
                                            <div class="p-2">
                                                <h3 class="text-sm font-bold text-gray-700"><?= e($item['item_name'] ?? '') ?></h3>
                                                <p class="text-xs text-gray-500"><?= e($item['status'] ?? '') ?></p>
                                            </div>
                                        </a>
                                        <!-- Hover Menu -->
                                        <div class="absolute top-0 left-0 w-full h-full bg-black bg-opacity-50 flex flex-col justify-center items-center opacity-0 group-hover:opacity-100 transition duration-300">
                                            <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="text-white font-bold py-1 px-2 bg-gray-800 rounded-md">View</a>
                                            <a href="<?= e(app_url('/Donor/edit-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="text-white font-bold py-1 px-2 bg-blue-600 rounded-md">Edit</a>
                                            <form action="<?= e(app_url('/Donor/delete-item.php')) ?>" method="POST" class="inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int) $item['item_id'] ?>">
                                                <button type="submit" class="text-white font-bold py-1 px-2 bg-red-600 rounded-md" onclick="return confirm('Are you sure you want to delete this item?');">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Pending Items -->
                    <div id="pending-items" class="hidden">
                        <h3 class="font-semibold text-lg text-gray-700">Pending Items</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <?php foreach ($items as $item): ?>
                                <?php if (($item['status'] ?? '') === 'Donated' && ($item['given'] ?? '') === 'No'): ?>
                                    <div class="relative group">
                                        <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="block border border-yellow-200 rounded-md overflow-hidden bg-yellow-50 shadow-sm">
                                            <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="<?= e($item['item_name'] ?? '') ?>" class="w-full h-32 object-contain">
                                            <div class="p-2">
                                                <h3 class="text-sm font-bold text-gray-700"><?= e($item['item_name'] ?? '') ?></h3>
                                                <p class="text-xs text-gray-500">On Process</p>
                                            </div>
                                        </a>
                                        <!-- Hover Menu -->
                                        <div class="absolute top-0 left-0 w-full h-full bg-black bg-opacity-50 flex flex-col justify-center items-center opacity-0 group-hover:opacity-100 transition duration-300">
                                            <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="text-white font-bold py-1 px-2 bg-gray-800 rounded-md">View</a>
                                            <a href="<?= e(app_url('/Donor/manage-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="text-white font-bold py-1 px-2 bg-yellow-600 rounded-md">Manage</a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Donated Items -->
                    <div id="donated-items" class="hidden">
                        <h3 class="font-semibold text-lg text-gray-700">Donated Items</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <?php foreach ($items as $item): ?>
                                <?php if (($item['given'] ?? '') === 'Yes'): ?>
                                    <div class="relative group">
                                        <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="block border rounded-md overflow-hidden bg-gray-100 shadow-sm">
                                            <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="<?= e($item['item_name'] ?? '') ?>" class="w-full h-32 object-contain">
                                            <div class="p-2">
                                                <h3 class="text-sm font-bold text-gray-700"><?= e($item['item_name'] ?? '') ?></h3>
                                                <p class="text-xs text-gray-500"><?= e($item['status'] ?? '') ?></p>
                                            </div>
                                        </a>
                                        <!-- Hover Menu for Donated Item (View Only) -->
                                        <div class="absolute top-0 left-0 w-full h-full bg-black bg-opacity-50 flex flex-col justify-center items-center opacity-0 group-hover:opacity-100 transition duration-300">
                                            <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" class="text-white font-bold py-1 px-2 bg-gray-800 rounded-md">View</a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Reviews Section -->
                <div id="reviews-section" class="hidden mt-4">
                    <!-- Overall Rating Section -->
                    <div class="mt-4 mb-4">
                        <h3 class="text-xl font-bold text-gray-700">Overall Rating: <?= $average_rating !== null ? e(number_format($average_rating, 1)) : 'No reviews yet' ?> ⭐</h3>
                        <div class="flex space-x-1">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 <?= ($average_rating !== null && $i <= $average_rating) ? 'text-yellow-400' : 'text-gray-300' ?>" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M10 15l-3.5 2 1-4-3.5-3h4-4L7 3h4l2.5 5h-5l5 5 2-2z"></path>
                                </svg>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <?php if (count($reviews) > 0): ?>
                        <?php foreach ($reviews as $review): ?>
                            <div class="border rounded-md p-4 bg-gray-100 shadow-sm mb-4">
                                <p class="text-sm font-bold text-gray-700">
                                    Reviewer: <?= e($review['reviewer_name'] ?? 'Unknown Reviewer') ?>
                                </p>
                                <p class="text-xs text-gray-500">
                                    <?= e($review['rating'] ?? '0') ?> ⭐
                                </p>
                                <p class="text-sm text-gray-600">
                                    <?= e($review['review_content'] ?? 'No review content') ?>
                                </p>
                                <p class="text-xs text-gray-400">
                                    Reviewed on: <?= e($review['created_at'] ?? 'Unknown Date') ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-message">No reviews available.</div>
                    <?php endif; ?>
                </div>

                <!-- Events Section -->
                <div id="events-section" class="hidden mt-4">
                    <?php if (count($events) > 0): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <?php foreach ($events as $event): ?>
                                <div class="relative group">
                                    <div class="border rounded-md overflow-hidden bg-gray-100 shadow-sm">
                                        <div class="p-4">
                                            <h3 class="text-lg font-bold text-gray-700"><?= e($event['event_name'] ?? '') ?></h3>
                                            <p class="text-xs text-gray-400">Start Date: <?= e($event['event_start_date'] ?? '') ?></p>
                                            <p class="text-xs text-gray-400">End Date: <?= e($event['event_end_date'] ?? '') ?></p>
                                        </div>
                                    </div>
                                    <!-- Hover Menu -->
                                    <div class="absolute top-0 left-0 w-full h-full bg-black bg-opacity-50 flex flex-col justify-center items-center opacity-0 group-hover:opacity-100 transition duration-300">
                                        <a href="<?= e(app_url('/Donor/view-event-donor-side.php?id=' . (int) $event['id'])) ?>" class="text-white font-bold py-1 px-2 bg-gray-800 rounded-md">View</a>
                                        <form action="<?= e(app_url('/Donor/delete-event.php')) ?>" method="POST" class="inline mt-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
                                            <button type="submit" class="text-white font-bold py-1 px-2 bg-red-600 rounded-md" onclick="return confirm('Are you sure you want to delete this event?');">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-gray-500">No events found that you have advertised.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching
        function switchTab(tabId) {
            ['dashboard-section', 'listings-section', 'reviews-section', 'events-section'].forEach(function (id) {
                document.getElementById(id).classList.add('hidden');
            });
            document.querySelectorAll('[data-tab]').forEach(function (tab) {
                tab.classList.remove('text-green-500', 'border-green-500');
                tab.classList.add('text-gray-500', 'border-transparent');
            });
            document.getElementById(tabId + '-section').classList.remove('hidden');
            var activeTab = document.getElementById(tabId + '-tab');
            activeTab.classList.remove('text-gray-500', 'border-transparent');
            activeTab.classList.add('text-green-500', 'border-green-500');
        }

        document.getElementById('dashboard-tab').addEventListener('click', function () { switchTab('dashboard'); });
        document.getElementById('listings-tab').addEventListener('click', function () { switchTab('listings'); });
        document.getElementById('reviews-tab').addEventListener('click', function () { switchTab('reviews'); });
        document.getElementById('events-tab').addEventListener('click', function () { switchTab('events'); });

        // Toggle between Available, Pending, and Donated items
        document.getElementById('available-btn').addEventListener('click', function () {
            document.getElementById('available-items').classList.remove('hidden');
            document.getElementById('pending-items').classList.add('hidden');
            document.getElementById('donated-items').classList.add('hidden');
        });
        document.getElementById('pending-btn').addEventListener('click', function () {
            document.getElementById('pending-items').classList.remove('hidden');
            document.getElementById('available-items').classList.add('hidden');
            document.getElementById('donated-items').classList.add('hidden');
        });
        document.getElementById('donated-btn').addEventListener('click', function () {
            document.getElementById('donated-items').classList.remove('hidden');
            document.getElementById('available-items').classList.add('hidden');
            document.getElementById('pending-items').classList.add('hidden');
        });

        // Chart.js for Dashboard
        const ctx = document.getElementById('dashboardChart').getContext('2d');
        const dashboardChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Total Donated Items', 'Total Reviews', 'Total Events Advertised'],
                datasets: [{
                    label: 'Count',
                    data: <?= js([$total_donated_items, $total_reviews, $total_events_advertised]) ?>,
                    backgroundColor: [
                        'rgba(75, 192, 192, 0.2)',
                        'rgba(153, 102, 255, 0.2)',
                        'rgba(255, 159, 64, 0.2)'
                    ],
                    borderColor: [
                        'rgba(75, 192, 192, 1)',
                        'rgba(153, 102, 255, 1)',
                        'rgba(255, 159, 64, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });

        // Show Dashboard Section by Default
        switchTab('dashboard');
    </script>
</body>

</html>
