<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$rows = [];
$error = '';

try {
    $pdo = db();
    // Donor pickup details for the recipient's own cart
    $stmt = $pdo->prepare(
        'SELECT
            donor.name AS donor_name,
            donor.location AS donor_location,
            donor.availability AS donor_availability,
            donor.phone AS donor_phone
         FROM cart
         INNER JOIN items ON cart.item_id = items.item_id
         INNER JOIN donor ON items.donor_id = donor.donor_id
         WHERE cart.recipient_id = ?
         LIMIT 1'
    );
    $stmt->execute([$recipient_id]);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_pickup_details_error', ['message' => $e->getMessage()]);
    $error = 'We could not load pickup details right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pick Up Details</title>
    <style>
        /* General styles */
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f9fafb;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 700px;
            margin: 50px auto;
            background: #ffffff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            text-align: left;
            color: #333;
        }

        h1 {
            color: #333;
            font-size: 32px;
            text-align: center;
            margin-bottom: 30px;
        }

        .donor-info {
            font-size: 18px;
            color: #555;
            margin-bottom: 20px;
        }

        .donor-info p {
            margin: 12px 0;
            line-height: 1.5;
        }

        .btn {
            display: inline-block;
            background-color: #4CAF50;
            color: white;
            border: none;
            padding: 15px 30px;
            font-size: 18px;
            border-radius: 8px;
            cursor: pointer;
            text-align: center;
            text-transform: uppercase;
            text-decoration: none;
            transition: background-color 0.3s, transform 0.2s;
            margin: 20px auto;
            display: block;
        }

        .btn:hover {
            background-color: #45a049;
            transform: translateY(-3px);
        }

        .btn:active {
            background-color: #388e3c;
            transform: translateY(1px);
        }

        /* Responsive design */
        @media screen and (max-width: 768px) {
            .container {
                padding: 20px;
            }

            .donor-info {
                font-size: 16px;
            }

            h1 {
                font-size: 28px;
            }

            .btn {
                font-size: 16px;
                padding: 12px 24px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Pick Up Details</h1>

        <?php if ($error !== ''): ?>
            <p style="text-align: center; font-size: 16px; color: #e74c3c;"><?= e($error) ?></p>
        <?php elseif (count($rows) > 0): ?>
            <?php foreach ($rows as $row): ?>
                <div class="donor-info">
                    <p><strong>Donor Name:</strong> <?= e($row['donor_name'] ?? '') ?></p>
                    <p><strong>Location:</strong> <?= e($row['donor_location'] ?? '') ?></p>
                    <p><strong>Phone Number:</strong> <?= e($row['donor_phone'] ?? '') ?></p>
                    <p><strong>Availability:</strong> <?= e($row['donor_availability'] ?? '') ?></p>
                </div>
                <p style="text-align: center; font-size: 16px; color: #888;">We have notified the donor for the pick-up.</p>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align: center; font-size: 18px; color: #e74c3c;">No donor details found.</p>
        <?php endif; ?>

        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="btn">Go Back to Home</a>
    </div>
</body>
</html>
