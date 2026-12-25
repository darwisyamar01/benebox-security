<?php
require_once __DIR__ . '/../security.php';
require_role('donor');

$donor_id = current_user_id();

$event_id = get_int('id');
if ($event_id <= 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $event_id = post_int('event_id');
}
if ($event_id <= 0) {
    abort(400, 'Invalid event ID.');
}

$errors = [];
$oldImage = '';

$toDateTimeInput = static function ($value): string {
    $value = (string) $value;
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value);
    return $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
};
$normalizeDateTime = static function (string $raw): ?string {
    $raw = trim($raw);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $raw)) {
        return null;
    }
    $ts = strtotime(str_replace('T', ' ', $raw));
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d H:i:s', $ts);
};

try {
    $pdo = db();

    // Ownership check: only the donor who created the event may edit it
    $stmt = $pdo->prepare('SELECT * FROM event WHERE id = ? AND donor_id = ?');
    $stmt->execute([$event_id, $donor_id]);
    $event = $stmt->fetch();

    if (!$event) {
        abort(404, 'Event not found or you do not have permission to edit this event.');
    }

    $oldImage = (string) ($event['event_image'] ?? '');
    $form = [
        'event_name' => (string) ($event['event_name'] ?? ''),
        'event_description' => (string) ($event['event_description'] ?? ''),
        'location' => (string) ($event['location'] ?? ''),
        'organizer_name' => (string) ($event['organizer_name'] ?? ''),
        'organizer_contact' => (string) ($event['organizer_contact'] ?? ''),
        'event_status' => (string) ($event['event_status'] ?? 'Upcoming'),
        'event_start_date' => $toDateTimeInput($event['event_start_date'] ?? ''),
        'event_end_date' => $toDateTimeInput($event['event_end_date'] ?? ''),
    ];

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        require_csrf();

        foreach (array_keys($form) as $key) {
            $form[$key] = post_str($key);
        }

        if ($form['event_name'] === '' || strlen($form['event_name']) > 255) {
            $errors['event_name'] = 'Please enter an event name (maximum 255 characters).';
        }
        if ($form['event_description'] === '' || strlen($form['event_description']) > 2000) {
            $errors['event_description'] = 'Please enter an event description (maximum 2000 characters).';
        }
        if ($form['location'] === '' || strlen($form['location']) > 255) {
            $errors['location'] = 'Please enter an event location (maximum 255 characters).';
        }
        if ($form['organizer_name'] === '' || strlen($form['organizer_name']) > 150) {
            $errors['organizer_name'] = 'Please enter the organizer name (maximum 150 characters).';
        }
        if ($form['organizer_contact'] === '' || strlen($form['organizer_contact']) > 150) {
            $errors['organizer_contact'] = 'Please enter the organizer contact (maximum 150 characters).';
        }
        if (!in_array($form['event_status'], ['Upcoming', 'Ongoing', 'Completed'], true)) {
            $errors['event_status'] = 'Please choose a valid event status.';
        }

        // Dates: an empty field keeps the stored value; submitted values are validated and normalised.
        $startValue = $event['event_start_date'] ?? null;
        $endValue = $event['event_end_date'] ?? null;

        if ($form['event_start_date'] !== '') {
            $normalized = $normalizeDateTime($form['event_start_date']);
            if ($normalized === null) {
                $errors['event_start_date'] = 'Please enter a valid start date and time.';
            } else {
                $startValue = $normalized;
            }
        }
        if ($form['event_end_date'] !== '') {
            $normalized = $normalizeDateTime($form['event_end_date']);
            if ($normalized === null) {
                $errors['event_end_date'] = 'Please enter a valid end date and time.';
            } else {
                $endValue = $normalized;
            }
        }
        if (!isset($errors['event_start_date']) && !isset($errors['event_end_date'])
            && !empty($startValue) && !empty($endValue)) {
            $startTs = strtotime((string) $startValue);
            $endTs = strtotime((string) $endValue);
            if ($startTs !== false && $endTs !== false && $endTs < $startTs) {
                $errors['event_end_date'] = 'The end date must be on or after the start date.';
            }
        }

        if (!$errors) {
            $newImageFile = null;
            $imagePath = $oldImage;
            try {
                // Optional image replacement (stored in the application's root uploads/ directory)
                if (has_upload('event_image')) {
                    $newImageFile = store_image_upload('event_image', __DIR__ . '/../uploads');
                    $imagePath = 'uploads/' . $newImageFile;
                }

                $stmt = $pdo->prepare(
                    'UPDATE event
                     SET event_name = ?, event_description = ?, location = ?, organizer_name = ?, organizer_contact = ?,
                         event_status = ?, event_start_date = ?, event_end_date = ?, event_image = ?
                     WHERE id = ? AND donor_id = ?'
                );
                $stmt->execute([
                    $form['event_name'],
                    $form['event_description'],
                    $form['location'],
                    $form['organizer_name'],
                    $form['organizer_contact'],
                    $form['event_status'],
                    $startValue,
                    $endValue,
                    $imagePath,
                    $event_id,
                    $donor_id,
                ]);

                // Remove the replaced image after a successful update (uploads/ only)
                if ($newImageFile !== null && $oldImage !== '') {
                    $oldBase = basename(str_replace('\\', '/', $oldImage));
                    if ($oldBase !== '' && $oldBase !== '.' && $oldBase !== '..' && $oldBase !== $newImageFile) {
                        @unlink(__DIR__ . '/../uploads/' . $oldBase);
                    }
                }

                security_log('donor_event_updated', ['donor_id' => $donor_id, 'event_id' => $event_id]);
                redirect('/Donor/view-event-donor-side.php?id=' . $event_id);
            } catch (UploadException $e) {
                if ($newImageFile !== null) {
                    @unlink(__DIR__ . '/../uploads/' . $newImageFile);
                }
                $errors['event_image'] = $e->getMessage();
            } catch (PDOException $e) {
                if ($newImageFile !== null) {
                    @unlink(__DIR__ . '/../uploads/' . $newImageFile);
                }
                security_log('donor_event_update_error', ['donor_id' => $donor_id, 'event_id' => $event_id, 'message' => $e->getMessage()]);
                $errors['form'] = 'We could not update this event right now. Please try again later.';
            }
        }
    }
} catch (PDOException $e) {
    security_log('donor_edit_event_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this event right now. Please try again later.');
} catch (Throwable $e) {
    security_log('donor_edit_event_load_error', ['message' => $e->getMessage()]);
    abort(500, 'We could not load this event right now. Please try again later.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Event</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
</head>
<body class="bg-gray-100">
    <div class="py-6">
        <div class="max-w-7xl mx-auto">
            <div class="bg-white shadow-md rounded-md p-6">
                <h2 class="text-2xl font-bold text-gray-800">Edit Event</h2>

                <?php if (!empty($errors['form'])): ?>
                    <p class="mt-4 text-red-600"><?= e($errors['form']) ?></p>
                <?php endif; ?>

                <form action="<?= e(app_url('/Donor/edit-event.php?id=' . (int) $event['id'])) ?>" method="POST" enctype="multipart/form-data" class="space-y-4 mt-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">

                    <div>
                        <label for="event_name" class="block text-sm font-semibold text-gray-700">Event Name</label>
                        <input type="text" name="event_name" id="event_name" maxlength="255" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['event_name']) ?>" required>
                        <?php if (!empty($errors['event_name'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_name']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="event_description" class="block text-sm font-semibold text-gray-700">Event Description</label>
                        <textarea name="event_description" id="event_description" rows="4" maxlength="2000" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" required><?= e($form['event_description']) ?></textarea>
                        <?php if (!empty($errors['event_description'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_description']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="location" class="block text-sm font-semibold text-gray-700">Location</label>
                        <input type="text" name="location" id="location" maxlength="255" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['location']) ?>" required>
                        <?php if (!empty($errors['location'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['location']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="organizer_name" class="block text-sm font-semibold text-gray-700">Organizer Name</label>
                        <input type="text" name="organizer_name" id="organizer_name" maxlength="150" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['organizer_name']) ?>" required>
                        <?php if (!empty($errors['organizer_name'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['organizer_name']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="organizer_contact" class="block text-sm font-semibold text-gray-700">Organizer Contact</label>
                        <input type="text" name="organizer_contact" id="organizer_contact" maxlength="150" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['organizer_contact']) ?>" required>
                        <?php if (!empty($errors['organizer_contact'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['organizer_contact']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="event_image" class="block text-sm font-semibold text-gray-700">Event Image (optional replacement)</label>
                        <input type="file" name="event_image" id="event_image" accept="image/jpeg,image/png,image/gif,image/webp" class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        <?php if (!empty($errors['event_image'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_image']) ?></p><?php endif; ?>
                        <?php if ($oldImage !== ''): ?>
                            <div class="mt-2">
                                <img src="<?= e(image_url('uploads', $oldImage)) ?>" alt="Current Event Image" class="w-48 h-32 object-cover rounded-md border">
                            </div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="event_status" class="block text-sm font-semibold text-gray-700">Event Status</label>
                        <select name="event_status" id="event_status" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" required>
                            <option value="Upcoming" <?= $form['event_status'] === 'Upcoming' ? 'selected' : '' ?>>Upcoming</option>
                            <option value="Ongoing" <?= $form['event_status'] === 'Ongoing' ? 'selected' : '' ?>>Ongoing</option>
                            <option value="Completed" <?= $form['event_status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                        </select>
                        <?php if (!empty($errors['event_status'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_status']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="event_start_date" class="block text-sm font-semibold text-gray-700">Event Start Date</label>
                        <input type="datetime-local" name="event_start_date" id="event_start_date" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['event_start_date']) ?>">
                        <?php if (!empty($errors['event_start_date'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_start_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="event_end_date" class="block text-sm font-semibold text-gray-700">Event End Date</label>
                        <input type="datetime-local" name="event_end_date" id="event_end_date" class="mt-1 block w-full p-2 border border-gray-300 rounded-md" value="<?= e($form['event_end_date']) ?>">
                        <?php if (!empty($errors['event_end_date'])): ?><p class="text-red-600 text-sm mt-1"><?= e($errors['event_end_date']) ?></p><?php endif; ?>
                    </div>

                    <div class="flex space-x-3 pt-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white font-semibold rounded-md hover:bg-blue-500 focus:outline-none">Save Changes</button>
                        <a href="<?= e(app_url('/Donor/view-event-donor-side.php?id=' . (int) $event['id'])) ?>" class="px-4 py-2 bg-gray-300 text-gray-800 font-semibold rounded-md hover:bg-gray-200 focus:outline-none">Cancel</a>
                        <a href="<?= e(app_url('/Donor/profile.php')) ?>" class="px-4 py-2 bg-gray-600 text-white font-semibold rounded-md hover:bg-gray-500 focus:outline-none">Back to Profile</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
