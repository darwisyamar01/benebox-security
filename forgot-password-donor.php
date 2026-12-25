<?php
require_once __DIR__ . '/../security.php';

/*
 * Password reset for donors.
 *
 * The whole reset flow lives in $_SESSION['password_reset']; the browser only
 * submits the action name and the field for the current step. Earlier
 * versions trusted hidden "step" and "email" fields, so anyone could post
 * step=3&email=victim&new_password=... and take over any account without
 * knowing the security answer.
 */

$errors = [];
$email = '';
$securityQuestion = '';
$reset = $_SESSION['password_reset'] ?? null;

// Pending resets expire after 10 minutes.
if (!is_array($reset)
    || ($reset['role'] ?? '') !== 'donor'
    || (time() - (int) ($reset['started_at'] ?? 0)) > 600
) {
    unset($_SESSION['password_reset']);
    $reset = null;
}

$step = 1;
if ($reset !== null) {
    $step = !empty($reset['verified']) ? 3 : 2;
    $email = (string) ($reset['email'] ?? '');
    $securityQuestion = (string) ($reset['question'] ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post_str('action');

    if (!csrf_verify()) {
        $errors['form'] = 'Your session expired or the request was invalid. Please reload the page and try again.';
        // Keep showing the correct step for the current server-side state.
    } elseif ($action === 'identify') {
        $email = post_str('email');
        if ($email === '') {
            $errors['email'] = 'Email is required.';
        } elseif (!is_valid_email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (!throttle_hit('reset:identify:ip:' . client_ip(), 10, 900)) {
            http_response_code(429);
            $errors['email'] = 'Too many attempts. Please wait a few minutes and try again.';
        } else {
            try {
                $pdo = db();
                $stmt = $pdo->prepare('SELECT donor_id, email, security_question FROM donor WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $donor = $stmt->fetch();

                // For unknown addresses a decoy question is shown so that the
                // form cannot be used to enumerate registered email addresses.
                $question = $donor
                    ? (string) $donor['security_question']
                    : "What was the name of your first pet?";

                unset($_SESSION['password_reset']);
                $_SESSION['password_reset'] = [
                    'role'       => 'donor',
                    'user_id'    => $donor ? (int) $donor['donor_id'] : 0,
                    'email'      => $email,
                    'question'   => $question,
                    'verified'   => false,
                    'started_at' => time(),
                ];
                session_regenerate_id(true);

                $reset = $_SESSION['password_reset'];
                $securityQuestion = $question;
                $step = 2;
            } catch (PDOException $e) {
                security_log('password_reset_identify_error', ['message' => $e->getMessage()]);
                $errors['form'] = 'We could not process your request right now. Please try again later.';
            }
        }
    } elseif ($action === 'answer') {
        if ($reset === null || !empty($reset['verified'])) {
            unset($_SESSION['password_reset']);
            $reset = null;
            $step = 1;
            $errors['form'] = 'Your reset session has expired. Please start again.';
        } elseif (!throttle_hit('reset:answer:ip:' . client_ip(), 8, 900)) {
            http_response_code(429);
            $errors['security_answer'] = 'Too many attempts. Please wait a few minutes and try again.';
        } else {
            $answer = isset($_POST['security_answer']) && is_string($_POST['security_answer'])
                ? trim($_POST['security_answer'])
                : '';

            if ($answer === '') {
                $errors['security_answer'] = 'Security answer is required.';
            } else {
                $verified = false;
                try {
                    if ((int) $reset['user_id'] > 0) {
                        $pdo = db();
                        $stmt = $pdo->prepare('SELECT donor_id, security_answer FROM donor WHERE donor_id = ? AND email = ? LIMIT 1');
                        $stmt->execute([(int) $reset['user_id'], (string) $reset['email']]);
                        $row = $stmt->fetch();
                        if ($row && verify_secret_answer($answer, (string) $row['security_answer'])) {
                            $verified = true;
                            rehash_secret_answer_if_needed(
                                $pdo,
                                'donor',
                                'donor_id',
                                $row['donor_id'],
                                'security_answer',
                                $answer,
                                (string) $row['security_answer']
                            );
                        }
                    }
                } catch (PDOException $e) {
                    security_log('password_reset_answer_error', ['message' => $e->getMessage()]);
                    $errors['form'] = 'We could not verify your answer right now. Please try again later.';
                }

                if ($verified) {
                    $reset['verified'] = true;
                    $reset['verified_at'] = time();
                    $_SESSION['password_reset'] = $reset;
                    // Rotate the CSRF token when moving to the password step.
                    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
                    $step = 3;
                } elseif (empty($errors)) {
                    $errors['security_answer'] = 'Incorrect security answer.';
                }
            }
        }
    } elseif ($action === 'reset') {
        if ($reset === null
            || empty($reset['verified'])
            || (int) $reset['user_id'] <= 0
            || (time() - (int) ($reset['verified_at'] ?? 0)) > 600
        ) {
            unset($_SESSION['password_reset']);
            $reset = null;
            $step = 1;
            $errors['form'] = 'Your reset session has expired. Please start again.';
        } else {
            $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
            $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

            if ($newPassword === '') {
                $errors['new_password'] = 'New password is required.';
            } elseif (($policyError = password_policy_error($newPassword)) !== null) {
                $errors['new_password'] = $policyError;
            }
            if ($confirmPassword === '') {
                $errors['confirm_password'] = 'Confirm password is required.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors['confirm_password'] = 'Passwords do not match.';
            }

            if (empty($errors)) {
                try {
                    $pdo = db();
                    $stmt = $pdo->prepare('SELECT password FROM donor WHERE donor_id = ? AND email = ? LIMIT 1');
                    $stmt->execute([(int) $reset['user_id'], (string) $reset['email']]);
                    $current = $stmt->fetch();
                    if (!$current) {
                        unset($_SESSION['password_reset']);
                        $errors['form'] = 'Your reset session is no longer valid. Please start again.';
                        $step = 1;
                    } else {
                        $currentHash = (string) $current['password'];
                        $sameAsCurrent = is_password_hash($currentHash)
                            ? password_verify($newPassword, $currentHash)
                            : hash_equals($currentHash, $newPassword);

                        if ($sameAsCurrent) {
                            $errors['new_password'] = 'New password cannot be the same as the current password.';
                        } else {
                            $upd = $pdo->prepare('UPDATE donor SET password = ? WHERE donor_id = ? AND email = ?');
                            $upd->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $reset['user_id'], (string) $reset['email']]);

                            unset($_SESSION['password_reset']);
                            session_regenerate_id(true);
                            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
                            security_log('password_reset_success', ['role' => 'donor', 'user_id' => (int) $reset['user_id']]);
                            redirect('/Enter/login-donor.php?reset=1');
                        }
                    }
                } catch (PDOException $e) {
                    security_log('password_reset_update_error', ['message' => $e->getMessage()]);
                    $errors['form'] = 'We could not reset your password right now. Please try again later.';
                }
            }
        }
    } else {
        $errors['form'] = 'Invalid request. Please start again.';
    }
}

// Recompute the visible step from server-side state after handling the POST.
if ($reset === null) {
    $step = 1;
    $securityQuestion = '';
} elseif (!empty($reset['verified'])) {
    $step = 3;
    $email = (string) $reset['email'];
    $securityQuestion = (string) $reset['question'];
} else {
    $step = 2;
    $email = (string) $reset['email'];
    $securityQuestion = (string) $reset['question'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Donor</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #e0f7ff;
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
            width: 400px;
            padding: 30px;
            box-sizing: border-box;
            text-align: center;
            border: 2px solid #a0d1ff;
        }
        h2 {
            color: #1e3a8a;
            margin-bottom: 20px;
        }
        label {
            font-size: 14px;
            color: #1e3a8a;
            display: block;
            text-align: left;
            margin: 8px 0;
        }
        input[type="email"],
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #a0d1ff;
            border-radius: 6px;
            font-size: 14px;
            color: #1e3a8a;
            box-sizing: border-box;
        }
        input:disabled {
            background-color: #f0f0f0;
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #1e3a8a;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        button:hover {
            background-color: #2563eb;
        }
        .error-message {
            color: #d32f2f;
            font-size: 12px;
            margin-bottom: 10px;
        }
        .hint {
            font-size: 12px;
            color: #475569;
            margin-bottom: 12px;
        }
        .back-link {
            display: inline-block;
            margin-top: 15px;
            font-size: 13px;
            color: #1e3a8a;
            text-decoration: none;
        }
    </style>
</head>
<body>

    <div class="container">
        <h2>Reset Password - Donor</h2>

        <?php if (!empty($errors['form'])): ?>
            <p class="error-message"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $step === 1 ? 'identify' : ($step === 2 ? 'answer' : 'reset') ?>">

            <?php if ($step === 1): ?>
                <div>
                    <label for="email">Email:</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" required>
                    <?php if (!empty($errors['email'])): ?>
                        <p class="error-message"><?= e($errors['email']) ?></p>
                    <?php endif; ?>
                </div>
            <?php elseif ($step === 2): ?>
                <p class="hint">
                    If an account exists for <?= e($email) ?>, answer its security question below.
                </p>
                <div>
                    <label for="security_question">Security Question:</label>
                    <input type="text" id="security_question" name="security_question" value="<?= e($securityQuestion) ?>" disabled>
                </div>
                <div>
                    <label for="security_answer">Security Answer:</label>
                    <input type="text" id="security_answer" name="security_answer" autocomplete="off" required>
                    <?php if (!empty($errors['security_answer'])): ?>
                        <p class="error-message"><?= e($errors['security_answer']) ?></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div>
                    <label for="new_password">New Password:</label>
                    <input type="password" id="new_password" name="new_password" autocomplete="new-password" required>
                    <?php if (!empty($errors['new_password'])): ?>
                        <p class="error-message"><?= e($errors['new_password']) ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <label for="confirm_password">Confirm Password:</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                    <?php if (!empty($errors['confirm_password'])): ?>
                        <p class="error-message"><?= e($errors['confirm_password']) ?></p>
                    <?php endif; ?>
                </div>
                <p class="hint">At least 8 characters, including a letter and a number.</p>
            <?php endif; ?>

            <button type="submit">
                <?= $step === 3 ? 'Reset Password' : 'Next' ?>
            </button>
        </form>

        <a class="back-link" href="<?= e(app_url('/Enter/login-donor.php')) ?>">Back to donor login</a>
    </div>

</body>
</html>
