<?php
require_once __DIR__ . '/../security.php';

$securityQuestions = [
    "What is your mother's maiden name?",
    "What was the name of your first pet?",
    "What is your favorite book?",
    "What is the name of the town where you were born?",
    "What was your childhood nickname?",
];

$errors = [];
$name = $email = $address = $phoneNumber = $selectedQuestion = $securityAnswer = '';
$welcomeMessage = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = post_str('name');
    $email = post_str('email');
    $passwordInput = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $address = post_str('address');
    $phoneNumber = post_str('phone_number');
    $selectedQuestion = post_str('security_question');
    $securityAnswer = post_str('security_answer');

    if (!csrf_verify()) {
        $errors['form'] = 'Your session expired or the request was invalid. Please reload the page and try again.';
    } else {
        if ($name === '' || strlen($name) < 2 || strlen($name) > 100) {
            $errors['name'] = 'Please enter your full name (2-100 characters).';
        }
        if ($email === '') {
            $errors['email'] = 'Email is required.';
        } elseif (!is_valid_email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($passwordInput === '') {
            $errors['password'] = 'Password is required.';
        } elseif (($policyError = password_policy_error($passwordInput)) !== null) {
            $errors['password'] = $policyError;
        }
        if ($address === '' || strlen($address) > 500) {
            $errors['address'] = 'Address is required (maximum 500 characters).';
        }
        $phoneNormalized = normalize_phone($phoneNumber);
        if ($phoneNumber === '' || !valid_phone($phoneNormalized)) {
            $errors['phone_number'] = 'Enter a valid phone number (7-15 digits).';
        }
        if (!in_array($selectedQuestion, $securityQuestions, true)) {
            $errors['security_question'] = 'Please choose one of the listed security questions.';
        }
        if ($securityAnswer === '' || strlen($securityAnswer) < 2 || strlen($securityAnswer) > 255) {
            $errors['security_answer'] = 'Security answer is required (2-255 characters).';
        }

        if (empty($errors)) {
            try {
                $pdo = db();

                // Generic message for duplicates, to avoid confirming which
                // email addresses / phone numbers are registered.
                $stmt = $pdo->prepare('SELECT id FROM recipient WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $emailTaken = (bool) $stmt->fetch();

                $stmt = $pdo->prepare('SELECT id FROM recipient WHERE phone_number = ? LIMIT 1');
                $stmt->execute([$phoneNumber]);
                $phoneTaken = (bool) $stmt->fetch();

                if ($emailTaken || $phoneTaken) {
                    security_log('registration_duplicate', ['role' => 'recipient', 'email_taken' => $emailTaken, 'phone_taken' => $phoneTaken]);
                    $errors['form'] = 'Registration could not be completed. Please check your details, or log in if you already have an account.';
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO recipient (name, email, password, address, phone_number, security_question, security_answer)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $name,
                        $email,
                        password_hash($passwordInput, PASSWORD_DEFAULT),
                        $address,
                        $phoneNumber,
                        $selectedQuestion,
                        hash_secret_answer($securityAnswer),
                    ]);

                    $recipientId = (int) $pdo->lastInsertId();
                    login_user([
                        'user_id'      => $recipientId,
                        'recipient_id' => $recipientId,
                        'user_name'    => $name,
                        'name'         => $name,
                        'user_role'    => 'recipient',
                    ]);
                    security_log('registration_success', ['role' => 'recipient', 'user_id' => $recipientId]);

                    $welcomeMessage = "Welcome to BeneBox, {$name}! We are excited to have you here.";
                }
            } catch (PDOException $e) {
                security_log('registration_db_error', ['role' => 'recipient', 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not create your account right now. Please try again later.';
            } catch (RuntimeException $e) {
                security_log('registration_error', ['role' => 'recipient', 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not create your account right now. Please try again later.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register as Recipient</title>
    <style>
        /* General styling */
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f7fa;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .container {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            max-width: 500px;
            width: 100%;
        }
        h2 {
            text-align: center;
            margin-bottom: 20px;
        }
        form div {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-size: 14px;
        }
        input[type="text"], input[type="email"], input[type="password"], input[type="tel"], select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        input:focus, select:focus {
            border-color: #4CAF50;
            outline: none;
        }
        button {
            background-color: #4CAF50;
            color: white;
            padding: 10px;
            border: none;
            border-radius: 4px;
            width: 100%;
            font-size: 16px;
            cursor: pointer;
        }
        button:hover {
            background-color: #45a049;
        }
        p {
            font-size: 12px;
            color: red;
        }
        .view-map-button {
            background-color: #1e3a8a;
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            margin-top: 10px;
        }
        .view-map-button:hover {
            background-color: #2563eb;
        }
        .welcome-message {
            text-align: center;
            font-size: 18px;
            color: #4CAF50;
            margin-top: 20px;
            animation: bounce 1.5s ease-in-out;
        }
        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% {
                transform: translateY(0);
            }
            40% {
                transform: translateY(-20px);
            }
            60% {
                transform: translateY(-10px);
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Register as Recipient</h2>

        <?php if (!empty($welcomeMessage)): ?>
            <div class="welcome-message">
                <?= e($welcomeMessage) ?>
            </div>
            <p style="text-align:center;"><a href="<?= e(app_url('/Recipient/homepage.php')) ?>">Continue to BeneBox</a></p>
            <script>
                // Redirect to the recipient homepage after 3 seconds.
                setTimeout(function() {
                    window.location.href = <?= js(app_url('/Recipient/homepage.php')) ?>;
                }, 3000);
            </script>
        <?php else: ?>
            <?php if (!empty($errors['form'])): ?>
                <p style="color: red; text-align: center;"><?= e($errors['form']) ?></p>
            <?php endif; ?>
            <form method="POST" action="<?= e(app_url('/Enter/register-recipient.php')) ?>">
                <?= csrf_field() ?>
                <div>
                    <label for="name">Name:</label>
                    <input id="name" type="text" name="name" value="<?php echo htmlspecialchars($name); ?>" required>
                    <?php if (!empty($errors['name'])): ?><p><?= e($errors['name']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="email">Email:</label>
                    <input id="email" type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                    <?php if (!empty($errors['email'])): ?><p><?= e($errors['email']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="password">Password:</label>
                    <input id="password" type="password" name="password" required>
                    <?php if (!empty($errors['password'])): ?><p><?= e($errors['password']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="address">Address:</label>
                    <input id="address" type="text" name="address" value="<?php echo htmlspecialchars($address); ?>" required>
                    <?php if (!empty($errors['address'])): ?><p><?= e($errors['address']) ?></p><?php endif; ?>
                    <button type="button" class="view-map-button" onclick="viewOnGoogleMaps()">View on Google Maps</button>
                </div>
                <div>
                    <label for="phone_number">Phone Number:</label>
                    <input id="phone_number" type="tel" name="phone_number" value="<?php echo htmlspecialchars($phoneNumber); ?>" required>
                    <?php if (!empty($errors['phone_number'])): ?><p><?= e($errors['phone_number']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="security_question">Security Question:</label>
                    <select id="security_question" name="security_question" required>
                        <option value="" disabled selected>Select a security question</option>
                        <?php foreach ($securityQuestions as $question): ?>
                            <option value="<?php echo htmlspecialchars($question); ?>" <?php echo ($selectedQuestion === $question) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($question); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['security_question'])): ?><p><?= e($errors['security_question']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="security_answer">Security Answer:</label>
                    <input id="security_answer" type="text" name="security_answer" required>
                    <?php if (!empty($errors['security_answer'])): ?><p><?= e($errors['security_answer']) ?></p><?php endif; ?>
                </div>
                <button type="submit">Register</button>
            </form>
        <?php endif; ?>
    </div>

    <script>
        function viewOnGoogleMaps() {
            const address = document.getElementById("address").value;
            if (address) {
                const encodedAddress = encodeURIComponent(address);
                const googleMapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodedAddress}`;
                window.open(googleMapsUrl, "_blank");
            } else {
                alert("Please enter an address first.");
            }
        }
    </script>
</body>
</html>