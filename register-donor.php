<?php
require_once __DIR__ . '/../security.php';

$errors = [];
$name = $email = $location = $donation_type = $phone = $availability = $security_answer = '';
$security_question = '';
$welcomeMessage = '';

// Predefined security questions (whitelist checked on the server).
$security_questions = [
    "What is your mother's maiden name?",
    "What was the name of your first pet?",
    "What is the name of the town where you were born?",
    "What is your favorite book?",
    "What is the name of your elementary school?",
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = post_str('name');
    $email = post_str('email');
    $passwordInput = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $security_question = post_str('security_question');
    $security_answer = post_str('security_answer');
    $location = post_str('location');
    $donation_type = post_str('donation_type');
    $phone = post_str('phone');
    $availability = post_str('availability');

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
        if (!in_array($security_question, $security_questions, true)) {
            $errors['security_question'] = 'Please choose one of the listed security questions.';
        }
        if ($security_answer === '' || strlen($security_answer) < 2 || strlen($security_answer) > 255) {
            $errors['security_answer'] = 'Security answer is required (2-255 characters).';
        }
        if ($location === '' || strlen($location) > 255) {
            $errors['location'] = 'Location is required (maximum 255 characters).';
        }
        if (!in_array($donation_type, ['clothing', 'food', 'others'], true)) {
            $errors['donation_type'] = 'Please choose a valid donation type.';
        }
        $phoneNormalized = normalize_phone($phone);
        if ($phone === '' || !valid_phone($phoneNormalized)) {
            $errors['phone'] = 'Please enter a valid phone number (7-15 digits).';
        }
        if ($availability === '' || strlen($availability) > 1000) {
            $errors['availability'] = 'Availability is required (maximum 1000 characters).';
        }
        if (!has_upload('image')) {
            $errors['image'] = 'Please choose a profile image.';
        } else {
            $uploadCode = (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadCode !== UPLOAD_ERR_OK) {
                $errors['image'] = upload_error_message($uploadCode);
            }
        }

        if (empty($errors)) {
            $uploadedFileName = null;
            try {
                $pdo = db();

                // Uniqueness checks. If either value is taken, show a generic
                // message so the form cannot be used to enumerate accounts.
                $check = $pdo->prepare('SELECT donor_id FROM donor WHERE email = ? LIMIT 1');
                $check->execute([$email]);
                $emailTaken = (bool) $check->fetch();

                $check = $pdo->prepare('SELECT donor_id FROM donor WHERE phone = ? LIMIT 1');
                $check->execute([$phone]);
                $phoneTaken = (bool) $check->fetch();

                if ($emailTaken || $phoneTaken) {
                    security_log('registration_duplicate', ['role' => 'donor', 'email_taken' => $emailTaken, 'phone_taken' => $phoneTaken]);
                    $errors['form'] = 'Registration could not be completed. Please check your details, or log in if you already have an account.';
                } else {
                    $uploadedFileName = store_image_upload('image', __DIR__ . '/uploads');
                    $imagePath = 'uploads/' . $uploadedFileName;

                    $stmt = $pdo->prepare(
                        'INSERT INTO donor (name, email, password, security_question, security_answer, location, donation_type, phone, availability, image)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $name,
                        $email,
                        password_hash($passwordInput, PASSWORD_DEFAULT),
                        $security_question,
                        hash_secret_answer($security_answer),
                        $location,
                        $donation_type,
                        $phone,
                        $availability,
                        $imagePath,
                    ]);

                    $donorId = (int) $pdo->lastInsertId();
                    login_user([
                        'user_id'   => $donorId,
                        'donor_id'  => $donorId,
                        'user_name' => $name,
                        'name'      => $name,
                        'user_role' => 'donor',
                    ]);
                    security_log('registration_success', ['role' => 'donor', 'user_id' => $donorId]);

                    $welcomeMessage = "Thank you for choosing to use our system, {$name}! We are happy to work with you.";
                }
            } catch (UploadException $e) {
                if ($uploadedFileName !== null) {
                    @unlink(__DIR__ . '/uploads/' . $uploadedFileName);
                }
                $errors['image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($uploadedFileName !== null) {
                    @unlink(__DIR__ . '/uploads/' . $uploadedFileName);
                }
                security_log('registration_db_error', ['role' => 'donor', 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not create your account right now. Please try again later.';
            } catch (RuntimeException $e) {
                if ($uploadedFileName !== null) {
                    @unlink(__DIR__ . '/uploads/' . $uploadedFileName);
                }
                security_log('registration_error', ['role' => 'donor', 'message' => $e->getMessage()]);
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
    <title>Register as a Donor</title>
    <style>
      /* General Body Styling */
body {
    font-family: Arial, sans-serif;
    background-color: #e0f7ff; /* Light blue background */
    margin: 0;
    padding: 0;
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
}

/* Container for the form */
.container {
    background-color: #ffffff;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
    width: 90%; /* Adjusted width */
    max-width: 500px; /* Smaller max-width */
}

/* Form Heading */
h1 {
    text-align: center;
    color: #1e3a8a; /* Navy Blue */
    margin-bottom: 15px; /* Reduced margin */
    font-size: 24px; /* Smaller font size */
}

/* Form Fields */
form div {
    margin-bottom: 10px; /* Reduced margin */
}

label {
    font-size: 14px;
    color: #333;
    margin-bottom: 5px;
    display: block;
}

input[type="text"],
input[type="email"],
input[type="password"],
input[type="tel"],
select,
textarea {
    width: 100%;
    padding: 8px; /* Reduced padding */
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
}

input[type="text"]:focus,
input[type="email"]:focus,
input[type="password"]:focus,
input[type="tel"]:focus,
select:focus,
textarea:focus {
    border-color: #10b981; /* Green */
    outline: none;
}

/* Error Messages */
p {
    font-size: 12px;
    color: red;
    margin: 0;
}

/* Submit Button */
button {
    background-color: #1e3a8a; /* Navy Blue */
    color: white;
    padding: 10px 15px; /* Reduced padding */
    border: none;
    border-radius: 6px;
    width: 100%;
    font-size: 14px; /* Smaller font size */
    font-weight: bold;
    cursor: pointer;
    transition: background-color 0.3s ease;
}

button:hover {
    background-color: #2563eb; /* Lighter Blue */
}

/* Success/Error Messages */
.success-message {
    color: green;
    text-align: center;
}

.error-message {
    color: red;
    text-align: center;
}

.note {
    color: #475569;
    font-size: 0.875rem;
    text-align: center;
    margin-top: 10px;
}

/* Welcome Message Animation */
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

/* View on Google Maps Button */
.view-map-button {
    background-color: #1e3a8a;
    color: white;
    padding: 6px 10px; /* Reduced padding */
    border: none;
    border-radius: 4px;
    font-size: 12px; /* Smaller font size */
    cursor: pointer;
    margin-top: 8px; /* Reduced margin */
}
.view-map-button:hover {
    background-color: #2563eb;
}

/* Multi-step form styling */
.form-section {
    display: none;
}
.form-section.active {
    display: block;
}
.form-navigation {
    display: flex;
    justify-content: space-between;
    margin-top: 15px; /* Reduced margin */
}
    </style>
</head>
<body>

    <div class="container">
        <h1>Register as a Donor</h1>

        <?php if (!empty($welcomeMessage)): ?>
            <div class="welcome-message">
                <?= e($welcomeMessage) ?>
            </div>
            <p class="note">
                <a href="<?= e(app_url('/Donor/profile.php')) ?>">Continue to your profile</a>
            </p>
            <script>
                // Redirect to the donor profile after 3 seconds.
                setTimeout(function() {
                    window.location.href = <?= js(app_url('/Donor/profile.php')) ?>;
                }, 3000);
            </script>
        <?php else: ?>
            <?php if (!empty($errors['form'])): ?>
                <p class="error-message"><?= e($errors['form']) ?></p>
            <?php endif; ?>
            <form method="POST" action="<?= e(app_url('/Enter/register-donor.php')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <!-- Section 1 -->
                <div class="form-section active" id="section1">
                    <!-- Left Column -->
                    <div class="form-column">
                        <!-- Name -->
                        <div>
                            <label for="name">Full Name</label>
                            <input id="name" type="text" name="name" value="<?php echo htmlspecialchars($name ?? ''); ?>" required>
                            <?php if (!empty($errors['name'])): ?>
                                <p><?php echo htmlspecialchars($errors['name']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Email -->
                        <div>
                            <label for="email">Email Address</label>
                            <input id="email" type="email" name="email" value="<?php echo htmlspecialchars($email ?? ''); ?>" required>
                            <?php if (!empty($errors['email'])): ?>
                                <p><?php echo htmlspecialchars($errors['email']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="password">Password</label>
                            <input id="password" type="password" name="password" required>
                            <?php if (!empty($errors['password'])): ?>
                                <p><?php echo htmlspecialchars($errors['password']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Security Question -->
                        <div>
                            <label for="security_question">Security Question</label>
                            <select id="security_question" name="security_question" required>
                                <option value="" disabled selected>Select a security question</option>
                                <?php foreach ($security_questions as $question): ?>
                                    <option value="<?php echo htmlspecialchars($question); ?>" <?php echo ($security_question == $question ? 'selected' : ''); ?>>
                                        <?php echo htmlspecialchars($question); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['security_question'])): ?>
                                <p><?php echo htmlspecialchars($errors['security_question']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Security Answer -->
                        <div>
                            <label for="security_answer">Security Answer</label>
                            <input id="security_answer" type="text" name="security_answer" value="<?php echo htmlspecialchars($security_answer ?? ''); ?>" required>
                            <?php if (!empty($errors['security_answer'])): ?>
                                <p><?php echo htmlspecialchars($errors['security_answer']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Navigation Buttons -->
                    <div class="form-navigation">
                        <button type="button" onclick="nextSection()">Next</button>
                    </div>
                </div>

                <!-- Section 2 -->
                <div class="form-section" id="section2">
                    <!-- Right Column -->
                    <div class="form-column">
                        <!-- Location -->
                        <div>
                            <label for="location">Location</label>
                            <input id="location" type="text" name="location" value="<?php echo htmlspecialchars($location ?? ''); ?>" required>
                            <?php if (!empty($errors['location'])): ?>
                                <p><?php echo htmlspecialchars($errors['location']); ?></p>
                            <?php endif; ?>
                            <button type="button" class="view-map-button" onclick="viewOnGoogleMaps()">View on Google Maps</button>
                        </div>

                        <!-- Donation Type -->
                        <div>
                            <label for="donation_type">Preferred Donation Type</label>
                            <select id="donation_type" name="donation_type" required>
                                <option value="" disabled selected>Select donation type</option>
                                <option value="clothing" <?php echo ($donation_type == 'clothing' ? 'selected' : ''); ?>>Clothing</option>
                                <option value="food" <?php echo ($donation_type == 'food' ? 'selected' : ''); ?>>Food</option>
                                <option value="others" <?php echo ($donation_type == 'others' ? 'selected' : ''); ?>>Others</option>
                            </select>
                            <?php if (!empty($errors['donation_type'])): ?>
                                <p><?php echo htmlspecialchars($errors['donation_type']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Phone -->
                        <div>
                            <label for="phone">Phone Number</label>
                            <input id="phone" type="tel" name="phone" value="<?php echo htmlspecialchars($phone ?? ''); ?>" required>
                            <?php if (!empty($errors['phone'])): ?>
                                <p><?php echo htmlspecialchars($errors['phone']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Availability -->
                        <div>
                            <label for="availability">Availability</label>
                            <textarea id="availability" name="availability" required><?php echo htmlspecialchars($availability ?? ''); ?></textarea>
                            <?php if (!empty($errors['availability'])): ?>
                                <p><?php echo htmlspecialchars($errors['availability']); ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Image Upload -->
                        <div>
                            <label for="image">Profile Image</label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required>
                            <?php if (!empty($errors['image'])): ?>
                                <p><?php echo htmlspecialchars($errors['image']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Navigation Buttons -->
                    <div class="form-navigation">
                        <button type="button" onclick="prevSection()">Previous</button>
                        <button type="submit">Register as Donor</button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        function viewOnGoogleMaps() {
            const location = document.getElementById("location").value;
            if (location) {
                const encodedLocation = encodeURIComponent(location);
                const googleMapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodedLocation}`;
                window.open(googleMapsUrl, "_blank");
            } else {
                alert("Please enter a location first.");
            }
        }

        function nextSection() {
            document.getElementById('section1').classList.remove('active');
            document.getElementById('section2').classList.add('active');
        }

        function prevSection() {
            document.getElementById('section2').classList.remove('active');
            document.getElementById('section1').classList.add('active');
        }
    </script>
</body>
</html>