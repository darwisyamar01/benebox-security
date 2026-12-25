<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

// Item id can arrive via the query string or (legacy forms) as a hidden POST field
$item_id = get_int('id');
if ($item_id <= 0) {
    $item_id = get_int('item_id');
}
if ($item_id <= 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $item_id = post_int('item_id');
}
if ($item_id <= 0) {
    abort(400, 'No item ID provided.');
}

$item = null;
$oldImage = '';
$errors = [];
$form = [
    'item_name' => '',
    'item_description' => '',
    'item_category' => '',
    'condition' => 'Good',
    'pickup_location' => '',
    'donation_notes' => '',
];

try {
    $pdo = db();

    // Ownership check: only the donor's own item can be loaded/edited
    $stmt = $pdo->prepare('SELECT * FROM items WHERE item_id = ? AND donor_id = ?');
    $stmt->execute([$item_id, $donor_id]);
    $item = $stmt->fetch();

    if (!$item) {
        abort(404, 'Item not found or you do not have permission to edit this item.');
    }

    foreach ($form as $key => $default) {
        if (array_key_exists($key, $item)) {
            $form[$key] = (string) ($item[$key] ?? '');
        }
    }
    $oldImage = (string) ($item['image'] ?? '');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $form['item_name'] = post_str('item_name');
        $form['item_description'] = post_str('item_description');
        $form['item_category'] = post_str('item_category');
        $form['condition'] = post_str('condition');
        $form['pickup_location'] = post_str('pickup_location');
        $form['donation_notes'] = post_str('donation_notes');

        if ($form['item_name'] === '' || strlen($form['item_name']) > 255) {
            $errors['item_name'] = 'Please enter an item name (maximum 255 characters).';
        }
        if (strlen($form['item_description']) > 2000) {
            $errors['item_description'] = 'Description is too long (maximum 2000 characters).';
        }
        if ($form['item_category'] === '' || strlen($form['item_category']) > 100) {
            $errors['item_category'] = 'Please enter an item category (maximum 100 characters).';
        }
        if (!in_array($form['condition'], ['New', 'Good', 'Fair', 'Worn'], true)) {
            $errors['condition'] = 'Please choose a valid condition.';
        }
        if (strlen($form['pickup_location']) > 255) {
            $errors['pickup_location'] = 'Pickup location is too long (maximum 255 characters).';
        }
        if (strlen($form['donation_notes']) > 1000) {
            $errors['donation_notes'] = 'Donation notes are too long (maximum 1000 characters).';
        }

        if (!$errors) {
            $newImageFile = null;
            $imagePath = $oldImage;
            try {
                // Optional image replacement: keep the existing image when none is uploaded
                if (has_upload('image')) {
                    $newImageFile = store_image_upload('image', __DIR__ . '/uploads');
                    $imagePath = 'uploads/' . $newImageFile;
                }

                $stmt = $pdo->prepare(
                    'UPDATE items
                     SET item_name = ?, item_description = ?, item_category = ?, `condition` = ?,
                         pickup_location = ?, donation_notes = ?, image = ?
                     WHERE item_id = ? AND donor_id = ?'
                );
                $stmt->execute([
                    $form['item_name'],
                    $form['item_description'],
                    $form['item_category'],
                    $form['condition'],
                    $form['pickup_location'],
                    $form['donation_notes'],
                    $imagePath,
                    $item_id,
                    $donor_id,
                ]);

                // Remove the replaced image only after a successful update (inside uploads/)
                if ($newImageFile !== null && $oldImage !== '') {
                    $oldBase = basename(str_replace('\\', '/', $oldImage));
                    if ($oldBase !== '' && $oldBase !== '.' && $oldBase !== '..' && $oldBase !== $newImageFile) {
                        @unlink(__DIR__ . '/uploads/' . $oldBase);
                    }
                }

                redirect('/Donor/view-item-donor-side.php?id=' . $item_id);
            } catch (UploadException $e) {
                if ($newImageFile !== null) {
                    @unlink(__DIR__ . '/uploads/' . $newImageFile);
                }
                $errors['image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($newImageFile !== null) {
                    @unlink(__DIR__ . '/uploads/' . $newImageFile);
                }
                security_log('donor_item_update_error', ['donor_id' => $donor_id, 'item_id' => $item_id, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not update this item right now. Please try again later.';
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_edit_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_edit_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Item - Donor Side</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <div class="container mx-auto p-6 mt-6 bg-white rounded-lg shadow-lg max-w-4xl">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-2xl font-semibold text-gray-800">Edit Item</h2>
            <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="text-blue-600 hover:text-blue-800 text-sm">Back to Profile</a>
        </div>

        <?php if (!empty($errors['form'])): ?>
            <p class="mb-4 text-red-600"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <form action="<?= e(app_url('/Donor/edit-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">

            <div class="space-y-6">
                <!-- Item Name -->
                <div>
                    <label for="item_name" class="block text-sm font-medium text-gray-700">Item Name</label>
                    <input type="text" id="item_name" name="item_name" maxlength="255" value="<?= e($form['item_name']) ?>" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500" required>
                    <?php if (!empty($errors['item_name'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_name']) ?></p><?php endif; ?>
                </div>

                <!-- Item Description -->
                <div>
                    <label for="item_description" class="block text-sm font-medium text-gray-700">Item Description</label>
                    <textarea id="item_description" name="item_description" rows="4" maxlength="2000" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500"><?= e($form['item_description']) ?></textarea>
                    <?php if (!empty($errors['item_description'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_description']) ?></p><?php endif; ?>
                </div>

                <!-- Item Category -->
                <div>
                    <label for="item_category" class="block text-sm font-medium text-gray-700">Item Category</label>
                    <input type="text" id="item_category" name="item_category" maxlength="100" value="<?= e($form['item_category']) ?>" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500" required>
                    <?php if (!empty($errors['item_category'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_category']) ?></p><?php endif; ?>
                </div>

                <!-- Condition -->
                <div>
                    <label for="condition" class="block text-sm font-medium text-gray-700">Condition</label>
                    <select id="condition" name="condition" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500">
                        <option value="New" <?= $form['condition'] === 'New' ? 'selected' : '' ?>>New</option>
                        <option value="Good" <?= $form['condition'] === 'Good' ? 'selected' : '' ?>>Good</option>
                        <option value="Fair" <?= $form['condition'] === 'Fair' ? 'selected' : '' ?>>Fair</option>
                        <option value="Worn" <?= $form['condition'] === 'Worn' ? 'selected' : '' ?>>Worn</option>
                    </select>
                    <?php if (!empty($errors['condition'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['condition']) ?></p><?php endif; ?>
                </div>

                <!-- Image -->
                <div>
                    <label for="image" class="block text-sm font-medium text-gray-700">Image</label>
                    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/gif,image/webp" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                    <small class="text-gray-500">Current image: <?= e(basename(str_replace('\\', '/', $oldImage))) ?></small>
                    <?php if ($oldImage !== ''): ?>
                        <div class="mt-2">
                            <img src="<?= e(image_url('Donor/uploads', $oldImage)) ?>" alt="Current Item Image" class="w-32 h-32 object-contain rounded-md border">
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($errors['image'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['image']) ?></p><?php endif; ?>
                </div>

                <!-- Pickup Location -->
                <div>
                    <label for="pickup_location" class="block text-sm font-medium text-gray-700">Pickup Location</label>
                    <input type="text" id="pickup_location" name="pickup_location" maxlength="255" value="<?= e($form['pickup_location']) ?>" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500">
                    <?php if (!empty($errors['pickup_location'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['pickup_location']) ?></p><?php endif; ?>
                </div>

                <!-- Donation Notes -->
                <div>
                    <label for="donation_notes" class="block text-sm font-medium text-gray-700">Donation Notes</label>
                    <textarea id="donation_notes" name="donation_notes" rows="4" maxlength="1000" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500"><?= e($form['donation_notes']) ?></textarea>
                    <?php if (!empty($errors['donation_notes'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['donation_notes']) ?></p><?php endif; ?>
                </div>
            </div>

            <!-- Submit Button -->
            <div class="mt-6 flex justify-between items-center">
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-500 focus:outline-none">Save Changes</button>
                <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="px-4 py-2 bg-gray-300 text-black rounded-md hover:bg-gray-200 focus:outline-none">Back to Profile</a>
            </div>
        </form>
    </div>

</body>
</html>
