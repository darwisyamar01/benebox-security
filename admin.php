<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';

// Safe defaults so the dashboard still renders if a query fails.
$total_donors = 0;
$total_recipients = 0;
$total_items = 0;
$total_events = 0;
$total_reviews = 0;
$total_reports = 0;
$average_rating = 0.0;

$donor_names = [];
$items_donated = [];
$recipient_dates = [];
$recipient_counts = [];
$taken_names = [];
$items_taken = [];
$item_categories = [];
$item_category_counts = [];
$donation_statuses = [];
$donation_status_counts = [];
$delivery_methods = [];
$delivery_method_counts = [];
$event_statuses = [];
$event_status_counts = [];
$event_organizers = [];
$event_organizer_counts = [];
$review_ratings = [];
$review_rating_counts = [];
$review_dates = [];
$review_counts = [];
$report_status_counts = [
    'pending' => 0,
    'resolved' => 0,
    'dismissed' => 0,
];
$report_dates = [];
$report_counts = [];

$pdo = null;
try {
    $pdo = db();
} catch (PDOException $e) {
    security_log('admin_dashboard_db_error', ['message' => $e->getMessage()]);
    $error = 'We could not load the dashboard statistics right now. Please try again later.';
}

if ($pdo instanceof PDO) {
    $statsError = false;

    /**
     * Run one of the fixed, parameterless dashboard queries. A failure in one
     * section is logged and leaves only that section's defaults in place.
     *
     * @return array<int, array<string, mixed>>
     */
    $rows = static function (string $sql, string $section) use ($pdo, &$statsError): array {
        try {
            return $pdo->query($sql)->fetchAll();
        } catch (PDOException $e) {
            $statsError = true;
            security_log('admin_dashboard_load_error', ['section' => $section, 'message' => $e->getMessage()]);
            return [];
        }
    };

    // Total number of donors
    $result = $rows('SELECT COUNT(*) AS total_donors FROM donor', 'total_donors');
    $total_donors = (int) ($result[0]['total_donors'] ?? 0);

    // Number of items donated by each donor
    $result = $rows(
        'SELECT d.donor_id, d.name, COUNT(i.item_id) AS items_donated '
        . 'FROM donor d LEFT JOIN items i ON d.donor_id = i.donor_id '
        . 'GROUP BY d.donor_id, d.name',
        'donor_items'
    );
    foreach ($result as $row) {
        $donor_names[] = (string) ($row['name'] ?? '');
        $items_donated[] = (int) ($row['items_donated'] ?? 0);
    }

    // Total number of recipients
    $result = $rows('SELECT COUNT(*) AS total_recipients FROM recipient', 'total_recipients');
    $total_recipients = (int) ($result[0]['total_recipients'] ?? 0);

    // Recipient growth over time
    $result = $rows(
        'SELECT DATE(created_at) AS date, COUNT(*) AS count FROM recipient '
        . 'GROUP BY DATE(created_at) ORDER BY DATE(created_at)',
        'recipient_growth'
    );
    foreach ($result as $row) {
        $recipient_dates[] = (string) ($row['date'] ?? '');
        $recipient_counts[] = (int) ($row['count'] ?? 0);
    }

    // Number of items taken by each recipient or donor
    $result = $rows(
        'SELECT COALESCE(d.name, r.name) AS name, COUNT(i.item_id) AS items_taken '
        . 'FROM items i '
        . 'LEFT JOIN donor d ON i.taken_by = d.donor_id '
        . 'LEFT JOIN recipient r ON i.taken_by = r.id '
        . 'WHERE i.taken_by IS NOT NULL '
        . 'GROUP BY COALESCE(d.name, r.name)',
        'items_taken'
    );
    foreach ($result as $row) {
        $taken_names[] = (string) ($row['name'] ?? '');
        $items_taken[] = (int) ($row['items_taken'] ?? 0);
    }

    // Item statistics
    $result = $rows('SELECT COUNT(*) AS total_items FROM items', 'total_items');
    $total_items = (int) ($result[0]['total_items'] ?? 0);

    // Items by category
    $result = $rows('SELECT item_category, COUNT(*) AS count FROM items GROUP BY item_category', 'items_by_category');
    foreach ($result as $row) {
        $item_categories[] = (string) ($row['item_category'] ?? '');
        $item_category_counts[] = (int) ($row['count'] ?? 0);
    }

    // Donation status distribution
    $result = $rows('SELECT status, COUNT(*) AS count FROM items GROUP BY status', 'donation_status');
    foreach ($result as $row) {
        $donation_statuses[] = (string) ($row['status'] ?? '');
        $donation_status_counts[] = (int) ($row['count'] ?? 0);
    }

    // Delivery method distribution
    $result = $rows('SELECT delivery_method, COUNT(*) AS count FROM items GROUP BY delivery_method', 'delivery_method');
    foreach ($result as $row) {
        $delivery_methods[] = (string) ($row['delivery_method'] ?? '');
        $delivery_method_counts[] = (int) ($row['count'] ?? 0);
    }

    // Total number of events
    $result = $rows('SELECT COUNT(*) AS total_events FROM event', 'total_events');
    $total_events = (int) ($result[0]['total_events'] ?? 0);

    // Events by status
    $result = $rows('SELECT event_status, COUNT(*) AS count FROM event GROUP BY event_status', 'events_by_status');
    foreach ($result as $row) {
        $event_statuses[] = (string) ($row['event_status'] ?? '');
        $event_status_counts[] = (int) ($row['count'] ?? 0);
    }

    // Events by organizer
    $result = $rows('SELECT organizer_name, COUNT(*) AS count FROM event GROUP BY organizer_name', 'events_by_organizer');
    foreach ($result as $row) {
        $event_organizers[] = (string) ($row['organizer_name'] ?? '');
        $event_organizer_counts[] = (int) ($row['count'] ?? 0);
    }

    // Total number of reviews
    $result = $rows('SELECT COUNT(*) AS total_reviews FROM reviews', 'total_reviews');
    $total_reviews = (int) ($result[0]['total_reviews'] ?? 0);

    // Average rating
    $result = $rows('SELECT AVG(rating) AS average_rating FROM reviews', 'average_rating');
    $averageRatingRaw = $result[0]['average_rating'] ?? null;
    $average_rating = ($averageRatingRaw !== null && is_numeric($averageRatingRaw))
        ? round((float) $averageRatingRaw, 1)
        : 0.0;

    // Reviews by rating
    $result = $rows('SELECT rating, COUNT(*) AS count FROM reviews GROUP BY rating ORDER BY rating', 'reviews_by_rating');
    foreach ($result as $row) {
        $review_ratings[] = (string) ($row['rating'] ?? '');
        $review_rating_counts[] = (int) ($row['count'] ?? 0);
    }

    // Reviews over time
    $result = $rows(
        'SELECT DATE(created_at) AS date, COUNT(*) AS count FROM reviews '
        . 'GROUP BY DATE(created_at) ORDER BY DATE(created_at)',
        'reviews_over_time'
    );
    foreach ($result as $row) {
        $review_dates[] = (string) ($row['date'] ?? '');
        $review_counts[] = (int) ($row['count'] ?? 0);
    }

    // Total number of reports
    $result = $rows('SELECT COUNT(*) AS total_reports FROM reports', 'total_reports');
    $total_reports = (int) ($result[0]['total_reports'] ?? 0);

    // Reports by status
    $result = $rows('SELECT status, COUNT(*) AS count FROM reports GROUP BY status', 'reports_by_status');
    foreach ($result as $row) {
        $status = (string) ($row['status'] ?? '');
        if (array_key_exists($status, $report_status_counts)) {
            $report_status_counts[$status] = (int) ($row['count'] ?? 0);
        }
    }

    // Reports over time
    $result = $rows(
        'SELECT DATE(report_date) AS date, COUNT(*) AS count FROM reports '
        . 'GROUP BY DATE(report_date) ORDER BY DATE(report_date)',
        'reports_over_time'
    );
    foreach ($result as $row) {
        $report_dates[] = (string) ($row['date'] ?? '');
        $report_counts[] = (int) ($row['count'] ?? 0);
    }

    if ($statsError && $error === '') {
        $error = 'Some dashboard statistics could not be loaded right now.';
    }
}

// Derived values used by the dashboard cards and charts.
$report_status_data = [
    (int) $report_status_counts['pending'],
    (int) $report_status_counts['resolved'],
    (int) $report_status_counts['dismissed'],
];
$eventStatusCount = static function (string $status) use ($event_statuses, $event_status_counts): int {
    $index = array_search($status, $event_statuses, true);
    if ($index === false) {
        return 0;
    }
    return (int) ($event_status_counts[$index] ?? 0);
};
$upcoming_events = $eventStatusCount('Upcoming');
$ongoing_events = $eventStatusCount('Ongoing');
$completed_events = $eventStatusCount('Completed');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <!-- Admin profile picture (you can set an image here) -->
                    </div>
                    <div>
                    <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Admin Panel</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <form method="POST" action="<?= e(app_url('/Admin/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Admin Panel Buttons -->
           <!-- Admin Panel Buttons -->
<div class="mt-4">
    <a href="<?= e(app_url('/Admin/manage-donors.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Manage Donors</button>
    </a>
    <a href="<?= e(app_url('/Admin/manage-recipients.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Manage Recipient</button>
    </a>
    <a href="<?= e(app_url('/Admin/manage-items.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Manage Items</button>
    </a>
    <a href="<?= e(app_url('/Admin/manage-events.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Manage Events</button>
    </a>
    <!-- New Button for Managing Reviews -->
    <a href="<?= e(app_url('/Admin/manage-reviews.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Manage Reviews</button>
    </a>
    <!-- New Button for Activity Logs -->
    <a href="<?= e(app_url('/Admin/activity-logs.php')) ?>">
        <button class="px-6 py-2 bg-green-600 text-white font-semibold rounded-md hover:bg-green-500 focus:outline-none">Interaction Logs</button>
    </a>
    <!-- New Button for Warnings -->
    <a href="<?= e(app_url('/Admin/warning.php')) ?>">
        <button class="px-6 py-2 bg-red-500 text-white font-semibold rounded-md hover:bg-red-200 focus:outline-none">Warning</button>
    </a>
</div>

            <!-- Admin Dashboard Welcome Message -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700">Welcome to the Admin Dashboard!</h3>
                <p class="mt-2 text-gray-500">Here, you can manage all aspects of the BeneBox platform, including donors, items, events, reviews, and activity logs. Use the buttons above to navigate through different sections.</p>
            </div>
            <?php if ($error !== ''): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mt-4" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

          <!-- Toggle Buttons for Dashboards -->
<div class="mt-4 flex space-x-4">
    <button onclick="toggleDashboard('donorRecipientDashboard')" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">
        Show Donor/Recipient Dashboard
    </button>
    <button onclick="toggleDashboard('itemsDashboard')" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">
        Show Items Dashboard
    </button>
    <button onclick="toggleDashboard('eventDashboard')" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">
        Show Event Dashboard
    </button>
    <button onclick="toggleDashboard('reviewDashboard')" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">
        Show Review Dashboard
    </button>
    <button onclick="toggleDashboard('reportDashboard')" class="px-6 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">
        Show Report Dashboard
    </button>
</div>

       <!-- Recipients/Donor Dashboard (Hidden by Default) -->
<div id="donorRecipientDashboard" class="bg-white shadow-md rounded-md p-6 mt-4 hidden dashboard">
    <h3 class="text-2xl font-bold text-gray-700">Donor/Recipient Statistics</h3>

    <!-- Cards for Key Metrics -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Donors Card -->
        <div class="bg-blue-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-blue-800">Total Donors</h4>
            <p class="text-3xl font-bold text-blue-600"><?= e($total_donors) ?></p>
        </div>

        <!-- Total Recipients Card -->
        <div class="bg-green-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-green-800">Total Recipients</h4>
            <p class="text-3xl font-bold text-green-600"><?= e($total_recipients) ?></p>
        </div>

        <!-- Items Donated by Donors Card -->
        <div class="bg-purple-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-purple-800">Items Donated</h4>
            <p class="text-3xl font-bold text-purple-600"><?= e(array_sum($items_donated)) ?></p>
        </div>

        <!-- Items Taken by Recipients/Donors Card -->
        <div class="bg-red-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-red-800">Items Taken</h4>
            <p class="text-3xl font-bold text-red-600"><?= e(array_sum($items_taken)) ?></p>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Donor Bar Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Items Donated by Donors</h4>
            <canvas id="donorChart"></canvas>
        </div>

        <!-- Recipient Growth Line Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Recipient Growth Over Time</h4>
            <canvas id="recipientGrowthChart"></canvas>
        </div>

        <!-- Items Taken by Recipients/Donors Bar Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md md:col-span-2">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Items Taken by Recipients/Donors</h4>
            <canvas id="itemsTakenChart"></canvas>
        </div>
    </div>
</div>

            <!-- Items Dashboard (Hidden by Default) -->
<div id="itemsDashboard" class="bg-white shadow-md rounded-md p-6 mt-4 hidden dashboard">
    <h3 class="text-2xl font-bold text-gray-700">Items Statistics</h3>

    <!-- Cards for Key Metrics -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Items Card -->
        <div class="bg-purple-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-purple-800">Total Items</h4>
            <p class="text-3xl font-bold text-purple-600"><?= e($total_items) ?></p>
        </div>

        <!-- Items by Category Card -->
        <div class="bg-blue-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-blue-800">Total Category</h4>
            <p class="text-3xl font-bold text-blue-600"><?= e(count($item_categories)) ?></p>
        </div>

    </div>

    <!-- Charts Section -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Items by Category Bar Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Items by Category</h4>
            <canvas id="itemsByCategoryChart"></canvas>
        </div>

        <!-- Donation Status Pie Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Donation Status</h4>
            <canvas id="donationStatusChart"></canvas>
        </div>

        <!-- Delivery Method Pie Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Favourite Delivery Method</h4>
            <canvas id="deliveryMethodChart"></canvas>
        </div>
    </div>
</div>
           <!-- Event Dashboard (Hidden by Default) -->
<div id="eventDashboard" class="bg-white shadow-md rounded-md p-6 mt-4 hidden dashboard">
    <h3 class="text-2xl font-bold text-gray-700">Event Statistics</h3>

    <!-- Cards for Key Metrics -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Events Card -->
        <div class="bg-red-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-red-800">Total Events</h4>
            <p class="text-3xl font-bold text-red-600"><?= e($total_events) ?></p>
        </div>

        <!-- Upcoming Events Card -->
        <div class="bg-blue-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-blue-800">Upcoming Events</h4>
            <p class="text-3xl font-bold text-blue-600"><?= e($upcoming_events) ?></p>
        </div>

        <!-- Ongoing Events Card -->
        <div class="bg-green-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-green-800">Ongoing Events</h4>
            <p class="text-3xl font-bold text-green-600"><?= e($ongoing_events) ?></p>
        </div>

        <!-- Completed Events Card -->
        <div class="bg-purple-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-purple-800">Completed Events</h4>
            <p class="text-3xl font-bold text-purple-600"><?= e($completed_events) ?></p>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Events by Status Pie Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Events by Status</h4>
            <canvas id="eventsByStatusChart"></canvas>
        </div>

        <!-- Events by Organizer Bar Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Events by Organizer</h4>
            <canvas id="eventsByOrganizerChart"></canvas>
        </div>
    </div>
</div>



  <!-- Review Dashboard (Hidden by Default) -->
  <div id="reviewDashboard" class="bg-white shadow-md rounded-md p-6 mt-4 hidden dashboard">
    <h3 class="text-2xl font-bold text-gray-700">Review Statistics</h3>

    <!-- Cards for Key Metrics -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Reviews Card -->
        <div class="bg-purple-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-purple-800">Total Reviews</h4>
            <p class="text-3xl font-bold text-purple-600"><?= e($total_reviews) ?></p>
        </div>

        <!-- Average Rating Card -->
        <div class="bg-blue-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-blue-800">Average Rating</h4>
            <p class="text-3xl font-bold text-blue-600"><?= e($average_rating) ?></p>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Reviews by Rating Bar Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Reviews by Rating</h4>
            <canvas id="reviewsByRatingChart"></canvas>
        </div>

        <!-- Reviews Over Time Line Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Reviews Over Time</h4>
            <canvas id="reviewsOverTimeChart"></canvas>
        </div>
    </div>
</div>


<!-- Report Dashboard (Hidden by Default) -->
<div id="reportDashboard" class="bg-white shadow-md rounded-md p-6 mt-4 hidden dashboard">
    <h3 class="text-2xl font-bold text-gray-700">Report Statistics</h3>

    <!-- Cards for Key Metrics -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Reports Card -->
        <div class="bg-purple-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-purple-800">Total Reports</h4>
            <p class="text-3xl font-bold text-purple-600"><?= e($total_reports) ?></p>
        </div>

        <!-- Pending Reports Card -->
        <div class="bg-blue-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-blue-800">Pending Reports</h4>
            <p class="text-3xl font-bold text-blue-600"><?= e($report_status_counts['pending']) ?></p>
        </div>

        <!-- Resolved Reports Card -->
        <div class="bg-green-100 p-6 rounded-lg">
            <h4 class="text-lg font-semibold text-green-800">Resolved Reports</h4>
            <p class="text-3xl font-bold text-green-600"><?= e($report_status_counts['resolved']) ?></p>
        </div>

      
    </div>

    <!-- Charts Section -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-8">
        <!-- Reports by Status Pie Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Reports by Status</h4>
            <canvas id="reportsByStatusChart"></canvas>
        </div>

        <!-- Reports Over Time Line Chart -->
        <div class="bg-white p-6 rounded-lg shadow-md">
            <h4 class="text-xl font-bold text-gray-700 mb-4">Reports Over Time</h4>
            <canvas id="reportsOverTimeChart"></canvas>
        </div>
    </div>
</div>

        </div>
    </div>


  
    <script>
         // Function to toggle dashboards
    function toggleDashboard(dashboardId) {
        // Get all dashboard elements
        const dashboards = document.querySelectorAll('.dashboard');

        // Hide all dashboards
        dashboards.forEach(dashboard => {
            dashboard.classList.add('hidden');
        });

        // Show the selected dashboard
        const selectedDashboard = document.getElementById(dashboardId);
        if (selectedDashboard) {
            selectedDashboard.classList.remove('hidden');
        }
    }

    // Chart.js configurations (unchanged)
    const donorCtx = document.getElementById('donorChart').getContext('2d');
    const donorChart = new Chart(donorCtx, {
        type: 'bar',
        data: {
            labels: <?= js($donor_names) ?>,
            datasets: [{
                label: 'Items Donated',
                data: <?= js($items_donated) ?>,
                backgroundColor: 'rgba(54, 162, 235, 0.2)',
                borderColor: 'rgba(54, 162, 235, 1)',
                borderWidth: 1
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            responsive: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                }
            }
        }
    });
        // Chart.js configuration for the recipient growth line chart
        const recipientGrowthCtx = document.getElementById('recipientGrowthChart').getContext('2d');
        const recipientGrowthChart = new Chart(recipientGrowthCtx, {
            type: 'line',
            data: {
                labels: <?= js($recipient_dates) ?>, // Dates
                datasets: [{
                    label: 'Recipients',
                    data: <?= js($recipient_counts) ?>, // Recipient counts
                    backgroundColor: 'rgba(75, 192, 192, 0.2)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 2,
                    fill: true
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the items taken bar chart
        const itemsTakenCtx = document.getElementById('itemsTakenChart').getContext('2d');
        const itemsTakenChart = new Chart(itemsTakenCtx, {
            type: 'bar',
            data: {
                labels: <?= js($taken_names) ?>, // Names of recipients/donors
                datasets: [{
                    label: 'Items Taken',
                    data: <?= js($items_taken) ?>, // Items taken
                    backgroundColor: 'rgba(255, 159, 64, 0.2)',
                    borderColor: 'rgba(255, 159, 64, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the items by category bar chart
        const itemsByCategoryCtx = document.getElementById('itemsByCategoryChart').getContext('2d');
        const itemsByCategoryChart = new Chart(itemsByCategoryCtx, {
            type: 'bar',
            data: {
                labels: <?= js($item_categories) ?>, // Item categories
                datasets: [{
                    label: 'Items',
                    data: <?= js($item_category_counts) ?>, // Item counts
                    backgroundColor: 'rgba(153, 102, 255, 0.2)',
                    borderColor: 'rgba(153, 102, 255, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the donation status pie chart
        const donationStatusCtx = document.getElementById('donationStatusChart').getContext('2d');
        const donationStatusChart = new Chart(donationStatusCtx, {
            type: 'pie',
            data: {
                labels: <?= js($donation_statuses) ?>, // Donation statuses
                datasets: [{
                    label: 'Items',
                    data: <?= js($donation_status_counts) ?>, // Status counts
                    backgroundColor: [
                        'rgba(255, 99, 132, 0.2)',
                        'rgba(54, 162, 235, 0.2)',
                        'rgba(255, 206, 86, 0.2)'
                    ],
                    borderColor: [
                        'rgba(255, 99, 132, 1)',
                        'rgba(54, 162, 235, 1)',
                        'rgba(255, 206, 86, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the delivery method pie chart
        const deliveryMethodCtx = document.getElementById('deliveryMethodChart').getContext('2d');
        const deliveryMethodChart = new Chart(deliveryMethodCtx, {
            type: 'pie',
            data: {
                labels: <?= js($delivery_methods) ?>, // Delivery methods
                datasets: [{
                    label: 'Items',
                    data: <?= js($delivery_method_counts) ?>, // Method counts
                    backgroundColor: [
                        'rgba(75, 192, 192, 0.2)',
                        'rgba(255, 159, 64, 0.2)'
                    ],
                    borderColor: [
                        'rgba(75, 192, 192, 1)',
                        'rgba(255, 159, 64, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the events by status pie chart
        const eventsByStatusCtx = document.getElementById('eventsByStatusChart').getContext('2d');
        const eventsByStatusChart = new Chart(eventsByStatusCtx, {
            type: 'pie',
            data: {
                labels: <?= js($event_statuses) ?>, // Event statuses
                datasets: [{
                    label: 'Events',
                    data: <?= js($event_status_counts) ?>, // Status counts
                    backgroundColor: [
                        'rgba(255, 99, 132, 0.2)',
                        'rgba(54, 162, 235, 0.2)',
                        'rgba(75, 192, 192, 0.2)'
                    ],
                    borderColor: [
                        'rgba(255, 99, 132, 1)',
                        'rgba(54, 162, 235, 1)',
                        'rgba(75, 192, 192, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the events by organizer bar chart
        const eventsByOrganizerCtx = document.getElementById('eventsByOrganizerChart').getContext('2d');
        const eventsByOrganizerChart = new Chart(eventsByOrganizerCtx, {
            type: 'bar',
            data: {
                labels: <?= js($event_organizers) ?>, // Organizer names
                datasets: [{
                    label: 'Events',
                    data: <?= js($event_organizer_counts) ?>, // Event counts
                    backgroundColor: 'rgba(255, 159, 64, 0.2)',
                    borderColor: 'rgba(255, 159, 64, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                    }
                }
            }
        });

        // Chart.js configuration for the reviews by rating bar chart
const reviewsByRatingCtx = document.getElementById('reviewsByRatingChart').getContext('2d');
const reviewsByRatingChart = new Chart(reviewsByRatingCtx, {
    type: 'bar',
    data: {
        labels: <?= js($review_ratings) ?>, // Review ratings
        datasets: [{
            label: 'Reviews',
            data: <?= js($review_rating_counts) ?>, // Review counts
            backgroundColor: 'rgba(153, 102, 255, 0.2)',
            borderColor: 'rgba(153, 102, 255, 1)',
            borderWidth: 1
        }]
    },
    options: {
        scales: {
            y: {
                beginAtZero: true
            }
        },
        responsive: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
            }
        }
    }
});

// Chart.js configuration for the reviews over time line chart
const reviewsOverTimeCtx = document.getElementById('reviewsOverTimeChart').getContext('2d');
const reviewsOverTimeChart = new Chart(reviewsOverTimeCtx, {
    type: 'line',
    data: {
        labels: <?= js($review_dates) ?>, // Dates
        datasets: [{
            label: 'Reviews',
            data: <?= js($review_counts) ?>, // Review counts
            backgroundColor: 'rgba(75, 192, 192, 0.2)',
            borderColor: 'rgba(75, 192, 192, 1)',
            borderWidth: 2,
            fill: true
        }]
    },
    options: {
        scales: {
            y: {
                beginAtZero: true
            }
        },
        responsive: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
            }
        }
    }
});
// Chart.js configuration for the reports by status pie chart
const reportsByStatusCtx = document.getElementById('reportsByStatusChart').getContext('2d');
const reportsByStatusChart = new Chart(reportsByStatusCtx, {
    type: 'pie',
    data: {
        labels: ['Pending', 'Resolved', 'Dismissed'], // Hardcoded labels
        datasets: [{
            label: 'Reports',
            data: <?= js($report_status_data) ?>, // Status counts
            backgroundColor: [
                'rgba(255, 99, 132, 0.2)',
                'rgba(54, 162, 235, 0.2)',
                'rgba(255, 206, 86, 0.2)'
            ],
            borderColor: [
                'rgba(255, 99, 132, 1)',
                'rgba(54, 162, 235, 1)',
                'rgba(255, 206, 86, 1)'
            ],
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
            }
        }
    }
});

// Chart.js configuration for the reports over time line chart
const reportsOverTimeCtx = document.getElementById('reportsOverTimeChart').getContext('2d');
const reportsOverTimeChart = new Chart(reportsOverTimeCtx, {
    type: 'line',
    data: {
        labels: <?= js($report_dates) ?>, // Dates
        datasets: [{
            label: 'Reports',
            data: <?= js($report_counts) ?>, // Report counts
            backgroundColor: 'rgba(75, 192, 192, 0.2)',
            borderColor: 'rgba(75, 192, 192, 1)',
            borderWidth: 2,
            fill: true
        }]
    },
    options: {
        scales: {
            y: {
                beginAtZero: true
            }
        },
        responsive: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
            }
        }
    }
});
    </script>
</body>

</html>