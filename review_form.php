<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id(); // The reviewer is always the logged-in recipient.
$is_post = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

$item_id = get_int('item_id');
$donor_id = get_int('donor_id');
if ($is_post) {
    require_csrf();
    if (post_int('item_id') > 0) {
        $item_id = post_int('item_id');
    }
    if (post_int('donor_id') > 0) {
        $donor_id = post_int('donor_id');
    }
}

if ($item_id < 1 || $donor_id < 1) {
    abort(400, 'Invalid item or donor ID.');
}

$error_message = '';
$rating = 0;
$review_content = '';
$donor = null;

try {
    $pdo = db();

    // The reviewed donor must exist.
    $stmt = $pdo->prepare('SELECT donor_id, name FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donor = $stmt->fetch();
    if (!$donor) {
        abort(404, 'Donor not found.');
    }

    if ($is_post) {
        $rating = post_int('rating');
        $review_content = post_str('review_content');

        if ($rating < 1 || $rating > 5) {
            $error_message = 'Please provide a valid rating (1-5).';
        } elseif ($review_content === '') {
            $error_message = 'Please provide review content.';
        } elseif (strlen($review_content) > 5000) {
            $error_message = 'Review content must be 5000 characters or fewer.';
        }

        if ($error_message === '') {
            // given_by is the reviewer id from the session, never from GET/POST.
            $stmt = $pdo->prepare(
                'INSERT INTO reviews (donor_id, given_by, rating, review_content, created_at)
                 VALUES (?, ?, ?, ?, NOW())'
            );
            $stmt->execute([$donor_id, $recipient_id, $rating, $review_content]);
            security_log('recipient_review_submitted', [
                'recipient_id' => $recipient_id,
                'donor_id'     => $donor_id,
                'rating'       => $rating,
            ]);
            redirect('/Recipient/CheckYourItems.php');
        }
    }
} catch (PDOException $e) {
    security_log('recipient_review_error', ['message' => $e->getMessage()]);
    $error_message = 'We could not submit your review right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Form</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>
<body class="bg-gray-100">
    <div class="max-w-4xl mx-auto py-8">
        <h1 class="text-3xl font-bold text-gray-700 mb-6">Submit Your Review</h1>

        <?php if ($error_message !== ''): ?>
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md">
                <?= e($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- Review Form -->
        <form action="<?= e(app_url('/Recipient/review_form.php')) ?>" method="POST" class="bg-white shadow-md rounded-lg p-6">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int) $item_id ?>">
            <input type="hidden" name="donor_id" value="<?= (int) $donor_id ?>">

            <div class="mb-4">
                <label for="rating" class="block text-sm font-bold text-gray-700">Rating</label>
                <select id="rating" name="rating" class="mt-1 block w-full p-2 border rounded-md" required>
                    <?php for ($r = 1; $r <= 5; $r++): ?>
                        <option value="<?= $r ?>" <?= ($rating === $r) ? 'selected' : '' ?>><?= $r ?> Star<?= $r > 1 ? 's' : '' ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="mb-4">
                <label for="review_content" class="block text-sm font-bold text-gray-700">Review Content</label>
                <textarea id="review_content" name="review_content" rows="4" maxlength="5000" required class="mt-1 block w-full p-2 border rounded-md"><?= e($review_content) ?></textarea>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="bg-green-500 text-white py-2 px-4 rounded-md hover:bg-green-600 focus:outline-none">Submit Review</button>
            </div>
        </form>
    </div>
</body>
</html>
