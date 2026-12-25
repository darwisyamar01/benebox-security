<?php
require_once __DIR__ . '/../security.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to BeneBox</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f7fa;
            margin: 0;
            padding: 0;
        }
        .container {
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            width: 90%;
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            box-sizing: border-box;
            text-align: center;
            border: 2px solid #a0d1ff; /* Light blue border */
        }
        h2 {
            color: #1e3a8a; /* Navy blue */
            margin-bottom: 20px;
        }
        p {
            color: #555;
            font-size: 16px;
            line-height: 1.6;
        }
        .intro {
            margin-bottom: 30px;
            font-size: 18px;
            color: #333;
        }
        .highlight {
            color: #34d399; /* Green */
            font-weight: bold;
        }
        .button {
            padding: 10px 20px;
            background-color: #34d399; /* Green */
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            text-align: center;
            transition: background-color 0.3s ease;
            text-decoration: none;
            display: inline-block;
            margin: 10px;
        }
        .button:hover {
            background-color: #10b981; /* Darker green on hover */
        }
        .button.primary {
            background-color: #1e3a8a; /* Navy blue */
        }
        .button.primary:hover {
            background-color: #1e2a47; /* Dark navy blue on hover */
        }
        .hero {
            background-color: #1e3a8a; /* Navy blue */
            color: white;
            padding: 60px 20px;
            border-radius: 8px;
            margin-bottom: 40px;
        }
        .hero h1 {
            font-size: 2.5rem;
            margin-bottom: 20px;
        }
        .hero p {
            font-size: 1.2rem;
            margin-bottom: 30px;
        }
        .features, .how-it-works {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        .feature, .step {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .feature h3, .step h3 {
            color: #1e3a8a; /* Navy blue */
            margin-bottom: 15px;
        }
        .feature p, .step p {
            color: #555;
        }
        .cta {
            background-color: #1e3a8a; /* Navy blue */
            color: white;
            padding: 40px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .cta h2 , p {
            color: white;
            margin-bottom: 20px;
        }
        .cta .button {
            background-color:rgb(50, 244, 131); /* Navy blue */
        }
        .cta .button:hover {
            background-color: #1e2a47; /* Dark navy blue on hover */
        }
        .login-prompt {
            margin-top: 20px;
            font-size: 16px;
            color: #555;
        }
        .login-prompt a {
            color: #1e3a8a; /* Navy blue */
            text-decoration: none;
            font-weight: bold;
        }
        .login-prompt a:hover {
            text-decoration: underline;
        }
        .highlight-text {
            color: #34d399; /* Green */
            font-weight: bold;
            font-size: 1.2rem; /* Match the font size of the hero paragraph */
        }
        .platform-link {
   
    text-decoration: none; /* Remove underline */
    transition: color 0.3s ease; /* Smooth transition for hover effect */
}

.platform-link:hover {
    color: #ff8c00; /* Darker gold on hover */
    text-decoration: underline; /* Add underline on hover */
}
    </style>
</head>
<body>

    <div class="container">
        <!-- Hero Section -->
        <div class="hero">
            <h1>Welcome to BeneBox</h1>
        </div>

        <!-- Key Features Section -->
        <div class="features">
            <div class="feature">
                <h3>Donate Items</h3>
                <p>Easily donate items you no longer need and make a difference in someone's life.</p>
            </div>
            <div class="feature">
                <h3>Receive Donations</h3>
                <p>Browse donated items and choose to pick them up or use our courier service.</p>
            </div>
            <div class="feature">
                <h3>Advertise Events</h3>
                <p>Promote donation events and bring the community together for a good cause.</p>
            </div>
        </div>

        <!-- How It Works Section -->
        <div class="how-it-works">
        <div class="step">
    <h3>1. Register</h3>
    <p>Sign up as a donor or recipient to start using <a href="<?= e(app_url('/Enter/register-type.php')) ?>" class="platform-link">the platform</a>.</p>
</div>
            <div class="step">
                <h3>2. Donate or Browse</h3>
                <p>Donors can donate items, and recipients can browse available items.</p>
            </div>
            <div class="step">
                <h3>3. Request Items</h3>
                <p>Recipients can request items and choose pickup or courier service.</p>
            </div>
            <div class="step">
                <h3>4. Join Events</h3>
                <p>Participate in donation events and make a bigger impact.</p>
            </div>
        </div>

        <!-- Call-to-Action Section -->
        <div class="cta">
            <h2>Ready to Make a Difference?</h2>
            <p class="text-white">Join our platform today and start donating or receiving items.</p>
            <a href="<?= e(app_url('/Enter/register-type.php')) ?>" class="button primary">Register Now</a>
        </div>

        <!-- Login Prompt -->
        <div class="login-prompt">
            Already have an account? <a href="<?= e(app_url('/Enter/login-type.php')) ?>">Login here</a>.
        </div>
    </div>

</body>
</html>