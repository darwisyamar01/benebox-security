<?php
require_once __DIR__ . '/../security.php';

$errors = [];
$email = '';

if (current_role() === 'recipient' && !empty($_SESSION['recipient_id'])) {
    redirect('/Recipient/homepage.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $email = post_str('email');
    $passwordInput = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if (!csrf_verify()) {
        $errors['form'] = 'Your session expired or the request was invalid. Please reload the page and try again.';
    } else {
        if ($email === '') {
            $errors['email'] = 'Email is required.';
        } elseif (!is_valid_email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($passwordInput === '') {
            $errors['password'] = 'Password is required.';
        }

        if (empty($errors)) {
            $ipKey = 'login:ip:' . client_ip();
            $accountKey = 'login:recipient:' . strtolower($email);

            if (!throttle_hit($ipKey, 20, 900) || !throttle_hit($accountKey, 5, 900)) {
                http_response_code(429);
                $errors['login'] = 'Too many failed login attempts. Please wait a few minutes and try again.';
            } else {
                try {
                    $pdo = db();
                    $stmt = $pdo->prepare('SELECT id, name, email, password FROM recipient WHERE email = ? LIMIT 1');
                    $stmt->execute([$email]);
                    $user = $stmt->fetch();

                    $passwordOk = $user && verify_and_rehash_password(
                        $pdo,
                        'recipient',
                        'id',
                        $user['id'],
                        'password',
                        $passwordInput,
                        (string) $user['password']
                    );

                    if ($passwordOk) {
                        throttle_clear($ipKey);
                        throttle_clear($accountKey);
                        login_user([
                            'user_id'      => (int) $user['id'],
                            'recipient_id' => (int) $user['id'],
                            'user_name'    => (string) $user['name'],
                            'name'         => (string) $user['name'],
                            'user_role'    => 'recipient',
                        ]);
                        security_log('login_success', ['role' => 'recipient', 'user_id' => (int) $user['id']]);
                        redirect('/Recipient/homepage.php');
                    }

                    $errors['login'] = 'Incorrect email or password.';
                } catch (PDOException $e) {
                    security_log('login_db_error', ['role' => 'recipient', 'message' => $e->getMessage()]);
                    $errors['login'] = 'We could not process your login right now. Please try again later.';
                }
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
    <title>Login as Recipient</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #e0f7fa; /* Light cyan background */
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .container {
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
            width: 380px;
            padding: 30px;
            box-sizing: border-box;
            text-align: center;
            border: 2px solid #80deea; /* Light cyan border */
        }
        h2 {
            color: #00796b; /* Teal color */
            margin-bottom: 20px;
            font-size: 32px;
        }
        .intro {
            margin-bottom: 15px;
            font-size: 16px;
            color: #00796b;
            line-height: 1.6;
        }
        .highlight {
            color: #388e3c; /* Dark green */
            font-weight: bold;
        }
        label {
            font-size: 14px;
            color: #00796b;
            display: block;
            text-align: left;
            margin: 8px 0;
        }
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #80deea;
            border-radius: 6px;
            font-size: 14px;
            color: #00796b;
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #388e3c; /* Dark green */
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        button:hover {
            background-color: #2c6b32; /* Even darker green on hover */
        }
        .error-message {
            color: #d32f2f; /* Red */
            font-size: 12px;
            margin-bottom: 10px;
        }
        .button-group {
            margin-top: 20px;
        }
        .back-link {
            font-size: 14px;
            color: #00796b;
            text-decoration: none;
        }
        .back-link:hover {
            text-decoration: underline;
        }
        .forgot-password {
            display: block;
            margin-top: 10px;
            font-size: 14px;
            color: #00796b;
            text-decoration: none;
        }
        .forgot-password:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <div class="container">
        <h2>Login as Recipient</h2>
        <?php if (($_GET['reset'] ?? '') === '1'): ?>
            <p class="error-message" style="color:#2e7d32;">Your password has been reset. You can log in now.</p>
        <?php endif; ?>
        <p class="intro">
            Welcome back to <span class="highlight">BeneBox</span>! Log in to continue your journey of giving and receiving.
        </p>

        <form method="POST" action="">
            <?= csrf_field() ?>
            <?php if (!empty($errors['form'])): ?>
                <p class="error-message"><?= e($errors['form']) ?></p>
            <?php endif; ?>
            <div>
                <label for="email">Email:</label>
                <input id="email" type="email" name="email" value="<?php echo htmlspecialchars($email ?? ''); ?>" required>
                <?php if (!empty($errors['email'])): ?>
                    <p class="error-message"><?php echo htmlspecialchars($errors['email']); ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="password">Password:</label>
                <input id="password" type="password" name="password" required>
                <?php if (!empty($errors['password'])): ?>
                    <p class="error-message"><?php echo htmlspecialchars($errors['password']); ?></p>
                <?php endif; ?>
            </div>

            <button type="submit">Login</button>

            <?php
            if (!empty($errors['login'])) {
                echo '<p class="error-message">' . htmlspecialchars($errors['login']) . '</p>';
            }
            ?>

            <div class="button-group">
                <p><a href="welcome.php" class="back-link">Go back to Welcome Page</a></p>
                <a href="forgot-password-recipient.php" class="forgot-password">Forgot Password?</a>
            </div>
        </form>
    </div>

</body>
</html>