<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$name = '';
$location = '';
$phone = '';
$biller_code = '111111111';
$error_message = '';

try {
    $pdo = db();

    // Prefill the courier form from the logged-in donor's own record.
    $stmt = $pdo->prepare('SELECT name, location, phone FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donor = $stmt->fetch();
    if (!$donor) {
        abort(404, 'Donor not found.');
    }
    $name = (string) ($donor['name'] ?? '');
    $location = (string) ($donor['location'] ?? '');
    $phone = (string) ($donor['phone'] ?? '');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $name = post_str('name');
        $location = post_str('address');
        $phone = post_str('phone');
        $submittedBiller = post_str('biller_code');

        if ($name === '' || strlen($name) > 100) {
            $error_message = 'Please enter your name (maximum 100 characters).';
        } elseif ($location === '' || strlen($location) > 255) {
            $error_message = 'Please enter your address (maximum 255 characters).';
        } else {
            $normalizedPhone = normalize_phone($phone);
            if (strlen($phone) > 30 || !valid_phone($normalizedPhone)) {
                $error_message = 'Please enter a valid phone number (7 to 15 digits).';
            } elseif ($submittedBiller !== '' && $submittedBiller !== '111111111') {
                $error_message = 'Invalid biller code.';
            } else {
                $phone = $normalizedPhone;
            }
        }

        if ($error_message === '') {
            // Dummy courier step: validated details are kept in the session for the
            // checkout summary. Nothing is written to the database here.
            $_SESSION['courier_details'] = [
                'name' => $name,
                'address' => $location,
                'phone' => $phone,
                'biller_code' => '111111111',
            ];
            redirect('/Donor/thankyoupage-donor-side.php');
        }
    }
} catch (PDOException $e) {
    security_log('donor_courier_step_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $error_message = 'We could not load the courier form right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courier - Donor Side</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f4f6f8;
            margin: 0;
            padding: 0;
        }

        .container {
            width: 50%;
            margin: 50px auto;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        h1 {
            text-align: center;
            color: #2a9d8f;
            font-size: 28px;
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            font-size: 16px;
            color: #333;
        }

        input[type="text"] {
            width: 100%;
            padding: 10px;
            font-size: 14px;
            border: 1px solid #ccc;
            border-radius: 5px;
            background-color: #f9f9f9;
            margin-top: 8px;
        }

        .biller-code {
            margin-top: 20px;
            font-size: 18px;
            font-weight: bold;
            color: #ff6347;
        }

        .error-box {
            margin-bottom: 20px;
            padding: 12px 15px;
            border-radius: 5px;
            background-color: #fdecea;
            color: #b71c1c;
            border: 1px solid #f5c6cb;
        }

        .button-group {
            display: flex;
            justify-content: space-between;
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
    </style>
</head>
<body>

<div class="container">
    <h1>Courier Information</h1>

    <?php if ($error_message !== ''): ?>
        <div class="error-box" role="alert"><?= e($error_message) ?></div>
    <?php endif; ?>

    <!-- Form to display donor's details -->
    <form method="POST" action="<?= e(app_url('/Donor/courierdummy-donor-side.php')) ?>">
        <?= csrf_field() ?>
        <!-- User Name -->
        <div class="form-group">
            <label for="name">User Name:</label>
            <input type="text" id="name" name="name" value="<?= e($name) ?>" maxlength="100" required>
        </div>

        <!-- User Address -->
        <div class="form-group">
            <label for="address">User Address:</label>
            <input type="text" id="address" name="address" value="<?= e($location) ?>" maxlength="255" required>
        </div>

        <!-- User Phone Number -->
        <div class="form-group">
            <label for="phone">User Phone Number:</label>
            <input type="text" id="phone" name="phone" value="<?= e($phone) ?>" maxlength="30" required>
        </div>

        <!-- Fixed Biller Code -->
        <div class="form-group biller-code">
            <label for="biller_code">Biller Code:</label>
            <input type="text" id="biller_code" name="biller_code" value="111111111" readonly>
        </div>

        <!-- Buttons to Proceed and Go to Thank You Page -->
        <div class="button-group">
            <!-- Button to Go to Thank You Page -->
            <button type="submit">Proceed </button>
        </div>
    </form>
</div>

</body>
</html>
