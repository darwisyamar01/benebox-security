<?php
require_once __DIR__ . '/../security.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Register Type</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f4f7fa;
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .container {
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            width: 400px;
            padding: 30px;
            box-sizing: border-box;
            text-align: center;
            border: 2px solid #a0d1ff; /* Light blue border */
        }
        h2 {
            color: #1e3a8a; /* Navy blue */
            margin-bottom: 20px;
            font-size: 28px;
        }
        .intro {
            margin-bottom: 20px;
            font-size: 18px;
            color: #555;
            line-height: 1.6;
        }
        .highlight {
            color: #34d399; /* Green */
            font-weight: bold;
        }
        .button-group {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 20px;
        }
        .button {
            padding: 12px 20px;
            background-color: #34d399; /* Green */
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            width: 48%;
            text-align: center;
            transition: background-color 0.3s ease;
        }
        .button:hover {
            background-color: #10b981; /* Darker green on hover */
        }
        .button.secondary {
            background-color: #1e3a8a; /* Navy blue */
        }
        .button.secondary:hover {
            background-color: #1e2a47; /* Dark navy blue on hover */
        }
        .back-link {
            display: block; /* Make it a block element for better spacing */
            margin-top: 30px; /* Increased margin for better spacing */
            font-size: 16px;
            color: #1e3a8a; /* Navy blue */
            text-decoration: none;
            transition: color 0.3s ease;
        }
        .back-link:hover {
            color: #10b981; /* Green on hover */
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <div class="container">
        <h2>Select Your Register Type</h2>
        
        <!-- Introduction Text -->
        <p class="intro">
            Welcome to <span class="highlight">BeneBox</span>! We're excited to have you onboard in our mission of giving and receiving. 
            Please select the type of registration you'd like to proceed with:
        </p>

        <!-- Button Group -->
        <div class="button-group">
            <a href="<?= e(app_url('/Enter/register-recipient.php')) ?>" class="button">Register as Recipient</a>
            <a href="<?= e(app_url('/Enter/register-donor.php')) ?>" class="button secondary">Register as Donor</a>
        </div>

        <!-- Go back to welcome page link -->
        <a href="<?= e(app_url('/Enter/welcome.php')) ?>" class="back-link">Go back to welcome page</a>
    </div>

</body>
</html>