<?php
/**
 * BeneBox central security bootstrap.
 *
 * Every PHP entry point must require this file before producing output.
 * It replaces all of the copy-pasted session_start() / new PDO(...) blocks
 * that used to be spread across the application.
 *
 * Provided helpers (summary):
 *   e()                         HTML-escape output
 *   db()                        shared PDO connection (exceptions, real prepares)
 *   csrf_token() / csrf_field() / csrf_verify() / require_csrf()
 *   require_role() / login_user() / logout_user()
 *   is_password_hash() / verify_and_rehash_password() / password_policy_error()
 *   verify_secret_answer() / hash_secret_answer()
 *   store_image_upload() / has_upload()
 *   throttle_hit() / throttle_clear()
 *   redirect() / app_url() / abort()
 */

declare(strict_types=1);

define('BENEBOX_ROOT', __DIR__);

if (!defined('BENEBOX_SECURITY_LOADED')) {
    define('BENEBOX_SECURITY_LOADED', true);
}

/* -------------------------------------------------------------------------
 * Configuration and error handling
 * ---------------------------------------------------------------------- */

$GLOBALS['_benebox_config'] = require BENEBOX_ROOT . '/config.php';

/**
 * Read a configuration value.
 *
 * @param string|null $key
 * @param mixed       $default
 * @return mixed
 */
function config(?string $key = null, $default = null)
{
    $config = $GLOBALS['_benebox_config'] ?? [];
    if ($key === null) {
        return $config;
    }
    return array_key_exists($key, $config) ? $config[$key] : $default;
}

$debug = (bool) config('debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');

/**
 * Write a security-relevant event to the PHP error log (never to the page).
 *
 * @param string $event
 * @param array  $context
 */
function security_log(string $event, array $context = []): void
{
    $context['ip'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $line = '[BeneBox] ' . $event;
    if ($context) {
        $json = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json !== false) {
            $line .= ' ' . $json;
        }
    }
    error_log($line);
}

set_exception_handler(static function (Throwable $e): void {
    // Detailed information goes to the log only; visitors get a generic page.
    security_log('unhandled_exception', [
        'type'    => get_class($e),
        'message' => $e->getMessage(),
        'file'    => $e->getFile(),
        'line'    => $e->getLine(),
    ]);

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    if ((bool) config('debug', false)) {
        echo '<pre>' . e((string) $e) . '</pre>';
        return;
    }

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Something went wrong</title></head><body>'
        . '<h1>Something went wrong</h1>'
        . '<p>We could not complete your request. Please try again later.</p>'
        . '</body></html>';
});

/* -------------------------------------------------------------------------
 * Small output / request helpers
 * ---------------------------------------------------------------------- */

/**
 * HTML-escape a value for output in HTML text or attribute context.
 *
 * @param mixed $value
 */
function e($value): string
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Escape a value for safe embedding inside a <script> block (as a JS value).
 *
 * @param mixed $value
 */
function js($value): string
{
    return json_encode(
        $value,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}

/**
 * Fetch a trimmed string from $_POST (or a default).
 */
function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Fetch a trimmed string from $_GET (or a default).
 */
function get_str(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Fetch a positive integer from a request array; returns 0 when invalid.
 *
 * @param array $source
 */
function int_from(array $source, string $key): int
{
    $value = $source[$key] ?? null;
    if (is_int($value)) {
        return $value > 0 ? $value : 0;
    }
    if (is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value))) {
        $int = (int) $value;
        return $int > 0 ? $int : 0;
    }
    return 0;
}

function post_int(string $key): int
{
    return int_from($_POST, $key);
}

function get_int(string $key): int
{
    return int_from($_GET, $key);
}

function is_valid_email(string $email): bool
{
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function normalize_phone(string $phone): string
{
    return preg_replace('/[^0-9+]/', '', $phone) ?? '';
}

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^\+?[0-9]{7,15}$/', $phone);
}

function is_valid_date(string $date): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

/**
 * Base URL path of the application (works at "/" or in a sub-folder such as
 * "/BeneBox"). All generated links go through app_url() so the application
 * no longer breaks when it is not installed at the domain root.
 */
function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if (preg_match('~/(?:Enter|Admin|Donor|Recipient)$~i', $dir, $m)) {
        $dir = substr($dir, 0, -strlen($m[0]));
    }
    $base = rtrim($dir, '/');
    return $base;
}

/**
 * Build an application URL from an app-root-relative path.
 */
function app_url(string $path = ''): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    if ($path === '') {
        return app_base_path() . '/';
    }
    return app_base_path() . '/' . ltrim($path, '/');
}

/**
 * Redirect to an application path and stop. Only same-application paths are
 * accepted, which prevents open-redirect abuse.
 */
function redirect(string $path, int $code = 302): void
{
    if (preg_match('~^https?://~i', $path)) {
        $host = parse_url($path, PHP_URL_HOST);
        $ownHost = $_SERVER['HTTP_HOST'] ?? '';
        if (!$host || strcasecmp($host, preg_replace('/:\d+$/', '', $ownHost)) !== 0) {
            $path = '/';
        }
    }
    header('Location: ' . app_url($path), true, $code);
    exit;
}

/**
 * Stop with an HTTP error and a generic message.
 */
function abort(int $status, string $message = 'Request could not be completed.'): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Error ' . $status . '</title></head><body>'
        . '<h1>Error ' . $status . '</h1><p>' . e($message) . '</p></body></html>';
    exit;
}

/**
 * Send an error for an AJAX/JSON endpoint and stop.
 */
function json_error(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

/* -------------------------------------------------------------------------
 * Security headers and secure session handling
 * ---------------------------------------------------------------------- */

if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // Inline scripts/styles are still used by the legacy pages, so
    // 'unsafe-inline' is required for now; everything else is restricted.
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://code.jquery.com; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "img-src 'self' data: https:; font-src 'self' data: https:; "
        . "connect-src 'self'; frame-src 'self' https://www.google.com https://maps.google.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '43200');
    session_name('BENEBOXSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Enforce idle and absolute session timeouts; rotate the session ID regularly.
if (empty($_SESSION['_public'])) {
    // Marker so that anonymous visitors still get a session-level timeout.
    $_SESSION['_started_at'] = time();
    $_SESSION['_public'] = true;
}
$now = time();
$idleLimit = (int) config('session_idle_timeout', 1800);
$absoluteLimit = (int) config('session_absolute_timeout', 43200);

if (!empty($_SESSION['user_id'])) {
    $last = (int) ($_SESSION['last_activity'] ?? 0);
    $created = (int) ($_SESSION['_created_at'] ?? $now);
    if (($last > 0 && ($now - $last) > $idleLimit) || ($now - $created) > $absoluteLimit) {
        // Expired login: destroy the authentication data but keep a clean
        // session so that CSRF tokens and flash messages still work.
        $wasLoggedIn = true;
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_started_at'] = $now;
        $_SESSION['_public'] = true;
        unset($wasLoggedIn);
    } else {
        $_SESSION['last_activity'] = $now;
        $regenerated = (int) ($_SESSION['_regenerated_at'] ?? 0);
        if ($regenerated === 0 || ($now - $regenerated) > 900) {
            session_regenerate_id(true);
            $_SESSION['_regenerated_at'] = $now;
        }
    }
}

/* -------------------------------------------------------------------------
 * Database
 * ---------------------------------------------------------------------- */

/**
 * Shared PDO connection. Uses real prepared statements and exceptions.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) config('db_host', 'localhost');
    $port = (int) config('db_port', 3306);
    $user = (string) config('db_user', 'root');
    $pass = (string) config('db_pass', '');
    $charset = (string) config('db_charset', 'utf8mb4');

    $configured = trim((string) config('db_name', ''));
    $candidates = $configured !== '' ? [$configured] : ['benebox', 'BeneBox'];
    // Keep a fallback for the alternative casing of the default schema name
    // (the original pages used both "benebox" and "BeneBox").
    if ($configured === '') {
        $candidates = array_values(array_unique([$candidates[0], $candidates[1]]));
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];

    $lastError = null;
    foreach ($candidates as $name) {
        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
            $candidate = new PDO($dsn, $user, $pass, $options);
            $pdo = $candidate;
            return $pdo;
        } catch (PDOException $e) {
            $lastError = $e;
            $mysqlCode = $e->errorInfo[1] ?? null;
            // 1049 = unknown database: try the other spelling.
            if ($mysqlCode !== 1049) {
                break;
            }
        }
    }

    security_log('db_connect_failed', [
        'message' => $lastError ? $lastError->getMessage() : 'unknown',
        'host'    => $host,
        'db'      => implode(',', $candidates),
    ]);
    throw new PDOException('Database connection failed.');
}

/* -------------------------------------------------------------------------
 * CSRF protection
 * ---------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Hidden input for HTML forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate a CSRF token supplied as a POST field or an X-CSRF-Token header.
 * Always compare with hash_equals().
 */
function csrf_verify(): bool
{
    $expected = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    $given = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($given) || $given === '') {
        return false;
    }
    return hash_equals($expected, $given);
}

/**
 * Abort the request unless it is a POST carrying a valid CSRF token.
 */
function require_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_verify()) {
        security_log('csrf_failed', ['script' => $_SERVER['SCRIPT_NAME'] ?? '']);
        abort(403, 'Your request could not be verified. Please reload the page and try again.');
    }
}

/* -------------------------------------------------------------------------
 * Authentication / authorisation
 * ---------------------------------------------------------------------- */

function login_path_for(string $role): string
{
    switch ($role) {
        case 'admin':
            return '/Enter/login-admin.php';
        case 'recipient':
            return '/Enter/login-recipient.php';
        case 'donor':
        default:
            return '/Enter/login-donor.php';
    }
}

/**
 * Establish an authenticated session: new session ID, fresh CSRF token,
 * canonical identity keys and timeout bookkeeping.
 *
 * Expected keys: user_role, user_id (plus any role-specific IDs/names).
 */
function login_user(array $data): void
{
    $role = (string) ($data['user_role'] ?? '');
    if (!in_array($role, ['donor', 'recipient', 'admin'], true)) {
        throw new InvalidArgumentException('Unknown role.');
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION = [];
    foreach ($data as $key => $value) {
        $_SESSION[$key] = $value;
    }
    $now = time();
    $_SESSION['user_role'] = $role;
    $_SESSION['last_activity'] = $now;
    $_SESSION['_created_at'] = $now;
    $_SESSION['_regenerated_at'] = $now;
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
}

function current_user_id(): int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

function current_role(): string
{
    return isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';
}

/**
 * Require an authenticated user with the given role. Anonymous visitors are
 * redirected to the matching login page; logged-in users with the wrong role
 * receive 403. Role-specific session IDs are also verified.
 */
function require_role(string $role, bool $json = false): void
{
    $valid = false;
    if (current_role() === $role && current_user_id() > 0) {
        if ($role === 'admin') {
            $valid = !empty($_SESSION['admin_id']);
        } elseif ($role === 'donor') {
            $valid = !empty($_SESSION['donor_id']);
        } elseif ($role === 'recipient') {
            $valid = !empty($_SESSION['recipient_id']);
        }
    }

    if ($valid) {
        return;
    }

    if (!empty($_SESSION['user_role']) && current_role() !== '') {
        // Someone is logged in, just not with the required role.
        if ($json) {
            json_error(403, 'You do not have permission to perform this action.');
        }
        abort(403, 'You do not have permission to access this page.');
    }

    if ($json) {
        json_error(401, 'Authentication required.');
    }
    redirect(login_path_for($role));
}

/**
 * Remove all authentication data and expire the session cookie.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/* -------------------------------------------------------------------------
 * Passwords and security answers
 * ---------------------------------------------------------------------- */

function password_policy_error(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    // bcrypt (the default algorithm) only uses the first 72 bytes.
    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    return null;
}

/**
 * True when a stored value looks like a password_hash()/crypt() output rather
 * than a legacy plain-text secret.
 */
function is_password_hash(string $stored): bool
{
    return (bool) preg_match('/^\$(?:2[abxy]|argon2(?:id|i))\$/', $stored);
}

/**
 * Verify a password against a stored hash, or against a legacy plain-text
 * value. Returns true on success. When the stored value was plain text or the
 * hash uses outdated parameters, it is transparently upgraded.
 */
function verify_and_rehash_password(
    PDO $pdo,
    string $table,
    string $idColumn,
    $id,
    string $column,
    string $input,
    string $stored
): bool {
    if ($stored === '' || $input === '') {
        return false;
    }

    $ok = false;
    $needsUpgrade = false;

    if (is_password_hash($stored)) {
        $ok = password_verify($input, $stored);
        if ($ok && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            $needsUpgrade = true;
        }
    } else {
        // Legacy account: the old code stored passwords in clear text.
        $ok = hash_equals($stored, $input);
        $needsUpgrade = $ok;
    }

    if (!$ok) {
        return false;
    }

    if ($needsUpgrade) {
        try {
            update_secret_column($pdo, $table, $idColumn, $id, $column, password_hash($input, PASSWORD_DEFAULT));
        } catch (Throwable $e) {
            // A failed upgrade must not lock the user out of their account.
            security_log('password_rehash_failed', ['table' => $table, 'message' => $e->getMessage()]);
        }
    }
    return true;
}

/**
 * Update one whitelisted column in a whitelisted table.
 */
function update_secret_column(PDO $pdo, string $table, string $idColumn, $id, string $column, string $newHash): void
{
    foreach ([$table, $idColumn, $column] as $identifier) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException('Invalid identifier.');
        }
    }
    $sql = "UPDATE `{$table}` SET `{$column}` = ? WHERE `{$idColumn}` = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$newHash, $id]);
}

function normalize_security_answer(string $answer): string
{
    $answer = trim($answer);
    return function_exists('mb_strtolower') ? mb_strtolower($answer, 'UTF-8') : strtolower($answer);
}

function hash_secret_answer(string $answer): string
{
    return password_hash(normalize_security_answer($answer), PASSWORD_DEFAULT);
}

/**
 * Verify a security answer. Supports hashed answers and legacy plain-text
 * answers (compared case-insensitively, like the original queries).
 */
function verify_secret_answer(string $input, string $stored): bool
{
    $normalized = normalize_security_answer($input);
    if ($normalized === '' || $stored === '') {
        return false;
    }
    if (is_password_hash($stored)) {
        return password_verify($normalized, $stored);
    }
    return hash_equals(normalize_security_answer($stored), $normalized);
}

/**
 * Upgrade a legacy plain-text or outdated security-answer hash.
 */
function rehash_secret_answer_if_needed(
    PDO $pdo,
    string $table,
    string $idColumn,
    $id,
    string $column,
    string $plainAnswer,
    string $stored
): void {
    $needsUpgrade = !is_password_hash($stored)
        || (verify_secret_answer($plainAnswer, $stored) && password_needs_rehash($stored, PASSWORD_DEFAULT));
    if ($needsUpgrade) {
        try {
            update_secret_column($pdo, $table, $idColumn, $id, $column, hash_secret_answer($plainAnswer));
        } catch (Throwable $e) {
            security_log('answer_rehash_failed', ['table' => $table, 'message' => $e->getMessage()]);
        }
    }
}

/* -------------------------------------------------------------------------
 * Brute-force throttling (database-free, works on any MySQL schema)
 * ---------------------------------------------------------------------- */

function throttle_dir(): string
{
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'benebox_throttle';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

/**
 * Record an attempt for $key. Returns false once $maxAttempts have been
 * reached inside $windowSeconds.
 */
function throttle_hit(string $key, int $maxAttempts, int $windowSeconds): bool
{
    $dir = throttle_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return true; // Fail open: a broken temp dir must not block logins.
    }
    $path = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        return true;
    }
    $allowed = true;
    try {
        if (!flock($handle, LOCK_EX)) {
            return true;
        }
        $raw = stream_get_contents($handle);
        $attempts = [];
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $attempts = $decoded;
            }
        }
        $now = time();
        $attempts = array_values(array_filter($attempts, static function ($ts) use ($now, $windowSeconds): bool {
            return is_int($ts) && ($ts > $now - $windowSeconds);
        }));

        if (count($attempts) >= $maxAttempts) {
            $allowed = false;
        } else {
            $attempts[] = $now;
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($attempts));
        fflush($handle);
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }
    return $allowed;
}

/**
 * Clear the attempt counter for $key (e.g. after a successful login).
 */
function throttle_clear(string $key): void
{
    $path = throttle_dir() . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    if (is_file($path)) {
        @unlink($path);
    }
}

function client_ip(): string
{
    // Do not trust X-Forwarded-For here; it is attacker-controlled unless a
    // trusted reverse proxy rewrites it.
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

/* -------------------------------------------------------------------------
 * File uploads (images only)
 * ---------------------------------------------------------------------- */

function has_upload(string $field): bool
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return false;
    }
    $error = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
    return is_int($error) && $error !== UPLOAD_ERR_NO_FILE;
}

function upload_error_message(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'The image is too large.';
        case UPLOAD_ERR_PARTIAL:
            return 'The image was only partially uploaded. Please try again.';
        case UPLOAD_ERR_NO_FILE:
            return 'No image was selected.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
        default:
            return 'The image could not be uploaded. Please try again.';
    }
}

class UploadException extends RuntimeException
{
}

/**
 * Validate and store an uploaded image under $uploadDir with a random file
 * name. Only real JPEG, PNG, GIF and WebP images are accepted. The stored
 * file name (not the user-supplied name) is returned.
 *
 * @throws RuntimeException with a message that is safe to show to the user
 */
function store_image_upload(string $field, string $uploadDir, ?int $maxBytes = null): string
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        throw new UploadException('No image was selected.');
    }
    $file = $_FILES[$field];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($error) || $error !== UPLOAD_ERR_OK) {
        throw new UploadException(upload_error_message(is_int($error) ? $error : UPLOAD_ERR_EXTENSION));
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
        throw new UploadException('The image could not be uploaded. Please try again.');
    }

    $maxBytes = $maxBytes ?? (int) config('upload_max_bytes', 5 * 1024 * 1024);
    $size = @filesize($tmp);
    if ($size === false || $size <= 0) {
        throw new UploadException('The uploaded image is empty.');
    }
    if ($size > $maxBytes) {
        throw new UploadException('The image is too large (maximum ' . (int) floor($maxBytes / 1048576) . ' MB).');
    }

    // Detect the real type from file contents; never trust the client's
    // extension or Content-Type header.
    $info = @getimagesize($tmp);
    if ($info === false) {
        throw new UploadException('The uploaded file is not a valid image.');
    }
    $imageType = $info[2] ?? 0;
    $allowed = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    if (!isset($allowed[$imageType])) {
        throw new UploadException('Only JPG, PNG, GIF and WebP images are allowed.');
    }
    $extension = $allowed[$imageType];
    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    if ($width <= 0 || $height <= 0 || $width > 8000 || $height > 8000) {
        throw new UploadException('The image dimensions are not acceptable.');
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = @finfo_file($finfo, $tmp);
            finfo_close($finfo);
            $allowedMimes = [
                'image/jpeg' => true,
                'image/png'  => true,
                'image/gif'  => true,
                'image/webp' => true,
            ];
            if (!is_string($mime) || !isset($allowedMimes[$mime])) {
                throw new UploadException('The uploaded file is not a valid image.');
            }
            // Make sure the declared type matches the detected MIME type.
            $typeToMime = [
                IMAGETYPE_JPEG => ['image/jpeg'],
                IMAGETYPE_PNG  => ['image/png'],
                IMAGETYPE_GIF  => ['image/gif'],
                IMAGETYPE_WEBP => ['image/webp'],
            ];
            if (!in_array($mime, $typeToMime[$imageType] ?? [], true)) {
                throw new UploadException('The uploaded file is not a valid image.');
            }
        }
    }

    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        throw new UploadException('Uploads are temporarily unavailable.');
    }
    if (!is_writable($uploadDir)) {
        throw new UploadException('Uploads are temporarily unavailable.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;
    if (!@move_uploaded_file($tmp, $destination)) {
        throw new UploadException('The image could not be saved. Please try again.');
    }
    @chmod($destination, 0644);
    return $fileName;
}

/**
 * Build a safe public URL for an uploaded image stored relative to the
 * application root, e.g. image_url('Donor/uploads', $fileName).
 */
function image_url(string $directory, ?string $fileName): string
{
    if ($fileName === null || $fileName === '') {
        return '';
    }
    // Only ever emit a plain file name component from the database value.
    $base = basename(str_replace('\\', '/', $fileName));
    return app_url('/' . trim($directory, '/') . '/' . rawurlencode($base));
}
