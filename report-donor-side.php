<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

// The reporter is always the logged-in donor; nothing about the reporter is
// accepted from the request.
$given_by = current_user_id();
$given_by_type = 'donor';

$errors = [];
$success_message = '';
$reported_donor_id = 0;
$reported_item_id = 0;
$reason = '';
$donors = [];
$items = [];
$itemsForJs = [];

try {
    $pdo = db();

    // Handle form submission
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $reported_donor_id = post_int('donor_id');
        $reported_item_id = post_int('item_id');
        $reason = post_str('reason');

        // Validate the reported donor (donors cannot report themselves).
        if ($reported_donor_id <= 0) {
            $errors['donor_id'] = 'Please select a donor to report.';
        } elseif ($reported_donor_id === $given_by) {
            $errors['donor_id'] = 'You cannot report yourself!';
        }

        // Validate basic item/reason input.
        if ($reported_item_id <= 0) {
            $errors['item_id'] = 'Please select an item.';
        }
        if ($reason === '') {
            $errors['reason'] = 'Please enter a reason for the report.';
        } elseif (strlen($reason) > 1000) {
            $errors['reason'] = 'The reason is too long (maximum 1000 characters).';
        }

        // The reported donor must exist.
        if (!isset($errors['donor_id'])) {
            $stmt = $pdo->prepare('SELECT donor_id FROM donor WHERE donor_id = ? LIMIT 1');
            $stmt->execute([$reported_donor_id]);
            if ($stmt->fetchColumn() === false) {
                $errors['donor_id'] = 'The selected donor could not be found.';
            }
        }

        // The item must exist, belong to the reported donor and be marked as given.
        if (!isset($errors['item_id'])) {
            $stmt = $pdo->prepare('SELECT item_id, donor_id, given FROM items WHERE item_id = ? LIMIT 1');
            $stmt->execute([$reported_item_id]);
            $itemRow = $stmt->fetch();
            if (!$itemRow) {
                $errors['item_id'] = 'The selected item could not be found.';
            } elseif (!isset($errors['donor_id']) && (int) $itemRow['donor_id'] !== $reported_donor_id) {
                $errors['item_id'] = 'The selected item does not belong to the selected donor.';
            } elseif (strcasecmp((string) $itemRow['given'], 'Yes') !== 0) {
                $errors['item_id'] = 'Only items that have been marked as received can be reported.';
            }
        }

        if (!$errors) {
            $storedImage = null;
            $imagePath = '';
            try {
                // Optional proof image.
                if (has_upload('image')) {
                    $storedImage = store_image_upload('image', __DIR__ . '/uploads');
                    $imagePath = 'uploads/' . $storedImage;
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO reports
                        (given_by, given_by_type, donor_id, item_id, report_reason, status, report_date, image)
                     VALUES (?, ?, ?, ?, ?, 'Pending', NOW(), ?)"
                );
                $stmt->execute([
                    $given_by,
                    $given_by_type,
                    $reported_donor_id,
                    $reported_item_id,
                    $reason,
                    $imagePath,
                ]);

                security_log('donor_report_submitted', [
                    'given_by' => $given_by,
                    'donor_id' => $reported_donor_id,
                    'item_id' => $reported_item_id,
                ]);

                $success_message = 'Report submitted successfully!';
                $reported_donor_id = 0;
                $reported_item_id = 0;
                $reason = '';
            } catch (UploadException $e) {
                if ($storedImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $storedImage);
                }
                $errors['image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($storedImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $storedImage);
                }
                security_log('donor_report_submit_error', ['given_by' => $given_by, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not submit your report right now. Please try again later.';
            } catch (Throwable $e) {
                if ($storedImage !== null) {
                    @unlink(__DIR__ . '/uploads/' . $storedImage);
                }
                security_log('donor_report_submit_error', ['given_by' => $given_by, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not submit your report right now. Please try again later.';
            }
        }
    }

    // Donors that can be reported (everyone except the logged-in donor).
    $stmt = $pdo->prepare('SELECT donor_id, name FROM donor WHERE donor_id <> ? ORDER BY name');
    $stmt->execute([$given_by]);
    $donors = $stmt->fetchAll();

    // Items that have been marked as received, belonging to another donor.
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.item_name, i.donor_id
         FROM items i
         JOIN donor d ON d.donor_id = i.donor_id
         WHERE i.given IN ('Yes', 'yes') AND i.donor_id <> ?
         ORDER BY i.item_name"
    );
    $stmt->execute([$given_by]);
    $items = $stmt->fetchAll();

    foreach ($items as $item) {
        $itemsForJs[] = [
            'item_id' => (int) $item['item_id'],
            'item_name' => (string) $item['item_name'],
            'donor_id' => (int) $item['donor_id'],
        ];
    }
} catch (PDOException $e) {
    security_log('donor_report_page_error', ['donor_id' => $given_by, 'message' => $e->getMessage()]);
    $errors['form'] = $errors['form'] ?? 'We could not load the report form right now. Please try again later.';
}

// Items shown initially in the dropdown (filtered by the selected donor when the
// form is re-rendered after an error).
$visibleItems = [];
foreach ($items as $item) {
    if ($reported_donor_id <= 0 || (int) $item['donor_id'] === $reported_donor_id) {
        $visibleItems[] = $item;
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
        <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="text-blue-500">Back to Profile</a>
    </div>

    <div class="max-w-7xl mx-auto py-6">
        <h2 class="text-xl font-bold mb-4">Report a Donor</h2>

        <?php if ($success_message !== ''): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-md mb-4" role="status">
                <?= e($success_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-md mb-4" role="alert">
                <ul class="list-disc pl-5">
                    <?php foreach ($errors as $errorText): ?>
                        <li><?= e($errorText) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="<?= e(app_url('/Donor/report-donor-side.php')) ?>" method="POST" class="bg-white p-6 rounded-md shadow-md space-y-4" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="flex flex-col">
                <label for="donor_id" class="font-medium">Select Donor:</label>
                <select name="donor_id" id="donor_id" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required>
                    <option value="">Select a donor...</option>
                    <?php foreach ($donors as $donor): ?>
                        <option value="<?= (int) $donor['donor_id'] ?>" <?= (int) $donor['donor_id'] === $reported_donor_id ? 'selected' : '' ?>><?= e($donor['name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex flex-col">
                <label for="item_id" class="font-medium">Select Item:</label>
                <select name="item_id" id="item_id" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required>
                    <option value="">Select an item...</option>
                    <?php foreach ($visibleItems as $item): ?>
                        <option value="<?= (int) $item['item_id'] ?>" <?= (int) $item['item_id'] === $reported_item_id ? 'selected' : '' ?>><?= e($item['item_name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex flex-col">
                <label for="reason" class="font-medium">Reason for Report:</label>
                <textarea name="reason" id="reason" rows="4" maxlength="1000" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400" required><?= e($reason) ?></textarea>
            </div>

            <div class="flex flex-col">
                <label for="image" class="font-medium">Upload an Image (for proof):</label>
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/gif,image/webp" class="border rounded-md p-2 focus:ring-2 focus:ring-blue-400">
                <p class="text-sm text-gray-500 mt-1">Optional. JPG, PNG, GIF or WebP, up to 5 MB.</p>
            </div>

            <button type="submit" class="bg-red-500 text-white font-bold py-2 px-4 rounded-md hover:bg-red-600">Submit Report</button>
        </form>
    </div>

    <script>
        (function () {
            // Items are provided by the server as a JSON literal and rendered with
            // DOM APIs (textContent) so database values are never treated as HTML.
            var allItems = <?= js($itemsForJs) ?>;
            var donorSelect = document.getElementById('donor_id');
            var itemSelect = document.getElementById('item_id');
            var selectedItemId = <?= (int) $reported_item_id ?>;

            function rebuildItems(keepSelection) {
                var donorId = parseInt(donorSelect.value, 10) || 0;
                while (itemSelect.firstChild) {
                    itemSelect.removeChild(itemSelect.firstChild);
                }

                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'Select an item...';
                itemSelect.appendChild(placeholder);

                allItems.forEach(function (item) {
                    if (donorId > 0 && item.donor_id !== donorId) {
                        return;
                    }
                    var option = document.createElement('option');
                    option.value = String(item.item_id);
                    option.textContent = item.item_name;
                    if (keepSelection && item.item_id === selectedItemId) {
                        option.selected = true;
                    }
                    itemSelect.appendChild(option);
                });
            }

            donorSelect.addEventListener('change', function () {
                selectedItemId = 0;
                rebuildItems(false);
            });

            rebuildItems(true);
        })();
    </script>
</body>
</html>
