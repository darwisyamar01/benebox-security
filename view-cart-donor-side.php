<?php
session_start();

// Check if the donor is logged in
if (!isset($_SESSION['donor_id'])) {
    echo 'You are not allowed to view the cart here.';
    header("Location: /Enter/welcome.php");
    exit;
}

$donor_id = $_SESSION['donor_id']; // Fetch the donor_id from the session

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

// Fetch the donor's items_taken_this_month
$donor_query = "SELECT items_taken_this_month FROM donor WHERE donor_id = ?";
$stmt = $conn->prepare($donor_query);
$stmt->bind_param("i", $donor_id);
$stmt->execute();
$stmt->bind_result($items_taken_this_month);
$stmt->fetch();
$stmt->close();

// Fetch the number of items in the donor's cart
$cart_count_query = "SELECT COUNT(*) AS cart_count FROM cart_donors WHERE donor_id = ?";
$stmt = $conn->prepare($cart_count_query);
$stmt->bind_param("i", $donor_id);
$stmt->execute();
$stmt->bind_result($cart_count);
$stmt->fetch();
$stmt->close();

// Define the monthly limit
$monthly_limit = 5;
$total_items = $items_taken_this_month + $cart_count; // Total items (taken + in cart)
$remaining_limit = $monthly_limit - $total_items;

// Handle form submission for delivery method selection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle removal of an item from the cart
    if (isset($_POST['remove_item']) && isset($_POST['id'])) {
        $id = $_POST['id'];

        // Delete the item from the cart
        $delete_query = "DELETE FROM cart_donors WHERE id = ? AND donor_id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param("ii", $id, $donor_id);
        $stmt->execute();
        $stmt->close();

        // Redirect to refresh the page and reflect the changes
        header("Location: view-cart.php");
        exit;
    }

    // Handle delivery method update
    if (isset($_POST['delivery_method']) && isset($_POST['donor_id']) && isset($_POST['donor_name'])) {
        // Update the delivery method for the selected donor
        $selected_donor_id = $_POST['donor_id'];
        $donor_name = $_POST['donor_name'];
        $delivery_method = $_POST['delivery_method'];

        $update_query = "UPDATE items 
                         SET delivery_method = ? 
                         WHERE donor_id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("si", $delivery_method, $selected_donor_id);
        $stmt->execute();
        $stmt->close();

        // Store the selected delivery method and donor name in a session variable
        $_SESSION['delivery_method_alert'] = [
            'donor_name' => $donor_name,
            'delivery_method' => $delivery_method
        ];

        // Redirect to refresh the page and reflect the changes
        header("Location: view-cart-donor-side.php");
        exit;
    }

    // Handle "Proceed" button click
    if (isset($_POST['proceed'])) {
        // Check if the donor has exceeded the monthly limit
        if ($total_items > $monthly_limit) {
            $error_message = "You have exceeded your monthly limit of 5 items. Please remove some items from your cart.";
        } else {
            // Check if all donors have a delivery method explicitly selected
            $check_query = "SELECT COUNT(DISTINCT items.donor_id) AS total_donors, 
                                   SUM(CASE WHEN items.delivery_method IS NULL OR items.delivery_method = '' THEN 1 ELSE 0 END) AS missing_methods
                            FROM cart_donors
                            JOIN items ON cart_donors.item_id = items.item_id
                            WHERE cart_donors.donor_id = ?";
            $stmt = $conn->prepare($check_query);
            $stmt->bind_param("i", $donor_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();

            $total_donors = $row['total_donors'];
            $missing_methods = $row['missing_methods'];

            // Redirect based on delivery methods
            if ($missing_methods == 0) {
                // Check if any donor has chosen courier
                $courier_query = "SELECT COUNT(*) AS courier_count 
                                  FROM cart_donors
                                  JOIN items ON cart_donors.item_id = items.item_id
                                  WHERE cart_donors.donor_id = ? AND items.delivery_method = 'courier'";
                $stmt = $conn->prepare($courier_query);
                $stmt->bind_param("i", $donor_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stmt->close();

                if ($row['courier_count'] > 0) {
                    // Redirect to courierdummy-donor-side.php if any donor chose courier
                    header("Location: courierdummy-donor-side.php");
                    exit;
                } else {
                    // Redirect to thankyoupage-donor-side.php if all donors chose pickup
                    header("Location: thankyoupage-donor-side.php");
                    exit;
                }
            } else {
                // Display an error message if any donor is missing a delivery method
                $error_message = "Please select a delivery method for all donors before proceeding.";
            }
        }
    }
}

// Fetch items from the cart_donors table grouped by donor
$sql = "SELECT cart_donors.id, items.item_id, items.item_name, items.item_description, items.item_category, items.image, 
               items.delivery_method, items.checkout_date, donor.name AS donor_name, donor.donor_id
        FROM cart_donors
        JOIN items ON cart_donors.item_id = items.item_id
        JOIN donor ON items.donor_id = donor.donor_id
        WHERE cart_donors.donor_id = ?
        ORDER BY donor.donor_id";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $donor_id);
$stmt->execute();
$result = $stmt->get_result();

// Group items by donor and check availability
$donors = [];
$unavailable_items = []; // To store unavailable items
while ($row = $result->fetch_assoc()) {
    $donor_id = $row['donor_id'];
    if (!isset($donors[$donor_id])) {
        $donors[$donor_id] = [
            'donor_name' => $row['donor_name'],
            'items' => [],
            'delivery_method' => $row['delivery_method'],
            'has_available_items' => false // Track if the donor has any available items
        ];
    }

    // Check if the item is still available
    if ($row['checkout_date'] === null) {
        $donors[$donor_id]['items'][] = $row;
        $donors[$donor_id]['has_available_items'] = true; // Mark donor as having available items
    } else {
        // Item is no longer available, remove it from the cart
        $unavailable_items[] = $row['item_name'];
        $delete_query = "DELETE FROM cart_donors WHERE item_id = ? AND donor_id = ?";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("ii", $row['item_id'], $donor_id);
        $delete_stmt->execute();
        $delete_stmt->close();
    }
}
$stmt->close();

// Check if the cart is empty
$is_cart_empty = empty($donors);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Cart</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .item-card {
            transition: transform 0.2s ease-in-out;
        }
        .item-card:hover {
            transform: translateY(-5px);
        }

        /* Custom Radio Button Styling */
        .custom-radio {
            display: inline-flex;
            align-items: center;
            cursor: pointer;
            margin-right: 1rem;
        }
        .custom-radio input[type="radio"] {
            display: none; /* Hide the default radio button */
        }
        .custom-radio .radio-dot {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #3b82f6; /* Blue border */
            border-radius: 50%;
            margin-right: 0.5rem;
            position: relative;
            transition: border-color 0.2s ease-in-out;
        }
        .custom-radio input[type="radio"]:checked + .radio-dot {
            border-color: #3b82f6; /* Blue border when selected */
        }
        .custom-radio .radio-dot::after {
            content: '';
            width: 0.75rem;
            height: 0.75rem;
            background-color: #3b82f6; /* Blue fill when selected */
            border-radius: 50%;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            opacity: 0;
            transition: opacity 0.2s ease-in-out;
        }
        .custom-radio input[type="radio"]:checked + .radio-dot::after {
            opacity: 1; /* Show the dot when selected */
        }
        .custom-radio:hover .radio-dot {
            border-color: #2563eb; /* Darker blue on hover */
        }

        /* Highlight section if delivery method is not selected */
        .delivery-method-required {
            border: 2px solid #ef4444; /* Red border */
            padding: 1rem;
            border-radius: 0.5rem;
            margin-top: 1rem;
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Header -->
    <div class="bg-white shadow-md">
        <div class="max-w-7xl mx-auto px-4 py-6 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-blue-500">Your Cart</h1>
            <a href="homepage-donor.php" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">Back to Homepage</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto py-8">
        <!-- Display error message if any -->
        <?php if (isset($error_message)): ?>
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md">
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <!-- Display remaining limit -->
        <div class="bg-blue-100 p-4 mb-4 rounded-md">
            <?php
            // Get the current month's name
            $month_name = date('F'); // Full month name (e.g., "January")
            
            if ($items_taken_this_month >= $monthly_limit) {
                // If the limit is reached, show a warning message
                echo "<p class='text-blue-800'>You have taken $items_taken_this_month items this month. You cannot add more items this month ($month_name).</p>";
            } else {
                // If the limit is not reached, show the remaining limit
                echo "<p class='text-blue-800'>You have taken $items_taken_this_month items this month. You have $cart_count items in your cart. You can take up to $remaining_limit more items.</p>";
            }
            ?>
        </div>

        <?php if ($is_cart_empty): ?>
            <!-- Display message if cart is empty -->
            <div class="text-center">
                <p class="text-xl text-gray-600 mb-4">No items in the cart, start browsing now.</p>
                <a href="homepage-donor.php" class="bg-blue-500 text-white px-6 py-3 rounded-md hover:bg-blue-600">Browse Items</a>
            </div>
        <?php else: ?>
            <!-- Display cart items if cart is not empty -->
            <?php foreach ($donors as $donor_id => $donor): ?>
                <div class="bg-white shadow-md rounded-lg p-6 mb-8">
                    <h2 class="text-xl font-bold text-green-500 mb-4">Donor: <?php echo htmlspecialchars($donor['donor_name']); ?></h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($donor['items'] as $item): ?>
                            <div class="item-card bg-gray-50 p-4 rounded-lg shadow-sm">
                                <h3 class="text-lg font-semibold text-blue-500"><?php echo htmlspecialchars($item['item_name']); ?></h3>
                                <p class="text-sm text-gray-600"><strong>Description:</strong> <?php echo htmlspecialchars($item['item_description']); ?></p>
                                <p class="text-sm text-gray-600"><strong>Category:</strong> <?php echo htmlspecialchars($item['item_category']); ?></p>
                                <?php if (!empty($item['image'])): ?>
                                    <img src="/donor/<?php echo htmlspecialchars($item['image']); ?>" alt="Item Image" class="w-full h-40 object-cover mt-2 rounded-md">
                                <?php else: ?>
                                    <div class="w-full h-40 bg-gray-200 flex items-center justify-center text-gray-500 rounded-md">
                                        No Image Available
                                    </div>
                                <?php endif; ?>
                                <!-- Remove Item Button -->
                                <form action="" method="post" class="mt-4">
                                    <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                    <button type="submit" name="remove_item" class="bg-red-500 text-white px-4 py-2 rounded-md hover:bg-red-600">
                                        Remove Item
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Delivery Method Selection (Only show if donor has available items) -->
                    <?php if ($donor['has_available_items']): ?>
                        <form action="" method="post" class="mt-4" onsubmit="return confirmDeliveryMethod('<?php echo htmlspecialchars($donor['donor_name']); ?>', this.delivery_method.value);">
                            <input type="hidden" name="donor_id" value="<?php echo $donor_id; ?>">
                            <input type="hidden" name="donor_name" value="<?php echo htmlspecialchars($donor['donor_name']); ?>">
                            <div class="flex items-center space-x-4">
                                <label class="custom-radio">
                                    <input type="radio" name="delivery_method" value="pickup" class="form-radio" 
                                           <?php echo ($donor['delivery_method'] === 'pickup') ? 'checked' : ''; ?> required>
                                    <span class="radio-dot"></span>
                                    <span class="ml-2">Pickup</span>
                                </label>
                                <label class="custom-radio">
                                    <input type="radio" name="delivery_method" value="courier" class="form-radio" 
                                           <?php echo ($donor['delivery_method'] === 'courier') ? 'checked' : ''; ?> required>
                                    <span class="radio-dot"></span>
                                    <span class="ml-2">Courier</span>
                                </label>
                                <button type="submit" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600">
                                    Update Delivery Method
                                </button>
                            </div>
                        </form>

                        <!-- Highlight if delivery method is not selected -->
                        <?php if (empty($donor['delivery_method'])): ?>
                            <div class="delivery-method-required mt-4">
                                <p class="text-red-500 font-semibold">Please select a delivery method for this donor.</p>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="mt-4">
                            <p class="text-red-500 font-semibold">All items from this donor have been checked out by another user.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <!-- Proceed Button -->
            <div class="text-center mt-8">
                <form action="" method="post">
                    <button type="submit" name="proceed" class="bg-green-500 text-white px-6 py-3 rounded-md hover:bg-green-600 <?php echo $is_cart_empty ? 'opacity-50 cursor-not-allowed' : ''; ?>" <?php echo $is_cart_empty ? 'disabled' : ''; ?>>
                        Proceed
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- JavaScript to show alert for unavailable items -->
    <?php if (!empty($unavailable_items)): ?>
        <script>
            window.onload = function() {
                alert("The following items have been checked out by another user and have been removed from your cart:\n\n<?php echo implode('\n', $unavailable_items); ?>");
            };
        </script>
    <?php endif; ?>

    <!-- JavaScript to show confirmation box for selected delivery method -->
    <script>
        function confirmDeliveryMethod(donorName, deliveryMethod) {
            return confirm(`You have selected ${deliveryMethod} as the delivery method for ${donorName}. Is this correct?`);
        }
    </script>
</body>
</html>

<?php
// Close the database connection
$conn->close();
?>