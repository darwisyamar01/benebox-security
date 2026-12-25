<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$errors = [];
$recipient = null;
$old = ['name' => '', 'email' => '', 'address' => '', 'phone_number' => ''];

try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, name, email, address, phone_number, password FROM recipient WHERE id = ? LIMIT 1');
    $stmt->execute([$recipient_id]);
    $recipient = $stmt->fetch();
    if (!$recipient) {
        abort(404, 'Recipient profile not found.');
    }

    $old = [
        'name'         => (string) ($recipient['name'] ?? ''),
        'email'        => (string) ($recipient['email'] ?? ''),
        'address'      => (string) ($recipient['address'] ?? ''),
        'phone_number' => (string) ($recipient['phone_number'] ?? ''),
    ];

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $name = post_str('name');
        $email = post_str('email');
        $address = post_str('address');
        $phoneRaw = post_str('phone_number');
        $newPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';

        $old = ['name' => $name, 'email' => $email, 'address' => $address, 'phone_number' => $phoneRaw];

        if ($name === '' || strlen($name) > 100) {
            $errors['name'] = 'Please enter your name (maximum 100 characters).';
        }
        if ($email === '' || !is_valid_email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($address === '' || strlen($address) > 255) {
            $errors['address'] = 'Please enter your address (maximum 255 characters).';
        }
        $phone = normalize_phone($phoneRaw);
        if ($phoneRaw === '' || !valid_phone($phone)) {
            $errors['phone_number'] = 'Please enter a valid phone number.';
        }

        if (!isset($errors['email'])) {
            $stmt = $pdo->prepare('SELECT id FROM recipient WHERE email = ? AND id <> ? LIMIT 1');
            $stmt->execute([$email, $recipient_id]);
            if ($stmt->fetch()) {
                $errors['email'] = 'That email address is already registered.';
            }
        }

        $passwordHash = null;
        if ($newPassword !== '') {
            if ($currentPassword === '') {
                $errors['current_password'] = 'Enter your current password to set a new one.';
            } elseif (!verify_and_rehash_password(
                $pdo,
                'recipient',
                'id',
                $recipient_id,
                'password',
                $currentPassword,
                (string) $recipient['password']
            )) {
                $errors['current_password'] = 'Your current password is incorrect.';
            }
            $policyError = password_policy_error($newPassword);
            if ($policyError !== null) {
                $errors['password'] = $policyError;
            }
            if (!isset($errors['current_password']) && $policyError === null) {
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            }
        }

        if (empty($errors)) {
            if ($passwordHash !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE recipient SET name = ?, email = ?, address = ?, phone_number = ?, password = ? WHERE id = ?'
                );
                $stmt->execute([$name, $email, $address, $phone, $passwordHash, $recipient_id]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE recipient SET name = ?, email = ?, address = ?, phone_number = ? WHERE id = ?'
                );
                $stmt->execute([$name, $email, $address, $phone, $recipient_id]);
            }
            $_SESSION['name'] = $name;
            $_SESSION['user_name'] = $name;
            security_log('recipient_profile_updated', [
                'recipient_id'     => $recipient_id,
                'password_changed' => $passwordHash !== null,
            ]);
            redirect('/Recipient/recipient-profile.php');
        }
    }
} catch (PDOException $e) {
    security_log('recipient_profile_update_error', ['message' => $e->getMessage()]);
    $errors['form'] = 'We could not update your profile right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <!-- Header -->
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <div>
            <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-3xl font-bold text-green-500">Benebox</a>
        </div>
        <div class="flex items-center space-x-4">
            <!-- Profile Button -->
            <a href="<?= e(app_url('/Recipient/recipient-profile.php')) ?>" class="flex items-center bg-yellow-500 text-white font-bold py-2 px-4 rounded-md hover:bg-yellow-600">
                Profile
            </a>
            <!-- Logout Button -->
            <form action="<?= e(app_url('/Recipient/logout.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-red-600">
                    Logout
                </button>
            </form>
        </div>
    </div>

    <!-- Edit Profile Form -->
    <div class="py-12 bg-gray-100">
        <div class="max-w-7xl mx-auto p-6 bg-white shadow-md rounded-md">
            <h2 class="text-2xl font-bold text-center text-green-500 mb-4">Edit Profile</h2>

            <?php if (!empty($errors['form'])): ?>
                <p class="text-red-600 mb-4"><?= e($errors['form']) ?></p>
            <?php endif; ?>

            <form action="<?= e(app_url('/Recipient/edit-recipient-profile.php')) ?>" method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div class="flex flex-col">
                    <label for="name" class="text-sm font-semibold text-gray-700">Name</label>
                    <input type="text" id="name" name="name" class="border rounded-md p-2" value="<?= e($old['name']) ?>" maxlength="100" required>
                    <?php if (!empty($errors['name'])): ?><p class="text-sm text-red-600"><?= e($errors['name']) ?></p><?php endif; ?>
                </div>

                <div class="flex flex-col">
                    <label for="email" class="text-sm font-semibold text-gray-700">Email</label>
                    <input type="email" id="email" name="email" class="border rounded-md p-2" value="<?= e($old['email']) ?>" maxlength="254" required>
                    <?php if (!empty($errors['email'])): ?><p class="text-sm text-red-600"><?= e($errors['email']) ?></p><?php endif; ?>
                </div>

                <div class="flex flex-col">
                    <label for="address" class="text-sm font-semibold text-gray-700">Address</label>
                    <input type="text" id="address" name="address" class="border rounded-md p-2" value="<?= e($old['address']) ?>" maxlength="255" required>
                    <?php if (!empty($errors['address'])): ?><p class="text-sm text-red-600"><?= e($errors['address']) ?></p><?php endif; ?>
                </div>

                <div class="flex flex-col">
                    <label for="phone_number" class="text-sm font-semibold text-gray-700">Phone Number</label>
                    <input type="text" id="phone_number" name="phone_number" class="border rounded-md p-2" value="<?= e($old['phone_number']) ?>" maxlength="20" required>
                    <?php if (!empty($errors['phone_number'])): ?><p class="text-sm text-red-600"><?= e($errors['phone_number']) ?></p><?php endif; ?>
                </div>

                <div class="flex flex-col">
                    <label for="current_password" class="text-sm font-semibold text-gray-700">Current Password</label>
                    <input type="password" id="current_password" name="current_password" class="border rounded-md p-2" placeholder="Required only if changing password" autocomplete="current-password">
                    <?php if (!empty($errors['current_password'])): ?><p class="text-sm text-red-600"><?= e($errors['current_password']) ?></p><?php endif; ?>
                </div>

                <div class="flex flex-col">
                    <label for="password" class="text-sm font-semibold text-gray-700">New Password</label>
                    <input type="password" id="password" name="password" class="border rounded-md p-2" placeholder="Enter new password (leave empty if not changing)" autocomplete="new-password">
                    <?php if (!empty($errors['password'])): ?><p class="text-sm text-red-600"><?= e($errors['password']) ?></p><?php endif; ?>
                </div>

                <button type="submit" class="w-full bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600">Update Profile</button>
            </form>
        </div>
    </div>

</body>
</html>
