<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

// The reporter is always the logged-in recipient.
$given_by = current_user_id();
$given_by_type = 'recipient';

$errors = [];
$success_message = '';
$donor_id = 0;
$item_id = 0;
$reason = '';
$donors = [];
$items = [];

if (isset($_SESSION['report_success']) && is_string($_SESSION['report_success'])) {
    $success_message = $_SESSION['report_success'];
    unset($_SESSION['report_success']);
}

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $donor_id = post_int('donor_id');
        $item_id = post_int('item_id');
        $reason = post_str('reason');

        if ($donor_id <= 0) {
            $errors['donor_id'] = 'Please select a donor.';
        } else {
            $stmt = $pdo->prepare('SELECT donor_id FROM donor WHERE donor_id = ?');
            $stmt->execute([$donor_id]);
            if (!$stmt->fetch()) {
                $errors['donor_id'] = 'The selected donor could not be found.';
            }
        }

        if ($item_id <= 0) {
            $errors['item_id'] = 'Please select an item.';
        } elseif (!isset($errors['donor_id'])) {
            $stmt = $pdo->prepare('SELECT item_id FROM items WHERE item_id = ? AND donor_id = ?');
            $stmt->execute([$item_id, $donor_id]);
            if (!$stmt->fetch()) {
                $errors['item_id'] = 'The selected item could not be found for this donor.';
            }
        }

        if ($reason === '') {
            $errors['reason'] = 'Please enter a reason for the report.';
        } elseif (strlen($reason) > 2000) {
            $errors['reason'] = 'The reason must be 2000 characters or fewer.';
        }

        if (!$errors) {
            $newImage = null;
            $imagePath = null;

            try {
                if (has_upload('image')) {
                    $newImage = store_image_upload('image', __DIR__ . '/uploads');
                    $imagePath = 'uploads/' . $newImage;
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO reports (given_by, given_by_type, donor_id, item_id, report_reason, status, report_date, image)
                     VALUES (?, ?, ?, ?, ?, 'Pending', NOW(), ?)"
                );
                $stmt->execute([$given_by, $given_by_type, $donor_id, $item_id, $reason, $imagePath]);

                security_log('recipient_report_submitted', [
                    'recipient_id' => $given_by,
                    'donor_id'     => $donor_id,
                    'item_id'      => $item_id,
                ]);
                $_SESSION['report_success'] = 'Report submitted successfully!';
                redirect('/Recipient/report.php');
            } catch (UploadException $e) {
                if ($newImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $newImage);
                }
                $errors['image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($newImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $newImage);
                }
                security_log('recipient_report_insert_error', ['message' => $e->getMessage()]);
                $errors['form'] = 'We could not submit your report right now. Please try again later.';
            }
        }
    }

    // Donors for the reporting form.
    $stmt = $pdo->query('SELECT donor_id, name FROM donor ORDER BY name ASC');
    $donors = $stmt->fetchAll();

    // Initially list items marked as given (same as the original page).
    $stmt = $pdo->query("SELECT item_id, item_name FROM items WHERE given = 'yes' ORDER BY item_name ASC");
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_report_load_error', ['message' => $e->getMessage()]);
    if (!isset($errors['form'])) {
        $errors['form'] = 'We could not load the report form right now. Please try again later.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Donor</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.3/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

    <!-- Header -->
    <div class="flex justify-between items-center bg-white p-4 shadow-md">
        <h1 class="text-3xl font-bold text-red-500">Report Donor</h1>
        <a href="<?= e(app_url('/Recipient/homepage.php')) ?>" class="text-blue-500">Back to Homepage</a>
    </div>

    <div class="max-w-7xl mx-auto py-6">
        <h2 class="text-xl font-bold mb-4">Report a Donor</h2>

        <?php if ($success_message !== ''): ?>
            <div class="bg-green-500 text-white p-4 mb-4 rounded-md">
                <?= e($success_message) ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($errors['form'])): ?>
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md">
                <?= e($errors['form']) ?>
            </div>
        <?php endif; ?>

        <form action="<?= e(app_url('/Recipient/report.php')) ?>" method="POST" class="bg-white p-6 rounded-md shadow-md space-y-4" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="flex flex-col">
                <label for="donor_id" class="font-medium">Select Donor:</label>
                <select name="donor_id" id="donor_id" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required>
                    <option value="">Select a donor...</option>
                    <?php foreach ($donors as $donor): ?>
                        <option value="<?= (int) $donor['donor_id'] ?>" <?= ((int) $donor['donor_id'] === $donor_id) ? 'selected' : '' ?>><?= e($donor['name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['donor_id'])): ?>
                    <p class="text-red-500 text-sm mt-1"><?= e($errors['donor_id']) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-col">
                <label for="item_id" class="font-medium">Select Item:</label>
                <select name="item_id" id="item_id" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required>
                    <option value="">Select an item...</option>
                    <?php foreach ($items as $item): ?>
                        <option value="<?= (int) $item['item_id'] ?>" <?= ((int) $item['item_id'] === $item_id) ? 'selected' : '' ?>><?= e($item['item_name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['item_id'])): ?>
                    <p class="text-red-500 text-sm mt-1"><?= e($errors['item_id']) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-col">
                <label for="reason" class="font-medium">Reason for Report:</label>
                <textarea name="reason" id="reason" rows="4" maxlength="2000" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required><?= e($reason) ?></textarea>
                <?php if (!empty($errors['reason'])): ?>
                    <p class="text-red-500 text-sm mt-1"><?= e($errors['reason']) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-col">
                <label for="image" class="font-medium">Upload an Image (for proof):</label>
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/gif,image/webp" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400">
                <p class="text-gray-500 text-sm mt-1">Optional: JPG, PNG, GIF or WebP image (maximum 5 MB).</p>
                <?php if (!empty($errors['image'])): ?>
                    <p class="text-red-500 text-sm mt-1"><?= e($errors['image']) ?></p>
                <?php endif; ?>
            </div>

            <button type="submit" class="bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-red-600">Submit Report</button>
        </form>
    </div>

    <script>
        (function () {
            const donorSelect = document.getElementById('donor_id');
            const itemSelect = document.getElementById('item_id');
            const itemsUrl = <?= js(app_url('/Recipient/get_items.php')) ?>;

            function clearItems() {
                while (itemSelect.firstChild) {
                    itemSelect.removeChild(itemSelect.firstChild);
                }
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Select an item...';
                itemSelect.appendChild(placeholder);
            }

            donorSelect.addEventListener('change', function () {
                const donorId = donorSelect.value;
                clearItems();
                if (!donorId) {
                    return;
                }
                fetch(itemsUrl + '?donor_id=' + encodeURIComponent(donorId), {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                })
                    .then(function (response) {
                        return response.ok ? response.json() : [];
                    })
                    .then(function (items) {
                        if (!Array.isArray(items)) {
                            return;
                        }
                        items.forEach(function (item) {
                            const option = document.createElement('option');
                            option.value = String(item.item_id);
                            option.textContent = String(item.item_name);
                            itemSelect.appendChild(option);
                        });
                    })
                    .catch(function () {
                        // Keep the placeholder option if the request fails.
                    });
            });
        })();
    </script>
</body>
</html>
