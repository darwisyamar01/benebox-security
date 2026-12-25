<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$name = '';
$address = '';
$phone_number = '';
$courier_items = [];
$error = '';
$loaded = false;

try {
    $pdo = db();

    // Fetch recipient details from the recipient table.
    $stmt = $pdo->prepare('SELECT name, address, phone_number FROM recipient WHERE id = ?');
    $stmt->execute([$recipient_id]);
    $recipient = $stmt->fetch();
    if (!$recipient) {
        abort(404, 'Recipient not found.');
    }
    $name = (string) ($recipient['name'] ?? '');
    $address = (string) ($recipient['address'] ?? '');
    $phone_number = (string) ($recipient['phone_number'] ?? '');

    // Fetch this recipient's cart items whose delivery method is "courier".
    $stmt = $pdo->prepare(
        "SELECT items.item_name
         FROM cart
         JOIN items ON cart.item_id = items.item_id
         WHERE cart.recipient_id = ? AND items.delivery_method = 'courier'
         ORDER BY items.item_name ASC"
    );
    $stmt->execute([$recipient_id]);
    $courier_items = $stmt->fetchAll();
    $loaded = true;
} catch (PDOException $e) {
    security_log('recipient_courier_page_error', ['message' => $e->getMessage()]);
    $error = 'We could not load the courier information page right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courier - Recipient Side</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f8fafc; /* Light gray background */
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .container {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
            width: 600px; /* Increased width for better layout */
            max-width: 95vw;
            padding: 30px;
            box-sizing: border-box;
            text-align: center;
        }

        h1 {
            color: #3b82f6; /* Blue color for the header */
            margin-bottom: 20px;
            font-size: 32px;
        }

        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }

        label {
            font-size: 14px;
            color: #333; /* Dark gray for labels */
            display: block;
            margin-bottom: 8px;
        }

        input[type="text"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #ccc; /* Light gray border */
            border-radius: 6px;
            font-size: 14px;
            color: #333; /* Black text */
            background-color: #f9f9f9;
        }

        .biller-code {
            margin-top: 20px;
            font-size: 18px;
            font-weight: bold;
            color: #ef4444; /* Red for biller code */
        }

        .button-group {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 30px;
        }

        .button-group button {
            padding: 12px 25px;
            background-color: #3b82f6; /* Blue button */
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .button-group button:hover {
            background-color: #2563eb; /* Darker blue on hover */
        }

        .button-group a {
            padding: 12px 25px;
            background-color: #6b7280;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
        }

        .button-group a:hover {
            background-color: #4b5563;
        }

        .courier-items {
            margin-bottom: 30px; /* Added margin to separate from the form */
            text-align: left;
        }

        .courier-items h2 {
            font-size: 18px;
            color: #3b82f6; /* Blue color for the heading */
            margin-bottom: 10px;
        }

        .courier-items ul {
            list-style-type: disc;
            padding-left: 20px;
        }

        .courier-items li {
            font-size: 14px;
            color: #333; /* Dark gray for list items */
            margin-bottom: 5px;
        }

        .error {
            background-color: #fee2e2;
            color: #b91c1c;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .form-section {
            text-align: left;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>Courier Information</h1>

    <?php if ($error !== ''): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- Display items with courier delivery method -->
    <?php if (!empty($courier_items)): ?>
        <div class="courier-items">
            <h2>Items to be delivered via courier:</h2>
            <ul>
                <?php foreach ($courier_items as $item): ?>
                    <li><?= e($item['item_name'] ?? '') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($loaded): ?>
        <!-- The form submits to thankyoupage.php, which validates the fields,
             checks the CSRF token and completes the checkout. -->
        <div class="form-section">
            <form method="POST" action="<?= e(app_url('/Recipient/thankyoupage.php')) ?>">
                <?= csrf_field() ?>
                <!-- User Name -->
                <div class="form-group">
                    <label for="name">User Name:</label>
                    <input type="text" id="name" name="name" value="<?= e($name) ?>" maxlength="100" required>
                </div>

                <!-- User Address -->
                <div class="form-group">
                    <label for="address">User Address:</label>
                    <input type="text" id="address" name="address" value="<?= e($address) ?>" maxlength="255" required>
                </div>

                <!-- User Phone Number -->
                <div class="form-group">
                    <label for="phone">User Phone Number:</label>
                    <input type="text" id="phone" name="phone" value="<?= e($phone_number) ?>" maxlength="50" required>
                </div>

                <!-- Fixed Biller Code -->
                <div class="form-group biller-code">
                    <label for="biller_code">Biller Code:</label>
                    <input type="text" id="biller_code" name="biller_code" value="111111111" readonly>
                </div>

                <!-- Buttons to Proceed and Go Back to Cart -->
                <div class="button-group">
                    <a href="<?= e(app_url('/Recipient/view-cart.php')) ?>">Back to Cart</a>
                    <button type="submit" id="proceed-button">Proceed</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
