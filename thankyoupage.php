<?php
session_start();

// Check if the recipient is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$recipient_id = $_SESSION['user_id']; // Fetch the recipient_id from the session

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "benebox";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// First, update the status and taken_by column for the recipient
$update_status_query = "UPDATE items 
                        SET status = 'Donated', taken_by = ?, checkout_date = NOW() 
                        WHERE taken_by IS NULL AND item_id IN (SELECT item_id FROM cart WHERE recipient_id = ?)";
$stmt = $conn->prepare($update_status_query);
$stmt->bind_param("ii", $recipient_id, $recipient_id);
$stmt->execute();
$stmt->close();

// Count the number of items checked out by the recipient
$count_items_query = "SELECT COUNT(*) AS items_checked_out 
                      FROM items 
                      WHERE taken_by = ? AND checkout_date IS NOT NULL";
$stmt = $conn->prepare($count_items_query);
$stmt->bind_param("i", $recipient_id);
$stmt->execute();
$stmt->bind_result($items_checked_out);
$stmt->fetch();
$stmt->close();

// Fetch the recipient's current items_taken_this_month and last_taken_date
$recipient_query = "SELECT items_taken_this_month, last_taken_date FROM recipient WHERE id = ?";
$stmt = $conn->prepare($recipient_query);
$stmt->bind_param("i", $recipient_id);
$stmt->execute();
$stmt->bind_result($items_taken_this_month, $last_taken_date);
$stmt->fetch();
$stmt->close();

// Check if the last_taken_date is from a previous month
$current_month = date('m');
$last_taken_month = $last_taken_date ? date('m', strtotime($last_taken_date)) : null;

if ($last_taken_month !== $current_month) {
    // Reset items_taken_this_month if it's a new month
    $items_taken_this_month = 0;
}

// Update items_taken_this_month and last_taken_date
$new_items_taken_this_month = $items_taken_this_month + $items_checked_out;
$update_recipient_query = "UPDATE recipient 
                           SET items_taken_this_month = ?, last_taken_date = NOW() 
                           WHERE id = ?";
$stmt = $conn->prepare($update_recipient_query);
$stmt->bind_param("ii", $new_items_taken_this_month, $recipient_id);
$stmt->execute();
$stmt->close();

// Handle form submission to store selected delivery options for each item
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $delivery_methods = [];

    // Get delivery options from POST data
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'delivery_option_') === 0) {
            $item_id = str_replace('delivery_option_', '', $key);
            $delivery_methods[$item_id] = $value;
        }
    }

    // Update the delivery method for each item in the database
    foreach ($delivery_methods as $item_id => $delivery_method) {
        $update_delivery_method_query = "UPDATE items SET delivery_method = ? WHERE item_id = ?";
        $stmt = $conn->prepare($update_delivery_method_query);
        $stmt->bind_param("si", $delivery_method, $item_id);
        $stmt->execute();
        $stmt->close();
    }
}

// Fetch the items based on the item_id in the cart and the donor details
$sql = "SELECT i.item_id, i.item_name, i.item_description, i.item_category, i.pickup_location, i.donation_notes, i.checkout_date, i.donor_id,
               i.delivery_method, i.image, d.name AS donor_name, d.location AS donor_location, d.phone AS donor_phone, d.availability
        FROM items i
        JOIN cart ci ON i.item_id = ci.item_id
        JOIN donor d ON i.donor_id = d.donor_id
        WHERE ci.recipient_id = ? AND i.status = 'Donated'";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $recipient_id);
$stmt->execute();
$result = $stmt->get_result();

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thank You - Recipient Side</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f4f6f8;
            margin: 0;
            padding: 0;
        }

        .container {
            width: 60%;
            margin: 50px auto;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        h1 {
            text-align: center;
            color:rgb(75, 104, 229);
            font-size: 28px;
            margin-bottom: 30px;
        }

        .item-group {
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 20px;
        }

        .item-group:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #ddd;
        }

        .item-details {
            flex: 1;
        }

        .item-group h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #2a9d8f;
        }

        .item-group p {
            margin: 5px 0;
            color: #000; /* Black text */
        }

        .item-group strong {
            color: #333;
        }

        .button-group {
            text-align: center;
            margin-top: 30px;
        }

        .button-group button {
            padding: 12px 25px;
            background-color: #2a9d8f;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .button-group button:hover {
            background-color: #1f7a68;
        }

        /* Light blue accents */
        .item-group {
            background-color: #f9fbfd; /* Light blue background for each item */
            padding: 15px;
            border-radius: 10px;
            border: 1px solid #e0f2ff; /* Light blue border */
        }

        .item-group h3 {
            color: #1e90ff; /* Light blue for headings */
        }

        .button-group button {
            background-color: #1e90ff; /* Light blue for the button */
        }

        .button-group button:hover {
            background-color: #0077cc; /* Darker blue on hover */
        }
    </style>
</head>
<body>

<div class="container">
    <h1 class="text-xl font-bold text-blue-500 mb-4">Thank You for Using Our System!</h1>

    <?php while ($row = $result->fetch_assoc()): ?>
        <?php 
        // Calculate the estimated time of arrival by adding 3 days if the delivery method is courier
        $estimated_eta = '';
        if ($row['delivery_method'] === 'courier') {
            $checkout_date = new DateTime($row['checkout_date']);
            $checkout_date->modify("+3 days");
            $estimated_eta = $checkout_date->format('d/m/Y'); // Format the ETA as dd/mm/yyyy
        }
        ?>
        <div class="item-group">
            <!-- Display Item Image -->
            <?php if (!empty($row['image'])): ?>
                <img src="/donor/<?php echo htmlspecialchars($row['image']); ?>" alt="Item Image" class="item-image">
            <?php else: ?>
                <img src="https://via.placeholder.com/150" alt="Placeholder Image" class="item-image">
            <?php endif; ?>

            <div class="item-details">
                <h3><?php echo htmlspecialchars($row['item_name']); ?></h3>
                <p><strong>Description:</strong> <?php echo htmlspecialchars($row['item_description']); ?></p>
                <p><strong>Category:</strong> <?php echo htmlspecialchars($row['item_category']); ?></p>
                <?php if ($row['delivery_method'] !== 'courier'): ?>
                    <p><strong>Pickup Location:</strong> <?php echo htmlspecialchars($row['pickup_location']); ?></p>
                <?php endif; ?>
                <p><strong>Donation Notes:</strong> <?php echo htmlspecialchars($row['donation_notes']); ?></p>
                <p><strong>Donor:</strong> <?php echo htmlspecialchars($row['donor_name']); ?></p>
                <p><strong>Donor Location:</strong> <?php echo htmlspecialchars($row['donor_location']); ?></p>
                <p><strong>Donor Phone:</strong> <?php echo htmlspecialchars($row['donor_phone']); ?></p>
                <?php if ($row['delivery_method'] === 'pickup'): ?>
                    <p><strong>Donor Availability:</strong> <?php echo htmlspecialchars($row['availability']); ?></p>
                <?php else: ?>
                    <p><strong>Estimated Time of Arrival (ETA):</strong> <?php echo htmlspecialchars($estimated_eta); ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endwhile; ?>

    <!-- Button to go to the homepage and clear the cart -->
    <div class="button-group">
        <form action="clear_cart.php" method="post">
            <button type="submit">Go to Homepage</button>
        </form>
    </div>
</div>

</body>
</html>