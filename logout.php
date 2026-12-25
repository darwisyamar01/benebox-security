<?php
require_once __DIR__ . '/../security.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf();
    logout_user();
    redirect('/Enter/login-recipient.php');
}

redirect('/Recipient/homepage.php');
