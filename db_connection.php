<?php
/**
 * Legacy database connection helper. New code should call db() from security.php.
 */
require_once __DIR__ . '/security.php';

$pdo = db();
