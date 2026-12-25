<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$item_id = get_int('id');
if ($item_id <= 0) {
    $item_id = get_int('item_id');
}

$item = null;
$items = [];
$error = '';

try {
    $pdo = db();

    if ($item_id > 0) {
        // Only the donor who owns the item may manage it
        $stmt = $pdo->prepare('SELECT * FROM items WHERE item_id = ? AND donor_id = ?');
        $stmt->execute([$item_id, $donor_id]);
        $item = $stmt->fetch();

        if (!$item) {
            abort(404, 'Item not found or you are not authorized to view or manage this item.');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            require_csrf();

            if (isset($_POST['cancel_donate'])) {
                $stmt = $pdo->prepare(
                    "UPDATE items
                     SET status = 'Available',
                         checkout_date = NULL,
                         given = 'No',
                         taken_by = NULL,
                         delivery_method = 'pickup'
                     WHERE item_id = ? AND donor_id = ?"
                );
                $stmt->execute([$item_id, $donor_id]);
                redirect('/Donor/profile.php');
            }

            $error = 'Invalid request. Please try again.';
        }
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        // No item selected; verify the request and return to the list
        require_csrf();
        redirect('/Donor/manage-item-donor-side.php');
    } else {
        // No item id supplied: show the donor's item list
        $stmt = $pdo->prepare('SELECT * FROM items WHERE donor_id = ? ORDER BY item_name ASC');
        $stmt->execute([$donor_id]);
        $items = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    security_log('donor_manage_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_manage_item_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this item right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Item - Donor Side</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">

<?php if ($item !== null): ?>
    <div class="container mx-auto p-6 mt-6 bg-white rounded-lg shadow-lg max-w-4xl">
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-semibold text-gray-800">Manage Item Details</h2>
            <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="text-blue-600 hover:text-blue-800 text-sm">Back to Profile</a>
        </div>

        <?php if ($error !== ''): ?>
            <p class="mb-4 text-red-600"><?= e($error) ?></p>
        <?php endif; ?>

        <!-- Image and Details Container -->
        <div class="flex flex-col md:flex-row gap-6">
            <!-- Image -->
            <div class="w-full md:w-1/2">
                <label class="block text-sm font-medium text-gray-700">Image</label>
                <?php if (!empty($item['image'])): ?>
                    <div class="mt-2 w-full h-48 flex items-center justify-center overflow-hidden rounded-md bg-gray-100">
                        <img src="<?= e(image_url('Donor/uploads', $item['image'])) ?>" alt="Item Image" class="max-w-full max-h-full object-contain">
                    </div>
                <?php else: ?>
                    <p class="text-gray-500 mt-2">No image available.</p>
                <?php endif; ?>
            </div>

            <!-- Details -->
            <div class="w-full md:w-1/2 space-y-6">
                <!-- Item Name -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Item Name</label>
                    <p class="mt-1 text-lg font-semibold text-gray-900"><?= e($item['item_name'] ?? '') ?></p>
                </div>

                <!-- Item Description -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Item Description</label>
                    <p class="mt-1 text-gray-700"><?= nl2br(e($item['item_description'] ?? '')) ?></p>
                </div>

                <!-- Item Category -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Item Category</label>
                    <p class="mt-1 text-gray-700"><?= e($item['item_category'] ?? '') ?></p>
                </div>

                <!-- Condition -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Condition</label>
                    <p class="mt-1 text-gray-700"><?= e($item['condition'] ?? '') ?></p>
                </div>

                <!-- Pickup Location -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Pickup Location</label>
                    <p class="mt-1 text-gray-700"><?= e($item['pickup_location'] ?? '') ?></p>
                </div>

                <!-- Donation Notes -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Donation Notes</label>
                    <p class="mt-1 text-gray-700"><?= nl2br(e($item['donation_notes'] ?? '')) ?></p>
                </div>

                <!-- Status -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Status</label>
                    <p class="mt-1 text-gray-700"><?= e($item['status'] ?? '') ?></p>
                </div>

                <!-- Delivery Method -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Delivery Method</label>
                    <p class="mt-1 text-gray-700"><?= e($item['delivery_method'] ?? '') ?></p>
                </div>

                <!-- Given -->
                <div>
                    <label class="block text-sm font-medium text-gray-700">Given</label>
                    <p class="mt-1 text-gray-700"><?= e($item['given'] ?? '') ?></p>
                </div>
            </div>
        </div>

        <!-- Cancel Donate Button -->
        <div class="flex justify-center mt-6">
            <form action="<?= e(app_url('/Donor/manage-item-donor-side.php?id=' . (int) $item['item_id'])) ?>" method="POST" onsubmit="return confirm('Are you sure you want to cancel this donation? This action cannot be undone.');">
                <?= csrf_field() ?>
                <button type="submit" name="cancel_donate" value="1" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-500 focus:outline-none">Cancel Donate</button>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="container mx-auto p-6 mt-6 bg-white rounded-lg shadow-lg max-w-6xl">
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-semibold text-gray-800">Manage Your Items</h2>
            <div class="flex space-x-3">
                <a href="<?= e(app_url('/Donor/donate-item.php')) ?>" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-500 text-sm">Add Item</a>
                <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="text-blue-600 hover:text-blue-800 text-sm self-center">Back to Profile</a>
            </div>
        </div>

        <?php if (count($items) > 0): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                <?php foreach ($items as $row): ?>
                    <div class="border rounded-md overflow-hidden bg-gray-100 shadow-sm">
                        <?php if (!empty($row['image'])): ?>
                            <img src="<?= e(image_url('Donor/uploads', $row['image'])) ?>" alt="<?= e($row['item_name'] ?? '') ?>" class="w-full h-32 object-contain bg-gray-100">
                        <?php else: ?>
                            <div class="w-full h-32 flex items-center justify-center text-gray-500 text-sm">No image</div>
                        <?php endif; ?>
                        <div class="p-3 bg-white">
                            <h3 class="text-sm font-bold text-gray-700"><?= e($row['item_name'] ?? '') ?></h3>
                            <p class="text-xs text-gray-500"><?= e($row['item_category'] ?? '') ?> · <?= e($row['status'] ?? '') ?></p>
                            <p class="text-xs text-gray-500">Given: <?= e($row['given'] ?? 'No') ?></p>
                            <div class="mt-3 flex flex-wrap gap-2 items-center">
                                <a href="<?= e(app_url('/Donor/view-item-donor-side.php?id=' . (int) $row['item_id'])) ?>" class="text-white text-xs font-bold py-1 px-2 bg-gray-800 rounded-md">View</a>
                                <a href="<?= e(app_url('/Donor/edit-item-donor-side.php?id=' . (int) $row['item_id'])) ?>" class="text-white text-xs font-bold py-1 px-2 bg-blue-600 rounded-md">Edit</a>
                                <a href="<?= e(app_url('/Donor/manage-item-donor-side.php?id=' . (int) $row['item_id'])) ?>" class="text-white text-xs font-bold py-1 px-2 bg-yellow-600 rounded-md">Manage</a>
                                <form action="<?= e(app_url('/Donor/delete-item.php')) ?>" method="POST" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $row['item_id'] ?>">
                                    <button type="submit" class="text-white text-xs font-bold py-1 px-2 bg-red-600 rounded-md" onclick="return confirm('Are you sure you want to delete this item?');">Delete</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-gray-500">You have not added any items yet.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

</body>
</html>
