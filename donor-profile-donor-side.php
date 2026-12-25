<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$profile_id = get_int('donor_id');
if ($profile_id <= 0) {
    abort(400, 'Invalid donor ID.');
}

try {
    $pdo = db();

    // Donor profile information
    $stmt = $pdo->prepare('SELECT name, location, image FROM donor WHERE donor_id = ?');
    $stmt->execute([$profile_id]);
    $donor = $stmt->fetch();

    if (!$donor) {
        abort(404, 'Donor not found.');
    }

    // Items donated by this donor
    $stmt = $pdo->prepare(
        'SELECT item_id, item_name, image, status, taken_by
         FROM items
         WHERE donor_id = ?
         ORDER BY taken_by IS NOT NULL, item_name ASC'
    );
    $stmt->execute([$profile_id]);
    $items = $stmt->fetchAll();

    // Reviews with reviewer names (donor or recipient)
    $stmt = $pdo->prepare(
        "SELECT r.*, COALESCE(d.name, rc.name) AS reviewer_name
         FROM reviews r
         LEFT JOIN donor d ON r.given_by = d.donor_id
         LEFT JOIN recipient rc ON r.given_by = rc.id
         WHERE r.donor_id = ?"
    );
    $stmt->execute([$profile_id]);
    $reviews = $stmt->fetchAll();

    $donor_name = (string) ($donor['name'] ?? '');

    // Approved events advertised by this donor
    $stmt = $pdo->prepare(
        "SELECT id, event_name, event_description, event_image, event_start_date, event_end_date
         FROM event
         WHERE person_advertise = ? AND approved_by_admin = 'Yes'"
    );
    $stmt->execute([$donor_name]);
    $events = $stmt->fetchAll();

    // Dashboard stats
    $stmt = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM items WHERE donor_id = ?) AS total_items,
            (SELECT COUNT(*) FROM reviews WHERE donor_id = ?) AS total_reviews,
            (SELECT COUNT(*) FROM event WHERE person_advertise = ? AND approved_by_admin = 'Yes') AS total_events"
    );
    $stmt->execute([$profile_id, $profile_id, $donor_name]);
    $dashboard_stats = $stmt->fetch() ?: [];

    // Average rating
    $stmt = $pdo->prepare('SELECT AVG(rating) AS average_rating FROM reviews WHERE donor_id = ?');
    $stmt->execute([$profile_id]);
    $average_row = $stmt->fetch();
    $average_rating_value = (isset($average_row['average_rating']) && $average_row['average_rating'] !== null)
        ? round((float) $average_row['average_rating'], 1)
        : 0;
} catch (PDOException $e) {
    security_log('donor_public_profile_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this donor profile right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_public_profile_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this donor profile right now. Please try again later.');
}

$total_items = (int) ($dashboard_stats['total_items'] ?? 0);
$total_reviews = (int) ($dashboard_stats['total_reviews'] ?? 0);
$total_events = (int) ($dashboard_stats['total_events'] ?? 0);

// Activity level
$activity_level = ($total_items * 5) + ($total_events * 10);
$activity_level = min($activity_level, 100);
$activity_label = $activity_level >= 50 ? 'very active' : ($activity_level >= 25 ? 'moderately active' : 'less active');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donor Profile</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .disabled-link {
            color: grey;
            pointer-events: none;
            text-decoration: none;
            cursor: not-allowed;
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Header Section -->
            <div class="bg-red-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <img src="<?= e(image_url('Donor/uploads', $donor['image'] ?? '')) ?>" alt="Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white"><?= e($donor['name'] ?? '') ?></h2>
                        <p class="text-sm text-white"><?= e($donor['location'] ?? '') ?> · Verified</p>
                    </div>
                </div>

                <!-- Back to Homepage Button -->
                <a href="<?= e(app_url('/Donor/homepage-donor.php')) ?>" class="bg-gray-500 text-white font-bold py-2 px-4 rounded-md hover:bg-gray-600">
                    Back to Homepage
                </a>
            </div>

            <!-- Listings, Reviews, Events, and Donor's Dashboard Tabs -->
            <div class="bg-white shadow-md rounded-md p-4 mt-4">
                <div class="flex space-x-8 border-b">
                    <button id="listings-tab" class="text-green-500 font-bold pb-2 border-b-2 border-green-500 focus:outline-none">Listings</button>
                    <button id="reviews-tab" class="text-gray-500 hover:text-green-500 pb-2 focus:outline-none">Reviews</button>
                    <button id="events-tab" class="text-gray-500 hover:text-green-500 pb-2 focus:outline-none">Events</button>
                    <button id="dashboard-tab" class="text-gray-500 hover:text-green-500 pb-2 focus:outline-none">Donor's Dashboard</button>
                </div>

                <!-- Listings Section -->
                <div id="listings-section" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4 mt-4">
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $item): ?>
                            <?php
                                $is_taken = ($item['taken_by'] ?? null) !== null;
                                $item_details_url = $is_taken
                                    ? '#'
                                    : app_url('/Donor/item-details-donor-side.php?item_id=' . (int) $item['item_id']);
                            ?>
                            <a href="<?= e($item_details_url) ?>"
                               class="block border rounded-md overflow-hidden bg-gray-100 shadow-sm <?= $is_taken ? 'disabled-link' : '' ?>">
                                <div class="w-full h-48 bg-gray-300 relative">
                                    <img src="<?= e(image_url('Donor/uploads', $item['image'] ?? '')) ?>" alt="<?= e($item['item_name'] ?? '') ?>" class="w-full h-full object-cover">
                                    <?php if ($is_taken): ?>
                                        <div class="absolute inset-0 bg-gray-700 bg-opacity-50 flex items-center justify-center text-white text-lg font-bold">
                                            Had Been Taken
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="p-2">
                                    <h3 class="text-lg font-semibold"><?= e($item['item_name'] ?? '') ?></h3>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-message">No items donated.</div>
                    <?php endif; ?>
                </div>

                <!-- Reviews Section -->
                <div id="reviews-section" class="hidden mt-4">
                    <!-- Overall Rating Section -->
                    <div class="mt-4 mb-4">
                        <h3 class="text-xl font-bold text-gray-700">Overall Rating: <?= $average_rating_value ? e(number_format($average_rating_value, 1)) : 'No reviews yet' ?> ⭐</h3>
                        <div class="flex space-x-1">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 <?= ($i <= $average_rating_value) ? 'text-yellow-400' : 'text-gray-300' ?>" fill="currentColor" viewBox="0 0 20 20">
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
                        <?php foreach ($events as $event): ?>
                            <a href="<?= e(app_url('/Donor/event-details.php?event_id=' . (int) $event['id'])) ?>" class="block border rounded-md p-4 bg-gray-100 shadow-sm hover:bg-gray-200 transition duration-300 mb-3">
                                <h3 class="text-lg font-semibold"><?= e($event['event_name'] ?? '') ?></h3>
                                <p class="text-sm"><?= e($event['event_description'] ?? '') ?></p>
                                <p class="text-xs text-gray-500"><?= e($event['event_start_date'] ?? '') ?> - <?= e($event['event_end_date'] ?? '') ?></p>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-message">No events advertised by this donor.</div>
                    <?php endif; ?>
                </div>

                <!-- Donor's Dashboard Section -->
                <div id="dashboard-section" class="hidden mt-4">
                    <div class="border rounded-md p-4 bg-gray-100 shadow-sm">
                        <h3 class="text-xl font-bold text-gray-700">Donor's Dashboard</h3>

                        <!-- Histogram Graph -->
                        <div class="mt-4">
                            <canvas id="dashboardChart"></canvas>
                        </div>

                        <!-- Activity Indicator -->
                        <div class="mt-6">
                            <h4 class="text-lg font-semibold text-gray-700">Activity Level</h4>
                            <div class="w-full bg-gray-200 rounded-full h-2.5 mt-2">
                                <div id="activity-bar" class="bg-green-500 h-2.5 rounded-full" style="width: 0%;"></div>
                            </div>
                            <p class="text-sm text-gray-600 mt-2">
                                This donor is <?= e($activity_label) ?>.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Chart.js for Histogram Graph
        const ctx = document.getElementById('dashboardChart').getContext('2d');
        const dashboardChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Total Donated Items', 'Total Reviews', 'Total Events Advertised'],
                datasets: [{
                    label: 'Count',
                    data: <?= js([$total_items, $total_reviews, $total_events]) ?>,
                    backgroundColor: [
                        'rgba(75, 192, 192, 0.2)',
                        'rgba(54, 162, 235, 0.2)',
                        'rgba(153, 102, 255, 0.2)'
                    ],
                    borderColor: [
                        'rgba(75, 192, 192, 1)',
                        'rgba(54, 162, 235, 1)',
                        'rgba(153, 102, 255, 1)'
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

        // Activity Indicator
        const activityLevel = <?= (int) $activity_level ?>;
        document.getElementById('activity-bar').style.width = activityLevel + '%';

        // Tab Switching Logic
        const listingsTab = document.getElementById('listings-tab');
        const reviewsTab = document.getElementById('reviews-tab');
        const eventsTab = document.getElementById('events-tab');
        const dashboardTab = document.getElementById('dashboard-tab');

        const listingsSection = document.getElementById('listings-section');
        const reviewsSection = document.getElementById('reviews-section');
        const eventsSection = document.getElementById('events-section');
        const dashboardSection = document.getElementById('dashboard-section');

        const tabs = [listingsTab, reviewsTab, eventsTab, dashboardTab];
        const sections = [listingsSection, reviewsSection, eventsSection, dashboardSection];

        function activateTab(activeTab, activeSection) {
            tabs.forEach(function (tab) {
                tab.classList.remove('text-green-500', 'border-green-500', 'border-b-2', 'font-bold');
                tab.classList.add('text-gray-500');
            });
            sections.forEach(function (section) {
                section.classList.add('hidden');
            });
            activeTab.classList.remove('text-gray-500');
            activeTab.classList.add('text-green-500', 'border-green-500', 'border-b-2', 'font-bold');
            activeSection.classList.remove('hidden');
        }

        listingsTab.addEventListener('click', function () { activateTab(listingsTab, listingsSection); });
        reviewsTab.addEventListener('click', function () { activateTab(reviewsTab, reviewsSection); });
        eventsTab.addEventListener('click', function () { activateTab(eventsTab, eventsSection); });
        dashboardTab.addEventListener('click', function () { activateTab(dashboardTab, dashboardSection); });
    </script>
</body>
</html>
