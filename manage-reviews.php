<?php
require_once __DIR__ . '/../security.php';
require_role('admin');

$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$error = '';
$reviews = [];

try {
    $pdo = db();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();
        $reviewId = post_int('delete_review_id');
        if ($reviewId <= 0) {
            $error = 'Invalid request. Please try again.';
        } else {
            $stmt = $pdo->prepare('DELETE FROM reviews WHERE id = ?');
            $stmt->execute([$reviewId]);
            security_log('admin_review_deleted', ['admin_id' => current_user_id(), 'review_id' => $reviewId]);
            redirect('/Admin/manage-reviews.php');
        }
    }

    // Fetch all reviews with donor and reviewer names.
    $query = "
        SELECT
            r.id AS review_id,
            r.rating,
            r.review_content,
            r.created_at,
            d.name AS donor_name,
            CASE
                WHEN r.given_by IN (SELECT donor_id FROM donor) THEN (SELECT name FROM donor WHERE donor_id = r.given_by)
                WHEN r.given_by IN (SELECT id FROM recipient) THEN (SELECT name FROM recipient WHERE id = r.given_by)
                ELSE 'Unknown'
            END AS reviewer_name
        FROM reviews r
        LEFT JOIN donor d ON r.donor_id = d.donor_id
        ORDER BY r.created_at DESC
    ";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    $reviews = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('admin_manage_reviews_error', ['message' => $e->getMessage()]);
    $error = 'The requested action could not be completed. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reviews</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>

<body class="bg-gray-100">

    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <!-- Admin Header -->
            <div class="bg-blue-600 p-4 rounded-t-md flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 bg-gray-300 rounded-full flex items-center justify-center">
                        <!-- Admin profile picture -->
                        <img src="path/to/admin/profile.jpg" alt="Admin Profile Picture" class="w-full h-full object-cover rounded-full">
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white">Welcome, <?= e($adminName) ?></h2>
                        <p class="text-sm text-white">Admin Panel - Manage Reviews</p>
                    </div>
                </div>
                <div class="flex space-x-2">
                    <a href="admin.php" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Back</a>
                    <form method="POST" action="<?= e(app_url('/Admin/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="px-4 py-2 bg-gray-800 text-white font-semibold rounded-md hover:bg-gray-700 focus:outline-none">Log Out</button>
                    </form>
                </div>
            </div>

            <!-- Review List -->
            <div class="bg-white shadow-md rounded-md p-6 mt-4">
                <h3 class="text-2xl font-bold text-gray-700 mb-4">All Reviews</h3>
                <?php if ($error !== ''): ?><p class="text-red-600 mb-2"><?= e($error) ?></p><?php endif; ?>

                <!-- Table for displaying reviews -->
                <table class="min-w-full table-auto border-collapse">
                    <thead>
                        <tr class="bg-gray-200">
                            <th class="py-2 px-4 border">Donor Name</th>
                            <th class="py-2 px-4 border">Reviewer Name</th>
                            <th class="py-2 px-4 border">Rating</th>
                            <th class="py-2 px-4 border">Review Content</th>
                            <th class="py-2 px-4 border">Created At</th>
                            <th class="py-2 px-4 border">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reviews as $review) : ?>
                            <tr>
                                <td class="py-2 px-4 border"><?= e($review['donor_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($review['reviewer_name']) ?></td>
                                <td class="py-2 px-4 border"><?= e($review['rating']) ?> ⭐</td>
                                <td class="py-2 px-4 border"><?= e($review['review_content']) ?></td>
                                <td class="py-2 px-4 border"><?= e($review['created_at']) ?></td>
                                <td class="py-2 px-4 border">
                                    <!-- Delete Review -->
                                    <form method="POST" action="<?= e(app_url('/Admin/manage-reviews.php')) ?>" class="inline-block">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="delete_review_id" value="<?= (int) $review['review_id'] ?>">
                                        <button type="submit" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-md hover:bg-red-500 focus:outline-none" onclick="return confirm('Delete this review permanently?');">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>

</html>