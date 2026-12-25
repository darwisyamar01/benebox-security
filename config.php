<?php
/**
 * BeneBox configuration.
 *
 * Values can be overridden with environment variables so that credentials do
 * not have to be edited into source files on every deployment.
 *
 *   BENEBOX_DB_HOST, BENEBOX_DB_PORT, BENEBOX_DB_NAME,
 *   BENEBOX_DB_USER, BENEBOX_DB_PASS, BENEBOX_DEBUG
 *
 * The defaults below match a stock XAMPP/WAMP development install
 * (MySQL on localhost, user "root", empty password). Change them for any
 * deployment that is reachable by other people.
 */

$env = static function (string $name, $default = null) {
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
};

return [
    // Database
    'db_host'    => $env('BENEBOX_DB_HOST', 'localhost'),
    'db_port'    => (int) $env('BENEBOX_DB_PORT', 3306),
    // Leave empty to auto-detect between the two spellings used by the legacy
    // code ("benebox" and "BeneBox").
    'db_name'    => $env('BENEBOX_DB_NAME', ''),
    'db_user'    => $env('BENEBOX_DB_USER', 'root'),
    'db_pass'    => (string) getenv('BENEBOX_DB_PASS'),
    'db_charset' => 'utf8mb4',

    // Set BENEBOX_DEBUG=1 only on a local development machine.
    'debug'      => (bool) $env('BENEBOX_DEBUG', false),

    // Session lifetime (seconds).
    'session_idle_timeout'    => 1800,      // 30 minutes without activity
    'session_absolute_timeout'=> 43200,     // 12 hours since login

    // Uploaded images.
    'upload_max_bytes' => 5 * 1024 * 1024,  // 5 MB
];
