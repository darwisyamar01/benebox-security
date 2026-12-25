<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$reviewer_id = current_user_id();

// Target of the review comes from the query string, but it is validated against
// the database and against the session donor before anything is shown or saved.
$item_id = get_int('item_id');
$reviewed_donor_id = get_int('donor_id');

if ($item_id <= 0 || $reviewed_donor_id <= 0) {
    abort(400, 'Invalid review request.');
}

$error_message = '';
$rating = 0;
$review_content = '';
$item = null;

try {
    $pdo = db();

    // The item must belong to the donor being reviewed, must have been taken by
    // the logged-in donor and must already be marked as received.
    $stmt = $pdo->prepare(
        "SELECT i.item_id, i.donor_id, i.item_name, i.taken_by, i.given,
                d.name AS donor_name
         FROM items i
         JOIN donor d ON d.donor_id = i.donor_id
         WHERE i.item_id = ?
         LIMIT 1"
    );
    $stmt->execute([$item_id]);
    $item = $stmt->fetch();

    $eligible = $item
        && (int) $item['donor_id'] === $reviewed_donor_id
        && $reviewed_donor_id !== $reviewer_id
        && $item['taken_by'] !== null
        && (int) $item['taken_by'] === $reviewer_id
        && strcasecmp((string) $item['given'], 'Yes') === 0;

    if (!$eligible) {
        abort(403, 'You can only review a donor whose item you have received.');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        $rating = post_int('rating');
        $review_content = post_str('review_content');

        if ($rating < 1 || $rating > 5) {
            $error_message = 'Please select a rating between 1 and 5.';
        } elseif ($review_content === '') {
            $error_message = 'Please write a short review.';
        } elseif (strlen($review_content) > 1000) {
            $error_message = 'Your review is too long (maximum 1000 characters).';
        }

        if ($error_message === '') {
            // given_by is always the logged-in donor; donor_id is the reviewed donor.
            $insert = $pdo->prepare(
                'INSERT INTO reviews (donor_id, given_by, rating, review_content) VALUES (?, ?, ?, ?)'
            );
            $insert->execute([$reviewed_donor_id, $reviewer_id, $rating, $review_content]);
            security_log('donor_review_submitted', [
                'given_by' => $reviewer_id,
                'donor_id' => $reviewed_donor_id,
                'item_id' => $item_id,
            ]);
            redirect('/Donor/homepage-donor.php');
        }
    }
} catch (PDOException $e) {
    security_log('donor_review_error', [
        'message' => $e->getMessage(),
        'donor_id' => $reviewer_id,
        'item_id' => $item_id,
    ]);
    $error_message = 'We could not process your review right now. Please try again later.';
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
            <div class="bg-red-500 text-white p-4 mb-4 rounded-md" role="alert">
                <?= e($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($item !== null): ?>
            <div class="bg-blue-50 border border-blue-200 text-blue-800 p-4 mb-4 rounded-md">
                <p><strong>Item:</strong> <?= e($item['item_name']) ?></p>
                <p><strong>Donor:</strong> <?= e($item['donor_name']) ?></p>
            </div>
        <?php endif; ?>

        <!-- Review Form -->
        <form action="<?= e(app_url('/Donor/review_form-donor-side.php?item_id=' . $item_id . '&donor_id=' . $reviewed_donor_id)) ?>" method="POST" class="bg-white shadow-md rounded-lg p-6">
            <?= csrf_field() ?>
            <div class="mb-4">
                <label for="rating" class="block text-sm font-bold text-gray-700">Rating</label>
                <select id="rating" name="rating" class="mt-1 block w-full p-2 border rounded-md" required>
                    <?php for ($stars = 1; $stars <= 5; $stars++): ?>
                        <option value="<?= (int) $stars ?>" <?= $rating === $stars ? 'selected' : '' ?>><?= (int) $stars ?> Star<?= $stars === 1 ? '' : 's' ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="mb-4">
                <label for="review_content" class="block text-sm font-bold text-gray-700">Review Content</label>
                <textarea id="review_content" name="review_content" rows="4" maxlength="1000" required class="mt-1 block w-full p-2 border rounded-md"><?= e($review_content) ?></textarea>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="bg-green-500 text-white py-2 px-4 rounded-md hover:bg-green-600 focus:outline-none">Submit Review</button>
            </div>
        </form>
    </div>
</body>
</html>
