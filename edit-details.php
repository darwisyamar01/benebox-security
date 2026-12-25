<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$errors = [];
$form = [
    'name' => '',
    'email' => '',
    'location' => '',
    'donation_type' => 'clothing',
    'phone' => '',
    'availability' => '',
];
$donor = null;
$oldImage = '';

try {
    $pdo = db();

    // Fetch donor data
    $stmt = $pdo->prepare('SELECT * FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donor = $stmt->fetch();

    if (!$donor) {
        abort(404, 'Donor not found.');
    }

    foreach ($form as $key => $default) {
        if (array_key_exists($key, $donor)) {
            $form[$key] = (string) ($donor[$key] ?? '');
        }
    }
    $oldImage = (string) ($donor['image'] ?? '');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        if (isset($_POST['delete'])) {
            // Delete the donor account together with the donor's items
            $deleted = false;
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('DELETE FROM items WHERE donor_id = ?');
                $stmt->execute([$donor_id]);
                $stmt = $pdo->prepare('DELETE FROM donor WHERE donor_id = ?');
                $stmt->execute([$donor_id]);
                $pdo->commit();
                $deleted = true;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                security_log('donor_account_delete_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not delete your account right now. Please try again later.';
            }

            if ($deleted) {
                // Remove the profile picture (best effort, inside Donor/uploads only)
                if ($oldImage !== '') {
                    $oldBase = basename(str_replace('\\', '/', $oldImage));
                    if ($oldBase !== '' && $oldBase !== '.' && $oldBase !== '..') {
                        @unlink(__DIR__ . '/uploads/' . $oldBase);
                    }
                }
                security_log('donor_account_deleted', ['donor_id' => $donor_id]);
                logout_user();
                redirect('/Enter/login-donor.php');
            }
        } else {
            // Update donor details
            $form['name'] = post_str('name');
            $form['email'] = post_str('email');
            $form['location'] = post_str('location');
            $form['donation_type'] = post_str('donation_type');
            $form['phone'] = post_str('phone');
            $form['availability'] = post_str('availability');

            if ($form['name'] === '' || strlen($form['name']) > 100) {
                $errors['name'] = 'Please enter your name (maximum 100 characters).';
            }
            if ($form['email'] === '' || !is_valid_email($form['email'])) {
                $errors['email'] = 'Please enter a valid email address.';
            }
            if ($form['location'] === '' || strlen($form['location']) > 255) {
                $errors['location'] = 'Please enter your location (maximum 255 characters).';
            }
            if (!in_array($form['donation_type'], ['clothing', 'food', 'money', 'others'], true)) {
                $errors['donation_type'] = 'Please choose a valid donation type.';
            }
            $phoneNormalized = normalize_phone($form['phone']);
            if ($form['phone'] === '' || !valid_phone($phoneNormalized)) {
                $errors['phone'] = 'Please enter a valid phone number (7-15 digits, may start with +).';
            }
            if ($form['availability'] === '' || strlen($form['availability']) > 1000) {
                $errors['availability'] = 'Please describe your availability (maximum 1000 characters).';
            }

            // Email uniqueness check (excluding the current donor)
            if (!isset($errors['email'])) {
                $stmt = $pdo->prepare('SELECT donor_id FROM donor WHERE email = ? AND donor_id != ? LIMIT 1');
                $stmt->execute([$form['email'], $donor_id]);
                if ($stmt->fetch()) {
                    security_log('donor_email_update_duplicate', ['donor_id' => $donor_id]);
                    $errors['email'] = 'This email address is not available. Please use a different one.';
                }
            }

            if (!$errors) {
                $newImageFile = null;
                $imagePath = $oldImage;
                try {
                    if (has_upload('profile_picture')) {
                        $newImageFile = store_image_upload('profile_picture', __DIR__ . '/uploads');
                        $imagePath = 'uploads/' . $newImageFile;
                    }

                    $stmt = $pdo->prepare(
                        'UPDATE donor
                         SET name = ?, email = ?, location = ?, donation_type = ?, phone = ?, availability = ?, image = ?
                         WHERE donor_id = ?'
                    );
                    $stmt->execute([
                        $form['name'],
                        $form['email'],
                        $form['location'],
                        $form['donation_type'],
                        $phoneNormalized,
                        $form['availability'],
                        $imagePath,
                        $donor_id,
                    ]);

                    // Replace the previous profile picture only after the DB update succeeded
                    if ($newImageFile !== null && $oldImage !== '') {
                        $oldBase = basename(str_replace('\\', '/', $oldImage));
                        if ($oldBase !== '' && $oldBase !== '.' && $oldBase !== '..' && $oldBase !== $newImageFile) {
                            @unlink(__DIR__ . '/uploads/' . $oldBase);
                        }
                    }

                    redirect('/Donor/profile.php');
                } catch (UploadException $e) {
                    if ($newImageFile !== null) {
                        @unlink(__DIR__ . '/uploads/' . $newImageFile);
                    }
                    $errors['profile_picture'] = $e->getMessage();
                } catch (PDOException $e) {
                    if ($newImageFile !== null) {
                        @unlink(__DIR__ . '/uploads/' . $newImageFile);
                    }
                    security_log('donor_profile_update_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
                    $errors['form'] = 'We could not update your details right now. Please try again later.';
                }
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_edit_details_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load your details right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_edit_details_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load your details right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Details</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <style>
        .profile-picture {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #fff;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="max-w-4xl mx-auto p-6 bg-white shadow-md rounded-md mt-10">
        <h1 class="text-2xl font-bold text-gray-800 mb-6">Edit Your Details</h1>

        <form action="<?= e(app_url('/Donor/edit-details.php')) ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <?php if (!empty($errors['form'])): ?>
                <p class="mb-4 text-red-600"><?= e($errors['form']) ?></p>
            <?php endif; ?>

            <!-- Profile Picture Section -->
            <div class="mb-6 text-center">
                <label for="profile_picture" class="block text-gray-700 font-bold mb-2">Profile Picture:</label>
                <div class="relative inline-block">
                    <img src="<?= e(image_url('Donor/uploads', $oldImage)) ?>" alt="Profile Picture" class="profile-picture">
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png,image/gif,image/webp" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                </div>
                <?php if (!empty($errors['profile_picture'])): ?>
                    <p class="text-red-600 text-sm mt-2"><?= e($errors['profile_picture']) ?></p>
                <?php endif; ?>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Name -->
                <div class="mb-4">
                    <label for="name" class="block text-gray-700 font-bold mb-2">Name:</label>
                    <input type="text" id="name" name="name" maxlength="100" class="w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['name']) ?>" required>
                    <?php if (!empty($errors['name'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['name']) ?></p><?php endif; ?>
                </div>

                <!-- Email -->
                <div class="mb-4">
                    <label for="email" class="block text-gray-700 font-bold mb-2">Email:</label>
                    <input type="email" id="email" name="email" maxlength="254" class="w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['email']) ?>" required>
                    <?php if (!empty($errors['email'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['email']) ?></p><?php endif; ?>
                </div>

                <!-- Location -->
                <div class="mb-4">
                    <label for="location" class="block text-gray-700 font-bold mb-2">Location:</label>
                    <input type="text" id="location" name="location" maxlength="255" class="w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['location']) ?>" required>
                    <?php if (!empty($errors['location'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['location']) ?></p><?php endif; ?>
                </div>

                <!-- Donation Type -->
                <div class="mb-4">
                    <label for="donation_type" class="block text-gray-700 font-bold mb-2">Donation Type:</label>
                    <select id="donation_type" name="donation_type" class="w-full p-2 border border-gray-300 rounded-md" required>
                        <option value="clothing" <?= $form['donation_type'] === 'clothing' ? 'selected' : '' ?>>Clothing</option>
                        <option value="food" <?= $form['donation_type'] === 'food' ? 'selected' : '' ?>>Food</option>
                        <option value="money" <?= $form['donation_type'] === 'money' ? 'selected' : '' ?>>Money</option>
                        <option value="others" <?= $form['donation_type'] === 'others' ? 'selected' : '' ?>>Others</option>
                    </select>
                    <?php if (!empty($errors['donation_type'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['donation_type']) ?></p><?php endif; ?>
                </div>

                <!-- Phone -->
                <div class="mb-4">
                    <label for="phone" class="block text-gray-700 font-bold mb-2">Phone:</label>
                    <input type="text" id="phone" name="phone" maxlength="30" class="w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['phone']) ?>" required>
                    <?php if (!empty($errors['phone'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['phone']) ?></p><?php endif; ?>
                </div>
            </div>

            <!-- Availability -->
            <div class="mb-6">
                <label for="availability" class="block text-gray-700 font-bold mb-2">Availability:</label>
                <textarea id="availability" name="availability" maxlength="1000" class="w-full p-2 border border-gray-300 rounded-md" rows="4" required><?= e($form['availability']) ?></textarea>
                <?php if (!empty($errors['availability'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['availability']) ?></p><?php endif; ?>
            </div>

            <!-- Buttons -->
            <div class="flex space-x-4">
                <button type="submit" name="update" value="1" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Update Details</button>
                <button type="submit" name="delete" value="1" class="bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded" onclick="return confirmDelete()">Delete Account</button>
                <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">Back to Profile</a>
            </div>
        </form>
    </div>

    <script>
        // Update profile picture preview
        document.getElementById('profile_picture').addEventListener('change', function (event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.querySelector('.profile-picture').src = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        });

        // Confirm account deletion
        function confirmDelete() {
            return confirm("Are you sure you want to delete your account? This action cannot be undone.");
        }
    </script>
</body>
</html>
