<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$categories = [
    'Electronics',
    'Clothing',
    'Books',
    'Furniture',
    'Appliances',
    'Toys',
    'Sports Equipment',
    'Stationery',
    'Automotive',
    'Beauty Products',
    'Food & Beverages',
    'Musical Instruments',
    'Jewelry',
    'Gardening Supplies',
    'Pet Supplies',
];

$errors = [];
$donor_location = '';
$item_name = '';
$item_description = '';
$category_choice = '';
$custom_category = '';
$condition = 'Good';
$pickup_location = '';
$donation_notes = '';

try {
    $pdo = db();

    // Donor's location is used as the default pickup location
    $stmt = $pdo->prepare('SELECT location FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donorRow = $stmt->fetch();
    if (!$donorRow) {
        abort(404, 'Donor not found.');
    }
    $donor_location = (string) ($donorRow['location'] ?? '');
    $pickup_location = $donor_location;

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $item_name = post_str('item_name');
        $item_description = post_str('item_description');
        $category_choice = post_str('item_category');
        $custom_category = post_str('custom_category');
        $condition = post_str('condition');
        $pickup_location = post_str('pickup_location');
        $donation_notes = post_str('donation_notes');

        if ($item_name === '' || strlen($item_name) > 255) {
            $errors['item_name'] = 'Please enter an item name (maximum 255 characters).';
        }
        if (strlen($item_description) > 2000) {
            $errors['item_description'] = 'Description is too long (maximum 2000 characters).';
        }

        $item_category = $category_choice;
        if ($category_choice === 'Other') {
            if ($custom_category === '' || strlen($custom_category) > 60) {
                $errors['item_category'] = 'Please enter a custom category (maximum 60 characters).';
            } else {
                $item_category = $custom_category;
            }
        } elseif (!in_array($category_choice, $categories, true)) {
            $errors['item_category'] = 'Please choose a valid item category.';
        }

        if (!in_array($condition, ['New', 'Good', 'Fair'], true)) {
            $errors['condition'] = 'Please choose a valid condition.';
        }

        if (strlen($pickup_location) > 255) {
            $errors['pickup_location'] = 'Pickup location is too long (maximum 255 characters).';
        }
        $pickupToStore = $pickup_location === '' ? $donor_location : $pickup_location;

        if (strlen($donation_notes) > 1000) {
            $errors['donation_notes'] = 'Donation notes are too long (maximum 1000 characters).';
        }
        $notesToStore = $donation_notes === '' ? 'Not Available' : $donation_notes;

        if (!has_upload('image')) {
            $errors['image'] = 'Please upload an image of the item.';
        }

        if (!$errors) {
            $storedImage = null;
            try {
                $storedImage = store_image_upload('image', __DIR__ . '/uploads');
                $image_url = 'uploads/' . $storedImage;

                $stmt = $pdo->prepare(
                    "INSERT INTO items
                        (donor_id, item_name, item_description, item_category, `condition`, image, pickup_location, donation_date, status, donation_notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'Available', ?)"
                );
                $stmt->execute([
                    $donor_id,
                    $item_name,
                    $item_description,
                    $item_category,
                    $condition,
                    $image_url,
                    $pickupToStore,
                    $notesToStore,
                ]);

                redirect('/Donor/profile.php');
            } catch (UploadException $e) {
                if ($storedImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $storedImage);
                }
                $errors['image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($storedImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $storedImage);
                }
                security_log('donor_item_create_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not add your item right now. Please try again later.';
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_donate_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load the donation form right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_donate_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load the donation form right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donate Item</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <style>
        .image-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        .image-preview img {
            max-width: 100px;
            max-height: 100px;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 5px;
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="max-w-2xl mx-auto p-6 bg-white shadow-md rounded-md">
        <h2 class="text-2xl font-bold mb-6">Donate an Item</h2>

        <?php if (!empty($errors['form'])): ?>
            <p class="mb-4 text-red-600"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <form action="<?= e(app_url('/Donor/donate-item.php')) ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <!-- Item Name -->
            <div class="mb-4">
                <label for="item_name" class="block text-sm font-medium text-gray-700">Item Name</label>
                <input type="text" id="item_name" name="item_name" maxlength="255" value="<?= e($item_name) ?>" class="w-full p-2 border rounded-md" required>
                <?php if (!empty($errors['item_name'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_name']) ?></p><?php endif; ?>
            </div>

            <!-- Item Description -->
            <div class="mb-4">
                <label for="item_description" class="block text-sm font-medium text-gray-700">Item Description</label>
                <textarea id="item_description" name="item_description" rows="4" maxlength="2000" class="w-full p-2 border rounded-md"><?= e($item_description) ?></textarea>
                <?php if (!empty($errors['item_description'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_description']) ?></p><?php endif; ?>
            </div>

            <!-- Item Category -->
            <div class="mb-4">
                <label for="item_category" class="block text-sm font-medium text-gray-700">Item Category</label>
                <select id="item_category" name="item_category" class="w-full p-2 border rounded-md" onchange="handleCategoryChange(this)" required>
                    <option value="">Select a category</option>
                    <?php foreach ($categories as $categoryOption): ?>
                        <option value="<?= e($categoryOption) ?>" <?= $category_choice === $categoryOption ? 'selected' : '' ?>><?= e($categoryOption) ?></option>
                    <?php endforeach; ?>
                    <option value="Other" <?= $category_choice === 'Other' ? 'selected' : '' ?>>Other (please specify)</option>
                </select>
                <input type="text" id="custom_category" name="custom_category" maxlength="60" value="<?= e($custom_category) ?>" class="w-full p-2 border rounded-md mt-2 <?= $category_choice === 'Other' ? '' : 'hidden' ?>" placeholder="Enter your category">
                <?php if (!empty($errors['item_category'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['item_category']) ?></p><?php endif; ?>
            </div>

            <!-- Condition -->
            <div class="mb-4">
                <label for="condition" class="block text-sm font-medium text-gray-700">Condition</label>
                <select id="condition" name="condition" class="w-full p-2 border rounded-md" required>
                    <option value="New" <?= $condition === 'New' ? 'selected' : '' ?>>New</option>
                    <option value="Good" <?= $condition === 'Good' ? 'selected' : '' ?>>Good</option>
                    <option value="Fair" <?= $condition === 'Fair' ? 'selected' : '' ?>>Fair</option>
                </select>
                <?php if (!empty($errors['condition'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['condition']) ?></p><?php endif; ?>
            </div>

            <!-- Image Upload -->
            <div class="mb-4">
                <label for="image" class="block text-sm font-medium text-gray-700">Upload Image</label>
                <input type="file" id="image" name="image" class="w-full p-2 border rounded-md" accept="image/jpeg,image/png,image/gif,image/webp" required>
                <?php if (!empty($errors['image'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['image']) ?></p><?php endif; ?>
                <div class="image-preview" id="image-preview"></div>
            </div>

            <!-- Pickup Location -->
            <div class="mb-4">
                <label for="pickup_location" class="block text-sm font-medium text-gray-700">Pickup Location (edit if the location differs from your location)</label>
                <input type="text" id="pickup_location" name="pickup_location" maxlength="255" class="w-full p-2 border rounded-md" value="<?= e($pickup_location) ?>">
                <?php if (!empty($errors['pickup_location'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['pickup_location']) ?></p><?php endif; ?>
            </div>

            <!-- Donation Notes -->
            <div class="mb-4">
                <label for="donation_notes" class="block text-sm font-medium text-gray-700">Donation Notes (if any)</label>
                <textarea id="donation_notes" name="donation_notes" rows="4" maxlength="1000" class="w-full p-2 border rounded-md"><?= e($donation_notes) ?></textarea>
                <?php if (!empty($errors['donation_notes'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['donation_notes']) ?></p><?php endif; ?>
            </div>

            <!-- Submit Button -->
            <div class="mb-4">
                <button type="submit" class="w-full bg-blue-500 text-white p-2 rounded-md">Add Item</button>
            </div>
        </form>
    </div>

    <script>
        // Handle category dropdown change
        function handleCategoryChange(select) {
            const customCategoryInput = document.getElementById('custom_category');
            if (select.value === 'Other') {
                customCategoryInput.classList.remove('hidden');
                customCategoryInput.setAttribute('required', 'required');
            } else {
                customCategoryInput.classList.add('hidden');
                customCategoryInput.removeAttribute('required');
            }
        }

        // Image Preview Script
        document.getElementById('image').addEventListener('change', function (event) {
            const preview = document.getElementById('image-preview');
            preview.innerHTML = ''; // Clear previous previews

            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();

                reader.onload = function (e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    preview.appendChild(img);
                };

                reader.readAsDataURL(file);
            }
        });

        // Ensure the custom category field is visible when "Other" is preselected after a validation error
        handleCategoryChange(document.getElementById('item_category'));
    </script>
</body>
</html>
