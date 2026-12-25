<?php
// Start the session
session_start();

// Check if the donor is logged in (using donor_id in session)
if (!isset($_SESSION['donor_id'])) {
    echo "You need to log in to proceed.";
    exit;
}

// Database connection
$host = "localhost";
$db = "benebox";
$user = "root";
$password = ""; // Add your database password here

$conn = new mysqli($host, $user, $password, $db);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get the logged-in donor's ID from session
$donor_id = $_SESSION['donor_id'];

// Fetch the donor's items_taken_this_month and last_taken_date
$donor_query = "SELECT items_taken_this_month, last_taken_date FROM donor WHERE donor_id = ?";
$stmt = $conn->prepare($donor_query);
$stmt->bind_param("i", $donor_id);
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

// Fetch item details from cart_donors table and items table where given = 'no'
$sql = "
    SELECT 
        c.item_id, 
        i.item_name, 
        i.item_description, 
        i.item_category, 
        i.pickup_location, 
        i.donation_notes, 
        i.delivery_method, 
        i.status, 
        i.checkout_date,
        i.image,
        d.name AS donor_name, 
        d.location AS donor_location, 
        d.phone AS donor_phone, 
        d.availability
    FROM cart_donors c
    JOIN items i ON c.item_id = i.item_id
    JOIN donor d ON c.donor_id = d.donor_id
    WHERE c.donor_id = ? AND i.given = 'no'
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $donor_id);
$stmt->execute();
$result = $stmt->get_result();

// Process the items and update the status
while ($row = $result->fetch_assoc()) {
    $item_id = $row['item_id'];
    $delivery_method = $row['delivery_method'];

    // Update items table based on donor selection
    $update_sql = "
        UPDATE items 
        SET 
            status = 'Donated', 
            taken_by = ?, 
            checkout_date = CURRENT_TIMESTAMP 
        WHERE item_id = ? AND given = 'no'
    ";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("ii", $donor_id, $item_id);
    $update_stmt->execute();
    $update_stmt->close();

    // Increment items_taken_this_month for the donor
    $items_taken_this_month++;
}

// Update items_taken_this_month and last_taken_date in the donor table
$update_donor_query = "UPDATE donor 
                       SET items_taken_this_month = ?, last_taken_date = NOW() 
                       WHERE donor_id = ?";
$stmt = $conn->prepare($update_donor_query);
$stmt->bind_param("ii", $items_taken_this_month, $donor_id);
$stmt->execute();
$stmt->close();

// Fetch items again to display in the thank you page
$sql = "
    SELECT 
        c.item_id, 
        i.item_name, 
        i.item_description, 
        i.item_category, 
        i.pickup_location, 
        i.donation_notes, 
        i.delivery_method, 
        i.checkout_date,
        i.image,
        d.name AS donor_name, 
        d.location AS donor_location, 
        d.phone AS donor_phone, 
        d.availability
    FROM cart_donors c
    JOIN items i ON c.item_id = i.item_id
    JOIN donor d ON c.donor_id = d.donor_id
    WHERE c.donor_id = ? AND i.given = 'no'
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $donor_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thank You - Donor Side</title>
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
            color: #1e90ff; /* Light blue accent */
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
            color: #1e90ff; /* Light blue accent */
        }

        .item-group p {
            margin: 5px 0;
            color: #333;
        }

        .item-group strong {
            color: #000;
        }

        .button-group {
            text-align: center;
            margin-top: 30px;
        }

        .button-group button {
            padding: 12px 25px;
            background-color: #1e90ff; /* Light blue accent */
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .button-group button:hover {
            background-color: #0077cc; /* Darker blue on hover */
        }
    </style>
</head>
<body>

<div class="container">
    <h1>Thank You for Using Our System!</h1>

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
        <form action="clear_cart-donor-side.php" method="post">
            <button type="submit">Go to Homepage</button>
        </form>
    </div>
</div>

</body>
</html>

<?php
// Close the database connection
$conn->close();
?>