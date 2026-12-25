<?php
require_once __DIR__ . '/../security.php';

$errors = [];
$email = '';

if (current_role() === 'admin' && !empty($_SESSION['admin_id'])) {
    redirect('/Admin/admin.php');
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
            $accountKey = 'login:admin:' . strtolower($email);

            // Admins get a slightly tighter per-account limit.
            if (!throttle_hit($ipKey, 20, 900) || !throttle_hit($accountKey, 5, 900)) {
                http_response_code(429);
                $errors['login'] = 'Too many failed login attempts. Please wait a few minutes and try again.';
            } else {
                try {
                    $pdo = db();
                    $stmt = $pdo->prepare('SELECT admin_id, admin_name, admin_email, admin_password FROM admin WHERE admin_email = ? LIMIT 1');
                    $stmt->execute([$email]);
                    $admin = $stmt->fetch();

                    $passwordOk = $admin && verify_and_rehash_password(
                        $pdo,
                        'admin',
                        'admin_id',
                        $admin['admin_id'],
                        'admin_password',
                        $passwordInput,
                        (string) $admin['admin_password']
                    );

                    if ($passwordOk) {
                        throttle_clear($ipKey);
                        throttle_clear($accountKey);
                        login_user([
                            'user_id'    => (int) $admin['admin_id'],
                            'admin_id'   => (int) $admin['admin_id'],
                            'admin_name' => (string) $admin['admin_name'],
                            'user_name'  => (string) $admin['admin_name'],
                            'user_role'  => 'admin',
                        ]);
                        security_log('login_success', ['role' => 'admin', 'user_id' => (int) $admin['admin_id']]);
                        redirect('/Admin/admin.php');
                    }

                    $errors['login'] = 'Incorrect email or password.';
                } catch (PDOException $e) {
                    security_log('login_db_error', ['role' => 'admin', 'message' => $e->getMessage()]);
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
    <title>Admin Login</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #faf8f0; /* Light gold background */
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
            border: 2px solid #ffd700; /* Gold border */
        }
        h2 {
            color: #ffa500; /* Orange-gold color */
            margin-bottom: 20px;
            font-size: 32px;
        }
        .intro {
            margin-bottom: 15px;
            font-size: 16px;
            color: #ffa500; /* Orange-gold color */
            line-height: 1.6;
        }
        .highlight {
            color: #ff8c00; /* Darker gold */
            font-weight: bold;
        }
        label {
            font-size: 14px;
            color: #ffa500; /* Orange-gold color */
            display: block;
            text-align: left;
            margin: 8px 0;
        }
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #ffd700; /* Gold border */
            border-radius: 6px;
            font-size: 14px;
            color: #ffa500; /* Orange-gold color */
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #ffa500; /* Orange-gold */
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        button:hover {
            background-color: #ff8c00; /* Darker gold on hover */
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
            color: #ffa500; /* Orange-gold color */
            text-decoration: none;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <div class="container">
        <h2>Admin Login</h2>
        <p class="intro">
            Welcome to <span class="highlight">BeneBox Admin Panel</span>! Log in to manage the system.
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
            </div>
        </form>
    </div>

</body>
</html>