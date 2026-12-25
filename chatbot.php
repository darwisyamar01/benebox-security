<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$response = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf();
    $option = post_str('option');

    // Handle user choices (whitelisted values only).
    switch ($option) {
        case 'donor':
            $response = "You can search for donors by name on the homepage or scroll through the list of donors there.";
            break;
        case 'item':
            $response = "You can view available items by clicking on item pictures or by visiting a donor's profile.";
            break;
        case 'event':
            $response = "We list upcoming / ongoing events on the homepage. Click on the event name for details. Please note, we do not manage event registrations.";
            break;
        case 'profile':
            $response = "You can edit your personal information or delete your account in the profile section.";
            break;
        case 'cart':
            $response = "You can view your cart and choose either a pickup or a courier service for your items.";
            break;
        case 'report':
            $response = "If you have any issues, you can report them by clicking the 'Report' button.";
            break;
        default:
            $response = "How can I assist you today? Please select one of the following options:";
    }
} else {
    $response = "How can I assist you today? Please select one of the following options:";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BeneBox Chatbot</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <!-- BeneBox Link at Top Left Corner -->
    <div class="absolute top-0 left-0 p-4">
        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-2xl font-bold text-green-500 hover:text-blue-700">BeneBox</a>
    </div>

    <!-- Chatbot Interface -->
    <div class="max-w-4xl mx-auto p-6 bg-white shadow-md rounded-md mt-12">
        <h2 class="text-2xl font-bold text-center text-blue-500 mb-4">BeneBox Chatbot</h2>

        <!-- Bot's Response -->
        <div class="p-4 bg-gray-50 border rounded-md mb-4">
            <strong class="text-green-500">Bot:</strong> <p><?= nl2br(e($response)) ?></p>
        </div>

        <!-- User Options -->
        <form action="<?= e(app_url('/Recipient/chatbot.php')) ?>" method="POST">
            <?= csrf_field() ?>
            <div class="grid grid-cols-2 gap-4">
                <button type="submit" name="option" value="donor" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">Search for Donors</button>
                <button type="submit" name="option" value="item" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">View Items</button>
                <button type="submit" name="option" value="event" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">Browse Events</button>
                <button type="submit" name="option" value="profile" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">Manage Profile</button>
                <button type="submit" name="option" value="cart" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">View Cart</button>
                <button type="submit" name="option" value="report" class="bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">Report an Issue</button>
            </div>
        </form>
    </div>

</body>
</html>
