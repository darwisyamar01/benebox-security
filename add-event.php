<?php
require_once __DIR__ . '/security.php';
require_role('donor');

$donor_id = current_user_id();

$event_name = '';
$event_description = '';
$location = '';
$organizer_name = '';
$organizer_contact = '';
$event_status = '';
$event_start_input = '';
$event_end_input = '';
$person_advertise = 'Unknown Donor';
$errors = [];

$allowed_statuses = ['Upcoming', 'Ongoing'];

/**
 * Parse an HTML datetime-local value (YYYY-MM-DDTHH:MM[:SS]) into
 * 'YYYY-MM-DD HH:MM:SS'. Returns null when the value is not a real date/time.
 */
function parse_event_datetime_local(string $value): ?string
{
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $m)) {
        return null;
    }
    if (!is_valid_date($m[1])) {
        return null;
    }
    $hour = (int) $m[2];
    $minute = (int) $m[3];
    $second = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0;
    if ($hour > 23 || $minute > 59 || $second > 59) {
        return null;
    }
    return $m[1] . ' ' . sprintf('%02d:%02d:%02d', $hour, $minute, $second);
}

/**
 * Format a stored 'YYYY-MM-DD HH:MM:SS' value for a datetime-local input.
 */
function event_datetime_input_value(string $normalized): string
{
    if (strlen($normalized) < 16) {
        return '';
    }
    return str_replace(' ', 'T', substr($normalized, 0, 16));
}

$pdo = null;
try {
    $pdo = db();

    // Always take the advertiser's display name from the database, never from the request.
    $stmt = $pdo->prepare('SELECT name FROM donor WHERE donor_id = ? LIMIT 1');
    $stmt->execute([$donor_id]);
    $donorRow = $stmt->fetch();
    if ($donorRow && isset($donorRow['name']) && trim((string) $donorRow['name']) !== '') {
        $person_advertise = (string) $donorRow['name'];
    }
} catch (PDOException $e) {
    security_log('donor_event_donor_load_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
    $errors['form'] = 'We could not load your details right now. Please try again later.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf();

    $event_name = post_str('event_name');
    $event_description = post_str('event_description');
    $location = post_str('location');
    $organizer_name = post_str('organizer_name');
    $organizer_contact = post_str('organizer_contact');
    $event_status = post_str('event_status');
    $event_start_raw = post_str('event_start_date');
    $event_end_raw = post_str('event_end_date');

    if ($event_name === '') {
        $errors['event_name'] = 'Event name is required.';
    } elseif (strlen($event_name) > 150) {
        $errors['event_name'] = 'Event name must be 150 characters or fewer.';
    }

    if (strlen($event_description) > 5000) {
        $errors['event_description'] = 'Event description must be 5000 characters or fewer.';
    }
    if (strlen($location) > 255) {
        $errors['location'] = 'Location must be 255 characters or fewer.';
    }
    if (strlen($organizer_name) > 150) {
        $errors['organizer_name'] = 'Organizer name must be 150 characters or fewer.';
    }
    if (strlen($organizer_contact) > 100) {
        $errors['organizer_contact'] = 'Organizer contact must be 100 characters or fewer.';
    }

    if (!in_array($event_status, $allowed_statuses, true)) {
        $errors['event_status'] = 'Please choose a valid event status.';
    }

    $start_normalized = null;
    if ($event_start_raw === '') {
        $errors['event_start_date'] = 'Please choose an event start date and time.';
    } else {
        $start_normalized = parse_event_datetime_local($event_start_raw);
        if ($start_normalized === null) {
            $errors['event_start_date'] = 'Please choose a valid event start date and time.';
        } else {
            $event_start_input = event_datetime_input_value($start_normalized);
        }
    }

    $end_normalized = null;
    if ($event_end_raw === '') {
        $errors['event_end_date'] = 'Please choose an event end date and time.';
    } else {
        $end_normalized = parse_event_datetime_local($event_end_raw);
        if ($end_normalized === null) {
            $errors['event_end_date'] = 'Please choose a valid event end date and time.';
        } else {
            $event_end_input = event_datetime_input_value($end_normalized);
        }
    }

    if ($start_normalized !== null && $end_normalized !== null && $end_normalized < $start_normalized) {
        $errors['event_end_date'] = 'The end date must be on or after the start date.';
    }

    if (!$pdo instanceof PDO) {
        $errors['form'] = $errors['form'] ?? 'We could not create the event right now. Please try again later.';
    } elseif (empty($errors)) {
        $newImage = null;
        try {
            $eventImagePath = '';
            if (has_upload('event_image')) {
                $newImage = store_image_upload('event_image', __DIR__ . '/uploads');
                $eventImagePath = 'uploads/' . $newImage;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO event (event_name, event_description, location, organizer_name, organizer_contact, '
                . 'event_image, event_status, event_start_date, event_end_date, person_advertise, donor_id) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $event_name,
                $event_description,
                $location,
                $organizer_name,
                $organizer_contact,
                $eventImagePath,
                $event_status,
                $start_normalized,
                $end_normalized,
                $person_advertise,
                $donor_id,
            ]);

            security_log('donor_event_created', ['donor_id' => $donor_id]);
            redirect('/Donor/profile.php');
        } catch (UploadException $e) {
            $errors['event_image'] = $e->getMessage();
        } catch (PDOException $e) {
            if ($newImage !== null) {
                $storedFile = __DIR__ . '/uploads/' . basename($newImage);
                if (is_file($storedFile)) {
                    @unlink($storedFile);
                }
            }
            security_log('donor_event_create_error', ['donor_id' => $donor_id, 'message' => $e->getMessage()]);
            $errors['form'] = 'We could not create the event right now. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Event</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tailwindcss@2.0.0/dist/tailwind.min.css">
    <style>
        /* Optional: Add some styling for the button */
        .view-map-button {
            background-color: #1e3a8a; /* Navy Blue */
            color: white;
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            margin-top: 10px;
        }
        .view-map-button:hover {
            background-color: #2563eb; /* Lighter Blue */
        }

        /* Style for the image preview */
        #image-preview {
            max-width: 200px;
            max-height: 200px;
            margin-top: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 5px;
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="max-w-2xl mx-auto p-6 bg-white shadow-md rounded-md">
        <h2 class="text-2xl font-bold mb-6">Advertise Event</h2>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4" role="alert">
                <?php if (isset($errors['form'])): ?>
                    <p class="font-semibold"><?= e($errors['form']) ?></p>
                <?php else: ?>
                    <p class="font-semibold">Please fix the following issues:</p>
                <?php endif; ?>
                <ul class="list-disc pl-5 mt-1">
                    <?php foreach ($errors as $key => $message): ?>
                        <?php if ($key !== 'form'): ?>
                            <li><?= e($message) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="<?= e(app_url('/add-event.php')) ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <!-- Event Name -->
            <div class="mb-4">
                <label for="event_name" class="block text-sm font-medium text-gray-700">Event Name</label>
                <input type="text" id="event_name" name="event_name" class="w-full p-2 border rounded-md" maxlength="150" value="<?= e($event_name) ?>" required>
            </div>

            <!-- Event Description -->
            <div class="mb-4">
                <label for="event_description" class="block text-sm font-medium text-gray-700">Event Description</label>
                <textarea id="event_description" name="event_description" rows="4" class="w-full p-2 border rounded-md" maxlength="5000"><?= e($event_description) ?></textarea>
            </div>

            <!-- Location -->
            <div class="mb-4">
                <label for="location" class="block text-sm font-medium text-gray-700">Location</label>
                <input type="text" id="location" name="location" class="w-full p-2 border rounded-md" maxlength="255" value="<?= e($location) ?>">
                <!-- "View on Google Maps" Button -->
                <button type="button" id="view-map-button" class="view-map-button">View on Google Maps</button>
            </div>

            <!-- Organizer Name -->
            <div class="mb-4">
                <label for="organizer_name" class="block text-sm font-medium text-gray-700">Organizer Name</label>
                <input type="text" id="organizer_name" name="organizer_name" class="w-full p-2 border rounded-md" maxlength="150" value="<?= e($organizer_name) ?>">
            </div>

            <!-- Organizer Contact -->
            <div class="mb-4">
                <label for="organizer_contact" class="block text-sm font-medium text-gray-700">Organizer Contact</label>
                <input type="text" id="organizer_contact" name="organizer_contact" class="w-full p-2 border rounded-md" maxlength="100" value="<?= e($organizer_contact) ?>">
            </div>

            <!-- Event Image Upload -->
            <div class="mb-4">
                <label for="event_image" class="block text-sm font-medium text-gray-700">Upload Event Image</label>
                <input type="file" id="event_image" name="event_image" class="w-full p-2 border rounded-md" accept="image/jpeg,image/png,image/gif,image/webp">
                <!-- Image Preview -->
                <img id="image-preview" alt="Image Preview" class="mt-2 hidden w-32 h-32 object-cover rounded-md">
            </div>

            <!-- Event Status -->
            <div class="mb-4">
                <label for="event_status" class="block text-sm font-medium text-gray-700">Event Status</label>
                <select id="event_status" name="event_status" class="w-full p-2 border rounded-md" required>
                    <option value="Upcoming"<?= $event_status === 'Upcoming' ? ' selected' : '' ?>>Upcoming</option>
                    <option value="Ongoing"<?= $event_status === 'Ongoing' ? ' selected' : '' ?>>Ongoing</option>
                </select>
            </div>

            <!-- Event Start Date -->
            <div class="mb-4">
                <label for="event_start_date" class="block text-sm font-medium text-gray-700">Event Start Date</label>
                <input type="datetime-local" id="event_start_date" name="event_start_date" class="w-full p-2 border rounded-md" value="<?= e($event_start_input) ?>" required>
            </div>

            <!-- Event End Date -->
            <div class="mb-4">
                <label for="event_end_date" class="block text-sm font-medium text-gray-700">Event End Date</label>
                <input type="datetime-local" id="event_end_date" name="event_end_date" class="w-full p-2 border rounded-md" value="<?= e($event_end_input) ?>" required>
            </div>

            <!-- Person Advertise (Auto-filled) -->
            <div class="mb-4">
                <label for="person_advertise" class="block text-sm font-medium text-gray-700">Person Advertising the Event</label>
                <input type="text" id="person_advertise" class="w-full p-2 border rounded-md" value="<?= e($person_advertise) ?>" readonly>
            </div>

            <!-- Submit Button -->
            <div class="mb-4">
                <button type="submit" class="w-full bg-blue-500 text-white p-2 rounded-md">Advertise Event</button>
            </div>
        </form>
    </div>
    <script>
        (function () {
            const statusSelect = document.getElementById('event_status');
            const startDateInput = document.getElementById('event_start_date');
            const endDateInput = document.getElementById('event_end_date');
            const fileInput = document.getElementById('event_image');
            const preview = document.getElementById('image-preview');
            const mapButton = document.getElementById('view-map-button');

            // Open Google Maps with the entered address
            function viewOnGoogleMaps() {
                const locationInput = document.getElementById('location');
                const location = locationInput ? locationInput.value : '';
                if (location) {
                    const encodedLocation = encodeURIComponent(location);
                    window.open('https://www.google.com/maps/search/?api=1&query=' + encodedLocation, '_blank', 'noopener,noreferrer');
                } else {
                    alert('Please enter a location first.');
                }
            }

            function pad(value) {
                return String(value).padStart(2, '0');
            }

            function formatDate(date) {
                return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
            }

            // Update date input bounds based on the selected event status
            function updateDateInputs() {
                const today = new Date();
                const tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);
                const lastDayOfMonth = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                const todayFormatted = formatDate(today);
                const tomorrowFormatted = formatDate(tomorrow);
                const lastDayFormatted = formatDate(lastDayOfMonth);

                if (statusSelect.value === 'Upcoming') {
                    // For "Upcoming" events, the earliest start is tomorrow
                    startDateInput.min = tomorrowFormatted;
                    startDateInput.max = lastDayFormatted;
                    endDateInput.min = tomorrowFormatted;
                    endDateInput.max = lastDayFormatted;
                } else if (statusSelect.value === 'Ongoing') {
                    // For "Ongoing" events, the earliest start is today
                    startDateInput.min = todayFormatted;
                    startDateInput.max = lastDayFormatted;
                    endDateInput.min = todayFormatted;
                    endDateInput.max = lastDayFormatted;
                } else {
                    startDateInput.removeAttribute('min');
                    startDateInput.removeAttribute('max');
                    endDateInput.removeAttribute('min');
                    endDateInput.removeAttribute('max');
                }

                // Ensure the end date is never before the chosen start date
                if (startDateInput.value) {
                    endDateInput.min = startDateInput.value;
                }
            }

            statusSelect.addEventListener('change', updateDateInputs);
            startDateInput.addEventListener('change', function () {
                if (this.value) {
                    endDateInput.min = this.value;
                }
            });
            updateDateInputs();

            // Display a preview of the selected image
            fileInput.addEventListener('change', function (event) {
                const file = event.target.files && event.target.files[0];
                if (!file) {
                    preview.classList.add('hidden');
                    preview.removeAttribute('src');
                    return;
                }
                const reader = new FileReader();
                reader.onload = function (e) {
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                };
                reader.readAsDataURL(file);
            });

            mapButton.addEventListener('click', viewOnGoogleMaps);
        })();
    </script>
</body>
</html>
