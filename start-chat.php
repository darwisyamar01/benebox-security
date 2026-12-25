<?php
require_once __DIR__ . '/../security.php';
require_role('recipient');

$recipient_id = current_user_id();
$is_post = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

$donor_id = get_int('donor_id');
if ($is_post) {
    require_csrf();
    if (post_int('donor_id') > 0) {
        $donor_id = post_int('donor_id');
    }
}
if ($donor_id <= 0) {
    abort(400, 'Invalid donor.');
}

$recipient_name = 'Recipient';
$donor = null;
$messages = [];
$error_message = '';
$message_text = '';

try {
    $pdo = db();

    $stmt = $pdo->prepare('SELECT donor_id, name FROM donor WHERE donor_id = ?');
    $stmt->execute([$donor_id]);
    $donor = $stmt->fetch();
    if (!$donor) {
        abort(404, 'Donor not found.');
    }

    $stmt = $pdo->prepare('SELECT name FROM recipient WHERE id = ?');
    $stmt->execute([$recipient_id]);
    $nameFromDb = $stmt->fetchColumn();
    if (is_string($nameFromDb) && $nameFromDb !== '') {
        $recipient_name = $nameFromDb;
    }

    if ($is_post) {
        $message_text = post_str('message');
        if ($message_text === '') {
            $error_message = 'Please type a message.';
        } elseif (strlen($message_text) > 2000) {
            $error_message = 'Messages must be 2000 characters or fewer.';
        }

        if ($error_message === '') {
            // sender_id is always the logged-in recipient; the donor must exist.
            $stmt = $pdo->prepare(
                'INSERT INTO messages (sender_id, receiver_id, message, `timestamp`)
                 VALUES (?, ?, ?, NOW())'
            );
            $stmt->execute([$recipient_id, $donor_id, $message_text]);
            security_log('recipient_message_sent', [
                'recipient_id' => $recipient_id,
                'donor_id'     => $donor_id,
            ]);
            redirect('/Recipient/start-chat.php?donor_id=' . $donor_id);
        }
    }

    // Only load the conversation between this recipient and this donor.
    $stmt = $pdo->prepare(
        'SELECT sender_id, receiver_id, message, `timestamp`
         FROM messages
         WHERE (sender_id = ? AND receiver_id = ?)
            OR (sender_id = ? AND receiver_id = ?)
         ORDER BY `timestamp` ASC'
    );
    $stmt->execute([$recipient_id, $donor_id, $donor_id, $recipient_id]);
    $messages = $stmt->fetchAll();
} catch (PDOException $e) {
    security_log('recipient_chat_error', ['message' => $e->getMessage()]);
    $error_message = 'We could not load or send messages right now. Please try again later.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Start Chat</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f9f9f9;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        .chat-box {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 20px;
            max-height: 400px;
            overflow-y: auto;
            background-color: #f7f7f7;
        }
        .message {
            margin-bottom: 15px;
            padding: 10px;
            border-radius: 6px;
            background-color: #e0e0e0;
        }
        .message strong {
            color: #333;
        }
        .message p {
            margin: 5px 0;
        }
        .message small {
            font-size: 0.8rem;
            color: #888;
        }
        textarea {
            width: 100%;
            height: 100px;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #ccc;
            margin-bottom: 15px;
            resize: none;
        }
        button {
            padding: 10px 15px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
        }
        button:hover {
            background-color: #45a049;
        }
        .error {
            background-color: #fee2e2;
            color: #b91c1c;
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>

    <div class="container">
        <h1>Chat with Donor<?= $donor ? ': ' . e($donor['name']) : '' ?></h1>

        <?php if ($error_message !== ''): ?>
            <div class="error"><?= e($error_message) ?></div>
        <?php endif; ?>

        <div class="chat-box">
            <?php if (!empty($messages)): ?>
                <?php foreach ($messages as $message): ?>
                    <?php
                    $senderName = ((int) $message['sender_id'] === $recipient_id)
                        ? $recipient_name
                        : (string) ($donor['name'] ?? 'Donor');
                    ?>
                    <div class="message">
                        <strong><?= e($senderName) ?>:</strong>
                        <p><?= e($message['message'] ?? '') ?></p>
                        <small><?= e((string) ($message['timestamp'] ?? '')) ?></small>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p>No messages yet.</p>
            <?php endif; ?>
        </div>

        <?php if ($donor !== null): ?>
            <form method="POST" action="<?= e(app_url('/Recipient/start-chat.php?donor_id=' . (int) $donor_id)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="donor_id" value="<?= (int) $donor_id ?>">
                <textarea name="message" maxlength="2000" placeholder="Type your message..." required><?= e($message_text) ?></textarea>
                <button type="submit">Send Message</button>
            </form>
        <?php endif; ?>
    </div>

</body>
</html>
