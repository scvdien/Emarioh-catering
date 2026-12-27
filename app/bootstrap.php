<?php
declare(strict_types=1);

const EMARIOH_BASE_PATH = __DIR__ . '/..';
const EMARIOH_DEFAULT_STORAGE_PATH = EMARIOH_BASE_PATH . '/storage';
const EMARIOH_DEFAULT_DB_HOST = '127.0.0.1';
const EMARIOH_DEFAULT_DB_PORT = 3306;
const EMARIOH_DEFAULT_DB_NAME = '';
const EMARIOH_DEFAULT_DB_USER = '';
const EMARIOH_DEFAULT_DB_PASS = '';
const EMARIOH_REMEMBER_COOKIE = 'emarioh_remember';
const EMARIOH_OTP_TTL = 300;
const EMARIOH_OTP_VERIFIED_TTL = 600;
const EMARIOH_REMEMBER_TTL = 2592000;
const EMARIOH_DEVELOPMENT_MODE = false;

date_default_timezone_set('Asia/Manila');

emarioh_enforce_https_request();
emarioh_send_dynamic_no_cache_headers();
emarioh_send_security_headers();

if (!defined('EMARIOH_SKIP_SESSION_BOOTSTRAP') || EMARIOH_SKIP_SESSION_BOOTSTRAP !== true) {
    emarioh_prepare_storage_paths();
    emarioh_start_session();
}

function emarioh_send_dynamic_no_cache_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    $scriptName = strtolower(trim((string) ($_SERVER['SCRIPT_NAME'] ?? '')));

    if ($scriptName !== '' && str_ends_with($scriptName, '/media.php')) {
        return;
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function emarioh_send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    // 1. Prevent Clickjacking (framing by external malicious sites)
    header('X-Frame-Options: SAMEORIGIN');

    // 2. Prevent MIME-type sniffing
    header('X-Content-Type-Options: nosniff');

    // 3. Referrer Policy
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // 4. Permissions Policy - restrict access to hardware sensors/APIs
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    // 5. Cross-Site Scripting protection for legacy browsers
    header('X-XSS-Protection: 1; mode=block');

    $scriptName = strtolower(trim((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($scriptName !== '' && str_ends_with($scriptName, '/media.php')) {
        return;
    }

    // 6. Content Security Policy (CSP)
    // Secures against XSS and code injection while allowing local assets and Google Fonts.
    $cspDirectives = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com data:",
        "img-src 'self' data: blob:",
        "connect-src 'self' https://api.paymongo.com https://api.semaphore.co",
        "frame-ancestors 'self'",
        "form-action 'self' https://*.paymongo.com",
        "base-uri 'self'",
        "object-src 'none'",
    ];

    header('Content-Security-Policy: ' . implode('; ', $cspDirectives));
}

function emarioh_config(): array
{
    static $config = null;

    if (is_array($config)) {
        return $config;
    }

    $config = emarioh_runtime_config();
    return $config;
}

function emarioh_local_config_path(): string
{
    return EMARIOH_BASE_PATH . '/app/config.local.php';
}

function emarioh_runtime_config(): array
{
    static $runtimeConfig = null;

    if (is_array($runtimeConfig)) {
        return $runtimeConfig;
    }

    $config = [
        'development_mode' => EMARIOH_DEVELOPMENT_MODE,
        'app' => [
            'url' => '',
            'force_https' => false,
        ],
        'storage' => [
            'path' => EMARIOH_DEFAULT_STORAGE_PATH,
            'session_path' => EMARIOH_DEFAULT_STORAGE_PATH . '/sessions',
        ],
        'database' => [
            'host' => EMARIOH_DEFAULT_DB_HOST,
            'port' => EMARIOH_DEFAULT_DB_PORT,
            'name' => EMARIOH_DEFAULT_DB_NAME,
            'user' => EMARIOH_DEFAULT_DB_USER,
            'password' => EMARIOH_DEFAULT_DB_PASS,
            'auto_create' => false,
        ],
        'sms' => [
            'enabled' => false,
            'booking_status_enabled' => false,
            'provider' => 'semaphore',
            'semaphore' => [
                'api_key' => '',
                'endpoint' => 'https://api.semaphore.co/api/v4/otp',
                'messages_endpoint' => 'https://api.semaphore.co/api/v4/messages',
                'sender_name' => '',
                'timeout_seconds' => 15,
            ],
        ],
        'paymongo' => [
            'enabled' => false,
            'secret_key' => '',
            'public_key' => '',
            'webhook_secret' => '',
            'api_base' => 'https://api.paymongo.com/v1',
            'timeout_seconds' => 20,
        ],
    ];

    $localConfig = emarioh_load_local_config();

    if ($localConfig !== []) {
        $config = array_replace_recursive($config, $localConfig);
    }

    $config['development_mode'] = emarioh_env_bool(
        'EMARIOH_DEVELOPMENT_MODE',
        (bool) ($config['development_mode'] ?? EMARIOH_DEVELOPMENT_MODE)
    );
    $config['app']['url'] = rtrim(emarioh_env_string(
        'EMARIOH_APP_URL',
        trim((string) ($config['app']['url'] ?? ''))
    ), '/');
    $config['app']['force_https'] = emarioh_env_bool(
        'EMARIOH_FORCE_HTTPS',
        (bool) ($config['app']['force_https'] ?? false)
    );

    $storagePath = emarioh_resolve_path(
        emarioh_env_string('EMARIOH_STORAGE_PATH', (string) ($config['storage']['path'] ?? '')),
        EMARIOH_DEFAULT_STORAGE_PATH
    );
    $sessionPath = emarioh_resolve_path(
        emarioh_env_string('EMARIOH_SESSION_PATH', (string) ($config['storage']['session_path'] ?? '')),
        $storagePath . DIRECTORY_SEPARATOR . 'sessions'
    );
    $config['storage']['path'] = $storagePath;
    $config['storage']['session_path'] = $sessionPath;

    $config['database']['host'] = emarioh_env_string(
        'EMARIOH_DB_HOST',
        trim((string) ($config['database']['host'] ?? EMARIOH_DEFAULT_DB_HOST))
    );
    $config['database']['port'] = max(1, (int) emarioh_env_string(
        'EMARIOH_DB_PORT',
        (string) ($config['database']['port'] ?? EMARIOH_DEFAULT_DB_PORT)
    ));
    $config['database']['name'] = trim((string) emarioh_env_string(
        'EMARIOH_DB_NAME',
        trim((string) ($config['database']['name'] ?? EMARIOH_DEFAULT_DB_NAME))
    ));
    $config['database']['user'] = trim((string) emarioh_env_string(
        'EMARIOH_DB_USER',
        trim((string) ($config['database']['user'] ?? EMARIOH_DEFAULT_DB_USER))
    ));
    $config['database']['password'] = emarioh_env_string(
        'EMARIOH_DB_PASS',
        (string) ($config['database']['password'] ?? EMARIOH_DEFAULT_DB_PASS)
    );
    $config['database']['auto_create'] = emarioh_env_bool(
        'EMARIOH_DB_AUTO_CREATE',
        (bool) ($config['database']['auto_create'] ?? false)
    );
    $databaseManageSchemaDefault = array_key_exists('manage_schema', $config['database'])
        ? (bool) ($config['database']['manage_schema'] ?? false)
        : (emarioh_runtime_looks_local() || (bool) ($config['development_mode'] ?? EMARIOH_DEVELOPMENT_MODE));
    $config['database']['manage_schema'] = emarioh_env_bool(
        'EMARIOH_DB_MANAGE_SCHEMA',
        $databaseManageSchemaDefault
    );

    emarioh_validate_runtime_config($config);

    $runtimeConfig = $config;
    return $runtimeConfig;
}

function emarioh_load_local_config(): array
{
    static $localConfig = null;

    if (is_array($localConfig)) {
        return $localConfig;
    }

    $localConfigPath = emarioh_local_config_path();

    if (!is_file($localConfigPath)) {
        $localConfig = [];
        return $localConfig;
    }

    $loadedConfig = require $localConfigPath;
    $localConfig = is_array($loadedConfig) ? $loadedConfig : [];

    return $localConfig;
}

function emarioh_env_string(string $name, string $default = ''): string
{
    $value = getenv($name);

    if ($value !== false) {
        return (string) $value;
    }

    if (array_key_exists($name, $_ENV)) {
        return (string) $_ENV[$name];
    }

    if (array_key_exists($name, $_SERVER)) {
        return (string) $_SERVER[$name];
    }

    return $default;
}

function emarioh_value_looks_like_placeholder(string $value): bool
{
    $normalizedValue = strtolower(trim($value));

    if ($normalizedValue === '') {
        return false;
    }

    return str_contains($normalizedValue, 'replace-with')
        || str_contains($normalizedValue, 'paste-your')
        || str_contains($normalizedValue, 'example.com')
        || str_contains($normalizedValue, 'your-domain')
        || str_contains($normalizedValue, 'your-database-password');
}

function emarioh_ip_is_local_or_private(string $ipAddress): bool
{
    $normalizedIp = trim($ipAddress);

    if ($normalizedIp === '') {
        return false;
    }

    if (in_array($normalizedIp, ['127.0.0.1', '::1'], true)) {
        return true;
    }

    return preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $normalizedIp) === 1;
}

function emarioh_runtime_looks_local(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }

    $normalizedBasePath = strtolower(str_replace('\\', '/', EMARIOH_BASE_PATH));

    if (str_contains($normalizedBasePath, '/xampp/htdocs/')
        || str_contains($normalizedBasePath, '/mamp/htdocs/')
    ) {
        return true;
    }

    $hostCandidates = [
        trim((string) ($_SERVER['HTTP_HOST'] ?? '')),
        trim((string) ($_SERVER['SERVER_NAME'] ?? '')),
    ];

    foreach ($hostCandidates as $hostCandidate) {
        $normalizedHost = strtolower(trim((string) preg_replace('/:\d+$/', '', $hostCandidate)));

        if ($normalizedHost === '') {
            continue;
        }

        if (in_array($normalizedHost, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        if (preg_match('/(?:^|\.)((test|local|localhost))$/', $normalizedHost) === 1) {
            return true;
        }
    }

    $ipCandidates = [
        trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
    ];

    foreach ($ipCandidates as $ipCandidate) {
        if (emarioh_ip_is_local_or_private($ipCandidate)) {
            return true;
        }
    }

    return false;
}

function emarioh_validate_runtime_config(array $config): void
{
    if ((bool) ($config['development_mode'] ?? EMARIOH_DEVELOPMENT_MODE)) {
        return;
    }

    $databaseConfig = is_array($config['database'] ?? null) ? $config['database'] : [];
    $databaseHost = strtolower(trim((string) ($databaseConfig['host'] ?? '')));
    $databaseName = trim((string) ($databaseConfig['name'] ?? ''));
    $databaseUser = trim((string) ($databaseConfig['user'] ?? ''));
    $databasePassword = (string) ($databaseConfig['password'] ?? '');
    $appConfig = is_array($config['app'] ?? null) ? $config['app'] : [];
    $configuredAppUrl = trim((string) ($appConfig['url'] ?? ''));
    $appForceHttps = (bool) ($appConfig['force_https'] ?? false);
    $configuredAppScheme = $configuredAppUrl !== ''
        ? strtolower(trim((string) parse_url($configuredAppUrl, PHP_URL_SCHEME)))
        : '';
    $configuredAppHost = $configuredAppUrl !== ''
        ? trim((string) parse_url($configuredAppUrl, PHP_URL_HOST))
        : '';
    $isLocalRuntime = emarioh_runtime_looks_local();
    $missingKeys = [];
    $placeholderKeys = [];
    $invalidKeys = [];

    if ($databaseName === '') {
        $missingKeys[] = 'database.name';
    }

    if ($databaseUser === '') {
        $missingKeys[] = 'database.user';
    }

    if (emarioh_value_looks_like_placeholder($databaseHost)) {
        $placeholderKeys[] = 'database.host';
    }

    if (emarioh_value_looks_like_placeholder($databaseName)) {
        $placeholderKeys[] = 'database.name';
    }

    if (emarioh_value_looks_like_placeholder($databaseUser)) {
        $placeholderKeys[] = 'database.user';
    }

    if (emarioh_value_looks_like_placeholder($databasePassword)) {
        $placeholderKeys[] = 'database.password';
    }

    if ($configuredAppUrl !== '' && emarioh_value_looks_like_placeholder($configuredAppUrl)) {
        $placeholderKeys[] = 'app.url';
    }

    if ($configuredAppUrl !== '' && (
        !emarioh_is_absolute_url($configuredAppUrl)
        || !in_array($configuredAppScheme, ['http', 'https'], true)
        || $configuredAppHost === ''
    )) {
        $invalidKeys[] = 'app.url';
    }

    $usesLocalXamppDatabaseDefaults = in_array($databaseHost, ['127.0.0.1', 'localhost'], true)
        && $databaseName === 'emarioh_catering_db'
        && $databaseUser === 'root'
        && $databasePassword === '';

    if (!$isLocalRuntime) {
        if ($configuredAppUrl === '') {
            $missingKeys[] = 'app.url';
        } elseif ($configuredAppScheme !== 'https') {
            $invalidKeys[] = 'app.url (must use https)';
        }

        if (!$appForceHttps) {
            $invalidKeys[] = 'app.force_https';
        }
    } elseif ($appForceHttps && $configuredAppUrl !== '' && $configuredAppScheme !== 'https') {
        $invalidKeys[] = 'app.url (must use https when app.force_https is true)';
    }

    if ($missingKeys === [] && $placeholderKeys === [] && $invalidKeys === [] && (!$usesLocalXamppDatabaseDefaults || $isLocalRuntime)) {
        return;
    }

    $message = 'Runtime configuration is incomplete for live hosting. ';

    if (is_file(emarioh_local_config_path())) {
        $message .= 'Update app/config.local.php or the EMARIOH_APP_URL, EMARIOH_FORCE_HTTPS, and EMARIOH_DB_* environment variables before serving this site outside localhost.';
    } else {
        $message .= 'Create app/config.local.php from app/config.local.php.example or set the EMARIOH_APP_URL, EMARIOH_FORCE_HTTPS, and EMARIOH_DB_* environment variables before serving this site outside localhost.';
    }

    if ($missingKeys !== []) {
        $message .= ' Missing: ' . implode(', ', $missingKeys) . '.';
    }

    if ($placeholderKeys !== []) {
        $message .= ' Replace placeholder values in: ' . implode(', ', array_unique($placeholderKeys)) . '.';
    }

    if ($invalidKeys !== []) {
        $message .= ' Invalid or missing live app settings: ' . implode(', ', array_unique($invalidKeys)) . '.';
    }

    if ($usesLocalXamppDatabaseDefaults && !$isLocalRuntime) {
        $message .= ' Local XAMPP database defaults are still active.';
    }

    throw new RuntimeException($message);
}

function emarioh_env_bool(string $name, bool $default = false): bool
{
    $rawValue = emarioh_env_string($name, '');

    if ($rawValue === '') {
        return $default;
    }

    $parsedValue = filter_var($rawValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    return $parsedValue === null ? $default : $parsedValue;
}

function emarioh_is_absolute_url(string $value): bool
{
    return preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', trim($value)) === 1;
}

function emarioh_resolve_path(string $path, string $defaultPath): string
{
    $normalizedPath = trim($path);

    if ($normalizedPath === '') {
        $normalizedPath = $defaultPath;
    }

    $normalizedPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $normalizedPath);

    if (preg_match('/^[A-Za-z]:[\\\\\\/]/', $normalizedPath) === 1
        || str_starts_with($normalizedPath, '/')
        || str_starts_with($normalizedPath, '\\\\')
    ) {
        $resolvedAbsolutePath = realpath($normalizedPath);
        return $resolvedAbsolutePath !== false ? $resolvedAbsolutePath : $normalizedPath;
    }

    $resolvedRelativePath = EMARIOH_BASE_PATH . DIRECTORY_SEPARATOR . ltrim($normalizedPath, "\\/");
    $resolvedAbsolutePath = realpath($resolvedRelativePath);

    return $resolvedAbsolutePath !== false ? $resolvedAbsolutePath : $resolvedRelativePath;
}

function emarioh_storage_path(): string
{
    return (string) (emarioh_config()['storage']['path'] ?? EMARIOH_DEFAULT_STORAGE_PATH);
}

function emarioh_ensure_directory_exists(string $path, string $errorMessage): void
{
    if (!is_dir($path)
        && !mkdir($path, 0775, true)
        && !is_dir($path)
    ) {
        throw new RuntimeException($errorMessage);
    }
}

function emarioh_session_path(): string
{
    return (string) (emarioh_config()['storage']['session_path'] ?? (emarioh_storage_path() . DIRECTORY_SEPARATOR . 'sessions'));
}

function emarioh_prepare_storage_paths(): void
{
    $sessionPath = emarioh_session_path();
    emarioh_ensure_directory_exists(
        $sessionPath,
        'Session storage directory could not be created. Check session_path and write permissions.'
    );
}

function emarioh_is_development_mode(): bool
{
    return (bool) (emarioh_config()['development_mode'] ?? EMARIOH_DEVELOPMENT_MODE);
}

function emarioh_database_config(): array
{
    $databaseConfig = emarioh_config()['database'] ?? [];

    return [
        'host' => trim((string) ($databaseConfig['host'] ?? EMARIOH_DEFAULT_DB_HOST)),
        'port' => max(1, (int) ($databaseConfig['port'] ?? EMARIOH_DEFAULT_DB_PORT)),
        'name' => trim((string) ($databaseConfig['name'] ?? EMARIOH_DEFAULT_DB_NAME)),
        'user' => trim((string) ($databaseConfig['user'] ?? EMARIOH_DEFAULT_DB_USER)),
        'password' => (string) ($databaseConfig['password'] ?? EMARIOH_DEFAULT_DB_PASS),
        'auto_create' => (bool) ($databaseConfig['auto_create'] ?? false),
        'manage_schema' => (bool) ($databaseConfig['manage_schema'] ?? (emarioh_runtime_looks_local() || emarioh_is_development_mode())),
    ];
}

function emarioh_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = emarioh_request_is_https();

    session_name('emarioh_session');
    session_save_path(emarioh_session_path());
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function emarioh_db_server(): PDO
{
    static $serverDb = null;

    if ($serverDb instanceof PDO) {
        return $serverDb;
    }

    $serverDb = emarioh_create_database_connection(false);

    return $serverDb;
}

function emarioh_db(): PDO
{
    static $db = null;

    if ($db instanceof PDO) {
        return $db;
    }

    $databaseConfig = emarioh_database_config();

    if ($databaseConfig['auto_create']) {
        emarioh_ensure_database_exists(emarioh_db_server(), (string) $databaseConfig['name']);
    }

    $db = emarioh_create_database_connection(true);

    if (!empty($databaseConfig['manage_schema'])) {
        emarioh_ensure_schema($db);
    } else {
        emarioh_assert_schema_is_ready($db);
    }

    emarioh_cleanup_expired_records($db);

    return $db;
}

function emarioh_create_database_connection(bool $withDatabase = true): PDO
{
    $databaseConfig = emarioh_database_config();
    $databaseName = trim((string) ($databaseConfig['name'] ?? ''));

    if ($withDatabase && $databaseName === '') {
        throw new RuntimeException('Database name is missing from the configuration.');
    }

    $dsn = $withDatabase
        ? sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $databaseConfig['host'],
            $databaseConfig['port'],
            $databaseName
        )
        : sprintf(
            'mysql:host=%s;port=%d;charset=utf8mb4',
            $databaseConfig['host'],
            $databaseConfig['port']
        );

    try {
        $pdo = new PDO(
            $dsn,
            (string) ($databaseConfig['user'] ?? ''),
            (string) ($databaseConfig['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        $pdo->exec("SET time_zone = '+08:00'");

        return $pdo;
    } catch (PDOException $exception) {
        $message = $withDatabase
            ? 'Database connection failed. Check the configured database name, username, and password.'
            : 'Database server connection failed. Check the configured host, port, username, and password.';

        if (emarioh_is_development_mode()) {
            $message .= ' Details: ' . $exception->getMessage();
        }

        throw new RuntimeException($message, 0, $exception);
    }
}

function emarioh_ensure_database_exists(PDO $serverDb, string $databaseName): void
{
    $normalizedName = trim($databaseName);

    if ($normalizedName === '') {
        throw new RuntimeException('Database name is required before attempting automatic database creation.');
    }

    $serverDb->exec(sprintf(
        'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        str_replace('`', '``', $normalizedName)
    ));
}

function emarioh_required_schema_tables(): array
{
    return [
        'users',
        'otp_codes',
        'remember_tokens',
        'client_profiles',
        'website_inquiries',
        'service_packages',
        'package_pricing_tiers',
        'package_inclusions',
        'package_tags',
        'public_site_settings',
        'public_service_cards',
        'gallery_items',
        'booking_requests',
        'booking_status_logs',
        'client_activity_logs',
        'payment_settings',
        'payment_invoices',
        'payment_receipts',
        'payment_logs',
        'sms_templates',
        'sms_queue',
    ];
}

function emarioh_required_schema_columns(): array
{
    return [
        'public_site_settings' => [
            'service_area',
            'business_hours',
        ],
        'booking_requests' => [
            'package_allows_down_payment',
            'package_down_payment_amount',
        ],
        'package_pricing_tiers' => [
            'down_payment_amount',
        ],
        'payment_invoices' => [
            'gateway_provider',
            'gateway_checkout_session_id',
            'gateway_checkout_reference',
            'gateway_checkout_url',
            'gateway_checkout_status',
            'gateway_payment_id',
            'gateway_payment_intent_id',
            'gateway_paid_at',
        ],
    ];
}

function emarioh_schema_table_exists(PDO $db, string $tableName): bool
{
    $statement = $db->prepare('
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = :table_name
    ');
    $statement->execute([
        ':table_name' => $tableName,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function emarioh_schema_column_exists(PDO $db, string $tableName, string $columnName): bool
{
    $statement = $db->prepare('
        SELECT COUNT(*)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = :table_name
          AND column_name = :column_name
    ');
    $statement->execute([
        ':table_name' => $tableName,
        ':column_name' => $columnName,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function emarioh_assert_schema_is_ready(PDO $db): void
{
    $missingTables = [];

    foreach (emarioh_required_schema_tables() as $tableName) {
        if (!emarioh_schema_table_exists($db, $tableName)) {
            $missingTables[] = $tableName;
        }
    }

    if ($missingTables !== []) {
        throw new RuntimeException(
            'Database schema is not installed for this environment. '
            . 'Import database/schema/emarioh_catering_db.sql before going live, '
            . 'or temporarily enable database.manage_schema / EMARIOH_DB_MANAGE_SCHEMA '
            . 'for a one-time bootstrap if your database user has CREATE and ALTER privileges. '
            . 'Missing tables: ' . implode(', ', $missingTables) . '.'
        );
    }

    $missingColumns = [];

    foreach (emarioh_required_schema_columns() as $tableName => $columns) {
        foreach ($columns as $columnName) {
            if (!emarioh_schema_column_exists($db, $tableName, $columnName)) {
                $missingColumns[] = $tableName . '.' . $columnName;
            }
        }
    }

    if ($missingColumns !== []) {
        throw new RuntimeException(
            'Database schema is out of date for this environment. '
            . 'Import the latest database/schema/emarioh_catering_db.sql, '
            . 'or temporarily enable database.manage_schema / EMARIOH_DB_MANAGE_SCHEMA '
            . 'for a one-time schema update if your database user has ALTER privileges. '
            . 'Missing columns: ' . implode(', ', $missingColumns) . '.'
        );
    }
}

function emarioh_ensure_schema(PDO $db): void
{
    foreach (emarioh_schema_statements() as $statement) {
        $db->exec($statement);
    }

    emarioh_ensure_public_site_settings_columns($db);
    emarioh_ensure_booking_request_columns($db);
    emarioh_ensure_package_pricing_tier_columns($db);
    emarioh_ensure_payment_invoice_columns($db);
    emarioh_ensure_sms_templates($db);
}

function emarioh_ensure_public_site_settings_columns(PDO $db): void
{
    $columns = $db->query('SHOW COLUMNS FROM public_site_settings')->fetchAll(PDO::FETCH_COLUMN);

    if (!is_array($columns)) {
        return;
    }

    if (!in_array('service_area', $columns, true)) {
        $db->exec('ALTER TABLE public_site_settings ADD COLUMN service_area VARCHAR(255) NULL AFTER messenger_url');
    }

    if (!in_array('business_hours', $columns, true)) {
        $db->exec('ALTER TABLE public_site_settings ADD COLUMN business_hours VARCHAR(190) NULL AFTER service_area');
    }
}

function emarioh_ensure_booking_request_columns(PDO $db): void
{
    $columns = $db->query('SHOW COLUMNS FROM booking_requests')->fetchAll(PDO::FETCH_COLUMN);

    if (!is_array($columns)) {
        return;
    }

    if (!in_array('package_allows_down_payment', $columns, true)) {
        $db->exec('ALTER TABLE booking_requests ADD COLUMN package_allows_down_payment TINYINT(1) NOT NULL DEFAULT 0 AFTER package_tier_price');
    }

    if (!in_array('package_down_payment_amount', $columns, true)) {
        $db->exec('ALTER TABLE booking_requests ADD COLUMN package_down_payment_amount VARCHAR(100) NULL AFTER package_allows_down_payment');
    }
}

function emarioh_ensure_package_pricing_tier_columns(PDO $db): void
{
    $columns = $db->query('SHOW COLUMNS FROM package_pricing_tiers')->fetchAll(PDO::FETCH_COLUMN);

    if (!is_array($columns)) {
        return;
    }

    if (!in_array('down_payment_amount', $columns, true)) {
        $db->exec('ALTER TABLE package_pricing_tiers ADD COLUMN down_payment_amount VARCHAR(100) NULL AFTER price_amount');
    }
}

function emarioh_ensure_payment_invoice_columns(PDO $db): void
{
    $columns = $db->query('SHOW COLUMNS FROM payment_invoices')->fetchAll(PDO::FETCH_COLUMN);

    if (!is_array($columns)) {
        return;
    }

    if (!in_array('gateway_provider', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_provider VARCHAR(100) NULL AFTER payment_method');
    }

    if (!in_array('gateway_checkout_session_id', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_checkout_session_id VARCHAR(100) NULL AFTER gateway_provider');
    }

    if (!in_array('gateway_checkout_reference', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_checkout_reference VARCHAR(120) NULL AFTER gateway_checkout_session_id');
    }

    if (!in_array('gateway_checkout_url', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_checkout_url TEXT NULL AFTER gateway_checkout_reference');
    }

    if (!in_array('gateway_checkout_status', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_checkout_status VARCHAR(50) NULL AFTER gateway_checkout_url');
    }

    if (!in_array('gateway_payment_id', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_payment_id VARCHAR(100) NULL AFTER gateway_checkout_status');
    }

    if (!in_array('gateway_payment_intent_id', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_payment_intent_id VARCHAR(100) NULL AFTER gateway_payment_id');
    }

    if (!in_array('gateway_paid_at', $columns, true)) {
        $db->exec('ALTER TABLE payment_invoices ADD COLUMN gateway_paid_at DATETIME NULL AFTER gateway_payment_intent_id');
    }
}

function emarioh_ensure_sms_templates(PDO $db): void
{
    static $hasRun = false;

    if ($hasRun || $db->inTransaction()) {
        return;
    }

    $hasRun = true;
    $templates = array_values(emarioh_default_sms_templates());

    if ($templates === []) {
        return;
    }

    $statement = $db->prepare('
        INSERT IGNORE INTO sms_templates (
            template_key,
            template_name,
            trigger_label,
            use_case,
            template_body,
            placeholders,
            sort_order,
            is_active
        ) VALUES (
            :template_key,
            :template_name,
            :trigger_label,
            :use_case,
            :template_body,
            :placeholders,
            :sort_order,
            :is_active
        )
    ');

    $updatePlaceholdersStmt = $db->prepare('
        UPDATE sms_templates
        SET placeholders = :placeholders
        WHERE template_key = :template_key
    ');

    foreach ($templates as $template) {
        $templateKey = (string) ($template['template_key'] ?? '');
        $placeholders = emarioh_trim_or_null((string) ($template['placeholders'] ?? ''));

        $statement->execute([
            ':template_key' => $templateKey,
            ':template_name' => (string) ($template['template_name'] ?? ''),
            ':trigger_label' => (string) ($template['trigger_label'] ?? ''),
            ':use_case' => emarioh_trim_or_null((string) ($template['use_case'] ?? '')),
            ':template_body' => (string) ($template['template_body'] ?? ''),
            ':placeholders' => $placeholders,
            ':sort_order' => (int) ($template['sort_order'] ?? 0),
            ':is_active' => !empty($template['is_active']) ? 1 : 0,
        ]);

        if ($templateKey !== '' && $placeholders !== null) {
            $updatePlaceholdersStmt->execute([
                ':placeholders' => $placeholders,
                ':template_key' => $templateKey,
            ]);
        }
    }

    // Safely upgrade untouched legacy default bodies so existing installs immediately include Visit Schedule & Hold Deadline
    $legacyUpgrades = [
        'booking_received' => [
            'old_bodies' => [
                'Emarioh Catering: Hi [Client Name], we received your booking request. We are now checking availability and will update you soon. Ref: [Booking Ref].',
                'Emarioh Catering: Hi [Client Name], We received your booking request. We are now checking availability and will update you soon. Ref: [Booking Ref].',
            ],
            'new_body' => (string) (emarioh_default_sms_template('booking_received')['template_body'] ?? ''),
        ],
        'booking_approved' => [
            'old_bodies' => [
                'Emarioh Catering: Hi [Client Name], your booking for [Event Date] has been approved. Please settle the required down payment using your preferred e-wallet to confirm your reservation. Ref: [Booking Ref].',
            ],
            'new_body' => (string) (emarioh_default_sms_template('booking_approved')['template_body'] ?? ''),
        ],
        'payment_verified' => [
            'old_bodies' => [
                'Emarioh Catering: Hi [Client Name], your payment for booking [Booking Ref] has been verified. Thank you, and we will keep you posted on the next update.',
            ],
            'new_body' => (string) (emarioh_default_sms_template('payment_verified')['template_body'] ?? ''),
        ],
    ];

    $upgradeStmt = $db->prepare('
        UPDATE sms_templates
        SET template_body = :new_body
        WHERE template_key = :template_key
          AND template_body = :old_body
    ');

    foreach ($legacyUpgrades as $key => $spec) {
        if ($spec['new_body'] === '') {
            continue;
        }
        foreach ($spec['old_bodies'] as $oldBody) {
            $upgradeStmt->execute([
                ':new_body' => $spec['new_body'],
                ':template_key' => $key,
                ':old_body' => $oldBody,
            ]);
        }
    }
}

function emarioh_schema_statements(): array
{
    return [
        <<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    mobile VARCHAR(20) NOT NULL,
    role ENUM('admin', 'client') NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    updated_at BIGINT UNSIGNED NOT NULL,
    last_login_at BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_users_mobile (mobile),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS otp_codes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mobile VARCHAR(20) NOT NULL,
    purpose VARCHAR(50) NOT NULL,
    code_hash VARCHAR(64) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    verified_at BIGINT UNSIGNED NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    KEY idx_otp_codes_mobile_purpose (mobile, purpose, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS remember_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    selector VARCHAR(32) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    last_used_at BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_remember_tokens_selector (selector),
    KEY idx_remember_tokens_user (user_id),
    CONSTRAINT fk_remember_tokens_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS client_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NULL,
    alternate_contact VARCHAR(190) NULL,
    preferred_contact VARCHAR(100) NULL,
    notes TEXT NULL,
    last_activity_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_client_profiles_user (user_id),
    KEY idx_client_profiles_email (email),
    CONSTRAINT fk_client_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS website_inquiries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    user_id INT UNSIGNED NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    mobile VARCHAR(20) NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'General Inquiry',
    source VARCHAR(100) NOT NULL DEFAULT 'Public Website',
    subject VARCHAR(190) NULL,
    message TEXT NOT NULL,
    status ENUM('unread', 'read', 'archived') NOT NULL DEFAULT 'unread',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_website_inquiries_reference (reference),
    KEY idx_website_inquiries_user (user_id),
    KEY idx_website_inquiries_status (status),
    KEY idx_website_inquiries_submitted (submitted_at),
    CONSTRAINT fk_website_inquiries_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS service_packages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    package_code VARCHAR(100) NOT NULL,
    group_key ENUM('per-head', 'celebration') NOT NULL DEFAULT 'per-head',
    name VARCHAR(190) NOT NULL,
    category_label VARCHAR(120) NOT NULL,
    guest_label VARCHAR(120) NOT NULL,
    rate_label VARCHAR(120) NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'review', 'inactive') NOT NULL DEFAULT 'review',
    allow_down_payment TINYINT(1) NOT NULL DEFAULT 0,
    down_payment_amount VARCHAR(100) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_service_packages_code (package_code),
    KEY idx_service_packages_group_status (group_key, status),
    KEY idx_service_packages_sort_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS package_pricing_tiers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    package_id BIGINT UNSIGNED NOT NULL,
    tier_label VARCHAR(100) NOT NULL,
    guest_count INT UNSIGNED NULL,
    price_label VARCHAR(100) NOT NULL,
    price_amount DECIMAL(12,2) NULL,
    down_payment_amount VARCHAR(100) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_package_pricing_tiers_package (package_id),
    KEY idx_package_pricing_tiers_sort_order (sort_order),
    CONSTRAINT fk_package_pricing_tiers_package
        FOREIGN KEY (package_id) REFERENCES service_packages(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS package_inclusions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    package_id BIGINT UNSIGNED NOT NULL,
    inclusion_text VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_package_inclusions_package (package_id),
    KEY idx_package_inclusions_sort_order (sort_order),
    CONSTRAINT fk_package_inclusions_package
        FOREIGN KEY (package_id) REFERENCES service_packages(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS package_tags (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    package_id BIGINT UNSIGNED NOT NULL,
    tag_text VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_package_tags_package (package_id),
    KEY idx_package_tags_sort_order (sort_order),
    CONSTRAINT fk_package_tags_package
        FOREIGN KEY (package_id) REFERENCES service_packages(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS public_site_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    hero_image_path VARCHAR(255) NULL,
    hero_image_alt VARCHAR(190) NULL,
    primary_mobile VARCHAR(20) NULL,
    secondary_mobile VARCHAR(20) NULL,
    public_email VARCHAR(190) NULL,
    inquiry_email VARCHAR(190) NULL,
    facebook_url VARCHAR(255) NULL,
    messenger_url VARCHAR(255) NULL,
    service_area VARCHAR(255) NULL,
    business_hours VARCHAR(190) NULL,
    business_address VARCHAR(255) NULL,
    map_embed_url TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS public_service_cards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slot_key VARCHAR(50) NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    image_path VARCHAR(255) NULL,
    image_alt VARCHAR(190) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_public_service_cards_slot (slot_key),
    KEY idx_public_service_cards_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS gallery_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    file_name VARCHAR(255) NULL,
    image_path VARCHAR(255) NULL,
    image_alt VARCHAR(190) NULL,
    placement_label VARCHAR(100) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    status ENUM('active', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gallery_items_category_status (category, status),
    KEY idx_gallery_items_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS booking_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    user_id INT UNSIGNED NULL,
    inquiry_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(150) NOT NULL,
    event_date DATE NOT NULL,
    event_time TIME NOT NULL,
    guest_count INT UNSIGNED NOT NULL,
    venue_option ENUM('own', 'emarioh') NOT NULL DEFAULT 'own',
    venue_name VARCHAR(255) NOT NULL,
    package_category_value VARCHAR(100) NULL,
    package_selection_value VARCHAR(150) NULL,
    package_label VARCHAR(190) NULL,
    package_id BIGINT UNSIGNED NULL,
    package_tier_label VARCHAR(100) NULL,
    package_tier_price VARCHAR(100) NULL,
    package_allows_down_payment TINYINT(1) NOT NULL DEFAULT 0,
    package_down_payment_amount VARCHAR(100) NULL,
    primary_contact VARCHAR(150) NOT NULL,
    primary_mobile VARCHAR(20) NOT NULL,
    primary_email VARCHAR(190) NOT NULL,
    alternate_contact VARCHAR(190) NULL,
    event_notes TEXT NULL,
    admin_notes TEXT NULL,
    status ENUM('pending_review', 'approved', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending_review',
    booking_source VARCHAR(50) NOT NULL DEFAULT 'client_portal',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    approved_at DATETIME NULL,
    rejected_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    completed_at DATETIME NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_requests_reference (reference),
    KEY idx_booking_requests_user (user_id),
    KEY idx_booking_requests_inquiry (inquiry_id),
    KEY idx_booking_requests_package (package_id),
    KEY idx_booking_requests_status (status),
    KEY idx_booking_requests_event_date (event_date),
    KEY idx_booking_requests_reviewer (reviewed_by_user_id),
    CONSTRAINT fk_booking_requests_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_booking_requests_inquiry
        FOREIGN KEY (inquiry_id) REFERENCES website_inquiries(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_booking_requests_package
        FOREIGN KEY (package_id) REFERENCES service_packages(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_booking_requests_reviewer
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS booking_status_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    changed_by_user_id INT UNSIGNED NULL,
    from_status VARCHAR(50) NULL,
    to_status VARCHAR(50) NOT NULL,
    title VARCHAR(150) NOT NULL,
    summary VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_booking_status_logs_booking (booking_id),
    KEY idx_booking_status_logs_actor (changed_by_user_id),
    CONSTRAINT fk_booking_status_logs_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_booking_status_logs_actor
        FOREIGN KEY (changed_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS client_notification_reads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    booking_status_log_id BIGINT UNSIGNED NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_client_notification_read (user_id, booking_status_log_id),
    KEY idx_client_notification_reads_user (user_id, read_at),
    CONSTRAINT fk_client_notification_reads_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_client_notification_reads_log
        FOREIGN KEY (booking_status_log_id) REFERENCES booking_status_logs(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS admin_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    notification_type VARCHAR(100) NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NULL,
    link_href VARCHAR(190) NULL,
    related_booking_id BIGINT UNSIGNED NULL,
    related_reference VARCHAR(80) NULL,
    status ENUM('unread', 'read', 'archived') NOT NULL DEFAULT 'unread',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_admin_notifications_status (status, created_at),
    KEY idx_admin_notifications_booking (related_booking_id),
    KEY idx_admin_notifications_reference (notification_type, related_reference),
    CONSTRAINT fk_admin_notifications_booking
        FOREIGN KEY (related_booking_id) REFERENCES booking_requests(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS client_activity_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    activity_type VARCHAR(100) NOT NULL,
    title VARCHAR(150) NOT NULL,
    details TEXT NULL,
    related_reference VARCHAR(50) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_client_activity_logs_user (user_id),
    KEY idx_client_activity_logs_created (created_at),
    CONSTRAINT fk_client_activity_logs_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS payment_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    payment_gateway VARCHAR(100) NOT NULL DEFAULT 'PayMongo',
    active_method VARCHAR(50) NOT NULL DEFAULT 'PayMongo QRPh',
    accepted_wallets_label VARCHAR(190) NOT NULL DEFAULT 'Any QRPh-supported e-wallet or banking app',
    allow_full_payment TINYINT(1) NOT NULL DEFAULT 1,
    balance_due_rule VARCHAR(100) NOT NULL DEFAULT '3 days before event',
    receipt_requirement ENUM('receipt_required', 'any_proof') NOT NULL DEFAULT 'receipt_required',
    confirmation_rule ENUM('verified_down_payment', 'manual_review') NOT NULL DEFAULT 'verified_down_payment',
    support_mobile VARCHAR(20) NULL,
    instruction_text TEXT NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_settings_updated_by (updated_by_user_id),
    CONSTRAINT fk_payment_settings_updated_by
        FOREIGN KEY (updated_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS payment_invoices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(50) NOT NULL,
    booking_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    invoice_type ENUM('down_payment', 'progress_payment', 'final_balance', 'full_payment', 'adjustment') NOT NULL DEFAULT 'down_payment',
    title VARCHAR(190) NOT NULL,
    description VARCHAR(255) NULL,
    payment_method VARCHAR(50) NOT NULL DEFAULT 'PayMongo QRPh',
    currency_code CHAR(3) NOT NULL DEFAULT 'PHP',
    amount_due DECIMAL(12,2) NOT NULL,
    amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_date DATE NULL,
    status ENUM('pending', 'review', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    stage_label VARCHAR(120) NULL,
    note_text TEXT NULL,
    last_payment_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_invoices_number (invoice_number),
    KEY idx_payment_invoices_booking (booking_id),
    KEY idx_payment_invoices_user (user_id),
    KEY idx_payment_invoices_status (status),
    KEY idx_payment_invoices_due_date (due_date),
    KEY idx_payment_invoices_creator (created_by_user_id),
    CONSTRAINT fk_payment_invoices_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_payment_invoices_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_payment_invoices_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS payment_receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    booking_id BIGINT UNSIGNED NOT NULL,
    uploaded_by_user_id INT UNSIGNED NULL,
    original_file_name VARCHAR(255) NULL,
    stored_file_path VARCHAR(255) NULL,
    receipt_reference VARCHAR(100) NULL,
    sender_name VARCHAR(150) NULL,
    sender_mobile VARCHAR(20) NULL,
    amount_reported DECIMAL(12,2) NULL,
    notes TEXT NULL,
    status ENUM('uploaded', 'review', 'verified', 'rejected') NOT NULL DEFAULT 'uploaded',
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_receipts_invoice (invoice_id),
    KEY idx_payment_receipts_booking (booking_id),
    KEY idx_payment_receipts_status (status),
    KEY idx_payment_receipts_uploaded_by (uploaded_by_user_id),
    KEY idx_payment_receipts_reviewed_by (reviewed_by_user_id),
    CONSTRAINT fk_payment_receipts_invoice
        FOREIGN KEY (invoice_id) REFERENCES payment_invoices(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_payment_receipts_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_payment_receipts_uploaded_by
        FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_payment_receipts_reviewed_by
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS payment_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    booking_id BIGINT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    summary VARCHAR(255) NULL,
    meta_label VARCHAR(255) NULL,
    amount_label VARCHAR(100) NULL,
    status_class VARCHAR(50) NULL,
    status_label VARCHAR(100) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_payment_logs_invoice (invoice_id),
    KEY idx_payment_logs_booking (booking_id),
    KEY idx_payment_logs_actor (actor_user_id),
    CONSTRAINT fk_payment_logs_invoice
        FOREIGN KEY (invoice_id) REFERENCES payment_invoices(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_payment_logs_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_payment_logs_actor
        FOREIGN KEY (actor_user_id) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS sms_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    template_key VARCHAR(100) NOT NULL,
    template_name VARCHAR(150) NOT NULL,
    trigger_label VARCHAR(150) NOT NULL,
    use_case VARCHAR(190) NULL,
    template_body TEXT NOT NULL,
    placeholders VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sms_templates_key (template_key),
    KEY idx_sms_templates_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS sms_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NULL,
    booking_id BIGINT UNSIGNED NULL,
    inquiry_id BIGINT UNSIGNED NULL,
    recipient_name VARCHAR(150) NOT NULL,
    recipient_mobile VARCHAR(20) NOT NULL,
    trigger_label VARCHAR(150) NOT NULL,
    message_body TEXT NOT NULL,
    source_label VARCHAR(100) NULL,
    provider_name VARCHAR(100) NULL,
    provider_message_id VARCHAR(150) NULL,
    scheduled_at DATETIME NULL,
    sent_at DATETIME NULL,
    failed_at DATETIME NULL,
    status ENUM('queued', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'queued',
    failure_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_sms_queue_template (template_id),
    KEY idx_sms_queue_booking (booking_id),
    KEY idx_sms_queue_inquiry (inquiry_id),
    KEY idx_sms_queue_status (status),
    KEY idx_sms_queue_schedule (scheduled_at),
    CONSTRAINT fk_sms_queue_template
        FOREIGN KEY (template_id) REFERENCES sms_templates(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_sms_queue_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_sms_queue_inquiry
        FOREIGN KEY (inquiry_id) REFERENCES website_inquiries(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    ];
}

function emarioh_cleanup_expired_records(PDO $db): void
{
    $now = time();
    $dayAgo = $now - 86400;

    $db->prepare('DELETE FROM otp_codes WHERE expires_at < :now OR (verified_at IS NOT NULL AND verified_at < :day_ago)')
        ->execute([
            ':now' => $now,
            ':day_ago' => $dayAgo,
        ]);

    $db->prepare('DELETE FROM remember_tokens WHERE expires_at < :now')
        ->execute([
            ':now' => $now,
        ]);
}

function emarioh_require_method(string $method): void
{
    $requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($requestMethod !== strtoupper($method)) {
        emarioh_fail('Method not allowed.', 405);
    }
}

function emarioh_request_data(): array
{
    if (!empty($_POST)) {
        return $_POST;
    }

    $rawBody = file_get_contents('php://input');

    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (str_contains($contentType, 'application/json')) {
        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (JsonException $exception) {
            return [];
        }
    }

    parse_str($rawBody, $parsedBody);
    return is_array($parsedBody) ? $parsedBody : [];
}

function emarioh_json_response(array $payload, int $statusCode = 200): never
{
    $payload = emarioh_normalize_json_response_payload($payload);
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function emarioh_success(array $payload = [], int $statusCode = 200): never
{
    emarioh_json_response(array_merge(['ok' => true], $payload), $statusCode);
}

function emarioh_fast_success(array $payload = [], int $statusCode = 200): void
{
    $payload = emarioh_normalize_json_response_payload(array_merge(['ok' => true], $payload));
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    ignore_user_abort(true);
    set_time_limit(120);

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Connection: close');
    header('Content-Length: ' . (string) strlen($json));

    echo $json;

    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

function emarioh_fail(string $message, int $statusCode = 422, array $payload = []): never
{
    emarioh_json_response(array_merge([
        'ok' => false,
        'message' => $message,
    ], $payload), $statusCode);
}

function emarioh_runtime_log_path(string $fileName = 'app-runtime.log'): string
{
    $storagePath = emarioh_storage_path();

    if (!is_dir($storagePath)) {
        @mkdir($storagePath, 0775, true);
    }

    $logsPath = $storagePath . DIRECTORY_SEPARATOR . 'logs';

    if (!is_dir($logsPath)) {
        @mkdir($logsPath, 0775, true);
    }

    return $logsPath . DIRECTORY_SEPARATOR . ltrim($fileName, DIRECTORY_SEPARATOR);
}

function emarioh_write_runtime_log(string $channel, string $message, array $context = []): void
{
    $timestamp = date('Y-m-d H:i:s');
    $normalizedChannel = trim($channel) !== '' ? trim($channel) : 'app';
    $line = '[' . $timestamp . '] [' . $normalizedChannel . '] ' . trim($message);

    if ($context !== []) {
        $encodedContext = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (is_string($encodedContext) && $encodedContext !== '') {
            $line .= ' ' . $encodedContext;
        }
    }

    $line .= PHP_EOL;
    @file_put_contents(emarioh_runtime_log_path(), $line, FILE_APPEND | LOCK_EX);
}

function emarioh_normalize_name(string $value): string
{
    $normalized = preg_replace('/\s+/', ' ', trim($value));
    return $normalized === null ? '' : $normalized;
}

function emarioh_format_person_name(string $value): string
{
    $normalized = emarioh_normalize_name($value);

    if ($normalized === '') {
        return '';
    }

    $words = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($words) || $words === []) {
        return $normalized;
    }

    $lastIndex = count($words) - 1;
    $formattedWords = [];

    foreach ($words as $index => $word) {
        if ($index > 0 && $index === $lastIndex && preg_match('/^(II|III|IV)$/i', $word) === 1) {
            $formattedWords[] = strtoupper($word);
            continue;
        }

        $segments = preg_split('/([-\'\x{2019}])/u', $word, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($segments)) {
            $formattedWords[] = $word;
            continue;
        }

        $rebuilt = '';
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '-' || $segment === '\'' || $segment === "\u{2019}") {
                $rebuilt .= $segment;
                continue;
            }

            $lower = function_exists('mb_strtolower')
                ? mb_strtolower($segment, 'UTF-8')
                : strtolower($segment);

            $capitalized = preg_replace_callback(
                '/\p{L}/u',
                static fn (array $match): string => function_exists('mb_strtoupper')
                    ? mb_strtoupper($match[0], 'UTF-8')
                    : strtoupper($match[0]),
                $lower,
                1
            );

            $rebuilt .= $capitalized ?? $lower;
        }

        $formattedWords[] = $rebuilt;
    }

    return implode(' ', $formattedWords);
}

function emarioh_validate_full_name(string $value, bool $isAdminSetup = false): ?string
{
    $normalized = emarioh_normalize_name($value);

    if ($normalized === '') {
        return $isAdminSetup ? 'Enter the admin name.' : 'Enter your full name.';
    }

    $length = function_exists('mb_strlen') ? mb_strlen($normalized, 'UTF-8') : strlen($normalized);
    if ($length > 120) {
        return 'Full name must be 120 characters or fewer.';
    }

    if ($isAdminSetup) {
        if ($length < 2) {
            return 'Admin name must be at least 2 characters.';
        }

        return null;
    }

    if (preg_match('/^\p{L}[\p{L}\s.\'\x{2019}-]*$/u', $normalized) !== 1) {
        return 'Full name should only contain letters, spaces, hyphens, apostrophes, or periods.';
    }

    $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts) || count($parts) < 2) {
        return 'Please enter your first and last name (e.g. Maria Santos).';
    }

    $substantiveParts = 0;
    foreach ($parts as $part) {
        $lettersOnly = preg_replace('/[^\p{L}]/u', '', $part) ?? '';
        $letterCount = function_exists('mb_strlen') ? mb_strlen($lettersOnly, 'UTF-8') : strlen($lettersOnly);

        if ($letterCount === 0) {
            return 'Please enter a valid first and last name.';
        }

        if ($letterCount >= 2) {
            $substantiveParts += 1;
        }
    }

    if ($substantiveParts < 2) {
        return 'Please enter both your full first name and last name.';
    }

    return null;
}

function emarioh_normalize_mobile(string $value): string
{
    $digits = preg_replace('/\D+/', '', $value) ?? '';

    if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        return '63' . $digits;
    }

    if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        return '63' . substr($digits, 1);
    }

    return $digits;
}

function emarioh_is_valid_mobile(string $mobile): bool
{
    return preg_match('/^639\d{9}$/', $mobile) === 1;
}

function emarioh_format_mobile(string $mobile): string
{
    if (!emarioh_is_valid_mobile($mobile)) {
        return $mobile;
    }

    $localMobile = '0' . substr($mobile, 2);
    return substr($localMobile, 0, 4) . ' ' . substr($localMobile, 4, 3) . ' ' . substr($localMobile, 7);
}

function emarioh_mask_mobile(string $mobile): string
{
    if (!emarioh_is_valid_mobile($mobile)) {
        return $mobile;
    }

    $localMobile = '0' . substr($mobile, 2);
    return substr($localMobile, 0, 4) . ' *** ' . substr($localMobile, -4);
}

function emarioh_first_name(string $fullName): string
{
    $normalizedName = emarioh_normalize_name($fullName);

    if ($normalizedName === '') {
        return 'User';
    }

    $nameParts = preg_split('/\s+/u', $normalizedName);
    $firstName = $nameParts[0] ?? 'User';

    return emarioh_format_person_name($firstName);
}

function emarioh_admin_exists(PDO $db): bool
{
    $statement = $db->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1");
    return (bool) $statement->fetchColumn();
}

function emarioh_find_user_by_mobile(PDO $db, string $mobile): ?array
{
    $statement = $db->prepare('SELECT * FROM users WHERE mobile = :mobile LIMIT 1');
    $statement->execute([
        ':mobile' => $mobile,
    ]);

    $user = $statement->fetch();
    return is_array($user) ? $user : null;
}

function emarioh_find_user_by_id(PDO $db, int $userId): ?array
{
    $statement = $db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $statement->execute([
        ':id' => $userId,
    ]);

    $user = $statement->fetch();
    return is_array($user) ? $user : null;
}

function emarioh_public_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'full_name' => (string) $user['full_name'],
        'first_name' => emarioh_first_name((string) $user['full_name']),
        'mobile' => emarioh_format_mobile((string) $user['mobile']),
        'mobile_masked' => emarioh_mask_mobile((string) $user['mobile']),
        'role' => (string) $user['role'],
    ];
}

function emarioh_role_landing_url(string $role): string
{
    return $role === 'admin' ? 'index.php' : 'client-dashboard.php';
}

function emarioh_admin_mobile_nav_items(): array
{
    return [
        [
            'href' => 'index.php',
            'icon' => 'bi-grid-1x2-fill',
            'label' => 'Home',
            'active_paths' => [
                'index.php',
                'dashboard.php',
            ],
        ],
        [
            'href' => 'admin-events.php',
            'icon' => 'bi-calendar-event',
            'label' => 'Calendar',
            'active_paths' => [
                'admin-events.php',
                'events.php',
            ],
        ],
        [
            'href' => 'admin-bookings.php',
            'icon' => 'bi-journal-check',
            'label' => 'Bookings',
            'active_paths' => [
                'admin-bookings.php',
                'bookings.php',
            ],
        ],
        [
            'href' => 'admin-payments.php',
            'icon' => 'bi-wallet2',
            'label' => 'Payments',
            'active_paths' => [
                'admin-payments.php',
                'payments.php',
            ],
        ],
        [
            'href' => 'admin-settings.php',
            'icon' => 'bi-person-circle',
            'label' => 'Profile',
            'active_paths' => [
                'admin-settings.php',
                'admin-settings-menu.php',
                'admin-settings-account.php',
                'admin-settings-payment.php',
                'admin-settings-public-page.php',
                'admin-settings-sms.php',
                'admin-clients.php',
                'admin-inquiries.php',
                '_base.php',
                'account.php',
                'payment.php',
                'public-page.php',
                'sms.php',
                'clients.php',
                'inquiries.php',
            ],
        ],
    ];
}

function emarioh_client_mobile_nav_items(): array
{
    return [
        [
            'href' => 'client-dashboard.php',
            'icon' => 'bi-grid-1x2-fill',
            'label' => 'Home',
            'active_paths' => [
                'client-dashboard.php',
                'dashboard.php',
            ],
        ],
        [
            'href' => 'client-bookings.php',
            'icon' => 'bi-calendar2-plus',
            'label' => 'Book',
            'active_paths' => [
                'client-bookings.php',
                'bookings.php',
            ],
        ],
        [
            'href' => 'client-my-bookings.php',
            'icon' => 'bi-journal-check',
            'label' => 'Bookings',
            'active_paths' => [
                'client-my-bookings.php',
                'my-bookings.php',
            ],
        ],
        [
            'href' => 'client-billing.php',
            'icon' => 'bi-wallet2',
            'label' => 'Billing',
            'active_paths' => [
                'client-billing.php',
                'billing.php',
                'client-payment-receipt.php',
                'payment-receipt.php',
            ],
        ],
        [
            'href' => 'client-preferences.php',
            'icon' => 'bi-person-circle',
            'label' => 'Profile',
            'active_paths' => [
                'client-preferences.php',
                'preferences.php',
            ],
        ],
    ];
}

function emarioh_render_admin_mobile_nav(string $currentPath): string
{
    $normalizedCurrentPath = trim(basename($currentPath)) ?: 'index.php';
    $markup = '<nav class="admin-mobile-bottom-nav d-xl-none" aria-label="Admin quick navigation">';

    foreach (emarioh_admin_mobile_nav_items() as $item) {
        $href = trim((string) ($item['href'] ?? ''));

        if ($href === '') {
            continue;
        }

        $label = trim((string) ($item['label'] ?? '')) ?: 'Open';
        $icon = trim((string) ($item['icon'] ?? ''));
        $mark = trim((string) ($item['mark'] ?? '')) ?: strtoupper(substr($label, 0, 1));
        $activePaths = array_values(array_filter(array_map(
            static fn ($path): string => trim((string) $path),
            is_array($item['active_paths'] ?? null) ? $item['active_paths'] : []
        )));

        if ($activePaths === []) {
            $activePaths[] = basename($href);
        }

        $isActive = in_array($normalizedCurrentPath, $activePaths, true);
        $className = 'admin-mobile-bottom-nav__item' . ($isActive ? ' is-active' : '');

        $markup .= '<a class="'
            . htmlspecialchars($className, ENT_QUOTES, 'UTF-8')
            . '" href="'
            . htmlspecialchars($href, ENT_QUOTES, 'UTF-8')
            . '"'
            . ($isActive ? ' aria-current="page"' : '')
            . '>';

        $markup .= '<span class="admin-mobile-bottom-nav__icon" aria-hidden="true">';

        if ($icon !== '') {
            $markup .= '<i class="bi ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i>';
        } else {
            $markup .= htmlspecialchars($mark, ENT_QUOTES, 'UTF-8');
        }

        $markup .= '</span>';
        $markup .= '<span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
    }

    $markup .= '</nav>';

    return $markup;
}

function emarioh_render_admin_notification_nav_link(PDO $db, bool $isActive = false): string
{
    $unreadCount = emarioh_count_unread_admin_notifications($db);
    $badge = $unreadCount > 0
        ? '<span class="admin-nav-badge" aria-label="' . htmlspecialchars((string) $unreadCount, ENT_QUOTES, 'UTF-8') . ' unread notifications">' . htmlspecialchars((string) min($unreadCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';

    return '<a class="nav-link admin-notification-nav-link' . ($isActive ? ' active' : '') . '" href="admin-notifications.php"' . ($isActive ? ' aria-current="page"' : '') . '><span class="nav-link__icon"><i class="bi bi-bell"></i></span><span>Notifications</span>' . $badge . '</a>';
}

function emarioh_count_unread_website_inquiries(PDO $db): int
{
    try {
        return max(0, (int) $db->query("SELECT COUNT(*) FROM website_inquiries WHERE status = 'unread'")->fetchColumn());
    } catch (Throwable $throwable) {
        return 0;
    }
}

function emarioh_render_admin_inquiry_nav_link(PDO $db, bool $isActive = false): string
{
    $unreadCount = emarioh_count_unread_website_inquiries($db);
    $badge = $unreadCount > 0
        ? '<span class="admin-nav-badge admin-inquiry-nav-badge" aria-label="' . htmlspecialchars((string) $unreadCount, ENT_QUOTES, 'UTF-8') . ' unread inquiries">' . htmlspecialchars((string) min($unreadCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';

    return '<a class="nav-link admin-inquiry-nav-link' . ($isActive ? ' active' : '') . '" href="admin-inquiries.php"' . ($isActive ? ' aria-current="page"' : '') . '><span class="nav-link__icon"><i class="bi bi-envelope-paper"></i></span><span>Website Inquiries</span>' . $badge . '</a>';
}

function emarioh_count_pending_booking_requests(PDO $db): int
{
    try {
        return max(0, (int) $db->query("SELECT COUNT(*) FROM booking_requests WHERE status = 'pending_review'")->fetchColumn());
    } catch (Throwable $throwable) {
        return 0;
    }
}

function emarioh_render_admin_booking_nav_link(PDO $db, bool $isActive = false): string
{
    $pendingCount = emarioh_count_pending_booking_requests($db);
    $badge = $pendingCount > 0
        ? '<span class="admin-nav-badge admin-booking-nav-badge" aria-label="' . htmlspecialchars((string) $pendingCount, ENT_QUOTES, 'UTF-8') . ' pending bookings">' . htmlspecialchars((string) min($pendingCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';

    return '<a class="nav-link admin-booking-nav-link' . ($isActive ? ' active' : '') . '" href="admin-bookings.php"' . ($isActive ? ' aria-current="page"' : '') . '><span class="nav-link__icon"><i class="bi bi-journal-check"></i></span><span>Booking Management</span>' . $badge . '</a>';
}

function emarioh_render_admin_mobile_notification_button(PDO $db, bool $isActive = false): string
{
    $unreadCount = emarioh_count_unread_admin_notifications($db);
    $badge = $unreadCount > 0
        ? '<span class="admin-mobile-notification-badge" aria-label="' . htmlspecialchars((string) $unreadCount, ENT_QUOTES, 'UTF-8') . ' unread notifications">' . htmlspecialchars((string) min($unreadCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';

    return '<a class="admin-mobile-notification-button d-xl-none' . ($isActive ? ' is-active' : '') . '" href="admin-notifications.php" aria-label="Open notifications"' . ($isActive ? ' aria-current="page"' : '') . '><i class="bi bi-bell-fill" aria-hidden="true"></i>' . $badge . '</a>';
}

function emarioh_render_client_notification_nav_link(PDO $db, int $userId, bool $isActive = false): string
{
    $unreadCount = emarioh_count_unread_client_notifications($db, $userId);
    $badge = $unreadCount > 0
        ? '<span class="client-nav-badge" data-client-notification-badge aria-label="' . htmlspecialchars((string) $unreadCount, ENT_QUOTES, 'UTF-8') . ' unread notifications">' . htmlspecialchars((string) min($unreadCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';

    return '<a class="nav-link client-notification-nav-link' . ($isActive ? ' active' : '') . '" href="client-notifications.php"' . ($isActive ? ' aria-current="page"' : '') . '><span class="nav-link__icon"><i class="bi bi-bell"></i></span><span>Notifications</span>' . $badge . '</a>';
}

function emarioh_render_client_mobile_notification_button(PDO $db, int $userId, bool $isActive = false, string $extraClasses = ''): string
{
    $unreadCount = emarioh_count_unread_client_notifications($db, $userId);
    $badge = $unreadCount > 0
        ? '<span class="client-mobile-notification-badge" data-client-notification-badge aria-label="' . htmlspecialchars((string) $unreadCount, ENT_QUOTES, 'UTF-8') . ' unread notifications">' . htmlspecialchars((string) min($unreadCount, 99), ENT_QUOTES, 'UTF-8') . '</span>'
        : '';
    $normalizedExtra = trim($extraClasses);
    $className = 'client-mobile-notification-button d-xl-none'
        . ($isActive ? ' is-active' : '')
        . ($normalizedExtra !== '' ? ' ' . $normalizedExtra : '');

    return '<a class="' . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . '" href="client-notifications.php" aria-label="Open notifications"' . ($isActive ? ' aria-current="page"' : '') . '><i class="bi bi-bell-fill" aria-hidden="true"></i>' . $badge . '</a>';
}

function emarioh_render_client_mobile_nav(string $currentPath): string
{
    $normalizedCurrentPath = trim(basename($currentPath)) ?: 'client-dashboard.php';
    $markup = '<nav class="client-mobile-bottom-nav d-xl-none" aria-label="Client quick navigation">';

    foreach (emarioh_client_mobile_nav_items() as $item) {
        $href = trim((string) ($item['href'] ?? ''));

        if ($href === '') {
            continue;
        }

        $label = trim((string) ($item['label'] ?? '')) ?: 'Open';
        $icon = trim((string) ($item['icon'] ?? ''));
        $mark = trim((string) ($item['mark'] ?? '')) ?: strtoupper(substr($label, 0, 1));
        $activePaths = array_values(array_filter(array_map(
            static fn ($path): string => trim((string) $path),
            is_array($item['active_paths'] ?? null) ? $item['active_paths'] : []
        )));

        if ($activePaths === []) {
            $activePaths[] = basename($href);
        }

        $isActive = in_array($normalizedCurrentPath, $activePaths, true);
        $className = 'client-mobile-bottom-nav__item' . ($isActive ? ' is-active' : '');

        $markup .= '<a class="'
            . htmlspecialchars($className, ENT_QUOTES, 'UTF-8')
            . '" href="'
            . htmlspecialchars($href, ENT_QUOTES, 'UTF-8')
            . '"'
            . ($isActive ? ' aria-current="page"' : '')
            . '>';

        if ($icon !== '') {
            $markup .= '<i class="bi ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i>';
        } else {
            $markup .= '<span aria-hidden="true">' . htmlspecialchars($mark, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $markup .= '<span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
    }

    $markup .= '</nav>';

    return $markup;
}

function emarioh_generate_otp(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function emarioh_create_otp(PDO $db, string $mobile, string $purpose): string
{
    $otp = emarioh_generate_otp();
    $now = time();

    emarioh_clear_verified_otp($mobile, $purpose);
    emarioh_delete_otp($db, $mobile, $purpose);

    $db->prepare('
        INSERT INTO otp_codes (mobile, purpose, code_hash, expires_at, created_at)
        VALUES (:mobile, :purpose, :code_hash, :expires_at, :created_at)
    ')->execute([
        ':mobile' => $mobile,
        ':purpose' => $purpose,
        ':code_hash' => hash('sha256', $otp),
        ':expires_at' => $now + EMARIOH_OTP_TTL,
        ':created_at' => $now,
    ]);

    return $otp;
}

function emarioh_delete_otp(PDO $db, string $mobile, string $purpose): void
{
    $db->prepare('DELETE FROM otp_codes WHERE mobile = :mobile AND purpose = :purpose')
        ->execute([
            ':mobile' => $mobile,
            ':purpose' => $purpose,
        ]);
}

function emarioh_find_latest_otp(PDO $db, string $mobile, string $purpose): ?array
{
    $statement = $db->prepare('
        SELECT *
        FROM otp_codes
        WHERE mobile = :mobile AND purpose = :purpose
        ORDER BY id DESC
        LIMIT 1
    ');
    $statement->execute([
        ':mobile' => $mobile,
        ':purpose' => $purpose,
    ]);

    $otpRecord = $statement->fetch();
    return is_array($otpRecord) ? $otpRecord : null;
}

function emarioh_store_verified_otp(string $mobile, string $purpose): void
{
    $key = $purpose . '|' . $mobile;
    $_SESSION['verified_otp'][$key] = time() + EMARIOH_OTP_VERIFIED_TTL;
}

function emarioh_has_verified_otp(string $mobile, string $purpose): bool
{
    $key = $purpose . '|' . $mobile;
    $expiresAt = (int) ($_SESSION['verified_otp'][$key] ?? 0);

    if ($expiresAt < time()) {
        unset($_SESSION['verified_otp'][$key]);
        return false;
    }

    return true;
}

function emarioh_clear_verified_otp(string $mobile, string $purpose): void
{
    $key = $purpose . '|' . $mobile;
    unset($_SESSION['verified_otp'][$key]);
}

function emarioh_sms_gateway_is_enabled(): bool
{
    $smsConfig = emarioh_config()['sms'] ?? [];

    if (!is_array($smsConfig) || !($smsConfig['enabled'] ?? false)) {
        return false;
    }

    return emarioh_sms_provider_is_ready($smsConfig);
}

function emarioh_sms_provider_is_ready(array $smsConfig): bool
{
    if (strtolower((string) ($smsConfig['provider'] ?? '')) !== 'semaphore') {
        return false;
    }

    $semaphoreConfig = $smsConfig['semaphore'] ?? [];

    if (!is_array($semaphoreConfig)) {
        return false;
    }

    return trim((string) ($semaphoreConfig['api_key'] ?? '')) !== '';
}

function emarioh_booking_status_sms_is_enabled(): bool
{
    $smsConfig = emarioh_config()['sms'] ?? [];

    if (!is_array($smsConfig) || !emarioh_sms_provider_is_ready($smsConfig)) {
        return false;
    }

    return array_key_exists('booking_status_enabled', $smsConfig)
        ? (bool) $smsConfig['booking_status_enabled']
        : (bool) ($smsConfig['enabled'] ?? false);
}

function emarioh_booking_sms_notifications_are_enabled(): bool
{
    return emarioh_booking_status_sms_is_enabled();
}

function emarioh_default_sms_templates(): array
{
    $allPlaceholders = '[Client Name], [Booking Ref], [Event Date], [Event Time], [Event Type], [Event Schedule], [Visit Date], [Visit Time], [Visit Schedule], [Hold Deadline]';

    return [
        'booking_received' => [
            'template_key' => 'booking_received',
            'template_name' => 'Booking Received',
            'trigger_label' => 'Booking received',
            'use_case' => 'Sent after a client submits a new booking request.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], we received your [Event Type] booking for [Event Date] (Office Visit: [Visit Schedule]). We are checking availability and will update you soon. Ref: [Booking Ref].',
            'placeholders' => $allPlaceholders,
            'sort_order' => 20,
            'is_active' => true,
        ],
        'booking_approved' => [
            'template_key' => 'booking_approved',
            'template_name' => 'Booking Approved',
            'trigger_label' => 'Booking approved',
            'use_case' => 'Sent after the admin approves a booking request with office visit and down payment deadline.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], your [Event Type] booking for [Event Date] is approved! Office Visit: [Visit Schedule]. Please settle your down payment online or at our office on or before [Hold Deadline] to lock your date. Ref: [Booking Ref].',
            'placeholders' => $allPlaceholders,
            'sort_order' => 30,
            'is_active' => true,
        ],
        'office_visit_reminder' => [
            'template_key' => 'office_visit_reminder',
            'template_name' => 'Office Visit Reminder',
            'trigger_label' => 'Office visit reminder',
            'use_case' => 'Automatically sent 1 day before or on the day of the client\'s scheduled office visit.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], reminder for your office visit on [Visit Schedule] for booking [Booking Ref] ([Event Date]). Please settle your down payment on or before [Hold Deadline] to keep your date locked.',
            'placeholders' => $allPlaceholders,
            'sort_order' => 35,
            'is_active' => true,
        ],
        'booking_rejected' => [
            'template_key' => 'booking_rejected',
            'template_name' => 'Booking Rejected',
            'trigger_label' => 'Booking rejected',
            'use_case' => 'Sent after the admin rejects a booking request.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], your booking [Booking Ref] for [Event Date] was not approved. Please review your client portal or contact us for assistance.',
            'placeholders' => $allPlaceholders,
            'sort_order' => 40,
            'is_active' => true,
        ],
        'downpayment_reminder' => [
            'template_key' => 'downpayment_reminder',
            'template_name' => 'Down Payment Reminder',
            'trigger_label' => 'Down payment reminder',
            'use_case' => 'Sent by the admin when the approved booking still has no posted down payment.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], this is a reminder that your down payment for [Booking Ref] is still pending. Please complete your payment online or at our office on or before [Hold Deadline] to keep [Event Date] locked.',
            'placeholders' => $allPlaceholders,
            'sort_order' => 50,
            'is_active' => true,
        ],
        'payment_verified' => [
            'template_key' => 'payment_verified',
            'template_name' => 'Payment Verified',
            'trigger_label' => 'Payment verified',
            'use_case' => 'Sent after the system confirms a client payment.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], your payment for booking [Booking Ref] has been verified. Your reservation for [Event Date] is now confirmed and locked. Thank you!',
            'placeholders' => $allPlaceholders,
            'sort_order' => 60,
            'is_active' => true,
        ],
        'reservation_expired' => [
            'template_key' => 'reservation_expired',
            'template_name' => 'Reservation Expired (Unpaid)',
            'trigger_label' => 'Reservation expired',
            'use_case' => 'Automatically sent when an unpaid booking expires after the office visit / down payment deadline.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], your unpaid booking [Booking Ref] for [Event Date] has expired because no down payment was received by [Hold Deadline]. The date has been reopened. You may submit a new booking anytime.',
            'placeholders' => $allPlaceholders,
            'sort_order' => 65,
            'is_active' => true,
        ],
        'final_event_reminder' => [
            'template_key' => 'final_event_reminder',
            'template_name' => 'Final Event Reminder',
            'trigger_label' => 'Final event reminder',
            'use_case' => 'Automatically sent 1 day before the scheduled event date for final coordination.',
            'template_body' => 'Emarioh Catering: Hi [Client Name], this is your event reminder for [Event Date]. Please keep your line open for final coordination. Thank you.',
            'placeholders' => $allPlaceholders,
            'sort_order' => 70,
            'is_active' => true,
        ],
    ];
}

function emarioh_default_sms_template(string $templateKey): ?array
{
    $templates = emarioh_default_sms_templates();
    return $templates[$templateKey] ?? null;
}

function emarioh_fetch_sms_templates(PDO $db, array $templateKeys = []): array
{
    emarioh_ensure_sms_templates($db);

    $defaultTemplates = emarioh_default_sms_templates();
    $normalizedKeys = $templateKeys === []
        ? array_keys($defaultTemplates)
        : array_values(array_filter(
            array_map(
                static fn ($key): string => trim((string) $key),
                $templateKeys
            ),
            static fn (string $key): bool => $key !== '' && array_key_exists($key, $defaultTemplates)
        ));

    if ($normalizedKeys === []) {
        return [];
    }

    $queryPlaceholders = [];
    $queryParams = [];

    foreach ($normalizedKeys as $index => $templateKey) {
        $placeholder = ':template_key_' . $index;
        $queryPlaceholders[] = $placeholder;
        $queryParams[$placeholder] = $templateKey;
    }

    $statement = $db->prepare(sprintf(
        'SELECT * FROM sms_templates WHERE template_key IN (%s) ORDER BY sort_order ASC, id ASC',
        implode(', ', $queryPlaceholders)
    ));
    $statement->execute($queryParams);

    $templatesByKey = [];

    foreach ($statement->fetchAll() as $row) {
        if (!is_array($row)) {
            continue;
        }

        $templateKey = trim((string) ($row['template_key'] ?? ''));

        if ($templateKey === '') {
            continue;
        }

        $templatesByKey[$templateKey] = array_merge(
            $defaultTemplates[$templateKey] ?? [],
            $row
        );
    }

    $orderedTemplates = [];

    foreach ($normalizedKeys as $templateKey) {
        if (isset($templatesByKey[$templateKey])) {
            $orderedTemplates[$templateKey] = $templatesByKey[$templateKey];
            continue;
        }

        if (isset($defaultTemplates[$templateKey])) {
            $orderedTemplates[$templateKey] = $defaultTemplates[$templateKey];
        }
    }

    return $orderedTemplates;
}

function emarioh_save_sms_templates(PDO $db, array $templateBodies): array
{
    $defaultTemplates = emarioh_default_sms_templates();

    if ($defaultTemplates === []) {
        return [];
    }

    $currentTemplates = emarioh_fetch_sms_templates($db);
    $statement = $db->prepare('
        INSERT INTO sms_templates (
            template_key,
            template_name,
            trigger_label,
            use_case,
            template_body,
            placeholders,
            sort_order,
            is_active
        ) VALUES (
            :template_key,
            :template_name,
            :trigger_label,
            :use_case,
            :template_body,
            :placeholders,
            :sort_order,
            :is_active
        )
        ON DUPLICATE KEY UPDATE
            template_name = VALUES(template_name),
            trigger_label = VALUES(trigger_label),
            use_case = VALUES(use_case),
            template_body = VALUES(template_body),
            placeholders = VALUES(placeholders),
            sort_order = VALUES(sort_order),
            is_active = VALUES(is_active)
    ');

    $db->beginTransaction();

    try {
        foreach ($defaultTemplates as $templateKey => $defaultTemplate) {
            if (!array_key_exists($templateKey, $templateBodies)) {
                continue;
            }

            $currentTemplate = $currentTemplates[$templateKey] ?? $defaultTemplate;
            $templateBody = trim((string) $templateBodies[$templateKey]);

            $statement->execute([
                ':template_key' => $templateKey,
                ':template_name' => (string) ($defaultTemplate['template_name'] ?? $currentTemplate['template_name'] ?? $templateKey),
                ':trigger_label' => (string) ($defaultTemplate['trigger_label'] ?? $currentTemplate['trigger_label'] ?? $templateKey),
                ':use_case' => emarioh_trim_or_null((string) ($defaultTemplate['use_case'] ?? $currentTemplate['use_case'] ?? '')),
                ':template_body' => $templateBody,
                ':placeholders' => emarioh_trim_or_null((string) ($defaultTemplate['placeholders'] ?? $currentTemplate['placeholders'] ?? '')),
                ':sort_order' => (int) ($defaultTemplate['sort_order'] ?? $currentTemplate['sort_order'] ?? 0),
                ':is_active' => !empty($currentTemplate['is_active']) ? 1 : (!empty($defaultTemplate['is_active']) ? 1 : 0),
            ]);
        }

        $db->commit();
    } catch (Throwable $throwable) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $throwable;
    }

    return emarioh_fetch_sms_templates($db);
}

function emarioh_find_sms_template_by_key(PDO $db, string $templateKey): ?array
{
    $normalizedKey = trim($templateKey);

    if ($normalizedKey === '') {
        return null;
    }

    emarioh_ensure_sms_templates($db);

    $statement = $db->prepare('
        SELECT *
        FROM sms_templates
        WHERE template_key = :template_key
        LIMIT 1
    ');
    $statement->execute([
        ':template_key' => $normalizedKey,
    ]);

    $template = $statement->fetch();

    if (is_array($template)) {
        return $template;
    }

    return emarioh_default_sms_template($normalizedKey);
}

function emarioh_render_sms_template_body(string $templateBody, array $placeholderValues = []): string
{
    if ($templateBody === '') {
        return '';
    }

    $replacements = [];

    foreach ($placeholderValues as $placeholder => $value) {
        $normalizedPlaceholder = trim((string) $placeholder);

        if ($normalizedPlaceholder === '') {
            continue;
        }

        $replacementValue = trim((string) $value);

        if (!str_starts_with($normalizedPlaceholder, '[')) {
            $normalizedPlaceholder = '[' . $normalizedPlaceholder;
        }

        if (!str_ends_with($normalizedPlaceholder, ']')) {
            $normalizedPlaceholder .= ']';
        }

        $replacements[$normalizedPlaceholder] = $replacementValue;
    }

    return trim(strtr($templateBody, $replacements));
}

function emarioh_send_sms_message(PDO $db, string $recipientName, string $mobile, string $message, array $options = []): array
{
    $smsConfig = emarioh_config()['sms'] ?? [];
    $semaphoreConfig = is_array($smsConfig['semaphore'] ?? null) ? $smsConfig['semaphore'] : [];
    $apiKey = trim((string) ($semaphoreConfig['api_key'] ?? ''));
    $endpoint = trim((string) ($options['endpoint'] ?? ($semaphoreConfig['messages_endpoint'] ?? 'https://api.semaphore.co/api/v4/messages')));
    $senderName = trim((string) ($semaphoreConfig['sender_name'] ?? ''));
    $timeoutSeconds = max(5, (int) ($semaphoreConfig['timeout_seconds'] ?? 15));
    $actualMessage = trim(preg_replace('/\s+/', ' ', $message) ?? '');
    $logEntry = [
        'template_id' => (int) ($options['template_id'] ?? 0),
        'booking_id' => (int) ($options['booking_id'] ?? 0),
        'inquiry_id' => (int) ($options['inquiry_id'] ?? 0),
        'scheduled_at' => $options['scheduled_at'] ?? null,
        'recipient_name' => $recipientName,
        'recipient_mobile' => $mobile,
        'trigger_label' => (string) ($options['trigger_label'] ?? 'SMS Notification'),
        'message_body' => $actualMessage,
        'source_label' => (string) ($options['source_label'] ?? 'System'),
        'provider_name' => 'Semaphore',
    ];

    if (!emarioh_sms_provider_is_ready(is_array($smsConfig) ? $smsConfig : [])) {
        return [
            'ok' => false,
            'message' => 'SMS gateway is not configured.',
            'skipped' => true,
        ];
    }

    if (!emarioh_is_valid_mobile($mobile)) {
        emarioh_log_sms_queue($db, array_merge($logEntry, [
            'status' => 'failed',
            'failure_reason' => 'Recipient mobile number is invalid.',
        ]));

        return [
            'ok' => false,
            'message' => 'SMS recipient mobile number is invalid.',
        ];
    }

    if ($actualMessage === '') {
        emarioh_log_sms_queue($db, array_merge($logEntry, [
            'status' => 'failed',
            'failure_reason' => 'SMS message body is empty.',
        ]));

        return [
            'ok' => false,
            'message' => 'SMS message body is empty.',
        ];
    }

    $payload = [
        'apikey' => $apiKey,
        'number' => $mobile,
        'message' => $actualMessage,
    ];

    if ($senderName !== '') {
        $payload['sendername'] = $senderName;
    }

    $httpResult = emarioh_http_post_form($endpoint, $payload, $timeoutSeconds);

    if ($httpResult['error'] !== null) {
        emarioh_log_sms_queue($db, array_merge($logEntry, [
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $httpResult['error'],
        ]));

        return [
            'ok' => false,
            'message' => 'SMS could not be sent right now. Please try again in a moment.',
        ];
    }

    if ($httpResult['status_code'] >= 400) {
        $failureReason = 'Semaphore returned HTTP ' . $httpResult['status_code'];
        $responseSummary = emarioh_summarize_http_body($httpResult['body']);

        if ($responseSummary !== '') {
            $failureReason .= ': ' . $responseSummary;
        }

        emarioh_log_sms_queue($db, array_merge($logEntry, [
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $failureReason,
        ]));

        return [
            'ok' => false,
            'message' => 'SMS could not be sent right now. Please try again in a moment.',
        ];
    }

    $decoded = json_decode($httpResult['body'], true);
    $providerMessage = is_array($decoded[0] ?? null) ? $decoded[0] : null;

    if (!is_array($providerMessage)) {
        $failureReason = 'Unexpected Semaphore response.';
        $responseSummary = emarioh_summarize_http_body($httpResult['body']);

        if ($responseSummary !== '') {
            $failureReason .= ' ' . $responseSummary;
        }

        emarioh_log_sms_queue($db, array_merge($logEntry, [
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $failureReason,
        ]));

        return [
            'ok' => false,
            'message' => 'SMS could not be sent right now. Please try again in a moment.',
        ];
    }

    $providerStatus = (string) ($providerMessage['status'] ?? 'Queued');
    $queueStatus = emarioh_map_sms_queue_status($providerStatus);
    $providerMessageBody = trim((string) ($providerMessage['message'] ?? ''));
    $providerMessageId = (string) ($providerMessage['message_id'] ?? '');
    $failureReason = null;

    if ($providerMessageBody !== '') {
        $actualMessage = $providerMessageBody;
    }

    if ($queueStatus === 'failed') {
        $failureReason = 'Semaphore status: ' . $providerStatus;
    }

    emarioh_log_sms_queue($db, array_merge($logEntry, [
        'message_body' => $actualMessage,
        'provider_message_id' => $providerMessageId === '' ? null : $providerMessageId,
        'status' => $queueStatus,
        'failure_reason' => $failureReason,
    ]));

    if ($queueStatus === 'failed') {
        return [
            'ok' => false,
            'message' => 'SMS could not be sent right now. Please try again in a moment.',
        ];
    }

    return [
        'ok' => true,
        'provider_status' => $providerStatus,
    ];
}

function emarioh_send_otp_sms(PDO $db, string $recipientName, string $mobile, string $otp, string $purpose): array
{
    $smsConfig = emarioh_config()['sms'] ?? [];
    $semaphoreConfig = is_array($smsConfig['semaphore'] ?? null) ? $smsConfig['semaphore'] : [];
    $apiKey = trim((string) ($semaphoreConfig['api_key'] ?? ''));
    $endpoint = trim((string) ($semaphoreConfig['endpoint'] ?? 'https://api.semaphore.co/api/v4/otp'));
    $senderName = trim((string) ($semaphoreConfig['sender_name'] ?? ''));
    $timeoutSeconds = max(5, (int) ($semaphoreConfig['timeout_seconds'] ?? 15));
    $messageTemplate = emarioh_otp_message_template($purpose);
    $payload = [
        'apikey' => $apiKey,
        'number' => $mobile,
        'message' => $messageTemplate,
        'code' => $otp,
    ];

    if ($senderName !== '') {
        $payload['sendername'] = $senderName;
    }

    $actualMessage = str_replace('{otp}', $otp, $messageTemplate);
    $httpResult = emarioh_http_post_form($endpoint, $payload, $timeoutSeconds);

    if ($httpResult['error'] !== null) {
        emarioh_log_sms_queue($db, [
            'recipient_name' => $recipientName,
            'recipient_mobile' => $mobile,
            'trigger_label' => emarioh_otp_trigger_label($purpose),
            'message_body' => $actualMessage,
            'source_label' => 'OTP Verification',
            'provider_name' => 'Semaphore',
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $httpResult['error'],
        ]);

        return [
            'ok' => false,
            'message' => 'OTP could not be sent right now. Please try again in a moment.',
        ];
    }

    if ($httpResult['status_code'] >= 400) {
        $failureReason = 'Semaphore returned HTTP ' . $httpResult['status_code'];
        $responseSummary = emarioh_summarize_http_body($httpResult['body']);

        if ($responseSummary !== '') {
            $failureReason .= ': ' . $responseSummary;
        }

        emarioh_log_sms_queue($db, [
            'recipient_name' => $recipientName,
            'recipient_mobile' => $mobile,
            'trigger_label' => emarioh_otp_trigger_label($purpose),
            'message_body' => $actualMessage,
            'source_label' => 'OTP Verification',
            'provider_name' => 'Semaphore',
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $failureReason,
        ]);

        return [
            'ok' => false,
            'message' => 'OTP could not be sent right now. Please try again in a moment.',
        ];
    }

    $decoded = json_decode($httpResult['body'], true);
    $providerMessage = is_array($decoded[0] ?? null) ? $decoded[0] : null;

    if (!is_array($providerMessage)) {
        $failureReason = 'Unexpected Semaphore response.';
        $responseSummary = emarioh_summarize_http_body($httpResult['body']);

        if ($responseSummary !== '') {
            $failureReason .= ' ' . $responseSummary;
        }

        emarioh_log_sms_queue($db, [
            'recipient_name' => $recipientName,
            'recipient_mobile' => $mobile,
            'trigger_label' => emarioh_otp_trigger_label($purpose),
            'message_body' => $actualMessage,
            'source_label' => 'OTP Verification',
            'provider_name' => 'Semaphore',
            'provider_message_id' => null,
            'status' => 'failed',
            'failure_reason' => $failureReason,
        ]);

        return [
            'ok' => false,
            'message' => 'OTP could not be sent right now. Please try again in a moment.',
        ];
    }

    $providerStatus = (string) ($providerMessage['status'] ?? 'Queued');
    $queueStatus = emarioh_map_sms_queue_status($providerStatus);
    $providerMessageBody = trim((string) ($providerMessage['message'] ?? ''));
    $providerMessageId = (string) ($providerMessage['message_id'] ?? '');
    $failureReason = null;

    if ($providerMessageBody !== '') {
        $actualMessage = $providerMessageBody;
    }

    if ($queueStatus === 'failed') {
        $failureReason = 'Semaphore status: ' . $providerStatus;
    }

    emarioh_log_sms_queue($db, [
        'recipient_name' => $recipientName,
        'recipient_mobile' => $mobile,
        'trigger_label' => emarioh_otp_trigger_label($purpose),
        'message_body' => $actualMessage,
        'source_label' => 'OTP Verification',
        'provider_name' => 'Semaphore',
        'provider_message_id' => $providerMessageId === '' ? null : $providerMessageId,
        'status' => $queueStatus,
        'failure_reason' => $failureReason,
    ]);

    if ($queueStatus === 'failed') {
        return [
            'ok' => false,
            'message' => 'OTP could not be sent right now. Please try again in a moment.',
        ];
    }

    return [
        'ok' => true,
        'provider_status' => $providerStatus,
    ];
}

function emarioh_otp_trigger_label(string $purpose): string
{
    return match ($purpose) {
        'admin_setup' => 'Admin setup OTP',
        'admin_mobile_update' => 'Admin mobile update OTP',
        'password_reset' => 'Password reset OTP',
        default => 'Client registration OTP',
    };
}

function emarioh_otp_message_template(string $purpose): string
{
    $validMinutes = max(1, (int) ceil(EMARIOH_OTP_TTL / 60));

    if ($purpose === 'admin_setup') {
        return 'Emarioh Catering admin setup OTP: {otp}. Valid for ' . $validMinutes . ' minutes.';
    }

    if ($purpose === 'admin_mobile_update') {
        return 'Emarioh Catering admin mobile update OTP: {otp}. Verify your new mobile number within ' . $validMinutes . ' minutes.';
    }

    if ($purpose === 'password_reset') {
        return 'Emarioh Catering password reset OTP: {otp}. Use it to create your new password within ' . $validMinutes . ' minutes.';
    }

    return 'Emarioh Catering OTP: {otp}. Use it to finish your account registration. Valid for ' . $validMinutes . ' minutes.';
}

function emarioh_booking_sms_date_label(array $booking): string
{
    $eventDateValue = trim((string) ($booking['event_date'] ?? ''));
    $eventDate = DateTimeImmutable::createFromFormat('Y-m-d', $eventDateValue);

    if ($eventDate instanceof DateTimeImmutable && $eventDate->format('Y-m-d') === $eventDateValue) {
        return $eventDate->format('F j, Y');
    }

    return 'the scheduled date';
}

function emarioh_booking_sms_time_label(array $booking): string
{
    $eventTimeValue = trim((string) ($booking['event_time'] ?? ''));
    $eventTime = DateTimeImmutable::createFromFormat('H:i:s', $eventTimeValue)
        ?: DateTimeImmutable::createFromFormat('H:i', $eventTimeValue);

    if ($eventTime instanceof DateTimeImmutable) {
        return $eventTime->format('g:i A');
    }

    return 'the scheduled time';
}

function emarioh_booking_sms_schedule_label(array $booking): string
{
    $eventDateValue = trim((string) ($booking['event_date'] ?? ''));
    $eventTimeValue = trim((string) ($booking['event_time'] ?? ''));
    $eventDate = DateTimeImmutable::createFromFormat('Y-m-d', $eventDateValue);
    $eventTime = DateTimeImmutable::createFromFormat('H:i:s', $eventTimeValue)
        ?: DateTimeImmutable::createFromFormat('H:i', $eventTimeValue);

    if ($eventDate && $eventTime) {
        return $eventDate->format('F j, Y') . ' at ' . $eventTime->format('g:i A');
    }

    if ($eventDate) {
        return $eventDate->format('F j, Y');
    }

    if ($eventTime) {
        return $eventTime->format('g:i A');
    }

    return 'the scheduled date';
}

function emarioh_booking_sms_placeholder_values(array $booking): array
{
    $coordDateRaw = trim((string) ($booking['coordination_date'] ?? ''));
    $coordTimeRaw = trim((string) ($booking['coordination_time'] ?? ''));
    $coordDateObj = $coordDateRaw !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $coordDateRaw) : false;
    $visitDateLabel = $coordDateObj instanceof DateTimeImmutable ? $coordDateObj->format('F j, Y') : 'to be scheduled';
    $visitTimeTs = $coordTimeRaw !== '' ? strtotime('1970-01-01 ' . $coordTimeRaw) : false;
    $visitTimeLabel = $visitTimeTs !== false ? date('g:i A', $visitTimeTs) : 'office hours';
    $visitScheduleLabel = $coordDateObj instanceof DateTimeImmutable
        ? ($visitTimeTs !== false ? $visitDateLabel . ' at ' . $visitTimeLabel : $visitDateLabel)
        : 'to be scheduled';

    $expiresRaw = trim((string) ($booking['reservation_expires_at'] ?? ''));
    if ($expiresRaw === '' && !empty($booking['event_date'])) {
        $expiresRaw = (string) (emarioh_compute_booking_reservation_deadline($booking) ?? '');
    }
    $expiresTs = $expiresRaw !== '' ? strtotime($expiresRaw) : false;
    $holdDeadlineLabel = $expiresTs !== false ? date('F j, Y', $expiresTs) : $visitDateLabel;

    return [
        '[Client Name]' => emarioh_first_name((string) ($booking['primary_contact'] ?? 'Client')),
        '[Booking Ref]' => trim((string) ($booking['reference'] ?? 'your booking')) ?: 'your booking',
        '[Event Date]' => emarioh_booking_sms_date_label($booking),
        '[Event Time]' => emarioh_booking_sms_time_label($booking),
        '[Event Type]' => trim((string) ($booking['event_type'] ?? 'event')) ?: 'event',
        '[Event Schedule]' => emarioh_booking_sms_schedule_label($booking),
        '[Visit Date]' => $visitDateLabel,
        '[Visit Time]' => $visitTimeLabel,
        '[Visit Schedule]' => $visitScheduleLabel,
        '[Hold Deadline]' => $holdDeadlineLabel,
    ];
}

function emarioh_fetch_admin_sms_recipients(PDO $db): array
{
    try {
        $rows = $db->query("
            SELECT full_name, mobile
            FROM users
            WHERE role = 'admin'
              AND mobile IS NOT NULL
              AND TRIM(mobile) <> ''
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $recipients = [];
        $seenMobiles = [];
        foreach ($rows as $row) {
            $normalized = emarioh_normalize_mobile((string) ($row['mobile'] ?? ''));
            if ($normalized === '' || !emarioh_is_valid_mobile($normalized) || isset($seenMobiles[$normalized])) {
                continue;
            }
            $seenMobiles[$normalized] = true;
            $recipients[] = [
                'name' => trim((string) ($row['full_name'] ?? 'Admin')) ?: 'Admin',
                'mobile' => $normalized,
            ];
        }

        return $recipients;
    } catch (Throwable $throwable) {
        return [];
    }
}

function emarioh_send_admin_booking_sms(
    PDO $db,
    array $booking,
    string $messageBody,
    array $options = []
): array {
    $smsConfig = emarioh_config()['sms'] ?? [];
    if (
        !emarioh_booking_sms_notifications_are_enabled()
        || !emarioh_sms_provider_is_ready(is_array($smsConfig) ? $smsConfig : [])
    ) {
        return ['ok' => false, 'skipped' => true, 'message' => 'SMS notifications unavailable.'];
    }

    $trimmedMessage = trim($messageBody);
    if ($trimmedMessage === '') {
        return ['ok' => false, 'skipped' => true, 'message' => 'Empty admin SMS body.'];
    }

    $recipients = emarioh_fetch_admin_sms_recipients($db);
    if ($recipients === []) {
        return ['ok' => false, 'skipped' => true, 'message' => 'No admin mobile number configured.'];
    }

    $bookingId = (int) ($booking['id'] ?? 0);
    $triggerLabel = trim((string) ($options['trigger_label'] ?? 'Admin alert')) ?: 'Admin alert';
    $sourceLabel = trim((string) ($options['source_label'] ?? 'Admin Alert')) ?: 'Admin Alert';
    $dedupe = !empty($options['dedupe']);
    $sentCount = 0;

    $dedupeStmt = ($dedupe && $bookingId > 0)
        ? $db->prepare("
            SELECT 1
            FROM sms_queue
            WHERE booking_id = :booking_id
              AND recipient_mobile = :mobile
              AND status IN ('sent', 'queued')
              AND LOWER(TRIM(COALESCE(trigger_label, ''))) = :trigger_label
            LIMIT 1
        ")
        : null;

    foreach ($recipients as $recipient) {
        if ($dedupeStmt !== null) {
            $dedupeStmt->execute([
                ':booking_id' => $bookingId,
                ':mobile' => $recipient['mobile'],
                ':trigger_label' => strtolower($triggerLabel),
            ]);
            if ($dedupeStmt->fetchColumn() !== false) {
                continue;
            }
        }

        $result = emarioh_send_sms_message(
            $db,
            $recipient['name'],
            $recipient['mobile'],
            $trimmedMessage,
            [
                'booking_id' => $bookingId,
                'trigger_label' => $triggerLabel,
                'source_label' => $sourceLabel,
            ]
        );

        if (!empty($result['ok'])) {
            $sentCount++;
        }
    }

    return ['ok' => $sentCount > 0, 'sent_count' => $sentCount];
}

function emarioh_send_booking_sms_template(
    PDO $db,
    array $booking,
    string $templateKey,
    array $options = []
): array {
    if (!emarioh_booking_sms_notifications_are_enabled()) {
        return [
            'ok' => false,
            'message' => 'Booking SMS notifications are disabled.',
            'skipped' => true,
        ];
    }

    $template = emarioh_find_sms_template_by_key($db, $templateKey);

    if ($template === null) {
        return [
            'ok' => false,
            'message' => 'SMS template could not be found.',
            'skipped' => true,
        ];
    }

    if (array_key_exists('is_active', $template) && !(bool) ($template['is_active'] ?? false)) {
        return [
            'ok' => false,
            'message' => 'SMS template is inactive.',
            'skipped' => true,
        ];
    }

    $messageBody = emarioh_render_sms_template_body(
        (string) ($template['template_body'] ?? ''),
        array_merge(
            emarioh_booking_sms_placeholder_values($booking),
            is_array($options['placeholders'] ?? null) ? $options['placeholders'] : []
        )
    );

    if ($messageBody === '') {
        return [
            'ok' => false,
            'message' => 'SMS template body is empty.',
            'skipped' => true,
        ];
    }

    return emarioh_send_sms_message(
        $db,
        (string) ($booking['primary_contact'] ?? 'Client'),
        emarioh_normalize_mobile((string) ($booking['primary_mobile'] ?? '')),
        $messageBody,
        [
            'template_id' => (int) ($template['id'] ?? 0),
            'booking_id' => (int) ($booking['id'] ?? 0),
            'scheduled_at' => $options['scheduled_at'] ?? null,
            'trigger_label' => (string) ($options['trigger_label'] ?? ($template['trigger_label'] ?? 'Booking update')),
            'source_label' => (string) ($options['source_label'] ?? 'Booking Management'),
        ]
    );
}

function emarioh_send_booking_status_sms(PDO $db, array $booking, string $status): array
{
    $templateKey = match ($status) {
        'approved' => 'booking_approved',
        'rejected' => 'booking_rejected',
        default => '',
    };

    if ($templateKey === '') {
        return [
            'ok' => false,
            'message' => 'Booking status SMS is only available for approved or rejected bookings.',
            'skipped' => true,
        ];
    }

    return emarioh_send_booking_sms_template(
        $db,
        $booking,
        $templateKey,
        [
            'trigger_label' => $status === 'approved' ? 'Booking approved' : 'Booking rejected',
            'source_label' => 'Booking Management',
        ]
    );
}

function emarioh_can_send_downpayment_reminder(array $booking, ?array $invoice): bool
{
    if ($invoice === null) {
        return false;
    }

    $bookingStatus = strtolower(trim((string) ($booking['status'] ?? 'pending_review')));
    $invoiceStatus = strtolower(trim((string) ($invoice['status'] ?? 'pending')));
    $amountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));

    return in_array($bookingStatus, ['approved', 'completed'], true)
        && in_array($invoiceStatus, ['pending', 'review'], true)
        && $amountPaidValue <= 0.00001
        && $balanceDueValue > 0.00001;
}

function emarioh_can_send_final_event_reminder(array $booking): bool
{
    $bookingStatus = strtolower(trim((string) ($booking['status'] ?? 'pending_review')));

    if (!in_array($bookingStatus, ['approved', 'completed'], true)) {
        return false;
    }

    $eventDateValue = trim((string) ($booking['event_date'] ?? ''));
    $eventDate = DateTimeImmutable::createFromFormat('Y-m-d', $eventDateValue);

    if (!$eventDate instanceof DateTimeImmutable || $eventDate->format('Y-m-d') !== $eventDateValue) {
        return false;
    }

    return $eventDate >= new DateTimeImmutable('today');
}

function emarioh_map_sms_queue_status(string $providerStatus): string
{
    return match (strtolower(trim($providerStatus))) {
        'sent' => 'sent',
        'failed', 'refunded', 'rejected' => 'failed',
        default => 'queued',
    };
}

function emarioh_release_curl_handle($curl): void
{
    if ($curl === null || $curl === false || PHP_VERSION_ID >= 80000) {
        return;
    }

    if (!function_exists('curl_close')) {
        return;
    }

    call_user_func('curl_close', $curl);
}

function emarioh_http_post_form(string $url, array $payload, int $timeoutSeconds): array
{
    $body = http_build_query($payload);

    if (function_exists('curl_init')) {
        $curl = curl_init($url);

        if ($curl === false) {
            return [
                'status_code' => 0,
                'body' => '',
                'error' => 'Failed to initialize cURL.',
            ];
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);

        $responseBody = curl_exec($curl);
        $error = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        emarioh_release_curl_handle($curl);

        return [
            'status_code' => $statusCode,
            'body' => is_string($responseBody) ? $responseBody : '',
            'error' => $error !== '' ? $error : null,
        ];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => $timeoutSeconds,
            'ignore_errors' => true,
        ],
    ]);
    $responseBody = @file_get_contents($url, false, $context);
    $statusCode = 0;
    $responseHeaders = $http_response_header ?? [];

    foreach ($responseHeaders as $headerLine) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/i', $headerLine, $matches)) {
            $statusCode = (int) $matches[1];
            break;
        }
    }

    return [
        'status_code' => $statusCode,
        'body' => is_string($responseBody) ? $responseBody : '',
        'error' => $responseBody === false ? 'Failed to connect to Semaphore.' : null,
    ];
}

function emarioh_http_request_json(
    string $method,
    string $url,
    array $headers = [],
    ?array $payload = null,
    int $timeoutSeconds = 20
): array {
    $normalizedMethod = strtoupper(trim($method));
    $requestHeaders = array_values(array_filter(array_merge([
        'Accept: application/json',
    ], $headers)));
    $body = $payload === null
        ? null
        : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($payload !== null) {
        $hasContentType = false;

        foreach ($requestHeaders as $headerValue) {
            if (stripos($headerValue, 'Content-Type:') === 0) {
                $hasContentType = true;
                break;
            }
        }

        if (!$hasContentType) {
            $requestHeaders[] = 'Content-Type: application/json';
        }
    }

    if (function_exists('curl_init')) {
        $curl = curl_init($url);

        if ($curl === false) {
            return [
                'status_code' => 0,
                'body' => '',
                'error' => 'Failed to initialize cURL.',
            ];
        }

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $normalizedMethod,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($body !== null && $normalizedMethod !== 'GET') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($curl);
        $error = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        emarioh_release_curl_handle($curl);

        return [
            'status_code' => $statusCode,
            'body' => is_string($responseBody) ? $responseBody : '',
            'error' => $error !== '' ? $error : null,
        ];
    }

    $headerString = implode("\r\n", $requestHeaders);
    if ($headerString !== '') {
        $headerString .= "\r\n";
    }

    $context = stream_context_create([
        'http' => [
            'method' => $normalizedMethod,
            'header' => $headerString,
            'content' => $body ?? '',
            'timeout' => $timeoutSeconds,
            'ignore_errors' => true,
        ],
    ]);
    $responseBody = @file_get_contents($url, false, $context);
    $statusCode = 0;
    $responseHeaders = $http_response_header ?? [];

    foreach ($responseHeaders as $headerLine) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/i', $headerLine, $matches)) {
            $statusCode = (int) $matches[1];
            break;
        }
    }

    return [
        'status_code' => $statusCode,
        'body' => is_string($responseBody) ? $responseBody : '',
        'error' => $responseBody === false ? 'Failed to connect to remote service.' : null,
    ];
}

function emarioh_summarize_http_body(string $body): string
{
    $summary = trim(preg_replace('/\s+/', ' ', $body) ?? '');

    if ($summary === '') {
        return '';
    }

    return function_exists('mb_substr')
        ? mb_substr($summary, 0, 180)
        : substr($summary, 0, 180);
}

function emarioh_log_sms_queue(PDO $db, array $entry): void
{
    try {
        $status = in_array((string) ($entry['status'] ?? 'queued'), ['queued', 'sent', 'failed', 'cancelled'], true)
            ? (string) $entry['status']
            : 'queued';
        $templateId = (int) ($entry['template_id'] ?? 0);
        $bookingId = (int) ($entry['booking_id'] ?? 0);
        $inquiryId = (int) ($entry['inquiry_id'] ?? 0);

        $db->prepare('
            INSERT INTO sms_queue (
                template_id,
                booking_id,
                inquiry_id,
                recipient_name,
                recipient_mobile,
                trigger_label,
                message_body,
                source_label,
                provider_name,
                provider_message_id,
                scheduled_at,
                sent_at,
                failed_at,
                status,
                failure_reason
            ) VALUES (
                :template_id,
                :booking_id,
                :inquiry_id,
                :recipient_name,
                :recipient_mobile,
                :trigger_label,
                :message_body,
                :source_label,
                :provider_name,
                :provider_message_id,
                :scheduled_at,
                :sent_at,
                :failed_at,
                :status,
                :failure_reason
            )
        ')->execute([
            ':template_id' => $templateId > 0 ? $templateId : null,
            ':booking_id' => $bookingId > 0 ? $bookingId : null,
            ':inquiry_id' => $inquiryId > 0 ? $inquiryId : null,
            ':recipient_name' => (string) ($entry['recipient_name'] ?? 'Client'),
            ':recipient_mobile' => (string) ($entry['recipient_mobile'] ?? ''),
            ':trigger_label' => (string) ($entry['trigger_label'] ?? 'SMS Notification'),
            ':message_body' => (string) ($entry['message_body'] ?? ''),
            ':source_label' => (string) ($entry['source_label'] ?? 'System'),
            ':provider_name' => (string) ($entry['provider_name'] ?? 'Semaphore'),
            ':provider_message_id' => $entry['provider_message_id'] ?? null,
            ':scheduled_at' => $entry['scheduled_at'] ?? null,
            ':sent_at' => $status === 'sent' ? date('Y-m-d H:i:s') : null,
            ':failed_at' => $status === 'failed' ? date('Y-m-d H:i:s') : null,
            ':status' => $status,
            ':failure_reason' => $entry['failure_reason'] ?? null,
        ]);
    } catch (Throwable $exception) {
        // Queue logging should not block OTP delivery.
    }
}

function emarioh_set_remember_cookie(string $selector, string $validator, int $expiresAt): void
{
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    setcookie(EMARIOH_REMEMBER_COOKIE, $selector . ':' . $validator, [
        'expires' => $expiresAt,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function emarioh_clear_remember_cookie(): void
{
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    setcookie(EMARIOH_REMEMBER_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function emarioh_parse_remember_cookie(): ?array
{
    $cookieValue = trim((string) ($_COOKIE[EMARIOH_REMEMBER_COOKIE] ?? ''));

    if ($cookieValue === '' || !str_contains($cookieValue, ':')) {
        return null;
    }

    [$selector, $validator] = explode(':', $cookieValue, 2);

    if (!preg_match('/^[a-f0-9]+$/i', $selector) || !preg_match('/^[a-f0-9]+$/i', $validator)) {
        return null;
    }

    return [
        'selector' => $selector,
        'validator' => $validator,
    ];
}

function emarioh_issue_remember_token(PDO $db, int $userId): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(33));
    $expiresAt = time() + EMARIOH_REMEMBER_TTL;

    $db->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id')
        ->execute([
            ':user_id' => $userId,
        ]);

    $db->prepare('
        INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at, created_at)
        VALUES (:user_id, :selector, :token_hash, :expires_at, :created_at)
    ')->execute([
        ':user_id' => $userId,
        ':selector' => $selector,
        ':token_hash' => hash('sha256', $validator),
        ':expires_at' => $expiresAt,
        ':created_at' => time(),
    ]);

    emarioh_set_remember_cookie($selector, $validator, $expiresAt);
}

function emarioh_remove_remember_token(PDO $db): void
{
    $rememberCookie = emarioh_parse_remember_cookie();

    if ($rememberCookie !== null) {
        $db->prepare('DELETE FROM remember_tokens WHERE selector = :selector')
            ->execute([
                ':selector' => $rememberCookie['selector'],
            ]);
    }

    emarioh_clear_remember_cookie();
}

function emarioh_revoke_all_remember_tokens(PDO $db, int $userId): void
{
    $db->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id')
        ->execute([
            ':user_id' => $userId,
        ]);
}

function emarioh_restore_user_from_remember_cookie(PDO $db): ?array
{
    $rememberCookie = emarioh_parse_remember_cookie();

    if ($rememberCookie === null) {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM remember_tokens
        WHERE selector = :selector AND expires_at >= :now
        LIMIT 1
    ');
    $statement->execute([
        ':selector' => $rememberCookie['selector'],
        ':now' => time(),
    ]);

    $token = $statement->fetch();

    if (!is_array($token)) {
        emarioh_clear_remember_cookie();
        return null;
    }

    $validatorHash = hash('sha256', $rememberCookie['validator']);

    if (!hash_equals((string) $token['token_hash'], $validatorHash)) {
        $db->prepare('DELETE FROM remember_tokens WHERE selector = :selector')
            ->execute([
                ':selector' => $rememberCookie['selector'],
            ]);
        emarioh_clear_remember_cookie();
        return null;
    }

    $user = emarioh_find_user_by_id($db, (int) $token['user_id']);

    if ($user === null) {
        $db->prepare('DELETE FROM remember_tokens WHERE selector = :selector')
            ->execute([
                ':selector' => $rememberCookie['selector'],
            ]);
        emarioh_clear_remember_cookie();
        return null;
    }

    session_regenerate_id(true);
    $_SESSION['auth'] = [
        'user_id' => (int) $user['id'],
    ];

    $db->prepare('UPDATE remember_tokens SET last_used_at = :last_used_at WHERE id = :id')
        ->execute([
            ':last_used_at' => time(),
            ':id' => (int) $token['id'],
        ]);

    return $user;
}

function emarioh_current_user(): ?array
{
    static $hasLoaded = false;
    static $currentUser = null;

    if ($hasLoaded) {
        return $currentUser;
    }

    $hasLoaded = true;
    $db = emarioh_db();
    $userId = (int) ($_SESSION['auth']['user_id'] ?? 0);

    if ($userId > 0) {
        $currentUser = emarioh_find_user_by_id($db, $userId);

        if ($currentUser !== null) {
            return $currentUser;
        }

        unset($_SESSION['auth']);
    }

    $currentUser = emarioh_restore_user_from_remember_cookie($db);
    return $currentUser;
}

function emarioh_login_user(PDO $db, array $user, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['auth'] = [
        'user_id' => (int) $user['id'],
    ];

    $db->prepare('UPDATE users SET last_login_at = :last_login_at, updated_at = :updated_at WHERE id = :id')
        ->execute([
            ':last_login_at' => time(),
            ':updated_at' => time(),
            ':id' => (int) $user['id'],
        ]);

    if ($remember) {
        emarioh_issue_remember_token($db, (int) $user['id']);
        return;
    }

    emarioh_remove_remember_token($db);
}

function emarioh_logout_user(PDO $db): void
{
    emarioh_remove_remember_token($db);
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $isHttps = emarioh_request_is_https();

        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_destroy();
}

function emarioh_redirect(string $url): never
{
    header('Location: ' . emarioh_resolve_redirect_url($url));
    exit;
}

function emarioh_require_authenticated_user(): array
{
    $currentUser = emarioh_current_user();

    if ($currentUser === null) {
        emarioh_fail('Please sign in to continue.', 401, [
            'redirect_url' => 'login.php?reason=session',
        ]);
    }

    return $currentUser;
}

function emarioh_require_role(string $role): array
{
    $currentUser = emarioh_require_authenticated_user();

    if ((string) ($currentUser['role'] ?? '') !== $role) {
        emarioh_fail('You do not have access to this action.', 403, [
            'redirect_url' => emarioh_role_landing_url((string) ($currentUser['role'] ?? 'client')),
        ]);
    }

    return $currentUser;
}

function emarioh_require_page_role(string $role): array
{
    $currentUser = emarioh_current_user();

    if ($currentUser === null) {
        if ($role === 'admin') {
            emarioh_redirect('login.php?reason=admin_only');
        }

        emarioh_redirect('login.php');
    }

    if ((string) ($currentUser['role'] ?? '') !== $role) {
        emarioh_redirect(emarioh_role_landing_url((string) ($currentUser['role'] ?? 'client')));
    }

    return $currentUser;
}

function emarioh_trim_or_null(?string $value): ?string
{
    $normalized = trim((string) $value);
    return $normalized === '' ? null : $normalized;
}

function emarioh_default_public_site_settings(): array
{
    return [
        'id' => 1,
        'hero_image_path' => null,
        'hero_image_alt' => 'Emarioh Catering Services hero image',
        'primary_mobile' => null,
        'secondary_mobile' => null,
        'public_email' => null,
        'inquiry_email' => null,
        'facebook_url' => null,
        'messenger_url' => null,
        'service_area' => null,
        'business_hours' => null,
        'business_address' => null,
        'map_embed_url' => null,
    ];
}

function emarioh_default_public_service_cards(): array
{
    return [
        'service_1' => [
            'slot_key' => 'service_1',
            'title' => 'Weddings & Birthdays',
            'description' => 'Exquisite setups, curated menus, and polished catering service for weddings, birthdays, and meaningful family celebrations.',
            'image_path' => null,
            'image_alt' => 'Weddings & Birthdays service image',
            'sort_order' => 1,
            'is_active' => 1,
        ],
        'service_2' => [
            'slot_key' => 'service_2',
            'title' => 'Corporate Catering',
            'description' => 'Professional catering support for meetings, seminars, trainings, company gatherings, and formal corporate events.',
            'image_path' => null,
            'image_alt' => 'Corporate Catering service image',
            'sort_order' => 2,
            'is_active' => 1,
        ],
        'service_3' => [
            'slot_key' => 'service_3',
            'title' => 'Debut & Social Events',
            'description' => 'Memorable styling, buffet presentation, and guest-ready service for debuts, anniversaries, reunions, and special occasions.',
            'image_path' => null,
            'image_alt' => 'Debut & Social Events service image',
            'sort_order' => 3,
            'is_active' => 1,
        ],
    ];
}

function emarioh_normalize_public_asset_path(?string $value, string $fallback = ''): string
{
    $normalized = str_replace('\\', '/', trim((string) $value));

    if ($normalized === '' || str_contains($normalized, '..')) {
        return $fallback;
    }

    if (preg_match('#^(?:assets|uploads)/[A-Za-z0-9._/-]+$#', $normalized) !== 1) {
        return $fallback;
    }

    return $normalized;
}

function emarioh_public_upload_buckets(): array
{
    return [
        'hero',
        'services',
        'gallery',
    ];
}

function emarioh_normalize_public_upload_bucket(string $bucket): string
{
    $normalizedBucket = strtolower(trim($bucket));

    if (!in_array($normalizedBucket, emarioh_public_upload_buckets(), true)) {
        throw new InvalidArgumentException('Unsupported upload bucket.');
    }

    return $normalizedBucket;
}

function emarioh_public_uploads_storage_path(): string
{
    return emarioh_storage_path() . DIRECTORY_SEPARATOR . 'uploads';
}

function emarioh_public_upload_relative_directory(string $bucket): string
{
    return 'uploads/' . emarioh_normalize_public_upload_bucket($bucket);
}

function emarioh_public_upload_absolute_directory(string $bucket): string
{
    return emarioh_public_uploads_storage_path() . DIRECTORY_SEPARATOR . emarioh_normalize_public_upload_bucket($bucket);
}

function emarioh_ensure_public_upload_directory(string $bucket): string
{
    $absoluteDirectory = emarioh_public_upload_absolute_directory($bucket);
    $bucketLabel = emarioh_normalize_public_upload_bucket($bucket);

    emarioh_ensure_directory_exists(
        $absoluteDirectory,
        sprintf('The %s upload directory could not be created. Check storage.path and write permissions.', $bucketLabel)
    );

    return $absoluteDirectory;
}

function emarioh_public_asset_is_storage_upload(string $relativePath): bool
{
    $normalized = emarioh_normalize_public_asset_path($relativePath);

    return $normalized !== '' && str_starts_with($normalized, 'uploads/');
}

function emarioh_public_asset_matches_upload_bucket(string $relativePath, string $bucket): bool
{
    $normalized = emarioh_normalize_public_asset_path($relativePath);

    if ($normalized === '') {
        return false;
    }

    $normalizedBucket = emarioh_normalize_public_upload_bucket($bucket);

    return str_starts_with($normalized, 'uploads/' . $normalizedBucket . '/')
        || str_starts_with($normalized, 'assets/images/uploads/' . $normalizedBucket . '/');
}

function emarioh_public_asset_absolute_path(string $relativePath): ?string
{
    $normalized = emarioh_normalize_public_asset_path($relativePath);

    if ($normalized === '') {
        return null;
    }

    if (emarioh_public_asset_is_storage_upload($normalized)) {
        return emarioh_public_uploads_storage_path() . DIRECTORY_SEPARATOR . ltrim(substr($normalized, strlen('uploads/')), '/');
    }

    return EMARIOH_BASE_PATH . '/' . $normalized;
}

function emarioh_public_asset_url(string $relativePath): string
{
    $normalized = emarioh_normalize_public_asset_path($relativePath);

    if ($normalized === '') {
        return '';
    }

    if (emarioh_public_asset_is_storage_upload($normalized)) {
        return emarioh_app_url('media.php?asset=' . rawurlencode($normalized));
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseDirectory = str_replace('\\', '/', dirname($scriptName));

    if ($baseDirectory === '.' || $baseDirectory === '/' || $baseDirectory === '\\') {
        return '/' . ltrim($normalized, '/');
    }

    return rtrim($baseDirectory, '/') . '/' . ltrim($normalized, '/');
}

function emarioh_fetch_public_site_settings(PDO $db): array
{
    $defaults = emarioh_default_public_site_settings();
    $statement = $db->query('SELECT * FROM public_site_settings WHERE id = 1 LIMIT 1');
    $settings = $statement->fetch();

    if (!is_array($settings)) {
        return $defaults;
    }

    $settings['hero_image_path'] = emarioh_normalize_public_asset_path(
        (string) ($settings['hero_image_path'] ?? ''),
        (string) $defaults['hero_image_path']
    );
    $settings['hero_image_alt'] = emarioh_trim_or_null((string) ($settings['hero_image_alt'] ?? ''))
        ?? (string) $defaults['hero_image_alt'];
    $settings['primary_mobile'] = emarioh_trim_or_null((string) ($settings['primary_mobile'] ?? ''));
    $settings['secondary_mobile'] = emarioh_trim_or_null((string) ($settings['secondary_mobile'] ?? ''));
    $settings['public_email'] = emarioh_trim_or_null((string) ($settings['public_email'] ?? ''));
    $settings['inquiry_email'] = emarioh_trim_or_null((string) ($settings['inquiry_email'] ?? ''));
    $settings['facebook_url'] = emarioh_trim_or_null((string) ($settings['facebook_url'] ?? ''));
    $settings['messenger_url'] = emarioh_trim_or_null((string) ($settings['messenger_url'] ?? ''));
    $settings['service_area'] = emarioh_trim_or_null((string) ($settings['service_area'] ?? ''));
    $settings['business_hours'] = emarioh_trim_or_null((string) ($settings['business_hours'] ?? ''));
    $settings['business_address'] = emarioh_trim_or_null((string) ($settings['business_address'] ?? ''));
    $settings['map_embed_url'] = emarioh_trim_or_null((string) ($settings['map_embed_url'] ?? ''));

    return array_merge($defaults, $settings);
}

function emarioh_save_public_site_settings(PDO $db, array $changes): array
{
    $defaults = emarioh_default_public_site_settings();
    $current = emarioh_fetch_public_site_settings($db);
    $next = [
        'id' => 1,
        'hero_image_path' => array_key_exists('hero_image_path', $changes)
            ? emarioh_normalize_public_asset_path(
                (string) $changes['hero_image_path'],
                (string) $defaults['hero_image_path']
            )
            : (string) ($current['hero_image_path'] ?? $defaults['hero_image_path']),
        'hero_image_alt' => array_key_exists('hero_image_alt', $changes)
            ? (emarioh_trim_or_null((string) $changes['hero_image_alt']) ?? (string) $defaults['hero_image_alt'])
            : ((string) ($current['hero_image_alt'] ?? $defaults['hero_image_alt']) ?: (string) $defaults['hero_image_alt']),
        'primary_mobile' => array_key_exists('primary_mobile', $changes)
            ? emarioh_trim_or_null((string) $changes['primary_mobile'])
            : emarioh_trim_or_null((string) ($current['primary_mobile'] ?? '')),
        'secondary_mobile' => array_key_exists('secondary_mobile', $changes)
            ? emarioh_trim_or_null((string) $changes['secondary_mobile'])
            : emarioh_trim_or_null((string) ($current['secondary_mobile'] ?? '')),
        'public_email' => array_key_exists('public_email', $changes)
            ? emarioh_trim_or_null((string) $changes['public_email'])
            : emarioh_trim_or_null((string) ($current['public_email'] ?? '')),
        'inquiry_email' => array_key_exists('inquiry_email', $changes)
            ? emarioh_trim_or_null((string) $changes['inquiry_email'])
            : emarioh_trim_or_null((string) ($current['inquiry_email'] ?? '')),
        'facebook_url' => array_key_exists('facebook_url', $changes)
            ? emarioh_trim_or_null((string) $changes['facebook_url'])
            : emarioh_trim_or_null((string) ($current['facebook_url'] ?? '')),
        'messenger_url' => array_key_exists('messenger_url', $changes)
            ? emarioh_trim_or_null((string) $changes['messenger_url'])
            : emarioh_trim_or_null((string) ($current['messenger_url'] ?? '')),
        'service_area' => array_key_exists('service_area', $changes)
            ? emarioh_trim_or_null((string) $changes['service_area'])
            : emarioh_trim_or_null((string) ($current['service_area'] ?? '')),
        'business_hours' => array_key_exists('business_hours', $changes)
            ? emarioh_trim_or_null((string) $changes['business_hours'])
            : emarioh_trim_or_null((string) ($current['business_hours'] ?? '')),
        'business_address' => array_key_exists('business_address', $changes)
            ? emarioh_trim_or_null((string) $changes['business_address'])
            : emarioh_trim_or_null((string) ($current['business_address'] ?? '')),
        'map_embed_url' => array_key_exists('map_embed_url', $changes)
            ? emarioh_trim_or_null((string) $changes['map_embed_url'])
            : emarioh_trim_or_null((string) ($current['map_embed_url'] ?? '')),
    ];

    $db->prepare('
        INSERT INTO public_site_settings (
            id,
            hero_image_path,
            hero_image_alt,
            primary_mobile,
            secondary_mobile,
            public_email,
            inquiry_email,
            facebook_url,
            messenger_url,
            service_area,
            business_hours,
            business_address,
            map_embed_url
        ) VALUES (
            :id,
            :hero_image_path,
            :hero_image_alt,
            :primary_mobile,
            :secondary_mobile,
            :public_email,
            :inquiry_email,
            :facebook_url,
            :messenger_url,
            :service_area,
            :business_hours,
            :business_address,
            :map_embed_url
        )
        ON DUPLICATE KEY UPDATE
            hero_image_path = VALUES(hero_image_path),
            hero_image_alt = VALUES(hero_image_alt),
            primary_mobile = VALUES(primary_mobile),
            secondary_mobile = VALUES(secondary_mobile),
            public_email = VALUES(public_email),
            inquiry_email = VALUES(inquiry_email),
            facebook_url = VALUES(facebook_url),
            messenger_url = VALUES(messenger_url),
            service_area = VALUES(service_area),
            business_hours = VALUES(business_hours),
            business_address = VALUES(business_address),
            map_embed_url = VALUES(map_embed_url)
    ')->execute([
        ':id' => 1,
        ':hero_image_path' => $next['hero_image_path'],
        ':hero_image_alt' => $next['hero_image_alt'],
        ':primary_mobile' => $next['primary_mobile'],
        ':secondary_mobile' => $next['secondary_mobile'],
        ':public_email' => $next['public_email'],
        ':inquiry_email' => $next['inquiry_email'],
        ':facebook_url' => $next['facebook_url'],
        ':messenger_url' => $next['messenger_url'],
        ':service_area' => $next['service_area'],
        ':business_hours' => $next['business_hours'],
        ':business_address' => $next['business_address'],
        ':map_embed_url' => $next['map_embed_url'],
    ]);

    return emarioh_fetch_public_site_settings($db);
}

function emarioh_fetch_public_service_cards(PDO $db): array
{
    $defaults = emarioh_default_public_service_cards();
    $rows = $db->query('
        SELECT
            slot_key,
            title,
            description,
            image_path,
            image_alt,
            sort_order,
            is_active
        FROM public_service_cards
        ORDER BY sort_order ASC, id ASC
    ')->fetchAll();

    foreach ($rows as $row) {
        $slotKey = (string) ($row['slot_key'] ?? '');

        if (!array_key_exists($slotKey, $defaults)) {
            continue;
        }

        $default = $defaults[$slotKey];
        $title = trim((string) ($row['title'] ?? ''));
        $description = trim((string) ($row['description'] ?? ''));
        $imagePath = emarioh_normalize_public_asset_path((string) ($row['image_path'] ?? ''), '');
        $imageAlt = emarioh_trim_or_null((string) ($row['image_alt'] ?? ''));

        $defaults[$slotKey] = [
            'slot_key' => $slotKey,
            'title' => $title !== '' ? $title : (string) $default['title'],
            'description' => $description !== '' ? $description : (string) $default['description'],
            'image_path' => $imagePath !== '' ? $imagePath : null,
            'image_alt' => $imageAlt ?? (string) $default['image_alt'],
            'sort_order' => (int) ($default['sort_order'] ?? 0),
            'is_active' => (int) ($row['is_active'] ?? 1) === 1 ? 1 : 0,
        ];
    }

    return $defaults;
}

function emarioh_save_public_service_cards(PDO $db, array $changes): array
{
    $defaults = emarioh_default_public_service_cards();
    $current = emarioh_fetch_public_service_cards($db);
    $statement = $db->prepare('
        INSERT INTO public_service_cards (
            slot_key,
            title,
            description,
            image_path,
            image_alt,
            sort_order,
            is_active
        ) VALUES (
            :slot_key,
            :title,
            :description,
            :image_path,
            :image_alt,
            :sort_order,
            :is_active
        )
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            description = VALUES(description),
            image_path = VALUES(image_path),
            image_alt = VALUES(image_alt),
            sort_order = VALUES(sort_order),
            is_active = VALUES(is_active)
    ');

    foreach ($defaults as $slotKey => $default) {
        $incoming = $changes[$slotKey] ?? null;
        $incoming = is_array($incoming) ? $incoming : [];
        $base = $current[$slotKey] ?? $default;
        $title = trim((string) ($incoming['title'] ?? ($base['title'] ?? $default['title'])));
        $description = trim((string) ($incoming['description'] ?? ($base['description'] ?? $default['description'])));
        $imagePath = array_key_exists('image_path', $incoming)
            ? emarioh_normalize_public_asset_path((string) $incoming['image_path'], '')
            : emarioh_normalize_public_asset_path((string) ($base['image_path'] ?? ''), '');
        $imageAlt = array_key_exists('image_alt', $incoming)
            ? (emarioh_trim_or_null((string) $incoming['image_alt']) ?? '')
            : (emarioh_trim_or_null((string) ($base['image_alt'] ?? '')) ?? '');

        if ($title === '') {
            $title = (string) $default['title'];
        }

        if ($description === '') {
            $description = (string) $default['description'];
        }

        if ($imageAlt === '') {
            $imageAlt = $title . ' service image';
        }

        $statement->execute([
            ':slot_key' => $slotKey,
            ':title' => $title,
            ':description' => $description,
            ':image_path' => $imagePath !== '' ? $imagePath : null,
            ':image_alt' => $imageAlt,
            ':sort_order' => (int) ($default['sort_order'] ?? 0),
            ':is_active' => 1,
        ]);
    }

    return emarioh_fetch_public_service_cards($db);
}

function emarioh_gallery_category_options(): array
{
    return [
        'food' => 'Food & Dishes',
        'wedding' => 'Wedding',
        'birthday' => 'Birthday',
        'corporate' => 'Corporate',
        'social' => 'Social',
    ];
}

function emarioh_normalize_gallery_category(?string $value, string $fallback = 'wedding'): string
{
    $categories = emarioh_gallery_category_options();
    $normalized = strtolower(trim((string) $value));

    return array_key_exists($normalized, $categories) ? $normalized : $fallback;
}

function emarioh_map_gallery_item_row(array $row): array
{
    $categories = emarioh_gallery_category_options();
    $category = emarioh_normalize_gallery_category((string) ($row['category'] ?? ''), 'wedding');
    $title = trim((string) ($row['title'] ?? ''));
    $fileName = emarioh_trim_or_null((string) ($row['file_name'] ?? ''));
    $imagePath = emarioh_normalize_public_asset_path((string) ($row['image_path'] ?? ''), '');
    $imageAlt = emarioh_trim_or_null((string) ($row['image_alt'] ?? ''));
    $placementLabel = emarioh_trim_or_null((string) ($row['placement_label'] ?? ''))
        ?? (string) ($categories[$category] ?? 'Gallery');

    if ($title === '') {
        $title = 'Gallery image';
    }

    if ($fileName === null || $fileName === '') {
        $fileName = $imagePath !== '' ? basename($imagePath) : 'Uploaded image';
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'title' => $title,
        'category' => $category,
        'category_label' => (string) ($categories[$category] ?? 'Gallery'),
        'file_name' => $fileName,
        'image_path' => $imagePath !== '' ? $imagePath : null,
        'image_alt' => $imageAlt ?? ($title . ' gallery image'),
        'placement_label' => $placementLabel,
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'status' => strtolower((string) ($row['status'] ?? 'active')) === 'archived' ? 'archived' : 'active',
    ];
}

function emarioh_fetch_gallery_items(PDO $db): array
{
    $rows = $db->query('
        SELECT
            id,
            title,
            category,
            file_name,
            image_path,
            image_alt,
            placement_label,
            sort_order,
            status
        FROM gallery_items
        WHERE status = \'active\'
        ORDER BY sort_order ASC, id ASC
    ')->fetchAll();

    return array_map(
        static fn (array $row): array => emarioh_map_gallery_item_row($row),
        array_filter($rows, 'is_array')
    );
}

function emarioh_find_gallery_item(PDO $db, int $galleryItemId): ?array
{
    $statement = $db->prepare('
        SELECT
            id,
            title,
            category,
            file_name,
            image_path,
            image_alt,
            placement_label,
            sort_order,
            status
        FROM gallery_items
        WHERE id = :id
        LIMIT 1
    ');
    $statement->execute([
        ':id' => $galleryItemId,
    ]);

    $row = $statement->fetch();

    return is_array($row) ? emarioh_map_gallery_item_row($row) : null;
}

function emarioh_save_gallery_item(PDO $db, array $changes): array
{
    $category = emarioh_normalize_gallery_category((string) ($changes['category'] ?? 'wedding'), 'wedding');
    $categoryOptions = emarioh_gallery_category_options();
    $title = trim((string) ($changes['title'] ?? ''));
    $fileName = emarioh_trim_or_null((string) ($changes['file_name'] ?? ''));
    $imagePath = emarioh_normalize_public_asset_path((string) ($changes['image_path'] ?? ''), '');
    $imageAlt = emarioh_trim_or_null((string) ($changes['image_alt'] ?? ''));
    $placementLabel = emarioh_trim_or_null((string) ($changes['placement_label'] ?? ''))
        ?? (string) ($categoryOptions[$category] ?? 'Gallery');
    $status = strtolower((string) ($changes['status'] ?? 'active')) === 'archived' ? 'archived' : 'active';

    if ($title === '') {
        $title = 'Gallery image';
    }

    if ($imageAlt === null || $imageAlt === '') {
        $imageAlt = $title . ' gallery image';
    }

    if ($fileName === null || $fileName === '') {
        $fileName = $imagePath !== '' ? basename($imagePath) : null;
    }

    $sortOrderValue = $changes['sort_order'] ?? null;
    $sortOrder = is_numeric($sortOrderValue)
        ? max(1, (int) $sortOrderValue)
        : max(1, (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM gallery_items')->fetchColumn());

    $statement = $db->prepare('
        INSERT INTO gallery_items (
            title,
            category,
            file_name,
            image_path,
            image_alt,
            placement_label,
            sort_order,
            status
        ) VALUES (
            :title,
            :category,
            :file_name,
            :image_path,
            :image_alt,
            :placement_label,
            :sort_order,
            :status
        )
    ');
    $statement->execute([
        ':title' => $title,
        ':category' => $category,
        ':file_name' => $fileName,
        ':image_path' => $imagePath !== '' ? $imagePath : null,
        ':image_alt' => $imageAlt,
        ':placement_label' => $placementLabel,
        ':sort_order' => $sortOrder,
        ':status' => $status,
    ]);

    return emarioh_find_gallery_item($db, (int) $db->lastInsertId()) ?? [
        'id' => 0,
        'title' => $title,
        'category' => $category,
        'category_label' => (string) ($categoryOptions[$category] ?? 'Gallery'),
        'file_name' => $fileName ?? 'Uploaded image',
        'image_path' => $imagePath !== '' ? $imagePath : null,
        'image_alt' => $imageAlt,
        'placement_label' => $placementLabel,
        'sort_order' => $sortOrder,
        'status' => $status,
    ];
}

function emarioh_delete_gallery_item(PDO $db, int $galleryItemId): ?array
{
    $galleryItem = emarioh_find_gallery_item($db, $galleryItemId);

    if ($galleryItem === null) {
        return null;
    }

    $statement = $db->prepare('DELETE FROM gallery_items WHERE id = :id LIMIT 1');
    $statement->execute([
        ':id' => $galleryItemId,
    ]);

    return $galleryItem;
}

function emarioh_infer_inquiry_category(string $messageText): string
{
    $normalizedText = strtolower(trim($messageText));

    if ($normalizedText === '') {
        return 'General Inquiry';
    }

    if (preg_match('/(package|menu|buffet|pax|dessert|food)/', $normalizedText) === 1) {
        return 'Package Inquiry';
    }

    if (preg_match('/(book|booking|reserve|reservation|date|available)/', $normalizedText) === 1) {
        return 'Booking Inquiry';
    }

    return 'Event Inquiry';
}

function emarioh_generate_website_inquiry_reference(PDO $db): string
{
    $prefix = 'INQ-' . date('Ymd') . '-';
    $statement = $db->prepare('
        SELECT reference
        FROM website_inquiries
        WHERE reference LIKE :reference_prefix
        ORDER BY reference DESC
        LIMIT 1
    ');
    $statement->execute([
        ':reference_prefix' => $prefix . '%',
    ]);

    $latestReference = (string) ($statement->fetchColumn() ?: '');
    $nextSequence = 1;

    if ($latestReference !== '' && preg_match('/-(\d{3})$/', $latestReference, $matches) === 1) {
        $nextSequence = ((int) $matches[1]) + 1;
    }

    return $prefix . str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
}

function emarioh_inquiry_datetime_iso(?string $value): string
{
    $normalizedValue = trim((string) $value);

    if ($normalizedValue === '') {
        return '';
    }

    try {
        return (new DateTimeImmutable($normalizedValue))->format(DATE_ATOM);
    } catch (Throwable $throwable) {
        return $normalizedValue;
    }
}

function emarioh_map_website_inquiry_row(array $row): array
{
    $status = strtolower(trim((string) ($row['status'] ?? 'unread')));
    $status = in_array($status, ['unread', 'read', 'archived'], true) ? $status : 'unread';
    $name = emarioh_normalize_name((string) ($row['full_name'] ?? ''));
    $email = emarioh_trim_or_null(strtolower(trim((string) ($row['email'] ?? ''))));
    $category = trim((string) ($row['category'] ?? ''));

    return [
        'id' => (int) ($row['id'] ?? 0),
        'reference' => trim((string) ($row['reference'] ?? '')),
        'user_id' => isset($row['user_id']) ? (int) $row['user_id'] : null,
        'name' => $name !== '' ? $name : 'Guest Inquiry',
        'email' => $email,
        'mobile' => emarioh_trim_or_null((string) ($row['mobile'] ?? '')),
        'category' => $category !== '' ? $category : 'General Inquiry',
        'source' => trim((string) ($row['source'] ?? '')) ?: 'Public Website',
        'subject' => emarioh_trim_or_null((string) ($row['subject'] ?? '')),
        'message' => trim((string) ($row['message'] ?? '')),
        'status' => $status,
        'submittedAt' => emarioh_inquiry_datetime_iso((string) ($row['submitted_at'] ?? '')),
        'readAt' => emarioh_inquiry_datetime_iso((string) ($row['read_at'] ?? '')),
    ];
}

function emarioh_find_website_inquiry_by_id(PDO $db, int $inquiryId): ?array
{
    if ($inquiryId < 1) {
        return null;
    }

    $statement = $db->prepare('SELECT * FROM website_inquiries WHERE id = :id LIMIT 1');
    $statement->execute([
        ':id' => $inquiryId,
    ]);

    $row = $statement->fetch();
    return is_array($row) ? emarioh_map_website_inquiry_row($row) : null;
}

function emarioh_fetch_website_inquiries(PDO $db, array $options = []): array
{
    $sql = 'SELECT * FROM website_inquiries';
    $where = [];
    $params = [];

    if (isset($options['inquiry_id'])) {
        $where[] = 'id = :inquiry_id';
        $params[':inquiry_id'] = (int) $options['inquiry_id'];
    }

    if (!empty($options['statuses']) && is_array($options['statuses'])) {
        $statusPlaceholders = [];

        foreach (array_values($options['statuses']) as $index => $status) {
            $placeholder = ':status_' . $index;
            $statusPlaceholders[] = $placeholder;
            $params[$placeholder] = (string) $status;
        }

        if ($statusPlaceholders !== []) {
            $where[] = 'status IN (' . implode(', ', $statusPlaceholders) . ')';
        }
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY submitted_at DESC, id DESC';

    $limit = isset($options['limit']) ? (int) $options['limit'] : 0;

    if ($limit > 0) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }

    $statement = $db->prepare($sql);
    $statement->execute($params);

    return array_map(
        static fn (array $row): array => emarioh_map_website_inquiry_row($row),
        $statement->fetchAll()
    );
}

function emarioh_create_website_inquiry(PDO $db, array $changes): array
{
    $fullName = emarioh_normalize_name((string) ($changes['full_name'] ?? ''));
    $email = strtolower(trim((string) ($changes['email'] ?? '')));
    $message = trim((string) ($changes['message'] ?? ''));
    $source = trim((string) ($changes['source'] ?? '')) ?: 'Public Website';
    $subject = emarioh_trim_or_null((string) ($changes['subject'] ?? ''));
    $category = trim((string) ($changes['category'] ?? ''));
    $mobile = emarioh_trim_or_null((string) ($changes['mobile'] ?? ''));
    $userId = isset($changes['user_id']) ? (int) $changes['user_id'] : 0;
    $reference = emarioh_generate_website_inquiry_reference($db);

    if ($mobile !== null) {
        $normalizedMobile = emarioh_normalize_mobile($mobile);
        $mobile = emarioh_is_valid_mobile($normalizedMobile) ? $normalizedMobile : $mobile;
    }

    $db->prepare('
        INSERT INTO website_inquiries (
            reference,
            user_id,
            full_name,
            email,
            mobile,
            category,
            source,
            subject,
            message,
            status
        ) VALUES (
            :reference,
            :user_id,
            :full_name,
            :email,
            :mobile,
            :category,
            :source,
            :subject,
            :message,
            :status
        )
    ')->execute([
        ':reference' => $reference,
        ':user_id' => $userId > 0 ? $userId : null,
        ':full_name' => $fullName,
        ':email' => $email,
        ':mobile' => $mobile,
        ':category' => $category !== '' ? $category : emarioh_infer_inquiry_category($message),
        ':source' => $source,
        ':subject' => $subject,
        ':message' => $message,
        ':status' => 'unread',
    ]);

    $inquiryId = (int) $db->lastInsertId();
    $inquiry = emarioh_find_website_inquiry_by_id($db, $inquiryId);

    if ($inquiry === null) {
        throw new RuntimeException('The inquiry could not be loaded after saving.');
    }

    return $inquiry;
}

function emarioh_update_website_inquiry_status(PDO $db, int $inquiryId, string $status): ?array
{
    if ($inquiryId < 1) {
        return null;
    }

    $normalizedStatus = strtolower(trim($status));

    if (!in_array($normalizedStatus, ['unread', 'read', 'archived'], true)) {
        return null;
    }

    $db->prepare('
        UPDATE website_inquiries
        SET
            status = :status,
            read_at = CASE
                WHEN :status = \'read\' THEN COALESCE(read_at, CURRENT_TIMESTAMP)
                WHEN :status = \'unread\' THEN NULL
                ELSE read_at
            END
        WHERE id = :id
        LIMIT 1
    ')->execute([
        ':status' => $normalizedStatus,
        ':id' => $inquiryId,
    ]);

    return emarioh_find_website_inquiry_by_id($db, $inquiryId);
}

function emarioh_delete_website_inquiry(PDO $db, int $inquiryId): bool
{
    if ($inquiryId < 1) {
        return false;
    }

    $statement = $db->prepare('DELETE FROM website_inquiries WHERE id = :id LIMIT 1');
    $statement->execute([
        ':id' => $inquiryId,
    ]);

    return $statement->rowCount() > 0;
}

function emarioh_find_client_profile(PDO $db, int $userId): ?array
{
    $statement = $db->prepare('SELECT * FROM client_profiles WHERE user_id = :user_id LIMIT 1');
    $statement->execute([
        ':user_id' => $userId,
    ]);

    $profile = $statement->fetch();
    return is_array($profile) ? $profile : null;
}

function emarioh_upsert_client_profile(PDO $db, int $userId, ?string $email = null, ?string $alternateContact = null): void
{
    $db->prepare('
        INSERT INTO client_profiles (user_id, email, alternate_contact, last_activity_at)
        VALUES (:user_id, :email, :alternate_contact, NOW())
        ON DUPLICATE KEY UPDATE
            email = VALUES(email),
            alternate_contact = VALUES(alternate_contact),
            last_activity_at = VALUES(last_activity_at)
    ')->execute([
        ':user_id' => $userId,
        ':email' => emarioh_trim_or_null($email),
        ':alternate_contact' => emarioh_trim_or_null($alternateContact),
    ]);
}

function emarioh_booking_status_label(string $status): string
{
    return match ($status) {
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        'completed' => 'Completed',
        default => 'Pending Review',
    };
}

function emarioh_booking_admin_status_class(string $status): string
{
    return match ($status) {
        'approved' => 'approved',
        'rejected' => 'rejected',
        'cancelled' => 'inactive',
        'completed' => 'completed',
        default => 'pending',
    };
}

function emarioh_booking_client_status_class(string $status): string
{
    return match ($status) {
        'approved', 'completed' => 'confirmed',
        'rejected' => 'rejected',
        'cancelled' => 'cancelled',
        default => 'pending',
    };
}

function emarioh_client_notification_status_label(string $status): string
{
    return match ($status) {
        'payment_received' => 'Payment Confirmed',
        'manual_payment' => 'Payment Recorded',
        'coordination_scheduled' => 'Office Visit',
        'office_visit_reminder' => 'Visit Reminder',
        'reservation_expired' => 'Expired Hold',
        'addons_updated' => 'Add-ons Updated',
        default => emarioh_booking_status_label($status),
    };
}

function emarioh_client_notification_status_class(string $status): string
{
    return match ($status) {
        'payment_received', 'manual_payment', 'coordination_scheduled', 'addons_updated' => 'confirmed',
        'office_visit_reminder' => 'pending',
        'reservation_expired' => 'cancelled',
        default => emarioh_booking_client_status_class($status),
    };
}

function emarioh_booking_filter_key(string $status): string
{
    return match ($status) {
        'approved' => 'approved',
        'completed' => 'completed',
        'rejected' => 'rejected',
        'cancelled' => 'cancelled',
        default => 'pending',
    };
}

function emarioh_booking_reserved_statuses(): array
{
    return ['pending_review', 'approved', 'completed'];
}

function emarioh_booking_confirmed_statuses(): array
{
    return ['approved', 'completed'];
}

function emarioh_booking_venue_option_label(string $venueOption): string
{
    return $venueOption === 'emarioh' ? 'Emarioh Venue' : 'Client Venue';
}

function emarioh_generate_booking_reference(PDO $db): string
{
    $prefix = 'BK-' . date('Ymd') . '-';
    $statement = $db->prepare('
        SELECT reference
        FROM booking_requests
        WHERE reference LIKE :reference_prefix
        ORDER BY reference DESC
        LIMIT 1
    ');
    $statement->execute([
        ':reference_prefix' => $prefix . '%',
    ]);

    $latestReference = (string) ($statement->fetchColumn() ?: '');
    $nextSequence = 1;

    if ($latestReference !== '' && preg_match('/-(\d{3})$/', $latestReference, $matches) === 1) {
        $nextSequence = ((int) $matches[1]) + 1;
    }

    return $prefix . str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
}

function emarioh_find_service_package_by_code(PDO $db, string $packageCode): ?array
{
    $normalizedCode = trim($packageCode);

    if ($normalizedCode === '') {
        return null;
    }

    $statement = $db->prepare('SELECT * FROM service_packages WHERE package_code = :package_code LIMIT 1');
    $statement->execute([
        ':package_code' => $normalizedCode,
    ]);

    $package = $statement->fetch();

    if (!is_array($package)) {
        return null;
    }

    return emarioh_hydrate_service_package_record($db, $package);
}

function emarioh_find_service_package_by_id(PDO $db, int $packageId): ?array
{
    if ($packageId < 1) {
        return null;
    }

    $statement = $db->prepare('SELECT * FROM service_packages WHERE id = :id LIMIT 1');
    $statement->execute([
        ':id' => $packageId,
    ]);

    $package = $statement->fetch();

    if (!is_array($package)) {
        return null;
    }

    return emarioh_hydrate_service_package_record($db, $package);
}

function emarioh_find_service_package_for_booking(PDO $db, array $booking): ?array
{
    $packageId = (int) ($booking['package_id'] ?? 0);

    if ($packageId > 0) {
        $package = emarioh_find_service_package_by_id($db, $packageId);

        if ($package !== null) {
            return $package;
        }
    }

    $packageSelectionValue = trim((string) ($booking['package_selection_value'] ?? ''));

    if ($packageSelectionValue === '') {
        return null;
    }

    $packageCode = trim((string) explode('::', $packageSelectionValue, 2)[0]);
    return $packageCode !== '' ? emarioh_find_service_package_by_code($db, $packageCode) : null;
}

function emarioh_fetch_service_package_tier_rows(PDO $db, int $packageId): array
{
    if ($packageId < 1) {
        return [];
    }

    $statement = $db->prepare('
        SELECT tier_label, price_label, down_payment_amount
        FROM package_pricing_tiers
        WHERE package_id = :package_id
        ORDER BY sort_order ASC, id ASC
    ');
    $statement->execute([
        ':package_id' => $packageId,
    ]);

    $tierRows = $statement->fetchAll();
    return is_array($tierRows) ? $tierRows : [];
}

function emarioh_hydrate_service_package_record(PDO $db, array $package): array
{
    $packageId = (int) ($package['id'] ?? 0);
    $tierRows = emarioh_fetch_service_package_tier_rows($db, $packageId);

    if ($tierRows === []) {
        return $package;
    }

    $pricingTiers = [];
    $downPaymentTiers = [];

    foreach ($tierRows as $tierRow) {
        $tierLabel = trim((string) ($tierRow['tier_label'] ?? ''));
        $priceLabel = trim((string) ($tierRow['price_label'] ?? ''));
        $downPaymentAmount = trim((string) ($tierRow['down_payment_amount'] ?? ''));

        if ($tierLabel === '' || $priceLabel === '') {
            continue;
        }

        $pricingTiers[] = [
            'label' => $tierLabel,
            'price' => $priceLabel,
        ];
        $downPaymentTiers[] = [
            'label' => $tierLabel,
            'amount' => $downPaymentAmount,
        ];
    }

    if ($pricingTiers === []) {
        return $package;
    }

    $package['pricing_tiers'] = $pricingTiers;
    $package['down_payment_tiers'] = $downPaymentTiers;

    if (count($downPaymentTiers) === 1) {
        $singleTierAmount = trim((string) ($downPaymentTiers[0]['amount'] ?? ''));

        if ($singleTierAmount !== '') {
            $package['down_payment_amount'] = $singleTierAmount;
        }
    }

    return $package;
}

function emarioh_parse_guest_count_hint(string $value): ?int
{
    if (preg_match('/(\d{1,4})/', $value, $matches) !== 1) {
        return null;
    }

    $guestCount = (int) ($matches[1] ?? 0);
    return $guestCount > 0 ? $guestCount : null;
}

function emarioh_fetch_service_package_catalog(PDO $db): array
{
    $packages = $db->query('
        SELECT *
        FROM service_packages
        ORDER BY sort_order ASC, id ASC
    ')->fetchAll();

    if (!is_array($packages) || $packages === []) {
        return [];
    }

    $packageIds = array_values(array_map(
        static fn (array $package): int => (int) ($package['id'] ?? 0),
        array_filter($packages, static fn (array $package): bool => (int) ($package['id'] ?? 0) > 0)
    ));

    if ($packageIds === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($packageIds), '?'));

    $tierStatement = $db->prepare("
        SELECT *
        FROM package_pricing_tiers
        WHERE package_id IN ($placeholders)
        ORDER BY package_id ASC, sort_order ASC, id ASC
    ");
    $tierStatement->execute($packageIds);
    $tierRows = $tierStatement->fetchAll();

    $tagStatement = $db->prepare("
        SELECT *
        FROM package_tags
        WHERE package_id IN ($placeholders)
        ORDER BY package_id ASC, sort_order ASC, id ASC
    ");
    $tagStatement->execute($packageIds);
    $tagRows = $tagStatement->fetchAll();

    $inclusionStatement = $db->prepare("
        SELECT *
        FROM package_inclusions
        WHERE package_id IN ($placeholders)
        ORDER BY package_id ASC, sort_order ASC, id ASC
    ");
    $inclusionStatement->execute($packageIds);
    $inclusionRows = $inclusionStatement->fetchAll();

    $tiersByPackageId = [];
    foreach ($tierRows as $tierRow) {
        $packageId = (int) ($tierRow['package_id'] ?? 0);

        if ($packageId < 1) {
            continue;
        }

        $tiersByPackageId[$packageId][] = [
            'label' => trim((string) ($tierRow['tier_label'] ?? '')),
            'price' => trim((string) ($tierRow['price_label'] ?? '')),
            'amount' => trim((string) ($tierRow['down_payment_amount'] ?? '')),
        ];
    }

    $tagsByPackageId = [];
    foreach ($tagRows as $tagRow) {
        $packageId = (int) ($tagRow['package_id'] ?? 0);
        $tagText = trim((string) ($tagRow['tag_text'] ?? ''));

        if ($packageId < 1 || $tagText === '') {
            continue;
        }

        $tagsByPackageId[$packageId][] = $tagText;
    }

    $inclusionsByPackageId = [];
    foreach ($inclusionRows as $inclusionRow) {
        $packageId = (int) ($inclusionRow['package_id'] ?? 0);
        $inclusionText = trim((string) ($inclusionRow['inclusion_text'] ?? ''));

        if ($packageId < 1 || $inclusionText === '') {
            continue;
        }

        $inclusionsByPackageId[$packageId][] = $inclusionText;
    }

    return array_values(array_map(static function (array $package) use ($tiersByPackageId, $tagsByPackageId, $inclusionsByPackageId): array {
        $packageId = (int) ($package['id'] ?? 0);
        $tierRows = $tiersByPackageId[$packageId] ?? [];
        $pricingTiers = [];
        $downPaymentTiers = [];

        foreach ($tierRows as $tierRow) {
            $tierLabel = trim((string) ($tierRow['label'] ?? ''));
            $priceLabel = trim((string) ($tierRow['price'] ?? ''));
            $downPaymentAmount = trim((string) ($tierRow['amount'] ?? ''));

            if ($tierLabel === '' || $priceLabel === '') {
                continue;
            }

            $pricingTiers[] = [
                'label' => $tierLabel,
                'price' => $priceLabel,
            ];

            $downPaymentTiers[] = [
                'label' => $tierLabel,
                'amount' => $downPaymentAmount,
            ];
        }

        $packageDownPaymentAmount = trim((string) ($package['down_payment_amount'] ?? ''));

        if (count($downPaymentTiers) === 1) {
            $singleTierAmount = trim((string) ($downPaymentTiers[0]['amount'] ?? ''));

            if ($singleTierAmount !== '') {
                $packageDownPaymentAmount = $singleTierAmount;
            }
        }

        return [
            'id' => trim((string) ($package['package_code'] ?? '')),
            'group' => trim((string) ($package['group_key'] ?? 'per-head')),
            'name' => trim((string) ($package['name'] ?? '')),
            'category' => trim((string) ($package['category_label'] ?? '')),
            'guestLabel' => trim((string) ($package['guest_label'] ?? '')),
            'rateLabel' => trim((string) ($package['rate_label'] ?? '')),
            'allowDownPayment' => (int) ($package['allow_down_payment'] ?? 0) === 1,
            'downPaymentAmount' => $packageDownPaymentAmount,
            'downPaymentTiers' => $downPaymentTiers,
            'status' => trim((string) ($package['status'] ?? 'review')),
            'description' => trim((string) ($package['description'] ?? '')),
            'tags' => $tagsByPackageId[$packageId] ?? [],
            'pricingTiers' => $pricingTiers,
            'inclusions' => $inclusionsByPackageId[$packageId] ?? [],
        ];
    }, $packages));
}

function emarioh_client_invoice_reference(string $bookingReference): string
{
    $normalizedReference = trim($bookingReference);

    if ($normalizedReference === '') {
        return 'INV-TBA';
    }

    if (str_starts_with($normalizedReference, 'INV-')) {
        return $normalizedReference;
    }

    if (preg_match('/^(?:BK|REQ)-(.*)$/i', $normalizedReference, $matches) === 1) {
        return 'INV-' . trim((string) ($matches[1] ?? ''));
    }

    return 'INV-' . $normalizedReference;
}

function emarioh_payment_settings_defaults(): array
{
    return [
        'payment_gateway' => 'PayMongo',
        'active_method' => 'PayMongo QRPh',
        'accepted_wallets_label' => 'Any QRPh-supported e-wallet or banking app',
        'allow_full_payment' => 1,
        'balance_due_rule' => '3 days before event',
        'receipt_requirement' => 'receipt_required',
        'confirmation_rule' => 'verified_down_payment',
        'support_mobile' => null,
        'instruction_text' => 'Use the active PayMongo QRPh checkout in your invoice and complete the payment there.',
    ];
}

function emarioh_fetch_payment_settings(PDO $db): array
{
    static $cachedSettings = null;

    if (is_array($cachedSettings)) {
        return $cachedSettings;
    }

    $defaults = emarioh_payment_settings_defaults();
    $statement = $db->query('SELECT * FROM payment_settings WHERE id = 1 LIMIT 1');
    $settings = $statement->fetch();

    if (!is_array($settings)) {
        $cachedSettings = $defaults;
        return $cachedSettings;
    }

    $cachedSettings = array_replace($defaults, $settings);
    return $cachedSettings;
}

function emarioh_parse_money_amount(string $value): float
{
    $normalizedValue = trim($value);

    if ($normalizedValue === '' || str_contains($normalizedValue, '|')) {
        return 0.0;
    }

    $normalizedValue = preg_replace('/[^0-9.,]/', '', $normalizedValue) ?? '';

    if ($normalizedValue === '') {
        return 0.0;
    }

    $normalizedValue = str_replace(',', '', $normalizedValue);
    $parsedValue = (float) $normalizedValue;

    return $parsedValue > 0 ? $parsedValue : 0.0;
}

function emarioh_format_money_amount(float $amount): string
{
    return 'PHP ' . number_format(max(0, $amount), 2);
}

function emarioh_format_log_datetime(?string $dateTimeValue): string
{
    $normalizedValue = trim((string) $dateTimeValue);

    if ($normalizedValue === '') {
        return 'Date not provided';
    }

    try {
        $date = new DateTimeImmutable($normalizedValue);
    } catch (Throwable $exception) {
        return 'Date not provided';
    }

    return $date->format('F j, Y | g:i A');
}

function emarioh_resolve_booking_payment_amount_value(array $booking, ?array $package = null): float
{
    $downPaymentAmountValue = emarioh_resolve_booking_down_payment_amount_value($booking, $package);

    if ($downPaymentAmountValue > 0) {
        return $downPaymentAmountValue;
    }

    return emarioh_resolve_booking_full_amount_value($booking, $package);
}

function emarioh_resolve_package_down_payment_amount_label(?array $package, string $tierLabel = ''): string
{
    if ($package === null) {
        return '';
    }

    $normalizedTierLabel = strtolower(trim($tierLabel));
    $downPaymentTiers = is_array($package['down_payment_tiers'] ?? null)
        ? $package['down_payment_tiers']
        : [];

    if ($normalizedTierLabel !== '' && $downPaymentTiers !== []) {
        foreach ($downPaymentTiers as $tierRow) {
            if (strtolower(trim((string) ($tierRow['label'] ?? ''))) !== $normalizedTierLabel) {
                continue;
            }

            $tierAmount = trim((string) ($tierRow['amount'] ?? ''));

            if ($tierAmount !== '') {
                return $tierAmount;
            }

            break;
        }
    }

    if ($normalizedTierLabel === '' && count($downPaymentTiers) === 1) {
        $singleTierAmount = trim((string) ($downPaymentTiers[0]['amount'] ?? ''));

        if ($singleTierAmount !== '') {
            return $singleTierAmount;
        }
    }

    return trim((string) ($package['down_payment_amount'] ?? ''));
}

function emarioh_resolve_booking_down_payment_amount_label(array $booking, ?array $package = null): string
{
    $bookingTierLabel = trim((string) ($booking['package_tier_label'] ?? ''));

    if ($package !== null) {
        $packageAllowsDownPayment = (int) ($package['allow_down_payment'] ?? 0) === 1;

        if (!$packageAllowsDownPayment) {
            return '';
        }

        $packageDownPaymentAmount = emarioh_resolve_package_down_payment_amount_label($package, $bookingTierLabel);

        if ($packageDownPaymentAmount !== '') {
            return $packageDownPaymentAmount;
        }
    }

    $bookingAllowsDownPayment = (int) ($booking['package_allows_down_payment'] ?? 0) === 1;
    $bookingDownPaymentAmount = trim((string) ($booking['package_down_payment_amount'] ?? ''));

    if ($bookingAllowsDownPayment && $bookingDownPaymentAmount !== '') {
        return $bookingDownPaymentAmount;
    }

    return '';
}

function emarioh_resolve_booking_down_payment_amount_value(array $booking, ?array $package = null): float
{
    $downPaymentPercentage = emarioh_resolve_booking_down_payment_amount_label($booking, $package);

    if ($downPaymentPercentage !== '') {
        $percentageValue = emarioh_parse_money_amount($downPaymentPercentage);
        $fullAmountValue = emarioh_resolve_booking_full_amount_value($booking, $package);

        if ($percentageValue > 0 && $percentageValue < 100 && $fullAmountValue > 0) {
            return round($fullAmountValue * ($percentageValue / 100), 2);
        }
    }

    return 0.0;
}

function emarioh_resolve_booking_base_amount_value(array $booking, ?array $package = null): float
{
    $tierPrice = trim((string) ($booking['package_tier_price'] ?? ''));
    $rateSource = $tierPrice !== ''
        ? $tierPrice
        : trim((string) ($package['rate_label'] ?? ''));
    $baseAmount = emarioh_parse_money_amount($rateSource);

    if ($baseAmount <= 0) {
        return 0.0;
    }

    $groupKey = strtolower(trim((string) ($package['group_key'] ?? '')));
    $normalizedRateSource = strtolower($rateSource);
    $isPerHeadRate = $groupKey === 'per-head'
        || str_contains($normalizedRateSource, '/head')
        || str_contains($normalizedRateSource, 'per head')
        || preg_match('/\bhead\b/i', $rateSource) === 1;

    if (!$isPerHeadRate) {
        return $baseAmount;
    }

    $guestCount = max(1, (int) ($booking['guest_count'] ?? 0));
    return $baseAmount * $guestCount;
}

function emarioh_resolve_booking_full_amount_value(array $booking, ?array $package = null): float
{
    $baseAmount = emarioh_resolve_booking_base_amount_value($booking, $package);
    $addonsTotal = max(0.0, (float) ($booking['addons_total'] ?? 0));

    return round($baseAmount + $addonsTotal, 2);
}

function emarioh_resolve_booking_payment_plan(
    array $booking,
    ?array $package = null,
    ?array $invoice = null,
    bool $allowFullPayment = true,
    string $requestedOption = ''
): array {
    $fullAmountValue = max(0, emarioh_resolve_booking_full_amount_value($booking, $package));
    $downPaymentAmountValue = max(0, emarioh_resolve_booking_down_payment_amount_value($booking, $package));
    $amountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $remainingBalanceValue = max(0, $fullAmountValue - $amountPaidValue);
    $packageAllowsDownPayment = $downPaymentAmountValue > 0 && $downPaymentAmountValue < $fullAmountValue;
    $normalizedRequestedOption = strtolower(trim($requestedOption));
    $selectedOption = 'full_payment';
    $selectedLabel = 'Full Payment';
    $chargeAmountValue = $remainingBalanceValue > 0 ? $remainingBalanceValue : $fullAmountValue;
    $helpText = 'Settle the full amount to complete your booking payment.';
    $availableOptions = [];

    if ($amountPaidValue > 0.00001 && $remainingBalanceValue > 0.00001) {
        $selectedOption = 'remaining_balance';
        $selectedLabel = 'Remaining Balance';
        $chargeAmountValue = $remainingBalanceValue;
        $helpText = 'Pay the remaining balance to complete your booking payment.';
        $availableOptions[] = 'remaining_balance';
    } elseif ($packageAllowsDownPayment && $allowFullPayment) {
        $availableOptions = ['down_payment', 'full_payment'];
        $selectedOption = $normalizedRequestedOption === 'full_payment'
            ? 'full_payment'
            : 'down_payment';
        $selectedLabel = $selectedOption === 'full_payment' ? 'Full Payment' : 'Down Payment';
        $chargeAmountValue = $selectedOption === 'full_payment'
            ? $fullAmountValue
            : $downPaymentAmountValue;
        $helpText = $selectedOption === 'full_payment'
            ? 'Pay the full amount now to finish your booking payment in one checkout.'
            : 'Pay the reservation amount now. You can settle the remaining balance later.';
    } elseif ($packageAllowsDownPayment) {
        $availableOptions[] = 'down_payment';
        $selectedOption = 'down_payment';
        $selectedLabel = 'Down Payment';
        $chargeAmountValue = $downPaymentAmountValue;
        $helpText = 'Pay the reservation amount now. You can settle the remaining balance later.';
    } else {
        $availableOptions[] = 'full_payment';
        $selectedOption = 'full_payment';
        $selectedLabel = $remainingBalanceValue > 0 && $amountPaidValue > 0.00001
            ? 'Remaining Balance'
            : 'Full Payment';
        $chargeAmountValue = $remainingBalanceValue > 0 ? $remainingBalanceValue : $fullAmountValue;
        $helpText = $amountPaidValue > 0.00001 && $remainingBalanceValue > 0.00001
            ? 'Pay the remaining balance to complete your booking payment.'
            : 'Settle the full amount to complete your booking payment.';
    }

    if ($remainingBalanceValue > 0.00001) {
        $chargeAmountValue = min(max($chargeAmountValue, 0), $remainingBalanceValue);
    } else {
        $chargeAmountValue = 0.0;
    }

    return [
        'full_amount_value' => $fullAmountValue,
        'down_payment_amount_value' => $downPaymentAmountValue,
        'amount_paid_value' => $amountPaidValue,
        'remaining_balance_value' => $remainingBalanceValue,
        'package_allows_down_payment' => $packageAllowsDownPayment,
        'allow_full_payment' => $allowFullPayment,
        'available_options' => $availableOptions,
        'selected_option' => $selectedOption,
        'selected_option_label' => $selectedLabel,
        'charge_amount_value' => $chargeAmountValue,
        'help_text' => $helpText,
    ];
}

function emarioh_resolve_payment_due_date(?string $eventDateValue, string $balanceDueRule): ?string
{
    $normalizedEventDate = trim((string) $eventDateValue);
    $normalizedRule = trim($balanceDueRule);

    if ($normalizedEventDate === '') {
        return null;
    }

    try {
        $eventDate = new DateTimeImmutable($normalizedEventDate);
    } catch (Throwable $exception) {
        return null;
    }

    if ($normalizedRule !== '' && preg_match('/(\d+)\s+days?\s+before\s+event/i', $normalizedRule, $matches) === 1) {
        $daysBefore = max(0, (int) ($matches[1] ?? 0));
        return $eventDate->modify(sprintf('-%d days', $daysBefore))->format('Y-m-d');
    }

    if ($normalizedRule !== '' && preg_match('/event\s*date|on\s*event/i', $normalizedRule) === 1) {
        return $eventDate->format('Y-m-d');
    }

    return null;
}

function emarioh_configured_app_url(): string
{
    $configuredAppUrl = rtrim(trim((string) (emarioh_config()['app']['url'] ?? '')), '/');

    if ($configuredAppUrl === '') {
        return '';
    }

    if (emarioh_should_ignore_configured_app_url_for_local_runtime($configuredAppUrl)) {
        return '';
    }

    return $configuredAppUrl;
}

function emarioh_app_force_https(): bool
{
    $forceHttps = (bool) (emarioh_config()['app']['force_https'] ?? false);

    if (!$forceHttps) {
        return false;
    }

    return emarioh_configured_app_url() !== '';
}

function emarioh_should_ignore_configured_app_url_for_local_runtime(string $configuredAppUrl): bool
{
    $configuredHost = strtolower(trim((string) parse_url($configuredAppUrl, PHP_URL_HOST)));

    if ($configuredHost === '') {
        return false;
    }

    $configuredLooksLocal = in_array($configuredHost, ['localhost', '127.0.0.1', '::1'], true)
        || preg_match('/(?:^|\.)((test|local|localhost))$/', $configuredHost) === 1
        || emarioh_ip_is_local_or_private($configuredHost);

    if (emarioh_runtime_looks_local()) {
        return !$configuredLooksLocal;
    }

    return $configuredLooksLocal;
}

function emarioh_transport_is_https(): bool
{
    $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));

    if ($https !== '' && $https !== 'off' && $https !== '0') {
        return true;
    }

    $forwardedProto = strtolower(trim((string) (
        $_SERVER['HTTP_X_FORWARDED_PROTO']
        ?? $_SERVER['HTTP_X_FORWARDED_PROTOCOL']
        ?? ''
    )));

    if ($forwardedProto === 'https') {
        return true;
    }

    $forwardedSsl = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')));

    if ($forwardedSsl === 'on' || $forwardedSsl === '1') {
        return true;
    }

    return (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function emarioh_request_is_https(): bool
{
    if (emarioh_app_force_https()) {
        return true;
    }

    $configuredAppUrl = emarioh_configured_app_url();

    if ($configuredAppUrl !== '') {
        $configuredScheme = strtolower(trim((string) parse_url($configuredAppUrl, PHP_URL_SCHEME)));

        if ($configuredScheme === 'https') {
            return true;
        }
    }

    return emarioh_transport_is_https();
}

function emarioh_request_host(): string
{
    $host = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'));

    if (str_contains($host, ',')) {
        $host = trim((string) explode(',', $host, 2)[0]);
    }

    if ($host === '') {
        $host = 'localhost';
    }

    return $host;
}

function emarioh_request_uri(): string
{
    $requestUri = trim((string) ($_SERVER['REQUEST_URI'] ?? ''));

    if ($requestUri !== '') {
        return $requestUri;
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    return $scriptName !== '' ? $scriptName : '/';
}

function emarioh_enforce_https_request(): void
{
    if (PHP_SAPI === 'cli' || headers_sent() || !emarioh_app_force_https() || emarioh_transport_is_https()) {
        return;
    }

    $configuredAppUrl = emarioh_configured_app_url();
    $host = emarioh_request_host();

    if ($configuredAppUrl !== '') {
        $configuredHost = trim((string) parse_url($configuredAppUrl, PHP_URL_HOST));
        $configuredPort = parse_url($configuredAppUrl, PHP_URL_PORT);

        if ($configuredHost !== '') {
            $host = $configuredHost;

            if (is_int($configuredPort) && $configuredPort > 0) {
                $host .= ':' . $configuredPort;
            }
        }
    }

    header('Location: https://' . $host . emarioh_request_uri(), true, 302);
    exit;
}

function emarioh_app_base_path(): string
{
    $configuredAppUrl = emarioh_configured_app_url();

    if ($configuredAppUrl !== '') {
        $configuredPath = trim((string) parse_url($configuredAppUrl, PHP_URL_PATH));

        if ($configuredPath !== '' && $configuredPath !== '/') {
            return '/' . trim($configuredPath, '/');
        }

        return '';
    }

    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $basePath = realpath(EMARIOH_BASE_PATH) ?: EMARIOH_BASE_PATH;

    if ($documentRoot && str_starts_with(strtolower($basePath), strtolower($documentRoot))) {
        $relativePath = str_replace('\\', '/', substr($basePath, strlen($documentRoot)));
        $normalizedPath = '/' . trim($relativePath, '/');
        return $normalizedPath === '/' ? '' : $normalizedPath;
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $segments = array_values(array_filter(explode('/', trim($scriptName, '/'))));

    if ($segments === []) {
        return '';
    }

    return '/' . trim((string) ($segments[0] ?? ''), '/');
}

function emarioh_app_base_url(): string
{
    $configuredAppUrl = emarioh_configured_app_url();

    if ($configuredAppUrl !== '') {
        return $configuredAppUrl;
    }

    $isHttps = emarioh_request_is_https();
    $scheme = $isHttps ? 'https' : 'http';
    $host = emarioh_request_host();

    return $scheme . '://' . $host . emarioh_app_base_path();
}

function emarioh_resolve_redirect_url(string $url): string
{
    $trimmedUrl = trim($url);

    if ($trimmedUrl === '' || emarioh_is_absolute_url($trimmedUrl) || str_starts_with($trimmedUrl, '#')) {
        return $trimmedUrl;
    }

    return emarioh_app_url(ltrim($trimmedUrl, '/'));
}

function emarioh_normalize_json_response_payload(array $payload): array
{
    if (isset($payload['redirect_url']) && is_string($payload['redirect_url'])) {
        $payload['redirect_url'] = emarioh_resolve_redirect_url((string) $payload['redirect_url']);
    }

    return $payload;
}

function emarioh_app_url(string $path = ''): string
{
    $baseUrl = rtrim(emarioh_app_base_url(), '/');
    $normalizedPath = ltrim($path, '/');

    if ($normalizedPath === '') {
        return $baseUrl;
    }

    return $baseUrl . '/' . $normalizedPath;
}

function emarioh_should_use_vendor_cdn(): bool
{
    static $shouldUseVendorCdn = null;

    if (is_bool($shouldUseVendorCdn)) {
        return $shouldUseVendorCdn;
    }

    $shouldUseVendorCdn = emarioh_env_bool('EMARIOH_USE_VENDOR_CDN', false);
    return $shouldUseVendorCdn;
}

function emarioh_render_vendor_head_assets(bool $includeBootstrapCss = true, bool $includeBootstrapIcons = true): string
{
    $tags = [];
    $tags[] = '<base href="' . htmlspecialchars(rtrim(emarioh_app_base_url(), '/') . '/', ENT_QUOTES, 'UTF-8') . '">';
    $faviconHref = htmlspecialchars(emarioh_app_url('favicon.svg?v=20260706a'), ENT_QUOTES, 'UTF-8');
    $tags[] = '<link rel="icon" type="image/svg+xml" href="' . $faviconHref . '">';
    $tags[] = '<link rel="shortcut icon" href="' . $faviconHref . '">';

    $tags[] = '<link rel="preconnect" href="https://fonts.googleapis.com">';
    $tags[] = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    $tags[] = '<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">';

    if ($includeBootstrapCss) {
        $tags[] = '<link rel="stylesheet" href="' . htmlspecialchars(emarioh_app_url('assets/vendor/bootstrap/bootstrap.min.css'), ENT_QUOTES, 'UTF-8') . '">';
    }

    if ($includeBootstrapIcons) {
        $tags[] = '<link rel="stylesheet" href="' . htmlspecialchars(emarioh_app_url('assets/vendor/bootstrap-icons/bootstrap-icons.css'), ENT_QUOTES, 'UTF-8') . '">';
    }

    $tags[] = '<link rel="stylesheet" href="' . htmlspecialchars(emarioh_app_url('assets/css/vendor-fallback.css?v=20260419c'), ENT_QUOTES, 'UTF-8') . '">';

    return implode(PHP_EOL . '    ', $tags);
}

function emarioh_render_vendor_runtime_assets(bool $includeBootstrapBundle = false): string
{
    $tags = [];

    if ($includeBootstrapBundle) {
        $tags[] = '<script src="' . htmlspecialchars(emarioh_app_url('assets/vendor/bootstrap/bootstrap.bundle.min.js'), ENT_QUOTES, 'UTF-8') . '"></script>';
    }

    $tags[] = '<script src="' . htmlspecialchars(emarioh_app_url('assets/js/vendor-runtime.js?v=20260906a'), ENT_QUOTES, 'UTF-8') . '"></script>';

    return implode(PHP_EOL . '    ', $tags);
}

function emarioh_paymongo_config(): array
{
    $config = emarioh_config();
    $paymongoConfig = $config['paymongo'] ?? [];

    return [
        'enabled' => (bool) ($paymongoConfig['enabled'] ?? false),
        'secret_key' => trim((string) ($paymongoConfig['secret_key'] ?? '')),
        'public_key' => trim((string) ($paymongoConfig['public_key'] ?? '')),
        'webhook_secret' => trim((string) ($paymongoConfig['webhook_secret'] ?? '')),
        'api_base' => rtrim((string) ($paymongoConfig['api_base'] ?? 'https://api.paymongo.com/v1'), '/'),
        'timeout_seconds' => max(5, (int) ($paymongoConfig['timeout_seconds'] ?? 20)),
    ];
}

function emarioh_paymongo_is_enabled(): bool
{
    return (bool) (emarioh_paymongo_config()['enabled'] ?? false);
}

function emarioh_paymongo_has_secret_key(): bool
{
    return trim((string) (emarioh_paymongo_config()['secret_key'] ?? '')) !== '';
}

function emarioh_paymongo_is_ready(): bool
{
    $config = emarioh_paymongo_config();

    return (bool) ($config['enabled'] ?? false)
        && trim((string) ($config['secret_key'] ?? '')) !== '';
}

function emarioh_paymongo_error_message(array $responseBody, string $fallbackMessage): string
{
    $errors = $responseBody['errors'] ?? null;

    if (is_array($errors) && isset($errors[0]) && is_array($errors[0])) {
        $detail = trim((string) ($errors[0]['detail'] ?? ''));

        if ($detail !== '') {
            return $detail;
        }

        $code = trim((string) ($errors[0]['code'] ?? ''));

        if ($code !== '') {
            return $code;
        }
    }

    $message = trim((string) ($responseBody['message'] ?? ''));
    return $message !== '' ? $message : $fallbackMessage;
}

function emarioh_paymongo_request(string $method, string $path, ?array $payload = null): array
{
    $config = emarioh_paymongo_config();
    $secretKey = trim((string) ($config['secret_key'] ?? ''));

    if ($secretKey === '') {
        throw new RuntimeException('PayMongo secret key is not configured yet.');
    }

    $response = emarioh_http_request_json(
        $method,
        $config['api_base'] . '/' . ltrim($path, '/'),
        [
            'Authorization: Basic ' . base64_encode($secretKey . ':'),
        ],
        $payload,
        (int) ($config['timeout_seconds'] ?? 20)
    );

    $decodedBody = [];

    if (($response['body'] ?? '') !== '') {
        try {
            $decoded = json_decode((string) $response['body'], true, 512, JSON_THROW_ON_ERROR);
            $decodedBody = is_array($decoded) ? $decoded : [];
        } catch (Throwable $exception) {
            $decodedBody = [];
        }
    }

    $statusCode = (int) ($response['status_code'] ?? 0);

    if ($statusCode < 200 || $statusCode >= 300) {
        if (!empty($response['error'])) {
            throw new RuntimeException((string) $response['error'], $statusCode);
        }

        throw new RuntimeException(emarioh_paymongo_error_message(
            $decodedBody,
            'PayMongo request failed. Please try again in a moment.'
        ), $statusCode);
    }

    return $decodedBody;
}

function emarioh_resolve_client_portal_amount_due(array $booking, ?array $package = null): ?string
{
    $amountValue = emarioh_resolve_booking_payment_amount_value($booking, $package);

    if ($amountValue > 0) {
        return emarioh_format_money_amount($amountValue);
    }

    $tierPrice = trim((string) ($booking['package_tier_price'] ?? ''));

    if ($tierPrice !== '') {
        return $tierPrice;
    }

    $rateLabel = trim((string) ($package['rate_label'] ?? ''));
    return $rateLabel !== '' ? $rateLabel : null;
}

function emarioh_find_payment_invoice_by_booking(PDO $db, int $bookingId): ?array
{
    if ($bookingId < 1) {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_invoices
        WHERE booking_id = :booking_id
        ORDER BY id DESC
        LIMIT 1
    ');
    $statement->execute([
        ':booking_id' => $bookingId,
    ]);

    $invoice = $statement->fetch();
    return is_array($invoice) ? $invoice : null;
}

function emarioh_format_booking_date_label(?string $eventDateValue): string
{
    $normalizedValue = trim((string) $eventDateValue);

    if ($normalizedValue === '') {
        return 'date not provided';
    }

    try {
        $date = new DateTimeImmutable($normalizedValue);
    } catch (Throwable $throwable) {
        return 'date not provided';
    }

    return $date->format('F j, Y');
}

function emarioh_find_client_unpaid_active_booking(PDO $db, int $userId): ?array
{
    if ($userId < 1) {
        return null;
    }

    $statement = $db->prepare("
        SELECT
            br.*,
            pi.id AS invoice_id,
            pi.invoice_number,
            pi.status AS invoice_status,
            pi.amount_due AS invoice_amount_due,
            pi.amount_paid AS invoice_amount_paid,
            pi.balance_due AS invoice_balance_due
        FROM booking_requests br
        LEFT JOIN payment_invoices pi
            ON pi.id = (
                SELECT latest_pi.id
                FROM payment_invoices latest_pi
                WHERE latest_pi.booking_id = br.id
                ORDER BY latest_pi.id DESC
                LIMIT 1
            )
        WHERE br.user_id = :user_id
          AND br.status IN ('approved', 'completed')
          AND (
              pi.id IS NULL
              OR COALESCE(pi.status, '') <> 'approved'
              OR COALESCE(pi.balance_due, 0) > 0.00001
          )
        ORDER BY br.event_date ASC, br.id ASC
        LIMIT 1
    ");
    $statement->execute([
        ':user_id' => $userId,
    ]);

    $booking = $statement->fetch();
    return is_array($booking) ? $booking : null;
}

function emarioh_find_client_active_upcoming_booking(PDO $db, int $userId): ?array
{
    if ($userId < 1) {
        return null;
    }

    $statement = $db->prepare("
        SELECT
            br.*,
            pi.id AS invoice_id,
            pi.invoice_number,
            pi.status AS invoice_status,
            pi.amount_due AS invoice_amount_due,
            pi.amount_paid AS invoice_amount_paid,
            pi.balance_due AS invoice_balance_due
        FROM booking_requests br
        LEFT JOIN payment_invoices pi
            ON pi.id = (
                SELECT latest_pi.id
                FROM payment_invoices latest_pi
                WHERE latest_pi.booking_id = br.id
                ORDER BY latest_pi.id DESC
                LIMIT 1
            )
        WHERE br.user_id = :user_id
          AND br.status = 'pending_review'
          AND br.event_date >= CURDATE()
        ORDER BY br.event_date ASC, br.id ASC
        LIMIT 1
    ");
    $statement->execute([
        ':user_id' => $userId,
    ]);

    $booking = $statement->fetch();
    return is_array($booking) ? $booking : null;
}

function emarioh_client_unpaid_booking_block_message(array $booking): string
{
    $reference = trim((string) ($booking['reference'] ?? ''));
    $eventDateLabel = emarioh_format_booking_date_label((string) ($booking['event_date'] ?? ''));
    $balanceDue = max(0, (float) ($booking['invoice_balance_due'] ?? 0));
    $amountLabel = $balanceDue > 0.00001
        ? ' Remaining balance: ' . emarioh_format_money_amount($balanceDue)
        : '';
    $bookingLabel = $reference !== '' ? $reference : 'your existing booking';

    return sprintf(
        'You still have an unpaid approved booking (%s for %s). Please settle it in Billing before submitting another booking request.%s',
        $bookingLabel,
        $eventDateLabel,
        $amountLabel
    );
}

function emarioh_client_active_booking_block_message(array $booking): string
{
    $reference = trim((string) ($booking['reference'] ?? ''));
    $eventDateLabel = emarioh_format_booking_date_label((string) ($booking['event_date'] ?? ''));
    $statusLabel = emarioh_booking_status_label((string) ($booking['status'] ?? 'pending_review'));
    $bookingLabel = $reference !== '' ? $reference : 'your existing booking';

    return sprintf(
        'You already have a booking pending review (%s for %s, %s). You can submit another booking after this request is approved, cancelled, or rejected.',
        $bookingLabel,
        $eventDateLabel,
        $statusLabel
    );
}

function emarioh_client_unpaid_booking_payload(array $booking): array
{
    $balanceDue = max(0, (float) ($booking['invoice_balance_due'] ?? 0));

    return [
        'booking_id' => (int) ($booking['id'] ?? 0),
        'reference' => (string) ($booking['reference'] ?? ''),
        'event_date' => (string) ($booking['event_date'] ?? ''),
        'event_date_label' => emarioh_format_booking_date_label((string) ($booking['event_date'] ?? '')),
        'invoice_number' => (string) ($booking['invoice_number'] ?? ''),
        'invoice_status' => (string) ($booking['invoice_status'] ?? ''),
        'balance_due' => $balanceDue,
        'balance_due_label' => emarioh_format_money_amount($balanceDue),
        'billing_url' => 'client-billing.php',
    ];
}

function emarioh_client_active_booking_payload(array $booking): array
{
    return [
        'booking_id' => (int) ($booking['id'] ?? 0),
        'reference' => (string) ($booking['reference'] ?? ''),
        'event_date' => (string) ($booking['event_date'] ?? ''),
        'event_date_label' => emarioh_format_booking_date_label((string) ($booking['event_date'] ?? '')),
        'status' => (string) ($booking['status'] ?? 'pending_review'),
        'status_label' => emarioh_booking_status_label((string) ($booking['status'] ?? 'pending_review')),
        'my_bookings_url' => 'client-my-bookings.php',
        'billing_url' => 'client-billing.php',
    ];
}

function emarioh_find_payment_invoice_by_number(PDO $db, string $invoiceNumber): ?array
{
    $normalizedNumber = trim($invoiceNumber);

    if ($normalizedNumber === '') {
        return null;
    }

    $statement = $db->prepare('SELECT * FROM payment_invoices WHERE invoice_number = :invoice_number LIMIT 1');
    $statement->execute([
        ':invoice_number' => $normalizedNumber,
    ]);

    $invoice = $statement->fetch();
    return is_array($invoice) ? $invoice : null;
}

function emarioh_find_payment_invoice_by_checkout_session(PDO $db, string $checkoutSessionId): ?array
{
    $normalizedSessionId = trim($checkoutSessionId);

    if ($normalizedSessionId === '') {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_invoices
        WHERE gateway_checkout_session_id = :gateway_checkout_session_id
        LIMIT 1
    ');
    $statement->execute([
        ':gateway_checkout_session_id' => $normalizedSessionId,
    ]);

    $invoice = $statement->fetch();
    return is_array($invoice) ? $invoice : null;
}

function emarioh_payment_receipt_reference(string $invoiceNumber): string
{
    $normalizedInvoiceNumber = trim($invoiceNumber);

    if ($normalizedInvoiceNumber === '') {
        return 'RCT-TBA';
    }

    if (str_starts_with($normalizedInvoiceNumber, 'RCT-')) {
        return $normalizedInvoiceNumber;
    }

    if (str_starts_with($normalizedInvoiceNumber, 'INV-')) {
        return 'RCT-' . substr($normalizedInvoiceNumber, 4);
    }

    return 'RCT-' . $normalizedInvoiceNumber;
}

function emarioh_generate_manual_payment_reference(): string
{
    try {
        $suffix = strtoupper(bin2hex(random_bytes(3)));
    } catch (Throwable $throwable) {
        $suffix = strtoupper(substr(hash('sha256', uniqid('', true)), 0, 6));
    }

    return 'MPAY-' . date('Ymd') . '-' . $suffix;
}

function emarioh_system_payment_receipt_reference(array $invoice, array $paymentSummary = []): string
{
    $referenceSource = trim((string) ($paymentSummary['reference_number'] ?? ''));

    if ($referenceSource === '') {
        $referenceSource = trim((string) ($paymentSummary['payment_id'] ?? ''));
    }

    if ($referenceSource === '') {
        $referenceSource = trim((string) ($paymentSummary['checkout_reference'] ?? ''));
    }

    if ($referenceSource !== '') {
        $referenceSource = strtoupper(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $referenceSource) ?? ''));
        $referenceSource = trim($referenceSource, '-');

        if ($referenceSource !== '') {
            return substr(str_starts_with($referenceSource, 'RCT-') ? $referenceSource : 'RCT-' . $referenceSource, 0, 100);
        }
    }

    $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? 'INV-TBA'));

    if (str_starts_with($invoiceNumber, 'INV-')) {
        $invoiceNumber = substr($invoiceNumber, 4);
    }

    try {
        $suffix = strtoupper(bin2hex(random_bytes(2)));
    } catch (Throwable $throwable) {
        $suffix = strtoupper(substr(hash('sha256', uniqid('', true)), 0, 4));
    }

    return substr('RCT-' . $invoiceNumber . '-' . date('YmdHis') . '-' . $suffix, 0, 100);
}

function emarioh_find_payment_receipt_by_invoice(PDO $db, int $invoiceId): ?array
{
    if ($invoiceId < 1) {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_receipts
        WHERE invoice_id = :invoice_id
        ORDER BY id DESC
        LIMIT 1
    ');
    $statement->execute([
        ':invoice_id' => $invoiceId,
    ]);

    $receipt = $statement->fetch();
    return is_array($receipt) ? $receipt : null;
}

function emarioh_fetch_payment_receipts_for_invoice(PDO $db, int $invoiceId): array
{
    if ($invoiceId < 1) {
        return [];
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_receipts
        WHERE invoice_id = :invoice_id
        ORDER BY created_at ASC, id ASC
    ');
    $statement->execute([
        ':invoice_id' => $invoiceId,
    ]);

    $receipts = $statement->fetchAll();
    return is_array($receipts) ? $receipts : [];
}

function emarioh_find_payment_receipt_by_id(PDO $db, int $receiptId): ?array
{
    if ($receiptId < 1) {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_receipts
        WHERE id = :id
        LIMIT 1
    ');
    $statement->execute([
        ':id' => $receiptId,
    ]);

    $receipt = $statement->fetch();
    return is_array($receipt) ? $receipt : null;
}

function emarioh_fetch_client_payment_history(PDO $db, int $userId): array
{
    if ($userId < 1) {
        return [];
    }

    $statement = $db->prepare('
        SELECT
            pi.id AS invoice_id,
            pi.invoice_number,
            pi.amount_due,
            pi.amount_paid,
            pi.balance_due,
            pi.payment_method,
            pi.status AS invoice_status,
            pi.last_payment_at,
            pi.created_at AS invoice_created_at,
            br.id AS booking_id,
            br.reference AS booking_reference,
            br.event_type,
            br.event_date,
            br.venue_name,
            br.package_label,
            br.status AS booking_status,
            pr.id AS receipt_id,
            pr.receipt_reference,
            COALESCE(pi.last_payment_at, pr.created_at, pi.created_at) AS paid_at
        FROM payment_invoices pi
        INNER JOIN booking_requests br
            ON br.id = pi.booking_id
        LEFT JOIN payment_receipts pr
            ON pr.id = (
                SELECT latest_pr.id
                FROM payment_receipts latest_pr
                WHERE latest_pr.invoice_id = pi.id
                ORDER BY latest_pr.id DESC
                LIMIT 1
            )
        WHERE (pi.user_id = :user_id OR br.user_id = :user_id)
          AND (pi.amount_paid > 0 OR pi.status IN ("approved", "review"))
        ORDER BY COALESCE(pi.last_payment_at, pr.created_at, pi.created_at) DESC
    ');
    $statement->execute([':user_id' => $userId]);

    $invoices = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($invoices as &$inv) {
        $invId = (int) ($inv['invoice_id'] ?? 0);
        $receipts = emarioh_fetch_payment_receipts_for_invoice($db, $invId);
        $inv['receipts'] = $receipts;
        $inv['receipt_count'] = count($receipts);
    }
    unset($inv);

    return $invoices;
}

function emarioh_create_system_payment_receipt(
    PDO $db,
    array $invoice,
    ?array $booking = null,
    array $paymentSummary = []
): ?array {
    $invoiceId = (int) ($invoice['id'] ?? 0);
    $bookingId = (int) ($invoice['booking_id'] ?? 0);

    if ($invoiceId < 1 || $bookingId < 1) {
        return null;
    }

    $booking = $booking ?? emarioh_find_booking_by_id($db, $bookingId);

    if ($booking === null) {
        return null;
    }

    $receiptReference = emarioh_system_payment_receipt_reference($invoice, $paymentSummary);
    $amountReported = max(0, (float) ($paymentSummary['amount_paid'] ?? 0));

    if ($amountReported <= 0) {
        $amountReported = max(0, (float) ($invoice['amount_paid'] ?? 0));
    }

    if ($amountReported <= 0) {
        $amountReported = max(0, (float) ($invoice['amount_due'] ?? 0));
    }
    $senderName = trim((string) ($booking['primary_contact'] ?? ''));
    $senderMobile = trim((string) ($booking['primary_mobile'] ?? ''));
    $providerLabel = trim((string) ($paymentSummary['provider_label'] ?? $invoice['gateway_provider'] ?? 'PayMongo'));
    $methodLabel = trim((string) ($paymentSummary['payment_method'] ?? $invoice['payment_method'] ?? 'PayMongo QRPh'));
    $referenceLabel = trim((string) ($paymentSummary['reference_number'] ?? ''));
    $receiptSourceLabel = strtolower(trim($providerLabel . ' ' . $methodLabel));
    $receiptNotes = str_contains($receiptSourceLabel, 'manual')
        ? 'System-generated receipt after admin recorded a manual payment.'
        : 'System-generated receipt after PayMongo confirmed the payment.';

    if ($referenceLabel !== '') {
        $receiptNotes .= ' Reference: ' . $referenceLabel . '.';
    }

    $db->prepare('
        INSERT INTO payment_receipts (
            invoice_id,
            booking_id,
            uploaded_by_user_id,
            original_file_name,
            stored_file_path,
            receipt_reference,
            sender_name,
            sender_mobile,
            amount_reported,
            notes,
            status,
            reviewed_at,
            reviewed_by_user_id
        ) VALUES (
            :invoice_id,
            :booking_id,
            NULL,
            NULL,
            NULL,
            :receipt_reference,
            :sender_name,
            :sender_mobile,
            :amount_reported,
            :notes,
            :status,
            :reviewed_at,
            NULL
        )
    ')->execute([
        ':invoice_id' => $invoiceId,
        ':booking_id' => $bookingId,
        ':receipt_reference' => $receiptReference,
        ':sender_name' => emarioh_trim_or_null($senderName),
        ':sender_mobile' => emarioh_trim_or_null($senderMobile),
        ':amount_reported' => number_format($amountReported, 2, '.', ''),
        ':notes' => $receiptNotes,
        ':status' => 'verified',
        ':reviewed_at' => date('Y-m-d H:i:s'),
    ]);

    return emarioh_find_payment_receipt_by_id($db, (int) $db->lastInsertId());
}

function emarioh_fetch_payment_logs_for_invoice(PDO $db, int $invoiceId): array
{
    if ($invoiceId < 1) {
        return [];
    }

    $statement = $db->prepare('
        SELECT *
        FROM payment_logs
        WHERE invoice_id = :invoice_id
        ORDER BY created_at ASC, id ASC
    ');
    $statement->execute([
        ':invoice_id' => $invoiceId,
    ]);

    $rows = $statement->fetchAll();
    return is_array($rows) ? $rows : [];
}

function emarioh_sanitize_payment_log_text(?string $value): string
{
    $normalizedValue = str_replace(["\r", "\n", '^', '|'], ' ', trim((string) $value));
    $normalizedValue = preg_replace('/\s+/', ' ', $normalizedValue) ?? '';
    return trim($normalizedValue);
}

function emarioh_serialize_payment_logs(array $logs): string
{
    $serializedEntries = [];

    foreach ($logs as $log) {
        $serializedEntries[] = implode('^', [
            emarioh_sanitize_payment_log_text(emarioh_format_log_datetime((string) ($log['created_at'] ?? ''))),
            emarioh_sanitize_payment_log_text((string) ($log['title'] ?? '')),
            emarioh_sanitize_payment_log_text((string) ($log['meta_label'] ?? '')),
            emarioh_sanitize_payment_log_text((string) ($log['status_class'] ?? '')),
            emarioh_sanitize_payment_log_text((string) ($log['status_label'] ?? '')),
            emarioh_sanitize_payment_log_text((string) ($log['notes'] ?? '')),
        ]);
    }

    return implode('|', array_filter($serializedEntries));
}

function emarioh_log_payment_status(
    PDO $db,
    int $invoiceId,
    int $bookingId,
    ?int $actorUserId,
    string $title,
    ?string $summary = null,
    ?string $metaLabel = null,
    ?string $amountLabel = null,
    ?string $statusClass = null,
    ?string $statusLabel = null,
    ?string $notes = null
): void {
    if ($invoiceId < 1 || $bookingId < 1) {
        return;
    }

    $db->prepare('
        INSERT INTO payment_logs (
            invoice_id,
            booking_id,
            actor_user_id,
            title,
            summary,
            meta_label,
            amount_label,
            status_class,
            status_label,
            notes
        ) VALUES (
            :invoice_id,
            :booking_id,
            :actor_user_id,
            :title,
            :summary,
            :meta_label,
            :amount_label,
            :status_class,
            :status_label,
            :notes
        )
    ')->execute([
        ':invoice_id' => $invoiceId,
        ':booking_id' => $bookingId,
        ':actor_user_id' => $actorUserId,
        ':title' => $title,
        ':summary' => emarioh_trim_or_null($summary),
        ':meta_label' => emarioh_trim_or_null($metaLabel),
        ':amount_label' => emarioh_trim_or_null($amountLabel),
        ':status_class' => emarioh_trim_or_null($statusClass),
        ':status_label' => emarioh_trim_or_null($statusLabel),
        ':notes' => emarioh_trim_or_null($notes),
    ]);
}

function emarioh_ensure_payment_invoice_for_booking(
    PDO $db,
    array $booking,
    ?array $package = null,
    ?int $createdByUserId = null
): ?array {
    $bookingId = (int) ($booking['id'] ?? 0);
    $bookingStatus = strtolower(trim((string) ($booking['status'] ?? '')));

    if ($bookingId < 1 || !in_array($bookingStatus, ['approved', 'completed'], true)) {
        return null;
    }

    $package = $package ?? emarioh_find_service_package_for_booking($db, $booking);
    $paymentSettings = emarioh_fetch_payment_settings($db);
    $existingInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
    $paymentPlan = emarioh_resolve_booking_payment_plan(
        $booking,
        $package,
        $existingInvoice,
        (bool) ($paymentSettings['allow_full_payment'] ?? true)
    );
    $amountDueValue = max(
        $paymentPlan['full_amount_value'] ?? 0,
        max(0, (float) ($existingInvoice['amount_paid'] ?? 0))
    );

    if ($amountDueValue <= 0) {
        return null;
    }

    $invoiceNumber = emarioh_client_invoice_reference((string) ($booking['reference'] ?? ''));
    $packageLabel = trim((string) ($booking['package_label'] ?? ''));
    $eventType = trim((string) ($booking['event_type'] ?? 'Booking'));
    $packageAllowsDownPayment = (bool) ($paymentPlan['package_allows_down_payment'] ?? false);
    $existingAmountPaidValue = max(0, (float) ($existingInvoice['amount_paid'] ?? 0));
    $updatedBalanceValue = max(0, $amountDueValue - $existingAmountPaidValue);
    $invoiceType = $existingAmountPaidValue > 0.00001 && $updatedBalanceValue > 0.00001
        ? 'final_balance'
        : ($packageAllowsDownPayment ? 'down_payment' : 'full_payment');
    $invoiceTitle = trim(($packageLabel !== '' ? $packageLabel : $eventType) . ' Payment');
    $invoiceDescription = $packageAllowsDownPayment
        ? 'Booking payment via PayMongo QRPh. Down payment and full payment options may be available.'
        : 'Booking payment via PayMongo QRPh.';
    $dueDate = emarioh_resolve_payment_due_date(
        (string) ($booking['event_date'] ?? ''),
        (string) ($paymentSettings['balance_due_rule'] ?? '3 days before event')
    );

    if ($existingInvoice === null) {
        $db->prepare('
            INSERT INTO payment_invoices (
                invoice_number,
                booking_id,
                user_id,
                invoice_type,
                title,
                description,
                payment_method,
                gateway_provider,
                currency_code,
                amount_due,
                amount_paid,
                balance_due,
                due_date,
                status,
                stage_label,
                note_text,
                created_by_user_id
            ) VALUES (
                :invoice_number,
                :booking_id,
                :user_id,
                :invoice_type,
                :title,
                :description,
                :payment_method,
                :gateway_provider,
                :currency_code,
                :amount_due,
                :amount_paid,
                :balance_due,
                :due_date,
                :status,
                :stage_label,
                :note_text,
                :created_by_user_id
            )
        ')->execute([
            ':invoice_number' => $invoiceNumber,
            ':booking_id' => $bookingId,
            ':user_id' => (int) ($booking['user_id'] ?? 0) > 0 ? (int) $booking['user_id'] : null,
            ':invoice_type' => $invoiceType,
            ':title' => $invoiceTitle,
            ':description' => $invoiceDescription,
            ':payment_method' => 'PayMongo QRPh',
            ':gateway_provider' => 'PayMongo',
            ':currency_code' => 'PHP',
            ':amount_due' => number_format($amountDueValue, 2, '.', ''),
            ':amount_paid' => '0.00',
            ':balance_due' => number_format($amountDueValue, 2, '.', ''),
            ':due_date' => $dueDate,
            ':status' => 'pending',
            ':stage_label' => 'Awaiting PayMongo QRPh payment',
            ':note_text' => emarioh_trim_or_null((string) ($paymentSettings['instruction_text'] ?? '')),
            ':created_by_user_id' => $createdByUserId,
        ]);

        $invoiceId = (int) $db->lastInsertId();
        emarioh_log_payment_status(
            $db,
            $invoiceId,
            $bookingId,
            $createdByUserId,
            'Invoice Created',
            'Billing invoice opened for this approved booking.',
            $invoiceNumber . ' | ' . $invoiceTitle,
            emarioh_format_money_amount($amountDueValue),
            'pending',
            'Open',
            'Client can now continue to PayMongo QRPh checkout.'
        );

        return emarioh_find_payment_invoice_by_booking($db, $bookingId);
    }

    $existingStatus = trim((string) ($existingInvoice['status'] ?? 'pending'));
    $nextStatus = $updatedBalanceValue <= 0.00001 && $existingAmountPaidValue > 0.00001
        ? 'approved'
        : ($existingStatus === 'cancelled'
            ? 'cancelled'
            : ($existingAmountPaidValue > 0.00001 ? 'review' : 'pending'));
    $stageLabel = $nextStatus === 'approved'
        ? 'Paid via PayMongo QRPh'
        : ($nextStatus === 'cancelled'
            ? 'Invoice Cancelled'
            : ($existingAmountPaidValue > 0.00001
                ? 'Partially Paid via PayMongo QRPh'
                : 'Awaiting PayMongo QRPh payment'));

    $db->prepare('
        UPDATE payment_invoices
        SET invoice_number = :invoice_number,
            user_id = :user_id,
            invoice_type = :invoice_type,
            title = :title,
            description = :description,
            payment_method = :payment_method,
            gateway_provider = :gateway_provider,
            amount_due = :amount_due,
            balance_due = :balance_due,
            due_date = :due_date,
            status = :status,
            stage_label = :stage_label,
            note_text = :note_text
        WHERE id = :id
    ')->execute([
        ':invoice_number' => $invoiceNumber,
        ':user_id' => (int) ($booking['user_id'] ?? 0) > 0 ? (int) $booking['user_id'] : null,
        ':invoice_type' => $invoiceType,
        ':title' => $invoiceTitle,
        ':description' => $invoiceDescription,
        ':payment_method' => 'PayMongo QRPh',
        ':gateway_provider' => 'PayMongo',
        ':amount_due' => number_format($amountDueValue, 2, '.', ''),
        ':balance_due' => number_format($updatedBalanceValue, 2, '.', ''),
        ':due_date' => $dueDate,
        ':status' => $nextStatus,
        ':stage_label' => $stageLabel,
        ':note_text' => emarioh_trim_or_null((string) ($paymentSettings['instruction_text'] ?? '')),
        ':id' => (int) $existingInvoice['id'],
    ]);

    return emarioh_find_payment_invoice_by_booking($db, $bookingId);
}

function emarioh_cancel_payment_invoice_for_booking(PDO $db, int $bookingId, ?int $actorUserId = null): void
{
    $invoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);

    if ($invoice === null || trim((string) ($invoice['status'] ?? '')) === 'cancelled') {
        return;
    }

    $remainingBalanceValue = max(0, (float) ($invoice['amount_due'] ?? 0) - (float) ($invoice['amount_paid'] ?? 0));

    $db->prepare('
        UPDATE payment_invoices
        SET status = :status,
            balance_due = :balance_due,
            stage_label = :stage_label,
            note_text = :note_text
        WHERE id = :id
    ')->execute([
        ':status' => 'cancelled',
        ':balance_due' => number_format($remainingBalanceValue, 2, '.', ''),
        ':stage_label' => 'Invoice Cancelled',
        ':note_text' => 'Booking was cancelled before payment was completed.',
        ':id' => (int) $invoice['id'],
    ]);

    emarioh_log_payment_status(
        $db,
        (int) $invoice['id'],
        (int) $invoice['booking_id'],
        $actorUserId,
        'Invoice Cancelled',
        'Billing invoice closed because the booking was cancelled.',
        (string) ($invoice['invoice_number'] ?? ''),
        emarioh_format_money_amount((float) ($invoice['balance_due'] ?? 0)),
        'inactive',
        'Cancelled',
        'No further PayMongo payment is expected for this booking.'
    );
}

function emarioh_mark_payment_invoice_checkout_ready(
    PDO $db,
    array $invoice,
    string $checkoutSessionId,
    ?string $checkoutUrl = null,
    ?string $checkoutReference = null,
    ?string $checkoutStatus = null,
    ?float $checkoutAmountValue = null
): ?array {
    $invoiceId = (int) ($invoice['id'] ?? 0);

    if ($invoiceId < 1) {
        return null;
    }

    $db->prepare('
        UPDATE payment_invoices
        SET gateway_checkout_session_id = :gateway_checkout_session_id,
            gateway_checkout_reference = :gateway_checkout_reference,
            gateway_checkout_url = :gateway_checkout_url,
            gateway_checkout_status = :gateway_checkout_status,
            gateway_payment_id = NULL,
            gateway_payment_intent_id = NULL,
            gateway_paid_at = NULL,
            stage_label = :stage_label
        WHERE id = :id
    ')->execute([
        ':gateway_checkout_session_id' => emarioh_trim_or_null($checkoutSessionId),
        ':gateway_checkout_reference' => emarioh_trim_or_null($checkoutReference),
        ':gateway_checkout_url' => emarioh_trim_or_null($checkoutUrl),
        ':gateway_checkout_status' => emarioh_trim_or_null($checkoutStatus ?: 'active'),
        ':stage_label' => 'PayMongo QRPh checkout ready',
        ':id' => $invoiceId,
    ]);

    emarioh_log_payment_status(
        $db,
        $invoiceId,
        (int) ($invoice['booking_id'] ?? 0),
        null,
        'Checkout Created',
        'A PayMongo QRPh checkout session was prepared for the client.',
        trim(($invoice['invoice_number'] ?? '') . ' | ' . ($checkoutReference ?? 'PayMongo')),
        emarioh_format_money_amount((float) ($checkoutAmountValue ?? ($invoice['balance_due'] ?? 0))),
        'pending',
        'Awaiting Payment',
        'Client can now open the PayMongo QRPh checkout to settle this invoice.'
    );

    return emarioh_find_payment_invoice_by_booking($db, (int) ($invoice['booking_id'] ?? 0));
}

function emarioh_paymongo_checkout_session_is_missing(Throwable $throwable): bool
{
    $statusCode = (int) $throwable->getCode();

    if ($statusCode === 404) {
        return true;
    }

    $message = strtolower(trim($throwable->getMessage()));

    if ($message === '') {
        return false;
    }

    return str_contains($message, '404')
        || str_contains($message, 'not found')
        || str_contains($message, 'no such');
}

function emarioh_clear_payment_invoice_checkout_state(PDO $db, array $invoice): ?array
{
    $invoiceId = (int) ($invoice['id'] ?? 0);
    $bookingId = (int) ($invoice['booking_id'] ?? 0);

    if ($invoiceId < 1 || $bookingId < 1) {
        return null;
    }

    $status = strtolower(trim((string) ($invoice['status'] ?? 'pending')));
    $amountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    $stageLabel = $status === 'approved' && $balanceDueValue <= 0.00001
        ? 'Paid via PayMongo QRPh'
        : ($amountPaidValue > 0 && $balanceDueValue > 0.00001
            ? 'Awaiting remaining balance payment'
            : ($status === 'cancelled'
                ? 'Invoice Closed'
                : 'Awaiting PayMongo QRPh payment'));

    $db->prepare('
        UPDATE payment_invoices
        SET gateway_checkout_session_id = NULL,
            gateway_checkout_reference = NULL,
            gateway_checkout_url = NULL,
            gateway_checkout_status = NULL,
            stage_label = :stage_label
        WHERE id = :id
    ')->execute([
        ':stage_label' => $stageLabel,
        ':id' => $invoiceId,
    ]);

    return emarioh_find_payment_invoice_by_booking($db, $bookingId);
}

function emarioh_paymongo_checkout_status_is_open(?string $status): bool
{
    $normalizedStatus = strtolower(trim((string) $status));

    if ($normalizedStatus === '') {
        return false;
    }

    return in_array($normalizedStatus, [
        'active',
        'open',
        'pending',
        'processing',
        'awaiting_payment',
        'unpaid',
    ], true);
}

function emarioh_payment_invoice_has_remaining_balance(array $invoice): bool
{
    return max(0, (float) ($invoice['amount_paid'] ?? 0)) > 0.00001
        && max(0, (float) ($invoice['balance_due'] ?? 0)) > 0.00001;
}

function emarioh_payment_invoice_has_recorded_payment(array $invoice): bool
{
    return trim((string) ($invoice['gateway_payment_id'] ?? '')) !== ''
        || trim((string) ($invoice['gateway_paid_at'] ?? '')) !== '';
}

function emarioh_payment_invoice_should_skip_checkout_sync(array $invoice): bool
{
    return emarioh_payment_invoice_has_remaining_balance($invoice)
        && emarioh_payment_invoice_has_recorded_payment($invoice);
}

function emarioh_extract_paymongo_payment_summary(array $checkoutSession): array
{
    $sessionData = $checkoutSession['data']['attributes'] ?? [];
    $payments = $sessionData['payments'] ?? [];
    $firstPayment = is_array($payments) && isset($payments[0]) && is_array($payments[0])
        ? $payments[0]
        : [];
    $paymentAttributes = is_array($firstPayment['attributes'] ?? null)
        ? $firstPayment['attributes']
        : [];
    $amountValue = isset($paymentAttributes['amount'])
        ? ((float) $paymentAttributes['amount'] / 100)
        : 0.0;

    return [
        'checkout_session_id' => trim((string) ($checkoutSession['data']['id'] ?? '')),
        'checkout_status' => trim((string) ($sessionData['status'] ?? '')),
        'checkout_reference' => trim((string) ($sessionData['reference_number'] ?? '')),
        'checkout_url' => trim((string) ($sessionData['checkout_url'] ?? '')),
        'payment_id' => trim((string) ($firstPayment['id'] ?? '')),
        'payment_intent_id' => trim((string) ($paymentAttributes['payment_intent_id'] ?? '')),
        'payment_status' => trim((string) ($paymentAttributes['status'] ?? '')),
        'amount_paid' => $amountValue > 0 ? $amountValue : 0.0,
        'metadata' => is_array($sessionData['metadata'] ?? null) ? $sessionData['metadata'] : [],
    ];
}

function emarioh_mark_payment_invoice_paid(PDO $db, array $invoice, array $paymentSummary): ?array
{
    $invoiceId = (int) ($invoice['id'] ?? 0);
    $bookingId = (int) ($invoice['booking_id'] ?? 0);

    if ($invoiceId < 1 || $bookingId < 1) {
        return null;
    }

    $amountDueValue = max(0, (float) ($invoice['amount_due'] ?? 0));
    $existingAmountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $newPaymentAmountValue = max(0, (float) ($paymentSummary['amount_paid'] ?? 0));

    if ($newPaymentAmountValue <= 0) {
        $newPaymentAmountValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    }

    if ($newPaymentAmountValue <= 0) {
        $newPaymentAmountValue = max(0, $amountDueValue - $existingAmountPaidValue);
    }

    $amountPaidValue = min($amountDueValue, $existingAmountPaidValue + $newPaymentAmountValue);
    $remainingBalanceValue = max(0, $amountDueValue - $amountPaidValue);
    $paidAt = date('Y-m-d H:i:s');
    $paymentId = trim((string) ($paymentSummary['payment_id'] ?? ''));
    $alreadyRecorded = $paymentId !== ''
        && trim((string) ($invoice['gateway_payment_id'] ?? '')) === $paymentId
        && trim((string) ($invoice['gateway_paid_at'] ?? '')) !== '';

    if ($alreadyRecorded) {
        $recordedInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId) ?? $invoice;
        $booking = emarioh_find_booking_by_id($db, $bookingId);

        if ($booking !== null) {
            emarioh_create_client_payment_notification(
                $db,
                $booking,
                $recordedInvoice,
                array_merge($paymentSummary, [
                    'amount_paid' => $newPaymentAmountValue,
                ]),
                'payment_received'
            );
        }

        return $recordedInvoice;
    }

    $db->prepare('
        UPDATE payment_invoices
        SET amount_paid = :amount_paid,
            balance_due = :balance_due,
            status = :status,
            stage_label = :stage_label,
            last_payment_at = :last_payment_at,
            gateway_checkout_session_id = :gateway_checkout_session_id,
            gateway_checkout_reference = :gateway_checkout_reference,
            gateway_checkout_url = :gateway_checkout_url,
            gateway_checkout_status = :gateway_checkout_status,
            gateway_payment_id = :gateway_payment_id,
            gateway_payment_intent_id = :gateway_payment_intent_id,
            gateway_paid_at = :gateway_paid_at,
            note_text = :note_text
        WHERE id = :id
    ')->execute([
        ':amount_paid' => number_format($amountPaidValue, 2, '.', ''),
        ':balance_due' => number_format($remainingBalanceValue, 2, '.', ''),
        ':status' => $remainingBalanceValue <= 0.00001 ? 'approved' : 'review',
        ':stage_label' => $remainingBalanceValue <= 0.00001 ? 'Paid via PayMongo QRPh' : 'Partially Paid via PayMongo QRPh',
        ':last_payment_at' => $paidAt,
        ':gateway_checkout_session_id' => emarioh_trim_or_null((string) ($paymentSummary['checkout_session_id'] ?? '')),
        ':gateway_checkout_reference' => emarioh_trim_or_null((string) ($paymentSummary['checkout_reference'] ?? '')),
        ':gateway_checkout_url' => emarioh_trim_or_null((string) ($paymentSummary['checkout_url'] ?? '')),
        ':gateway_checkout_status' => emarioh_trim_or_null((string) ($paymentSummary['checkout_status'] ?? 'paid')),
        ':gateway_payment_id' => emarioh_trim_or_null($paymentId),
        ':gateway_payment_intent_id' => emarioh_trim_or_null((string) ($paymentSummary['payment_intent_id'] ?? '')),
        ':gateway_paid_at' => $paidAt,
        ':note_text' => $remainingBalanceValue <= 0.00001
            ? 'Payment confirmed by PayMongo QRPh.'
            : 'Partial payment confirmed by PayMongo QRPh.',
        ':id' => $invoiceId,
    ]);

    if ($amountPaidValue > 0.00001) {
        try {
            $db->prepare('UPDATE booking_requests SET reservation_expires_at = NULL WHERE id = :booking_id')
                ->execute([':booking_id' => $bookingId]);
        } catch (Throwable $throwable) {
            // Safe fallback if reservation_expires_at column is not yet present.
        }
    }

    if ($remainingBalanceValue <= 0.00001 && $amountPaidValue > 0.00001) {
        emarioh_mark_booking_addons_paid($db, $bookingId, $paidAt);
    }

    emarioh_log_payment_status(
        $db,
        $invoiceId,
        $bookingId,
        null,
        'Payment Received',
        'PayMongo confirmed the client payment for this invoice.',
        trim((string) ($invoice['invoice_number'] ?? '') . ' | ' . ($paymentId !== '' ? $paymentId : 'PayMongo')),
        emarioh_format_money_amount($newPaymentAmountValue),
        $remainingBalanceValue <= 0.00001 ? 'approved' : 'review',
        $remainingBalanceValue <= 0.00001 ? 'Paid' : 'Partially Paid',
        $remainingBalanceValue <= 0.00001
            ? 'Invoice is now fully paid.'
            : 'Payment was posted but a remaining balance is still open.'
    );

    $updatedInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
    $booking = emarioh_find_booking_by_id($db, $bookingId);

    if ($updatedInvoice !== null && max(0, (float) ($updatedInvoice['amount_paid'] ?? 0)) > 0) {
        emarioh_create_system_payment_receipt(
            $db,
            $updatedInvoice,
            $booking,
            $paymentSummary
        );
    }

    if ($updatedInvoice !== null && $booking !== null) {
        $postedPaymentSummary = array_merge($paymentSummary, [
            'amount_paid' => $newPaymentAmountValue,
        ]);

        emarioh_create_admin_payment_notification(
            $db,
            $booking,
            $updatedInvoice,
            $postedPaymentSummary,
            'payment_received'
        );
        emarioh_create_client_payment_notification(
            $db,
            $booking,
            $updatedInvoice,
            $postedPaymentSummary,
            'payment_received'
        );
    }

    if ($booking !== null) {
        try {
            emarioh_send_booking_sms_template(
                $db,
                $booking,
                'payment_verified',
                [
                    'trigger_label' => 'Payment verified',
                    'source_label' => 'Payment Management',
                ]
            );
        } catch (Throwable $throwable) {
            // Keep payment sync successful even when the SMS gateway is unavailable.
        }

        try {
            $adminPayRef = trim((string) ($booking['reference'] ?? ''));
            $adminPayClient = trim((string) ($booking['primary_contact'] ?? 'Client'));
            $adminPayEventDate = emarioh_booking_sms_date_label($booking);
            $adminPayAmount = emarioh_format_money_amount($newPaymentAmountValue);
            $dedupeKey = 'Admin online payment' . ($paymentId !== '' ? ' ' . $paymentId : '');
            emarioh_send_admin_booking_sms(
                $db,
                $booking,
                "Emarioh Admin: Online payment of {$adminPayAmount} received from {$adminPayClient} for {$adminPayRef}. {$adminPayEventDate} is now confirmed.",
                [
                    'trigger_label' => substr($dedupeKey, 0, 100),
                    'source_label' => 'PayMongo Payment',
                    'dedupe' => true,
                ]
            );
        } catch (Throwable $throwable) {
            // Keep payment sync successful even when admin SMS is unavailable.
        }
    }

    return $updatedInvoice;
}

function emarioh_record_manual_payment(
    PDO $db,
    array $invoice,
    int $actorUserId,
    float $paymentAmountValue,
    string $paymentMethodLabel,
    ?string $referenceNumber = null,
    ?string $notes = null
): ?array {
    $invoiceId = (int) ($invoice['id'] ?? 0);
    $bookingId = (int) ($invoice['booking_id'] ?? 0);

    if ($invoiceId < 1 || $bookingId < 1) {
        return null;
    }

    $referenceNumber = trim((string) $referenceNumber);

    if ($referenceNumber === '' || preg_match('/^MPAY-\d{8}-[A-F0-9]{6}$/', $referenceNumber) !== 1) {
        $referenceNumber = emarioh_generate_manual_payment_reference();
    }

    $receiptReference = emarioh_system_payment_receipt_reference($invoice, [
        'reference_number' => $referenceNumber,
    ]);
    $existingReceiptStatement = $db->prepare('
        SELECT amount_reported
        FROM payment_receipts
        WHERE invoice_id = :invoice_id
          AND receipt_reference = :receipt_reference
        ORDER BY id DESC
        LIMIT 1
    ');
    $existingReceiptStatement->execute([
        ':invoice_id' => $invoiceId,
        ':receipt_reference' => $receiptReference,
    ]);
    $existingReceiptAmount = $existingReceiptStatement->fetchColumn();

    if ($existingReceiptAmount !== false) {
        if (abs((float) $existingReceiptAmount - $paymentAmountValue) > 0.00001) {
            throw new InvalidArgumentException('This manual payment reference is already used for a different amount.', 409);
        }

        return emarioh_find_payment_invoice_by_booking($db, $bookingId) ?? $invoice;
    }

    $amountDueValue = max(0, (float) ($invoice['amount_due'] ?? 0));
    $existingAmountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $remainingBalanceValue = max(0, (float) ($invoice['balance_due'] ?? 0));

    if ($remainingBalanceValue <= 0.00001) {
        $remainingBalanceValue = max(0, $amountDueValue - $existingAmountPaidValue);
    }

    if ($amountDueValue <= 0.00001) {
        throw new InvalidArgumentException('This invoice does not have a payable amount.', 422);
    }

    if ($remainingBalanceValue <= 0.00001) {
        throw new InvalidArgumentException('This invoice is already fully paid.', 409);
    }

    if ($paymentAmountValue <= 0.00001) {
        throw new InvalidArgumentException('Enter a valid manual payment amount.', 422);
    }

    if ($paymentAmountValue - $remainingBalanceValue > 0.00001) {
        throw new InvalidArgumentException('Manual payment amount cannot exceed the remaining balance.', 422);
    }

    $paidAt = date('Y-m-d H:i:s');
    $amountPaidValue = min($amountDueValue, $existingAmountPaidValue + $paymentAmountValue);
    $updatedBalanceValue = max(0, $amountDueValue - $amountPaidValue);
    $isFullyPaid = $updatedBalanceValue <= 0.00001;
    $manualMethodLabel = trim($paymentMethodLabel) !== '' ? trim($paymentMethodLabel) : 'Manual Payment';

    $notes = trim((string) $notes);
    $existingPaymentMethod = trim((string) ($invoice['payment_method'] ?? ''));
    $paymentMethodValue = $manualMethodLabel;

    if ($existingAmountPaidValue > 0.00001
        && $existingPaymentMethod !== ''
        && !str_contains(strtolower($existingPaymentMethod), strtolower($manualMethodLabel))) {
        $paymentMethodValue = 'Mixed Manual Payment';
    }

    $gatewayProviderValue = trim((string) ($invoice['gateway_provider'] ?? ''));

    if ($gatewayProviderValue === '' || $existingAmountPaidValue <= 0.00001) {
        $gatewayProviderValue = 'Manual';
    }

    $status = $isFullyPaid ? 'approved' : 'review';
    $statusClass = $isFullyPaid ? 'approved' : 'review';
    $statusLabel = $isFullyPaid ? 'Paid' : 'Partially Paid';
    $stageLabel = $isFullyPaid ? 'Paid manually' : 'Partially paid manually';
    $noteParts = ['Manual payment recorded by admin.', 'Method: ' . $manualMethodLabel . '.'];

    if ($referenceNumber !== '') {
        $noteParts[] = 'Reference: ' . $referenceNumber . '.';
    }

    if ($notes !== '') {
        $noteParts[] = 'Note: ' . $notes;
    }

    $noteText = implode(' ', $noteParts);

    $db->prepare('
        UPDATE payment_invoices
        SET amount_paid = :amount_paid,
            balance_due = :balance_due,
            status = :status,
            stage_label = :stage_label,
            last_payment_at = :last_payment_at,
            payment_method = :payment_method,
            gateway_provider = :gateway_provider,
            gateway_checkout_session_id = NULL,
            gateway_checkout_reference = NULL,
            gateway_checkout_url = NULL,
            gateway_checkout_status = NULL,
            note_text = :note_text
        WHERE id = :id
    ')->execute([
        ':amount_paid' => number_format($amountPaidValue, 2, '.', ''),
        ':balance_due' => number_format($updatedBalanceValue, 2, '.', ''),
        ':status' => $status,
        ':stage_label' => $stageLabel,
        ':last_payment_at' => $paidAt,
        ':payment_method' => $paymentMethodValue,
        ':gateway_provider' => $gatewayProviderValue,
        ':note_text' => $noteText,
        ':id' => $invoiceId,
    ]);

    if ($amountPaidValue > 0.00001) {
        try {
            $db->prepare('UPDATE booking_requests SET reservation_expires_at = NULL WHERE id = :booking_id')
                ->execute([':booking_id' => $bookingId]);
        } catch (Throwable $throwable) {
            // Safe fallback if reservation_expires_at column is not yet present.
        }
    }

    if ($isFullyPaid && $amountPaidValue > 0.00001) {
        emarioh_mark_booking_addons_paid($db, $bookingId, $paidAt);
    }

    emarioh_log_payment_status(
        $db,
        $invoiceId,
        $bookingId,
        $actorUserId > 0 ? $actorUserId : null,
        'Manual Payment Recorded',
        $isFullyPaid
            ? 'Admin recorded a manual payment and fully settled this invoice.'
            : 'Admin recorded a manual payment for this invoice.',
        trim($manualMethodLabel . ($referenceNumber !== '' ? ' | ' . $referenceNumber : '')),
        emarioh_format_money_amount($paymentAmountValue),
        $statusClass,
        $statusLabel,
        $noteText
    );

    $updatedInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
    $booking = emarioh_find_booking_by_id($db, $bookingId);

    if ($updatedInvoice !== null && max(0, (float) ($updatedInvoice['amount_paid'] ?? 0)) > 0) {
        emarioh_create_system_payment_receipt(
            $db,
            $updatedInvoice,
            $booking,
            [
                'amount_paid' => $paymentAmountValue,
                'provider_label' => 'Manual',
                'payment_method' => $manualMethodLabel,
                'reference_number' => $referenceNumber,
            ]
        );
    }

    if ($updatedInvoice !== null && $booking !== null) {
        $postedPaymentSummary = [
            'amount_paid' => $paymentAmountValue,
            'payment_method' => $manualMethodLabel,
            'reference_number' => $referenceNumber,
        ];

        emarioh_create_admin_payment_notification(
            $db,
            $booking,
            $updatedInvoice,
            $postedPaymentSummary,
            'manual_payment'
        );
        $clientNotificationId = emarioh_create_client_payment_notification(
            $db,
            $booking,
            $updatedInvoice,
            $postedPaymentSummary,
            'manual_payment',
            $actorUserId
        );

        if ((int) ($booking['user_id'] ?? 0) > 0 && $clientNotificationId === null) {
            throw new RuntimeException('The manual payment notification could not be created.', 500);
        }
    }

    return $updatedInvoice;
}

function emarioh_sync_paymongo_invoice_status(PDO $db, array $invoice): ?array
{
    $checkoutSessionId = trim((string) ($invoice['gateway_checkout_session_id'] ?? ''));

    if ($checkoutSessionId === '' || !emarioh_paymongo_has_secret_key()) {
        return $invoice;
    }

    try {
        $checkoutSession = emarioh_paymongo_request('GET', 'checkout_sessions/' . rawurlencode($checkoutSessionId));
    } catch (RuntimeException $exception) {
        // Some older or already-consumed sessions can disappear upstream; clear the stale reference
        // so the client can continue to open a fresh checkout for any remaining balance.
        if (emarioh_paymongo_checkout_session_is_missing($exception)) {
            return emarioh_clear_payment_invoice_checkout_state($db, $invoice) ?? $invoice;
        }

        throw $exception;
    }

    $paymentSummary = emarioh_extract_paymongo_payment_summary($checkoutSession);

    if (trim((string) ($paymentSummary['payment_status'] ?? '')) === 'paid') {
        return emarioh_mark_payment_invoice_paid($db, $invoice, $paymentSummary);
    }

    if (trim((string) ($paymentSummary['checkout_status'] ?? '')) !== '') {
        $db->prepare('
            UPDATE payment_invoices
            SET gateway_checkout_status = :gateway_checkout_status,
                stage_label = :stage_label
            WHERE id = :id
        ')->execute([
            ':gateway_checkout_status' => (string) $paymentSummary['checkout_status'],
            ':stage_label' => 'PayMongo QRPh checkout ready',
            ':id' => (int) $invoice['id'],
        ]);
    }

    return emarioh_find_payment_invoice_by_booking($db, (int) ($invoice['booking_id'] ?? 0));
}

function emarioh_build_client_portal_billing_details(PDO $db, array $booking, ?array $package = null): ?array
{
    $status = strtolower(trim((string) ($booking['status'] ?? 'pending_review')));

    if (!in_array($status, ['approved', 'completed'], true)) {
        return null;
    }

    $package = $package ?? emarioh_find_service_package_for_booking($db, $booking);
    $invoice = emarioh_find_payment_invoice_by_booking($db, (int) ($booking['id'] ?? 0));

    if ($invoice === null) {
        $invoice = emarioh_ensure_payment_invoice_for_booking(
            $db,
            $booking,
            $package,
            (int) ($booking['reviewed_by_user_id'] ?? 0) > 0 ? (int) $booking['reviewed_by_user_id'] : null
        );
    }

    if ($invoice === null) {
        return null;
    }

    $paymentSettings = emarioh_fetch_payment_settings($db);
    $paymentPlan = emarioh_resolve_booking_payment_plan(
        $booking,
        $package,
        $invoice,
        (bool) ($paymentSettings['allow_full_payment'] ?? true)
    );
    $invoiceStatus = strtolower(trim((string) ($invoice['status'] ?? 'pending')));
    $amountDueValue = max(0, (float) ($invoice['amount_due'] ?? 0));
    $amountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    $amountToPayNowValue = max(0, (float) ($paymentPlan['charge_amount_value'] ?? $balanceDueValue));
    $bookingAddons = emarioh_fetch_booking_addons($db, (int) ($booking['id'] ?? 0));
    $addonsTotalValue = emarioh_calculate_booking_addons_total($bookingAddons);
    $baseAmountValue = max(0, emarioh_resolve_booking_base_amount_value($booking, $package));
    $serializedAddons = array_map('emarioh_serialize_booking_addon', $bookingAddons);
    $receipt = $amountPaidValue > 0
        ? emarioh_find_payment_receipt_by_invoice($db, (int) ($invoice['id'] ?? 0))
        : null;
    $receiptHref = $receipt !== null
        ? 'client-payment-receipt.php?invoice=' . rawurlencode((string) ($invoice['invoice_number'] ?? '')) . '&receipt=' . (int) ($receipt['id'] ?? 0)
        : '';
    $receiptDownloadHref = $receipt !== null
        ? $receiptHref . '&download=1'
        : '';

    $statusMeta = match ($invoiceStatus) {
        'approved' => ['label' => 'Paid', 'class' => 'approved', 'stage' => 'Payment Confirmed'],
        'review' => ['label' => 'Partially Paid', 'class' => 'review', 'stage' => 'Payment Review'],
        'rejected' => ['label' => 'Payment Failed', 'class' => 'rejected', 'stage' => 'Checkout Needs Attention'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'cancelled', 'stage' => 'Invoice Closed'],
        default => ['label' => 'Open', 'class' => 'pending', 'stage' => 'Awaiting Payment'],
    };

    return [
        'invoiceNumber' => (string) ($invoice['invoice_number'] ?? emarioh_client_invoice_reference((string) ($booking['reference'] ?? ''))),
        'paymentMethod' => trim((string) ($invoice['payment_method'] ?? '')) !== ''
            ? trim((string) $invoice['payment_method'])
            : 'PayMongo QRPh',
        'amountDue' => emarioh_format_money_amount($amountToPayNowValue),
        'amountDueValue' => $amountToPayNowValue,
        'amountToPayNow' => emarioh_format_money_amount($amountToPayNowValue),
        'amountToPayNowValue' => $amountToPayNowValue,
        'totalAmount' => emarioh_format_money_amount($amountDueValue),
        'totalAmountValue' => $amountDueValue,
        'baseAmount' => emarioh_format_money_amount($baseAmountValue),
        'baseAmountValue' => $baseAmountValue,
        'addonsTotal' => emarioh_format_money_amount($addonsTotalValue),
        'addonsTotalValue' => $addonsTotalValue,
        'addons' => $serializedAddons,
        'totalPaid' => emarioh_format_money_amount($amountPaidValue),
        'totalPaidValue' => $amountPaidValue,
        'pendingBalance' => emarioh_format_money_amount($balanceDueValue),
        'pendingBalanceValue' => $balanceDueValue,
        'downPaymentAmount' => ($paymentPlan['down_payment_amount_value'] ?? 0) > 0
            ? emarioh_format_money_amount((float) $paymentPlan['down_payment_amount_value'])
            : '',
        'downPaymentAmountValue' => (float) ($paymentPlan['down_payment_amount_value'] ?? 0),
        'selectedPaymentOption' => (string) ($paymentPlan['selected_option'] ?? 'full_payment'),
        'selectedPaymentOptionLabel' => (string) ($paymentPlan['selected_option_label'] ?? 'Full Payment'),
        'availablePaymentOptions' => $paymentPlan['available_options'] ?? [],
        'paymentChoiceHelpText' => (string) ($paymentPlan['help_text'] ?? ''),
        'allowFullPayment' => (bool) ($paymentPlan['allow_full_payment'] ?? true),
        'packageAllowsDownPayment' => (bool) ($paymentPlan['package_allows_down_payment'] ?? false),
        'description' => trim((string) ($invoice['title'] ?? ($booking['package_label'] ?? 'Booking Payment'))),
        'statusText' => $statusMeta['label'],
        'statusPillClass' => $statusMeta['class'],
        'paymentStage' => (string) ($invoice['stage_label'] ?? $statusMeta['stage']),
        'dueDate' => (string) ($invoice['due_date'] ?? ''),
        'invoiceHref' => 'client-billing.php',
        'receiptHref' => $receiptHref,
        'receiptDownloadHref' => $receiptDownloadHref,
        'receiptReference' => (string) ($receipt['receipt_reference'] ?? ''),
        'receiptStatus' => (string) ($receipt['status'] ?? ''),
        'invoiceCreatedAt' => (string) ($invoice['created_at'] ?? ''),
        'lastPayment' => (string) ($invoice['last_payment_at'] ?? ''),
        'paymentNote' => trim((string) ($invoice['note_text'] ?? '')),
        'paymentProvider' => trim((string) ($invoice['gateway_provider'] ?? '')) !== ''
            ? trim((string) $invoice['gateway_provider'])
            : 'PayMongo',
        'gatewayCheckoutSessionId' => (string) ($invoice['gateway_checkout_session_id'] ?? ''),
        'gatewayCheckoutReference' => (string) ($invoice['gateway_checkout_reference'] ?? ''),
        'gatewayCheckoutStatus' => (string) ($invoice['gateway_checkout_status'] ?? ''),
        'gatewayPaymentId' => (string) ($invoice['gateway_payment_id'] ?? ''),
        'gatewayPaidAt' => (string) ($invoice['gateway_paid_at'] ?? ''),
        'canPayOnline' => $invoiceStatus !== 'approved' && $invoiceStatus !== 'cancelled',
        'isPaymongoEnabled' => emarioh_paymongo_is_ready(),
        'paymentLog' => emarioh_serialize_payment_logs(emarioh_fetch_payment_logs_for_invoice($db, (int) ($invoice['id'] ?? 0))),
    ];
}

function emarioh_create_paymongo_checkout_session(PDO $db, array $invoice, array $booking, array $paymentPlan = []): array
{
    if (!emarioh_paymongo_is_ready()) {
        throw new RuntimeException('PayMongo QRPh checkout is not configured yet.');
    }

    $invoiceId = (int) ($invoice['id'] ?? 0);
    $bookingId = (int) ($booking['id'] ?? 0);
    $remainingBalanceValue = max(0, (float) ($invoice['balance_due'] ?? 0));

    if ($remainingBalanceValue <= 0) {
        $remainingBalanceValue = max(0, (float) ($invoice['amount_due'] ?? 0) - (float) ($invoice['amount_paid'] ?? 0));
    }

    $amountValue = max(0, (float) ($paymentPlan['charge_amount_value'] ?? 0));

    if ($amountValue <= 0) {
        $amountValue = $remainingBalanceValue;
    }

    if ($remainingBalanceValue > 0) {
        $amountValue = min($amountValue, $remainingBalanceValue);
    }

    if ($invoiceId < 1 || $bookingId < 1 || $amountValue <= 0) {
        throw new RuntimeException('No payable balance is available for this invoice.');
    }

    $checkoutTitle = trim((string) ($paymentPlan['selected_option_label'] ?? 'Payment'));
    $lineItemName = trim((string) ($invoice['title'] ?? 'Booking Payment'));
    $lineItemDescription = trim((string) ($invoice['description'] ?? 'Booking payment via PayMongo QRPh.'));

    if ($checkoutTitle !== '') {
        $lineItemName = trim($lineItemName . ' - ' . $checkoutTitle);
    }

    $payload = [
        'data' => [
            'attributes' => [
                'line_items' => [[
                    'currency' => 'PHP',
                    'amount' => (int) round($amountValue * 100),
                    'name' => $lineItemName,
                    'quantity' => 1,
                    'description' => $lineItemDescription,
                ]],
                'payment_method_types' => ['qrph'],
                'success_url' => emarioh_app_url('client-billing.php?payment=paymongo_return&invoice=' . rawurlencode((string) ($invoice['invoice_number'] ?? ''))),
                'cancel_url' => emarioh_app_url('client-billing.php?payment=cancelled&invoice=' . rawurlencode((string) ($invoice['invoice_number'] ?? ''))),
                'description' => $lineItemDescription,
                'reference_number' => trim((string) ($invoice['invoice_number'] ?? '')),
                'send_email_receipt' => false,
                'show_description' => true,
                'show_line_items' => true,
                'metadata' => [
                    'invoice_number' => trim((string) ($invoice['invoice_number'] ?? '')),
                    'booking_id' => (string) $bookingId,
                    'booking_reference' => trim((string) ($booking['reference'] ?? '')),
                    'user_id' => trim((string) ($booking['user_id'] ?? '')),
                    'payment_option' => trim((string) ($paymentPlan['selected_option'] ?? 'full_payment')),
                    'payment_option_label' => $checkoutTitle,
                ],
            ],
        ],
    ];
    $response = emarioh_paymongo_request('POST', 'checkout_sessions', $payload);
    $responseData = is_array($response['data'] ?? null) ? $response['data'] : [];
    $responseAttributes = is_array($responseData['attributes'] ?? null) ? $responseData['attributes'] : [];
    $checkoutSessionId = trim((string) ($responseData['id'] ?? ''));
    $checkoutUrl = trim((string) ($responseAttributes['checkout_url'] ?? ''));

    if ($checkoutSessionId === '' || $checkoutUrl === '') {
        throw new RuntimeException('PayMongo checkout session was created without a usable checkout URL.');
    }

    emarioh_mark_payment_invoice_checkout_ready(
        $db,
        $invoice,
        $checkoutSessionId,
        $checkoutUrl,
        trim((string) ($responseAttributes['reference_number'] ?? '')),
        trim((string) ($responseAttributes['status'] ?? 'active')),
        $amountValue
    );

    return [
        'checkout_session_id' => $checkoutSessionId,
        'checkout_url' => $checkoutUrl,
        'reference_number' => trim((string) ($responseAttributes['reference_number'] ?? '')),
        'status' => trim((string) ($responseAttributes['status'] ?? 'active')),
    ];
}

function emarioh_parse_paymongo_signature_header(string $headerValue): array
{
    $parsedHeader = [];

    foreach (explode(',', $headerValue) as $segment) {
        $parts = explode('=', trim($segment), 2);

        if (count($parts) !== 2) {
            continue;
        }

        $parsedHeader[strtolower(trim((string) $parts[0]))] = trim((string) $parts[1]);
    }

    return $parsedHeader;
}

function emarioh_verify_paymongo_signature(string $rawBody, string $headerValue, bool $isLiveMode): bool
{
    $config = emarioh_paymongo_config();
    $webhookSecret = trim((string) ($config['webhook_secret'] ?? ''));

    if ($webhookSecret === '') {
        return true;
    }

    $parsedHeader = emarioh_parse_paymongo_signature_header($headerValue);
    $timestamp = trim((string) ($parsedHeader['t'] ?? ''));
    $providedSignature = trim((string) ($isLiveMode ? ($parsedHeader['li'] ?? '') : ($parsedHeader['te'] ?? '')));

    if ($timestamp === '' || $providedSignature === '') {
        return false;
    }

    $expectedSignature = hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
    return hash_equals($expectedSignature, $providedSignature);
}

function emarioh_map_client_portal_booking_request(array $booking, ?array $package = null): array
{
    $bookingId = (int) ($booking['id'] ?? 0);
    $reference = trim((string) ($booking['reference'] ?? ''));
    $status = trim((string) ($booking['status'] ?? 'pending_review'));
    $packageLabel = trim((string) ($booking['package_label'] ?? ''));
    $eventType = trim((string) ($booking['event_type'] ?? 'Booking'));
    $packageSelectionValue = (string) ($booking['package_selection_value'] ?? '');
    $packageBaseValue = (string) ($package['package_code'] ?? '');

    if ($packageBaseValue === '' && $packageSelectionValue !== '') {
        $packageBaseValue = trim((string) explode('::', $packageSelectionValue, 2)[0]);
    }

    $packageDownPaymentAmount = emarioh_resolve_booking_down_payment_amount_label($booking, $package);
    $packageAllowsDownPayment = $packageDownPaymentAmount !== '';
    $descriptionBase = $packageLabel !== '' ? $packageLabel : ($eventType !== '' ? $eventType : 'Booking');
    $amountDue = emarioh_resolve_client_portal_amount_due($booking, $package);
    $bookingRequest = [
        'id' => $bookingId,
        'reference' => $reference,
        'status' => $status,
        'submittedAt' => (string) ($booking['submitted_at'] ?? ''),
        'eventType' => $eventType,
        'eventDate' => (string) ($booking['event_date'] ?? ''),
        'eventTime' => substr((string) ($booking['event_time'] ?? ''), 0, 5),
        'guestCount' => (string) (int) ($booking['guest_count'] ?? 0),
        'venueOption' => (string) ($booking['venue_option'] ?? 'own'),
        'venue' => (string) ($booking['venue_name'] ?? ''),
        'packageCategoryValue' => (string) ($booking['package_category_value'] ?? ''),
        'packageValue' => $packageSelectionValue,
        'packageBaseValue' => $packageBaseValue,
        'packageTierLabel' => (string) ($booking['package_tier_label'] ?? ''),
        'packageTierPrice' => (string) ($booking['package_tier_price'] ?? ''),
        'packageLabel' => $packageLabel,
        'primaryContact' => (string) ($booking['primary_contact'] ?? ''),
        'primaryMobile' => (string) ($booking['primary_mobile'] ?? ''),
        'alternateContact' => (string) ($booking['alternate_contact'] ?? ''),
        'notes' => (string) ($booking['event_notes'] ?? ''),
        'packageAllowsDownPayment' => $packageAllowsDownPayment,
        'packageDownPaymentAmount' => $packageDownPaymentAmount,
    ];

    if (!in_array($status, ['approved', 'completed'], true)) {
        return [
            'bookingRequest' => $bookingRequest,
            'billingDetails' => null,
        ];
    }

    $descriptionSuffix = $packageAllowsDownPayment ? 'Down Payment' : 'Payment';
    $billingDetails = [
        'invoiceNumber' => emarioh_client_invoice_reference($reference),
        'paymentMethod' => 'PayMongo QRPh',
        'amountDue' => $amountDue ?? '',
        'pendingBalance' => $amountDue ?? '',
        'description' => trim($descriptionBase . ' ' . $descriptionSuffix),
        'statusText' => 'Open',
        'statusPillClass' => 'pending',
        'invoiceHref' => '#',
    ];

    return [
        'bookingRequest' => $bookingRequest,
        'billingDetails' => $billingDetails,
    ];
}

function emarioh_select_client_portal_booking(array $bookings): ?array
{
    if ($bookings === []) {
        return null;
    }

    $statusPriorityGroups = [
        ['approved'],
        ['pending_review'],
        ['completed'],
        ['cancelled'],
        ['rejected'],
    ];

    foreach ($statusPriorityGroups as $statusGroup) {
        foreach ($bookings as $booking) {
            if (in_array((string) ($booking['status'] ?? ''), $statusGroup, true)) {
                return $booking;
            }
        }
    }

    return $bookings[0] ?? null;
}

function emarioh_fetch_latest_booking_status_log(PDO $db, int $bookingId): ?array
{
    if ($bookingId < 1) {
        return null;
    }

    $statement = $db->prepare('
        SELECT *
        FROM booking_status_logs
        WHERE booking_id = :booking_id
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ');
    $statement->execute([
        ':booking_id' => $bookingId,
    ]);

    $row = $statement->fetch();
    return is_array($row) ? $row : null;
}

function emarioh_booking_notification_time_value(array $booking, ?array $statusLog = null): string
{
    $status = (string) ($booking['status'] ?? 'pending_review');
    $logCreatedAt = trim((string) ($statusLog['created_at'] ?? ''));

    if ($logCreatedAt !== '') {
        return $logCreatedAt;
    }

    $candidate = match ($status) {
        'approved' => (string) ($booking['approved_at'] ?? $booking['reviewed_at'] ?? ''),
        'rejected' => (string) ($booking['rejected_at'] ?? $booking['reviewed_at'] ?? ''),
        'cancelled' => (string) ($booking['cancelled_at'] ?? ''),
        'completed' => (string) ($booking['completed_at'] ?? ''),
        default => (string) ($booking['submitted_at'] ?? ''),
    };

    $candidate = trim($candidate);

    if ($candidate !== '') {
        return $candidate;
    }

    return trim((string) ($booking['updated_at'] ?? $booking['created_at'] ?? ''));
}

function emarioh_build_client_booking_notification(array $booking, ?array $statusLog = null): array
{
    $status = (string) ($booking['status'] ?? 'pending_review');
    $notificationStatus = trim((string) ($statusLog['to_status'] ?? '')) ?: $status;
    $isPaymentNotification = in_array($notificationStatus, ['payment_received', 'manual_payment'], true);
    $reference = trim((string) ($booking['reference'] ?? ''));
    $eventLabel = trim((string) ($booking['package_label'] ?? ''));

    if ($eventLabel === '') {
        $eventLabel = trim((string) ($booking['event_type'] ?? 'booking'));
    }

    if ($eventLabel === '') {
        $eventLabel = 'booking';
    }

    $fallback = match ($status) {
        'approved' => [
            'title' => 'Booking approved',
            'message' => 'Your reservation for ' . $eventLabel . ' has been approved. Review Billing to settle the reservation payment.',
            'actionLabel' => 'Open Billing',
            'href' => 'client-billing.php',
            'icon' => 'bi-check-circle-fill',
        ],
        'completed' => [
            'title' => 'Booking completed',
            'message' => 'Your reservation for ' . $eventLabel . ' is marked completed. Thank you for choosing Emarioh Catering Services.',
            'actionLabel' => 'View Booking',
            'href' => 'client-my-bookings.php',
            'icon' => 'bi-check2-circle',
        ],
        'cancelled' => [
            'title' => 'Booking cancelled',
            'message' => 'Your reservation for ' . $eventLabel . ' has been cancelled. You can submit a new booking request anytime.',
            'actionLabel' => 'Book Again',
            'href' => 'client-bookings.php',
            'icon' => 'bi-x-circle-fill',
        ],
        'rejected' => [
            'title' => 'Booking request rejected',
            'message' => 'Your reservation request for ' . $eventLabel . ' was not approved. You can submit a new request with updated details.',
            'actionLabel' => 'Book Again',
            'href' => 'client-bookings.php',
            'icon' => 'bi-exclamation-triangle-fill',
        ],
        default => [
            'title' => 'Booking request received',
            'message' => 'Your reservation request for ' . $eventLabel . ' is pending review. We will update this account once availability is checked.',
            'actionLabel' => 'Track Booking',
            'href' => 'client-my-bookings.php',
            'icon' => 'bi-hourglass-split',
        ],
    };

    $title = trim((string) ($statusLog['title'] ?? ''));
    $message = trim((string) ($statusLog['summary'] ?? ''));
    $timeValue = emarioh_booking_notification_time_value($booking, $statusLog);

    return [
        'title' => $title !== '' ? $title : $fallback['title'],
        'message' => $message !== '' ? $message : $fallback['message'],
        'status' => $notificationStatus,
        'statusLabel' => emarioh_client_notification_status_label($notificationStatus),
        'statusClass' => emarioh_client_notification_status_class($notificationStatus),
        'reference' => $reference !== '' ? $reference : 'Reference pending',
        'time' => $timeValue,
        'timeLabel' => emarioh_format_log_datetime($timeValue),
        'actionLabel' => $isPaymentNotification ? 'Open Billing' : $fallback['actionLabel'],
        'href' => $isPaymentNotification ? 'client-billing.php' : $fallback['href'],
        'icon' => $isPaymentNotification
            ? ($notificationStatus === 'manual_payment' ? 'bi-cash-coin' : 'bi-credit-card-fill')
            : $fallback['icon'],
    ];
}

function emarioh_create_client_payment_notification(
    PDO $db,
    array $booking,
    array $invoice,
    array $paymentSummary = [],
    string $type = 'payment_received',
    ?int $actorUserId = null
): ?int {
    $bookingId = (int) ($booking['id'] ?? $invoice['booking_id'] ?? 0);
    $userId = (int) ($booking['user_id'] ?? $invoice['user_id'] ?? 0);

    if ($bookingId < 1 || $userId < 1) {
        return null;
    }

    $notificationType = $type === 'manual_payment' ? 'manual_payment' : 'payment_received';
    $invoiceId = (int) ($invoice['id'] ?? 0);
    $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
    $bookingReference = trim((string) ($booking['reference'] ?? ''));
    $targetReference = $bookingReference !== ''
        ? 'booking ' . $bookingReference
        : ($invoiceNumber !== '' ? 'invoice ' . $invoiceNumber : 'your booking');
    $amountValue = max(0, (float) ($paymentSummary['amount_paid'] ?? $paymentSummary['amount'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    $methodLabel = trim((string) ($paymentSummary['payment_method'] ?? 'Manual Payment'));
    $paymentReference = '';

    foreach ([
        $paymentSummary['reference_number'] ?? null,
        $paymentSummary['payment_id'] ?? null,
        $paymentSummary['checkout_reference'] ?? null,
        $paymentSummary['checkout_session_id'] ?? null,
        $invoice['gateway_payment_id'] ?? null,
    ] as $referenceCandidate) {
        $referenceCandidate = trim((string) $referenceCandidate);

        if ($referenceCandidate !== '') {
            $paymentReference = $referenceCandidate;
            break;
        }
    }

    $title = $notificationType === 'manual_payment'
        ? 'Manual payment recorded'
        : 'Online payment confirmed';

    if ($notificationType === 'manual_payment') {
        $message = $amountValue > 0.00001
            ? 'An admin recorded your payment of ' . emarioh_format_money_amount($amountValue)
                . ($methodLabel !== '' ? ' via ' . $methodLabel : '') . ' for ' . $targetReference . '.'
            : 'An admin recorded a manual payment for ' . $targetReference . '.';
    } else {
        $message = $amountValue > 0.00001
            ? 'Your online payment of ' . emarioh_format_money_amount($amountValue) . ' for ' . $targetReference . ' was confirmed.'
            : 'Your online payment for ' . $targetReference . ' was confirmed.';
    }

    $message .= $balanceDueValue > 0.00001
        ? ' Remaining balance: ' . emarioh_format_money_amount($balanceDueValue) . '.'
        : ' This invoice is now fully paid.';
    $message = substr($message, 0, 255);
    $notificationKey = $paymentReference !== ''
        ? 'client-payment-notification:' . hash('sha256', implode('|', [
            $notificationType,
            (string) $bookingId,
            (string) $invoiceId,
            $paymentReference,
        ]))
        : '';
    $lockName = $notificationKey !== ''
        ? 'em_client_pay_' . substr(hash('sha256', $notificationKey), 0, 40)
        : '';
    $lockAcquired = false;

    try {
        if ($notificationKey !== '') {
            $lockStatement = $db->prepare('SELECT GET_LOCK(:lock_name, 5)');
            $lockStatement->execute([
                ':lock_name' => $lockName,
            ]);

            if ((int) $lockStatement->fetchColumn() !== 1) {
                throw new RuntimeException('Timed out while waiting to create the client payment notification.');
            }

            $lockAcquired = true;
            $existingStatement = $db->prepare('
                SELECT id
                FROM booking_status_logs
                WHERE booking_id = :booking_id
                  AND notes = :notification_key
                ORDER BY id DESC
                LIMIT 1
            ');
            $existingStatement->execute([
                ':booking_id' => $bookingId,
                ':notification_key' => $notificationKey,
            ]);
            $existingId = (int) ($existingStatement->fetchColumn() ?: 0);

            if ($existingId > 0) {
                return $existingId;
            }
        }

        emarioh_log_booking_status(
            $db,
            $bookingId,
            $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
            trim((string) ($booking['status'] ?? '')) ?: null,
            $notificationType,
            $title,
            $message,
            $notificationKey !== '' ? $notificationKey : null
        );

        return (int) $db->lastInsertId();
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('client-notifications', 'Client payment notification could not be created.', [
            'error' => $throwable->getMessage(),
            'booking_id' => $bookingId,
            'invoice_id' => $invoiceId,
            'notification_type' => $notificationType,
        ]);

        return null;
    } finally {
        if ($lockAcquired) {
            try {
                $releaseStatement = $db->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $releaseStatement->execute([
                    ':lock_name' => $lockName,
                ]);
            } catch (Throwable $throwable) {
                emarioh_write_runtime_log('client-notifications', 'Client payment notification lock could not be released.', [
                    'error' => $throwable->getMessage(),
                    'lock_name' => $lockName,
                ]);
            }
        }
    }
}

function emarioh_ensure_client_notification_reads_table(PDO $db): bool
{
    static $isReady = false;

    if ($isReady) {
        return true;
    }

    try {
        try {
            $db->query('SELECT deleted_at FROM client_notification_reads LIMIT 1');
            $isReady = true;

            return true;
        } catch (Throwable $throwable) {
            if ($db->inTransaction()) {
                emarioh_write_runtime_log('client-notifications', 'Client notification read table check skipped during an active transaction.', [
                    'error' => $throwable->getMessage(),
                ]);

                return false;
            }
        }

        $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS client_notification_reads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    booking_status_log_id BIGINT UNSIGNED NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_client_notification_read (user_id, booking_status_log_id),
    KEY idx_client_notification_reads_user (user_id, read_at),
    CONSTRAINT fk_client_notification_reads_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_client_notification_reads_log
        FOREIGN KEY (booking_status_log_id) REFERENCES booking_status_logs(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        try {
            $db->query('SELECT deleted_at FROM client_notification_reads LIMIT 1');
        } catch (Throwable $missingDeletedAt) {
            $db->exec('ALTER TABLE client_notification_reads ADD COLUMN deleted_at DATETIME NULL AFTER read_at');
        }

        $isReady = true;

        return true;
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('client-notifications', 'Client notification read table is not available.', [
            'error' => $throwable->getMessage(),
        ]);

        return false;
    }
}

function emarioh_count_unread_client_notifications(PDO $db, int $userId): int
{
    if ($userId < 1 || !emarioh_ensure_client_notification_reads_table($db)) {
        return 0;
    }

    try {
        $statement = $db->prepare('
            SELECT COUNT(*)
            FROM booking_status_logs bsl
            INNER JOIN booking_requests br
                ON br.id = bsl.booking_id
            LEFT JOIN client_notification_reads cnr
                ON cnr.booking_status_log_id = bsl.id
               AND cnr.user_id = br.user_id
            WHERE br.user_id = :user_id
              AND (cnr.id IS NULL OR cnr.read_at IS NULL)
              AND cnr.deleted_at IS NULL
        ');
        $statement->execute([
            ':user_id' => $userId,
        ]);

        return (int) $statement->fetchColumn();
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('client-notifications', 'Unread client notification count failed.', [
            'error' => $throwable->getMessage(),
            'user_id' => $userId,
        ]);

        return 0;
    }
}

function emarioh_fetch_client_notifications(PDO $db, int $userId, int $limit = 80): array
{
    if ($userId < 1) {
        return [];
    }

    $limit = max(1, min(200, $limit));
    $hasReadTracking = emarioh_ensure_client_notification_reads_table($db);
    $readSelect = $hasReadTracking ? 'cnr.read_at AS notification_read_at' : 'NULL AS notification_read_at';
    $readJoin = $hasReadTracking ? '
        LEFT JOIN client_notification_reads cnr
            ON cnr.booking_status_log_id = bsl.id
           AND cnr.user_id = br.user_id' : '';

    $statement = $db->prepare('
        SELECT
            bsl.*,
            br.reference,
            br.event_type,
            br.event_date,
            br.event_time,
            br.package_label,
            br.status AS booking_status,
            ' . $readSelect . '
        FROM booking_status_logs bsl
        INNER JOIN booking_requests br
            ON br.id = bsl.booking_id
        ' . $readJoin . '
        WHERE br.user_id = :user_id
        ' . ($hasReadTracking ? 'AND cnr.deleted_at IS NULL' : '') . '
        ORDER BY bsl.created_at DESC, bsl.id DESC
        LIMIT ' . $limit
    );
    $statement->execute([
        ':user_id' => $userId,
    ]);

    $rows = $statement->fetchAll();

    if (!is_array($rows)) {
        return [];
    }

    $notifications = [];

    foreach ($rows as $row) {
        $status = trim((string) ($row['to_status'] ?? $row['booking_status'] ?? 'pending_review'));
        $eventLabel = trim((string) ($row['package_label'] ?? ''));

        if ($eventLabel === '') {
            $eventLabel = trim((string) ($row['event_type'] ?? 'booking'));
        }

        $rawTitle = trim((string) ($row['title'] ?? ''));
        $rawSummary = trim((string) ($row['summary'] ?? ''));
        $changedByUserId = (int) ($row['changed_by_user_id'] ?? 0);
        $eventDateStr = !empty($row['event_date']) ? emarioh_format_booking_date_label((string) $row['event_date']) : '';

        // Format title & message from the client's direct perspective (2nd-person "You / Your")
        if ($status === 'office_visit_reminder' || str_contains(strtolower($rawTitle), 'office visit reminder')) {
            $title = 'Office visit reminder';
            $message = $rawSummary !== '' ? $rawSummary : ('Reminder for your scheduled Emarioh office visit for ' . $eventLabel . '.');
        } elseif ($status === 'reservation_expired' || (str_contains(strtolower($rawTitle), 'expired') && ($status === 'cancelled' || $status === 'reservation_expired'))) {
            $title = 'Reservation expired (Unpaid)';
            $message = $rawSummary !== '' ? $rawSummary : ('Your unpaid reservation for ' . $eventLabel . ' expired after the down payment deadline so the date could be reopened.');
        } elseif ($status === 'coordination_rescheduled' || (str_contains(strtolower($rawTitle), 'office visit') && str_contains(strtolower($rawTitle), 'rescheduled'))) {
            $title = 'Office visit rescheduled';
            $message = $rawSummary !== '' ? $rawSummary : ('Emarioh Catering updated your final coordination office visit schedule for ' . $eventLabel . '.');
        } elseif ($status === 'coordination_scheduled' || str_contains(strtolower($rawTitle), 'final coordination') || str_contains(strtolower($rawTitle), 'office visit')) {
            $title = $changedByUserId === $userId ? 'Office visit scheduled' : 'Office visit scheduled by Emarioh';
            $message = $rawSummary !== '' ? $rawSummary : ('Your final coordination office visit for ' . $eventLabel . ' has been scheduled.');
        } elseif ($status === 'cancelled' || str_contains(strtolower($rawTitle), 'cancelled')) {
            $title = 'Booking cancelled';
            if ($changedByUserId === $userId || str_contains(strtolower($rawSummary), 'client cancelled') || str_contains(strtolower($rawTitle), 'by client')) {
                $message = 'You cancelled this booking request from the portal.';
            } else {
                $message = $rawSummary !== '' ? $rawSummary : ('Your reservation for ' . $eventLabel . ' was cancelled by Emarioh Catering.');
            }
        } elseif ($status === 'pending_review' || str_contains(strtolower($rawTitle), 'submitted') || str_contains(strtolower($rawTitle), 'received')) {
            $title = 'Booking request submitted';
            $message = $rawSummary !== '' ? $rawSummary : ('Your booking request for ' . $eventLabel . ($eventDateStr !== '' ? ' for ' . $eventDateStr : '') . ' was submitted and is pending review.');
        } elseif ($status === 'completed' || str_contains(strtolower($rawTitle), 'completed')) {
            $title = 'Event completed';
            $message = 'Your event (' . $eventLabel . ') was successfully conducted. Thank you for celebrating with Emarioh Catering Services!';
        } elseif ($status === 'approved' || str_contains(strtolower($rawTitle), 'approved')) {
            $title = 'Booking approved!';
            $message = $rawSummary !== '' ? $rawSummary : ('Your reservation for ' . $eventLabel . ' has been approved. You may now review your invoice in Billing to settle your reservation payment.');
        } elseif ($status === 'rejected' || str_contains(strtolower($rawTitle), 'rejected')) {
            $title = 'Booking request declined';
            $message = 'Your reservation request for ' . $eventLabel . ' was not approved. You can submit a new request with updated details.';
        } elseif ($status === 'manual_payment' || str_contains(strtolower($rawTitle), 'manual payment')) {
            $title = 'Manual payment recorded';
            $message = $rawSummary !== '' ? $rawSummary : ('An admin recorded your payment for ' . $eventLabel . '. Review Billing for your updated invoice and receipt.');
        } elseif ($status === 'addons_updated' || str_contains(strtolower($rawTitle), 'add-on')) {
            $title = $rawTitle !== '' ? $rawTitle : 'Booking add-ons updated';
            $message = $rawSummary !== '' ? $rawSummary : ('Your add-ons for ' . $eventLabel . ' were updated. Review Billing for your updated balance.');
        } elseif ($status === 'payment_received' || str_contains(strtolower($rawTitle), 'online payment') || str_contains(strtolower($rawTitle), 'payment received')) {
            $title = 'Online payment confirmed';
            $message = $rawSummary !== '' ? $rawSummary : ('Your online payment was confirmed. Review Billing for your updated invoice and receipt.');
        } else {
            $title = $rawTitle !== '' ? $rawTitle : 'Booking update';
            $message = $rawSummary !== '' ? $rawSummary : ('Your reservation for ' . $eventLabel . ' was updated.');
        }

        $notifications[] = [
            'id' => (int) ($row['id'] ?? 0),
            'bookingId' => (int) ($row['booking_id'] ?? 0),
            'title' => $title,
            'message' => $message,
            'reference' => trim((string) ($row['reference'] ?? 'Reference pending')) ?: 'Reference pending',
            'eventLabel' => $eventLabel !== '' ? $eventLabel : 'Booking',
            'status' => $status,
            'readStatus' => trim((string) ($row['notification_read_at'] ?? '')) === '' ? 'unread' : 'read',
            'readAt' => trim((string) ($row['notification_read_at'] ?? '')),
            'statusLabel' => emarioh_client_notification_status_label($status),
            'statusClass' => emarioh_client_notification_status_class($status),
            'time' => trim((string) ($row['created_at'] ?? '')),
            'timeLabel' => emarioh_format_log_datetime((string) ($row['created_at'] ?? '')),
            'href' => in_array($status, ['approved', 'completed', 'payment_received', 'manual_payment', 'addons_updated'], true) ? 'client-billing.php' : 'client-my-bookings.php',
            'icon' => match ($status) {
                'payment_received' => 'bi-credit-card-fill',
                'manual_payment' => 'bi-cash-coin',
                'addons_updated' => 'bi-bag-plus-fill',
                'coordination_scheduled', 'coordination_rescheduled', 'office_visit_reminder' => 'bi-building-check',
                'reservation_expired' => 'bi-hourglass-bottom',
                'approved', 'completed' => 'bi-check-circle-fill',
                'rejected' => 'bi-exclamation-triangle-fill',
                'cancelled' => 'bi-x-circle-fill',
                default => 'bi-bell-fill',
            },
        ];
    }

    return $notifications;
}

function emarioh_mark_all_client_notifications_read(PDO $db, int $userId): int
{
    if ($userId < 1 || !emarioh_ensure_client_notification_reads_table($db)) {
        return 0;
    }

    $statement = $db->prepare('
        INSERT INTO client_notification_reads (user_id, booking_status_log_id, read_at)
        SELECT br.user_id, bsl.id, CURRENT_TIMESTAMP
        FROM booking_status_logs bsl
        INNER JOIN booking_requests br
            ON br.id = bsl.booking_id
        LEFT JOIN client_notification_reads cnr
            ON cnr.booking_status_log_id = bsl.id
           AND cnr.user_id = br.user_id
        WHERE br.user_id = :user_id
          AND cnr.deleted_at IS NULL
          AND cnr.read_at IS NULL
        ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)
    ');
    $statement->execute([':user_id' => $userId]);

    return $statement->rowCount();
}

function emarioh_mark_client_notification_read(PDO $db, int $userId, int $notificationId): ?array
{
    if ($userId < 1 || $notificationId < 1) {
        return null;
    }

    $statement = $db->prepare('
        SELECT bsl.id
        FROM booking_status_logs bsl
        INNER JOIN booking_requests br
            ON br.id = bsl.booking_id
        WHERE bsl.id = :notification_id
          AND br.user_id = :user_id
        LIMIT 1
    ');
    $statement->execute([
        ':notification_id' => $notificationId,
        ':user_id' => $userId,
    ]);

    if (!$statement->fetchColumn()) {
        return null;
    }

    if (!emarioh_ensure_client_notification_reads_table($db)) {
        return null;
    }

    $db->prepare('
        INSERT INTO client_notification_reads (user_id, booking_status_log_id, read_at)
        VALUES (:user_id, :notification_id, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE read_at = VALUES(read_at), deleted_at = NULL
    ')->execute([
        ':user_id' => $userId,
        ':notification_id' => $notificationId,
    ]);

    foreach (emarioh_fetch_client_notifications($db, $userId, 200) as $notification) {
        if ((int) ($notification['id'] ?? 0) === $notificationId) {
            return $notification;
        }
    }

    return null;
}

function emarioh_delete_client_notification(PDO $db, int $userId, int $notificationId): bool
{
    if ($userId < 1 || $notificationId < 1 || !emarioh_ensure_client_notification_reads_table($db)) {
        return false;
    }

    $statement = $db->prepare('
        INSERT INTO client_notification_reads (user_id, booking_status_log_id, read_at, deleted_at)
        SELECT :user_id, bsl.id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        FROM booking_status_logs bsl
        INNER JOIN booking_requests br ON br.id = bsl.booking_id
        WHERE bsl.id = :notification_id
          AND br.user_id = :user_id_check
        ON DUPLICATE KEY UPDATE deleted_at = CURRENT_TIMESTAMP
    ');
    $statement->execute([
        ':user_id' => $userId,
        ':notification_id' => $notificationId,
        ':user_id_check' => $userId,
    ]);

    return $statement->rowCount() > 0;
}

function emarioh_ensure_admin_notifications_table(PDO $db): bool
{
    static $isReady = false;

    if ($isReady) {
        return true;
    }

    try {
        try {
            $db->query('SELECT 1 FROM admin_notifications LIMIT 1');
            $isReady = true;
            return true;
        } catch (Throwable $tableMissing) {
            if ($db->inTransaction()) {
                emarioh_write_runtime_log('admin-notifications', 'Admin notifications table check skipped during an active transaction.', [
                    'error' => $tableMissing->getMessage(),
                ]);

                return false;
            }
        }

        $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS admin_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    notification_type VARCHAR(100) NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NULL,
    link_href VARCHAR(190) NULL,
    related_booking_id BIGINT UNSIGNED NULL,
    related_reference VARCHAR(80) NULL,
    status ENUM('unread', 'read', 'archived') NOT NULL DEFAULT 'unread',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_admin_notifications_status (status, created_at),
    KEY idx_admin_notifications_booking (related_booking_id),
    KEY idx_admin_notifications_reference (notification_type, related_reference),
    CONSTRAINT fk_admin_notifications_booking
        FOREIGN KEY (related_booking_id) REFERENCES booking_requests(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $isReady = true;
        return true;
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('admin-notifications', 'Admin notifications table is not available.', [
            'error' => $throwable->getMessage(),
        ]);

        return false;
    }
}

function emarioh_create_admin_notification(PDO $db, array $notification): ?int
{
    if (!emarioh_ensure_admin_notifications_table($db)) {
        return null;
    }

    $title = trim((string) ($notification['title'] ?? ''));
    $type = trim((string) ($notification['type'] ?? $notification['notification_type'] ?? 'system'));
    $normalizedType = $type !== '' ? $type : 'system';
    $message = substr(trim((string) ($notification['message'] ?? '')), 0, 500);
    $linkHref = substr(trim((string) ($notification['href'] ?? $notification['link_href'] ?? '')), 0, 190);
    $reference = substr(trim((string) ($notification['reference'] ?? $notification['related_reference'] ?? '')), 0, 80);
    $relatedBookingId = (int) ($notification['booking_id'] ?? $notification['related_booking_id'] ?? 0);

    if ($title === '') {
        return null;
    }

    try {
        if ($reference !== '') {
            $existingStatement = $db->prepare('
                SELECT id
                FROM admin_notifications
                WHERE notification_type = :notification_type
                  AND related_reference = :related_reference
                  AND status <> \'archived\'
                ORDER BY id DESC
                LIMIT 1
            ');
            $existingStatement->execute([
                ':notification_type' => $normalizedType,
                ':related_reference' => $reference,
            ]);

            $existingId = (int) ($existingStatement->fetchColumn() ?: 0);

            if ($existingId > 0) {
                return $existingId;
            }
        }

        $db->prepare('
            INSERT INTO admin_notifications (
                notification_type,
                title,
                message,
                link_href,
                related_booking_id,
                related_reference,
                status
            ) VALUES (
                :notification_type,
                :title,
                :message,
                :link_href,
                :related_booking_id,
                :related_reference,
                :status
            )
        ')->execute([
            ':notification_type' => $normalizedType,
            ':title' => $title,
            ':message' => emarioh_trim_or_null($message),
            ':link_href' => emarioh_trim_or_null($linkHref),
            ':related_booking_id' => $relatedBookingId > 0
                ? $relatedBookingId
                : null,
            ':related_reference' => emarioh_trim_or_null($reference),
            ':status' => 'unread',
        ]);

        return (int) $db->lastInsertId();
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('admin-notifications', 'Admin notification could not be created.', [
            'error' => $throwable->getMessage(),
            'title' => $title,
        ]);

        return null;
    }
}

function emarioh_create_admin_payment_notification(
    PDO $db,
    array $booking,
    array $invoice,
    array $paymentSummary = [],
    string $type = 'payment_received'
): ?int {
    $bookingId = (int) ($booking['id'] ?? $invoice['booking_id'] ?? 0);
    $clientName = trim((string) ($booking['primary_contact'] ?? 'Client')) ?: 'Client';
    $bookingReference = trim((string) ($booking['reference'] ?? ''));
    $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
    $targetReference = $bookingReference !== '' ? $bookingReference : ($invoiceNumber !== '' ? $invoiceNumber : 'this booking');
    $amountValue = max(0, (float) ($paymentSummary['amount_paid'] ?? $paymentSummary['amount'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    $amountDueValue = max(0, (float) ($invoice['amount_due'] ?? 0));
    $invoiceAmountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $paymentReference = trim((string) (
        $paymentSummary['reference_number']
        ?? $paymentSummary['payment_id']
        ?? $paymentSummary['checkout_reference']
        ?? $invoice['gateway_payment_id']
        ?? ''
    ));

    if ($balanceDueValue <= 0.00001 && $amountDueValue > 0.00001) {
        $balanceDueValue = max(0, $amountDueValue - $invoiceAmountPaidValue);
    }

    if ($paymentReference === '') {
        $paymentReference = $invoiceNumber !== '' ? $invoiceNumber : $targetReference;
    } elseif ($invoiceNumber !== '') {
        $paymentReference = $invoiceNumber . ' | ' . $paymentReference;
    }

    $title = $type === 'manual_payment' ? 'Manual payment recorded' : 'Payment received';
    $message = $amountValue > 0.00001
        ? $clientName . ' paid ' . emarioh_format_money_amount($amountValue) . ' for ' . $targetReference . '.'
        : 'A payment was posted for ' . $targetReference . '.';

    $message .= $balanceDueValue > 0.00001
        ? ' Remaining balance: ' . emarioh_format_money_amount($balanceDueValue) . '.'
        : ' Invoice is fully paid.';

    return emarioh_create_admin_notification($db, [
        'type' => $type === 'manual_payment' ? 'manual_payment' : 'payment_received',
        'title' => $title,
        'message' => $message,
        'href' => 'admin-payments.php' . ($invoiceNumber !== '' ? '#' . rawurlencode($invoiceNumber) : ''),
        'booking_id' => $bookingId,
        'reference' => $paymentReference,
    ]);
}

function emarioh_create_admin_booking_notification(PDO $db, array $booking): ?int
{
    $bookingId = (int) ($booking['id'] ?? 0);
    $reference = trim((string) ($booking['reference'] ?? ''));
    $clientName = trim((string) ($booking['primary_contact'] ?? 'Client'));
    $eventType = trim((string) ($booking['event_type'] ?? 'event'));
    $schedule = emarioh_booking_sms_schedule_label($booking);
    $coordLabel = emarioh_format_coordination_label(
        (string) ($booking['coordination_date'] ?? ''),
        (string) ($booking['coordination_time'] ?? '')
    );
    $href = 'admin-bookings.php' . ($reference !== '' ? '#' . rawurlencode($reference) : '');
    $message = $clientName . ' submitted a ' . $eventType . ' booking (' . $reference . ') for ' . $schedule . '.';
    if ($coordLabel !== '') {
        $message .= ' Office visit: ' . $coordLabel . '.';
    }

    return emarioh_create_admin_notification($db, [
        'type' => 'new_booking',
        'title' => 'New booking request',
        'message' => $message,
        'href' => $href,
        'booking_id' => $bookingId,
        'reference' => $reference,
    ]);
}

function emarioh_create_admin_client_cancelled_notification(PDO $db, array $booking, string $clientName): ?int
{
    $bookingId = (int) ($booking['id'] ?? 0);
    $reference = trim((string) ($booking['reference'] ?? ''));
    $eventType = trim((string) ($booking['event_type'] ?? 'event'));
    $schedule = emarioh_booking_sms_schedule_label($booking);
    $href = 'admin-bookings.php' . ($reference !== '' ? '#' . rawurlencode($reference) : '');

    return emarioh_create_admin_notification($db, [
        'type' => 'booking_cancelled',
        'title' => 'Booking cancelled by client',
        'message' => ($clientName !== '' ? $clientName : 'Client') . ' cancelled ' . $eventType . ' booking (' . $reference . ') scheduled for ' . $schedule . '.',
        'href' => $href,
        'booking_id' => $bookingId,
        'reference' => $reference,
    ]);
}

function emarioh_create_admin_overdue_payment_notification(PDO $db, array $booking, array $invoice): ?int
{
    $invoiceStatus = strtolower(trim((string) ($invoice['status'] ?? 'pending')));

    if (in_array($invoiceStatus, ['approved', 'cancelled'], true)) {
        return null;
    }

    $invoiceNumber = trim((string) ($invoice['invoice_number'] ?? ''));
    $bookingReference = trim((string) ($booking['reference'] ?? ''));
    $clientName = trim((string) ($booking['primary_contact'] ?? 'Client')) ?: 'Client';
    $amountDueValue = max(0, (float) ($invoice['amount_due'] ?? 0));
    $amountPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $balanceDueValue = max(0, (float) ($invoice['balance_due'] ?? 0));
    $dueDateValue = trim((string) ($invoice['due_date'] ?? ''));
    $eventDateValue = trim((string) ($booking['event_date'] ?? ''));
    $today = new DateTimeImmutable('today');
    $isOverdue = false;
    $isExpiredWithoutPayment = false;
    $dueDateLabel = '';
    $eventDateLabel = '';

    if ($balanceDueValue <= 0.00001 && $amountDueValue > 0.00001) {
        $balanceDueValue = max(0, $amountDueValue - $amountPaidValue);
    }

    if ($balanceDueValue <= 0.00001) {
        return null;
    }

    if ($dueDateValue !== '') {
        try {
            $dueDate = new DateTimeImmutable($dueDateValue);
            $isOverdue = $dueDate < $today;
            $dueDateLabel = $dueDate->format('F j, Y');
        } catch (Throwable $throwable) {
            $isOverdue = false;
        }
    }

    if ($eventDateValue !== '' && $amountPaidValue <= 0.00001) {
        try {
            $eventDate = new DateTimeImmutable($eventDateValue);
            $isExpiredWithoutPayment = $eventDate < $today;
            $eventDateLabel = $eventDate->format('F j, Y');
        } catch (Throwable $throwable) {
            $isExpiredWithoutPayment = false;
        }
    }

    if (!$isOverdue && !$isExpiredWithoutPayment) {
        return null;
    }

    $targetReference = $bookingReference !== '' ? $bookingReference : ($invoiceNumber !== '' ? $invoiceNumber : 'this booking');
    $message = $clientName . ' has an overdue balance of ' . emarioh_format_money_amount($balanceDueValue) . ' for ' . $targetReference . '.';

    if ($dueDateLabel !== '') {
        $message .= ' Due date: ' . $dueDateLabel . '.';
    } elseif ($eventDateLabel !== '') {
        $message .= ' Event date: ' . $eventDateLabel . '.';
    }

    return emarioh_create_admin_notification($db, [
        'type' => 'overdue_payment',
        'title' => 'Payment overdue',
        'message' => $message,
        'href' => 'admin-payments.php' . ($invoiceNumber !== '' ? '#' . rawurlencode($invoiceNumber) : ''),
        'booking_id' => (int) ($booking['id'] ?? $invoice['booking_id'] ?? 0),
        'reference' => $invoiceNumber !== '' ? $invoiceNumber : $targetReference,
    ]);
}

function emarioh_count_unread_admin_notifications(PDO $db): int
{
    if (!emarioh_ensure_admin_notifications_table($db)) {
        return 0;
    }

    try {
        return (int) $db->query("SELECT COUNT(*) FROM admin_notifications WHERE status = 'unread'")->fetchColumn();
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('admin-notifications', 'Unread admin notification count failed.', [
            'error' => $throwable->getMessage(),
        ]);

        return 0;
    }
}

function emarioh_admin_notification_icon(string $type): string
{
    return match ($type) {
        'new_booking' => 'bi-calendar2-plus',
        'coordination_scheduled', 'office_visit_reminder' => 'bi-building-check',
        'reservation_expired' => 'bi-hourglass-bottom',
        'payment', 'payment_received', 'manual_payment' => 'bi-wallet2',
        'inquiry' => 'bi-envelope-paper',
        'overdue_payment' => 'bi-exclamation-triangle',
        'booking_cancelled' => 'bi-x-circle',
        default => 'bi-bell',
    };
}

function emarioh_fetch_admin_notifications(PDO $db, int $limit = 80): array
{
    if (!emarioh_ensure_admin_notifications_table($db)) {
        return [];
    }

    $limit = max(1, min(200, $limit));

    try {
        $statement = $db->query('
            SELECT
                an.*,
                br.reference AS booking_reference,
                br.event_type,
                br.event_date,
                br.event_time,
                br.primary_contact
            FROM admin_notifications an
            LEFT JOIN booking_requests br
                ON br.id = an.related_booking_id
            WHERE an.status <> \'archived\'
            ORDER BY an.created_at DESC, an.id DESC
            LIMIT ' . $limit
        );
    } catch (Throwable $throwable) {
        emarioh_write_runtime_log('admin-notifications', 'Admin notifications could not be fetched.', [
            'error' => $throwable->getMessage(),
        ]);

        return [];
    }

    $notifications = [];

    foreach ($statement->fetchAll() as $row) {
        $type = trim((string) ($row['notification_type'] ?? 'system')) ?: 'system';
        $status = trim((string) ($row['status'] ?? 'unread')) === 'read' ? 'read' : 'unread';
        $reference = trim((string) ($row['related_reference'] ?? $row['booking_reference'] ?? ''));
        $href = trim((string) ($row['link_href'] ?? ''));

        if ($href === '' && $reference !== '') {
            $href = 'admin-bookings.php#' . rawurlencode($reference);
        }

        $notifications[] = [
            'id' => (int) ($row['id'] ?? 0),
            'type' => $type,
            'title' => trim((string) ($row['title'] ?? 'Notification')) ?: 'Notification',
            'message' => trim((string) ($row['message'] ?? '')),
            'href' => $href !== '' ? $href : 'admin-notifications.php',
            'reference' => $reference !== '' ? $reference : 'No reference',
            'status' => $status,
            'readStatus' => $status,
            'readAt' => trim((string) ($row['read_at'] ?? '')),
            'time' => trim((string) ($row['created_at'] ?? '')),
            'timeLabel' => emarioh_format_log_datetime((string) ($row['created_at'] ?? '')),
            'icon' => emarioh_admin_notification_icon($type),
        ];
    }

    return $notifications;
}

function emarioh_mark_admin_notification_read(PDO $db, int $notificationId): ?array
{
    if ($notificationId < 1 || !emarioh_ensure_admin_notifications_table($db)) {
        return null;
    }

    $statement = $db->prepare('
        UPDATE admin_notifications
        SET status = \'read\',
            read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
        WHERE id = :id
          AND status <> \'archived\'
    ');
    $statement->execute([
        ':id' => $notificationId,
    ]);

    foreach (emarioh_fetch_admin_notifications($db, 200) as $notification) {
        if ((int) ($notification['id'] ?? 0) === $notificationId) {
            return $notification;
        }
    }

    return null;
}

function emarioh_mark_all_admin_notifications_read(PDO $db): int
{
    if (!emarioh_ensure_admin_notifications_table($db)) {
        return 0;
    }

    $statement = $db->prepare("
        UPDATE admin_notifications
        SET status = 'read',
            read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
        WHERE status = 'unread'
    ");
    $statement->execute();

    return $statement->rowCount();
}

function emarioh_delete_admin_notification(PDO $db, int $notificationId): bool
{
    if ($notificationId < 1 || !emarioh_ensure_admin_notifications_table($db)) {
        return false;
    }

    $statement = $db->prepare('
        UPDATE admin_notifications
        SET status = \'archived\'
        WHERE id = :id
          AND status <> \'archived\'
    ');
    $statement->execute([':id' => $notificationId]);

    return $statement->rowCount() > 0;
}

function emarioh_fetch_client_portal_state(PDO $db, int $userId, ?string $clientName = null): array
{
    $portalState = [
        'clientName' => trim((string) $clientName),
        'bookingRequest' => null,
        'billingDetails' => null,
        'bookingNotification' => null,
    ];

    if ($userId < 1) {
        return $portalState;
    }

    $bookings = emarioh_fetch_booking_requests($db, [
        'user_id' => $userId,
        'order_by' => 'submitted_desc',
    ]);
    $selectedBooking = emarioh_select_client_portal_booking($bookings);

    if ($selectedBooking === null) {
        return $portalState;
    }

    $package = emarioh_find_service_package_for_booking($db, $selectedBooking);
    $mappedState = emarioh_map_client_portal_booking_request($selectedBooking, $package);

    $portalState['bookingRequest'] = $mappedState['bookingRequest'] ?? null;
    $portalState['billingDetails'] = emarioh_build_client_portal_billing_details($db, $selectedBooking, $package);
    $portalState['bookingNotification'] = emarioh_build_client_booking_notification(
        $selectedBooking,
        emarioh_fetch_latest_booking_status_log($db, (int) ($selectedBooking['id'] ?? 0))
    );

    if ($portalState['clientName'] === '') {
        $portalState['clientName'] = trim((string) ($selectedBooking['primary_contact'] ?? ''));
    }

    return $portalState;
}

function emarioh_sync_past_completed_bookings(PDO $db): void
{
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    try {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $statement = $db->prepare("
            SELECT id, reference, primary_contact, event_type, event_date, user_id
            FROM booking_requests
            WHERE status = 'approved'
              AND event_date < :today
        ");
        $statement->execute([':today' => $today]);
        $pastBookings = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($pastBookings !== []) {
            $updateStatement = $db->prepare("
                UPDATE booking_requests
                SET status = 'completed',
                    completed_at = COALESCE(completed_at, NOW())
                WHERE status = 'approved'
                  AND event_date < :today
            ");
            $updateStatement->execute([':today' => $today]);

            foreach ($pastBookings as $booking) {
                emarioh_log_booking_status(
                    $db,
                    (int) $booking['id'],
                    null,
                    'approved',
                    'completed',
                    'Event completed',
                    'Event schedule concluded and was automatically marked as completed.',
                    'Auto-completed by system schedule sync'
                );
            }
        }
    } catch (Throwable $throwable) {
        // Safe fallback
    }
}

function emarioh_sync_due_final_event_reminders(PDO $db): void
{
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    try {
        $smsConfig = emarioh_config()['sms'] ?? [];
        if (
            !emarioh_booking_sms_notifications_are_enabled()
            || !emarioh_sms_provider_is_ready(is_array($smsConfig) ? $smsConfig : [])
        ) {
            return;
        }

        $template = emarioh_find_sms_template_by_key($db, 'final_event_reminder');
        if ($template === null || (array_key_exists('is_active', $template) && !(bool) ($template['is_active'] ?? false))) {
            return;
        }

        $templateId = (int) ($template['id'] ?? 0);
        $todayDate = new DateTimeImmutable('today');
        $today = $todayDate->format('Y-m-d');
        $tomorrow = $todayDate->modify('+1 day')->format('Y-m-d');

        $statement = $db->prepare("
            SELECT br.*
            FROM booking_requests br
            WHERE br.status = 'approved'
              AND br.event_date BETWEEN :today AND :tomorrow
              AND NOT EXISTS (
                  SELECT 1
                  FROM sms_queue sq
                  WHERE sq.booking_id = br.id
                    AND sq.status IN ('sent', 'queued')
                    AND (
                        (:template_id > 0 AND sq.template_id = :template_id_match)
                        OR LOWER(TRIM(COALESCE(sq.trigger_label, ''))) = 'final event reminder'
                    )
              )
            ORDER BY br.event_date ASC, br.id ASC
            LIMIT 5
        ");
        $statement->execute([
            ':today' => $today,
            ':tomorrow' => $tomorrow,
            ':template_id' => $templateId,
            ':template_id_match' => $templateId,
        ]);
        $dueBookings = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($dueBookings as $booking) {
            try {
                emarioh_send_booking_sms_template(
                    $db,
                    $booking,
                    'final_event_reminder',
                    [
                        'trigger_label' => 'Final event reminder',
                        'source_label' => 'Auto Event Reminder',
                    ]
                );
            } catch (Throwable $innerThrowable) {
                // Keep page loading cleanly even if the SMS gateway is unavailable.
            }
        }
    } catch (Throwable $throwable) {
        // Safe fallback
    }
}

function emarioh_fetch_final_reminder_sent_map(PDO $db, array $bookingIds): array
{
    $cleanIds = array_values(array_unique(array_filter(
        array_map(static fn ($id): int => (int) $id, $bookingIds),
        static fn (int $id): bool => $id > 0
    )));

    if ($cleanIds === []) {
        return [];
    }

    try {
        $template = emarioh_find_sms_template_by_key($db, 'final_event_reminder');
        $templateId = (int) ($template['id'] ?? 0);
        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $params = array_merge($cleanIds, [$templateId, $templateId]);

        $statement = $db->prepare("
            SELECT booking_id, MAX(COALESCE(sent_at, created_at)) AS sent_at
            FROM sms_queue
            WHERE booking_id IN ($placeholders)
              AND status IN ('sent', 'queued')
              AND (
                  (? > 0 AND template_id = ?)
                  OR LOWER(TRIM(COALESCE(trigger_label, ''))) = 'final event reminder'
              )
            GROUP BY booking_id
        ");
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $bid = (int) ($row['booking_id'] ?? 0);
            if ($bid > 0) {
                $map[$bid] = (string) ($row['sent_at'] ?? '');
            }
        }
        return $map;
    } catch (Throwable $throwable) {
        return [];
    }
}

function emarioh_ensure_booking_coordination_columns(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    if ($db->inTransaction()) {
        return;
    }

    $checked = true;

    try {
        $cols = $db->query('SHOW COLUMNS FROM booking_requests')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('coordination_date', $cols, true)) {
            $db->exec('ALTER TABLE booking_requests ADD COLUMN coordination_date DATE NULL AFTER event_time');
        }
        if (!in_array('coordination_time', $cols, true)) {
            $db->exec('ALTER TABLE booking_requests ADD COLUMN coordination_time TIME NULL AFTER coordination_date');
        }
        if (!in_array('reservation_expires_at', $cols, true)) {
            $db->exec('ALTER TABLE booking_requests ADD COLUMN reservation_expires_at DATETIME NULL AFTER coordination_time');
        }
    } catch (Throwable $throwable) {
        // Safe fallback if ALTER is unavailable.
    }
}

function emarioh_coordination_min_cutoff_days_before_event(): int
{
    // Office visits must happen at least 3 days before the event date (never 1-2 days before).
    return 3;
}

function emarioh_coordination_max_visits_per_day(): int
{
    return 3;
}

function emarioh_coordination_hold_grace_days(): int
{
    return 3;
}

function emarioh_coordination_time_slots(): array
{
    return [
        ['value' => '09:00', 'label' => '9:00 AM'],
        ['value' => '10:00', 'label' => '10:00 AM'],
        ['value' => '11:00', 'label' => '11:00 AM'],
        ['value' => '13:00', 'label' => '1:00 PM'],
        ['value' => '14:00', 'label' => '2:00 PM'],
        ['value' => '15:00', 'label' => '3:00 PM'],
        ['value' => '16:00', 'label' => '4:00 PM'],
        ['value' => '17:00', 'label' => '5:00 PM'],
    ];
}

function emarioh_compute_available_coordination_dates(
    PDO $db,
    string $eventDateIso,
    ?int $excludeBookingId = null,
    ?string $anchorStartIso = null,
    ?string $capMaxIso = null,
    int $targetOptionCount = 5
): array {
    emarioh_ensure_booking_coordination_columns($db);
    emarioh_sync_expired_unpaid_bookings($db);

    $cutoffDays = emarioh_coordination_min_cutoff_days_before_event();
    $maxVisitsPerDay = emarioh_coordination_max_visits_per_day();
    $targetOptionCount = max(1, min(14, $targetOptionCount));

    $eventDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', trim($eventDateIso));
    if (!$eventDateObj instanceof DateTimeImmutable || $eventDateObj->format('Y-m-d') !== trim($eventDateIso)) {
        return [
            'dates' => [],
            'hard_max_iso' => '',
            'hard_max_label' => '',
            'effective_max_iso' => '',
            'effective_max_label' => '',
            'cutoff_days' => $cutoffDays,
            'max_visits_per_day' => $maxVisitsPerDay,
            'skipped_busy_count' => 0,
            'time_slots' => emarioh_coordination_time_slots(),
        ];
    }

    $today = new DateTimeImmutable('today');
    $hardMaxDate = $eventDateObj->modify('-' . $cutoffDays . ' days');
    $effectiveMaxDate = $hardMaxDate;

    if ($capMaxIso !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($capMaxIso)) === 1) {
        $capDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', trim($capMaxIso));
        if ($capDateObj instanceof DateTimeImmutable && $capDateObj < $effectiveMaxDate) {
            $effectiveMaxDate = $capDateObj;
        }
    }

    $startDate = $today->modify('+1 day');
    if ($anchorStartIso !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($anchorStartIso)) === 1) {
        $anchorObj = DateTimeImmutable::createFromFormat('!Y-m-d', trim($anchorStartIso));
        if ($anchorObj instanceof DateTimeImmutable) {
            $startDate = $anchorObj >= $today ? $anchorObj : $today;
        }
    }

    if ($startDate > $effectiveMaxDate && $today <= $effectiveMaxDate) {
        $startDate = $today;
    }

    if ($startDate > $effectiveMaxDate) {
        return [
            'dates' => [],
            'hard_max_iso' => $hardMaxDate->format('Y-m-d'),
            'hard_max_label' => $hardMaxDate->format('M j, Y'),
            'effective_max_iso' => $effectiveMaxDate->format('Y-m-d'),
            'effective_max_label' => $effectiveMaxDate->format('M j, Y'),
            'cutoff_days' => $cutoffDays,
            'max_visits_per_day' => $maxVisitsPerDay,
            'skipped_busy_count' => 0,
            'time_slots' => emarioh_coordination_time_slots(),
        ];
    }

    $rangeStartIso = $startDate->format('Y-m-d');
    $rangeEndIso = $effectiveMaxDate->format('Y-m-d');
    $excludeId = $excludeBookingId !== null && $excludeBookingId > 0 ? $excludeBookingId : 0;

    // Dates where Emarioh already has a confirmed catering event
    $busyEventSql = "
        SELECT DISTINCT DATE_FORMAT(event_date, '%Y-%m-%d') AS d
        FROM booking_requests
        WHERE status IN ('approved', 'completed')
          AND event_date BETWEEN :start_date AND :end_date
    ";
    $busyParams = [':start_date' => $rangeStartIso, ':end_date' => $rangeEndIso];
    if ($excludeId > 0) {
        $busyEventSql .= ' AND id <> :exclude_id';
        $busyParams[':exclude_id'] = $excludeId;
    }
    $busyStmt = $db->prepare($busyEventSql);
    $busyStmt->execute($busyParams);
    $busyEventDates = array_fill_keys(
        array_filter(array_map('strval', $busyStmt->fetchAll(PDO::FETCH_COLUMN) ?: [])),
        true
    );

    // Existing scheduled office visits per day
    $visitCountSql = "
        SELECT DATE_FORMAT(coordination_date, '%Y-%m-%d') AS d, COUNT(*) AS cnt
        FROM booking_requests
        WHERE status IN ('pending_review', 'approved')
          AND coordination_date BETWEEN :start_date AND :end_date
    ";
    $visitParams = [':start_date' => $rangeStartIso, ':end_date' => $rangeEndIso];
    if ($excludeId > 0) {
        $visitCountSql .= ' AND id <> :exclude_id';
        $visitParams[':exclude_id'] = $excludeId;
    }
    $visitCountSql .= ' GROUP BY coordination_date';
    $visitStmt = $db->prepare($visitCountSql);
    $visitStmt->execute($visitParams);
    $visitCounts = [];
    foreach ($visitStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $dKey = trim((string) ($row['d'] ?? ''));
        if ($dKey !== '') {
            $visitCounts[$dKey] = (int) ($row['cnt'] ?? 0);
        }
    }

    $collectDates = static function (bool $skipBusyEvents) use (
        $startDate,
        $effectiveMaxDate,
        $busyEventDates,
        $visitCounts,
        $maxVisitsPerDay,
        $targetOptionCount
    ): array {
        $results = [];
        $skippedBusy = 0;
        $cursor = $startDate;
        $safetyCounter = 0;

        while ($cursor <= $effectiveMaxDate && count($results) < $targetOptionCount && $safetyCounter < 90) {
            $safetyCounter++;
            $iso = $cursor->format('Y-m-d');
            $usedVisits = (int) ($visitCounts[$iso] ?? 0);
            $hasEvent = isset($busyEventDates[$iso]);

            if ($usedVisits >= $maxVisitsPerDay || ($skipBusyEvents && $hasEvent)) {
                $skippedBusy++;
                $cursor = $cursor->modify('+1 day');
                continue;
            }

            $results[] = [
                'iso' => $iso,
                'weekday' => $cursor->format('D'),
                'short_label' => $cursor->format('M j'),
                'full_label' => $cursor->format('F j, Y'),
                'slots_left' => max(1, $maxVisitsPerDay - $usedVisits),
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return ['dates' => $results, 'skipped_busy_count' => $skippedBusy];
    };

    $strictPass = $collectDates(true);
    $finalPass = $strictPass['dates'] !== [] ? $strictPass : $collectDates(false);

    return [
        'dates' => $finalPass['dates'],
        'hard_max_iso' => $hardMaxDate->format('Y-m-d'),
        'hard_max_label' => $hardMaxDate->format('M j, Y'),
        'effective_max_iso' => $effectiveMaxDate->format('Y-m-d'),
        'effective_max_label' => $effectiveMaxDate->format('M j, Y'),
        'cutoff_days' => $cutoffDays,
        'max_visits_per_day' => $maxVisitsPerDay,
        'skipped_busy_count' => (int) ($finalPass['skipped_busy_count'] ?? 0),
        'time_slots' => emarioh_coordination_time_slots(),
    ];
}

function emarioh_compute_booking_reservation_deadline(array $booking, ?DateTimeImmutable $approvedAt = null): ?string
{
    $eventDateRaw = trim((string) ($booking['event_date'] ?? ''));
    $eventDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateRaw);
    if (!$eventDateObj instanceof DateTimeImmutable) {
        return null;
    }

    $baseDay = ($approvedAt ?? new DateTimeImmutable('today'))->setTime(0, 0, 0);
    $cutoffDays = emarioh_coordination_min_cutoff_days_before_event();
    $hardMaxDay = $eventDateObj->modify('-' . $cutoffDays . ' days');

    $coordDateRaw = trim((string) ($booking['coordination_date'] ?? ''));
    $coordDateObj = $coordDateRaw !== ''
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $coordDateRaw)
        : false;

    if ($coordDateObj instanceof DateTimeImmutable) {
        // Give the client until end of their chosen office visit day (or at least +1 day if approved on/after visit day)
        $minFairDay = $baseDay->modify('+1 day');
        $deadlineDay = $coordDateObj >= $minFairDay ? $coordDateObj : $minFairDay;
    } else {
        $deadlineDay = $baseDay->modify('+' . emarioh_coordination_hold_grace_days() . ' days');
    }

    if ($deadlineDay > $hardMaxDay) {
        $deadlineDay = $hardMaxDay;
    }

    if ($deadlineDay < $baseDay) {
        $deadlineDay = $baseDay;
    }

    return $deadlineDay->format('Y-m-d') . ' 23:59:59';
}

function emarioh_sync_expired_unpaid_bookings(PDO $db): void
{
    static $synced = false;
    if ($synced || $db->inTransaction()) {
        return;
    }
    $synced = true;

    emarioh_ensure_booking_coordination_columns($db);

    try {
        $nowSql = date('Y-m-d H:i:s');
        $statement = $db->prepare("
            SELECT
                br.id,
                br.reference,
                br.primary_contact,
                br.primary_mobile,
                br.event_type,
                br.event_date,
                br.event_time,
                br.coordination_date,
                br.coordination_time,
                br.reservation_expires_at,
                COALESCE(pi.amount_paid, 0) AS invoice_amount_paid,
                COALESCE(pi.status, '') AS invoice_status
            FROM booking_requests br
            LEFT JOIN payment_invoices pi
                ON pi.id = (
                    SELECT latest_pi.id
                    FROM payment_invoices latest_pi
                    WHERE latest_pi.booking_id = br.id
                    ORDER BY latest_pi.id DESC
                    LIMIT 1
                )
            WHERE br.status = 'approved'
              AND br.reservation_expires_at IS NOT NULL
              AND br.reservation_expires_at < :now_ts
              AND COALESCE(pi.amount_paid, 0) <= 0.009
              AND COALESCE(pi.status, '') NOT IN ('approved', 'paid', 'partially_paid')
        ");
        $statement->execute([':now_ts' => $nowSql]);
        $expiredBookings = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($expiredBookings === []) {
            return;
        }

        emarioh_ensure_admin_notifications_table($db);

        $cancelBookingStmt = $db->prepare("
            UPDATE booking_requests
            SET status = 'cancelled',
                cancelled_at = COALESCE(cancelled_at, NOW())
            WHERE id = :id
              AND status = 'approved'
        ");

        foreach ($expiredBookings as $booking) {
            $bookingId = (int) ($booking['id'] ?? 0);
            if ($bookingId < 1) {
                continue;
            }

            $cancelBookingStmt->execute([':id' => $bookingId]);
            if ($cancelBookingStmt->rowCount() < 1) {
                continue;
            }

            $reference = trim((string) ($booking['reference'] ?? ('BK-' . $bookingId)));
            $clientName = trim((string) ($booking['primary_contact'] ?? 'Client'));
            $eventType = trim((string) ($booking['event_type'] ?? 'Event'));
            $eventDateLabel = emarioh_format_booking_date_label((string) ($booking['event_date'] ?? ''));
            $deadlineTs = strtotime((string) ($booking['reservation_expires_at'] ?? ''));
            $deadlineLabel = $deadlineTs !== false ? date('M j, Y', $deadlineTs) : 'the deadline';

            emarioh_cancel_payment_invoice_for_booking($db, $bookingId, null);

            emarioh_log_booking_status(
                $db,
                $bookingId,
                null,
                'approved',
                'reservation_expired',
                'Reservation expired (Unpaid)',
                substr(
                    "Your unpaid reservation for {$eventType} ({$eventDateLabel}) automatically expired after the {$deadlineLabel} visit/down payment deadline so the date could be reopened.",
                    0,
                    255
                ),
                'Auto-cancelled by system after unpaid reservation hold deadline.'
            );

            emarioh_create_admin_notification($db, [
                'type' => 'reservation_expired',
                'title' => 'Unpaid reservation expired',
                'message' => "{$clientName}'s unpaid {$eventType} booking ({$reference}) expired after {$deadlineLabel}. {$eventDateLabel} is now open again for other clients.",
                'href' => 'admin-bookings.php#' . rawurlencode($reference),
                'booking_id' => $bookingId,
                'reference' => $reference,
            ]);

            try {
                emarioh_send_booking_sms_template(
                    $db,
                    $booking,
                    'reservation_expired',
                    [
                        'trigger_label' => 'Reservation expired',
                        'source_label' => 'Auto Expiry Sync',
                    ]
                );
            } catch (Throwable $smsThrowable) {
                // Keep auto-expiry successful even if SMS gateway is unavailable.
            }

            try {
                emarioh_send_admin_booking_sms(
                    $db,
                    $booking,
                    "Emarioh Admin: Unpaid booking {$reference} ({$eventType}) by {$clientName} expired after {$deadlineLabel}. {$eventDateLabel} is now open again for other clients.",
                    [
                        'trigger_label' => 'Admin reservation expired',
                        'source_label' => 'Auto Expiry Sync',
                        'dedupe' => true,
                    ]
                );
            } catch (Throwable $adminSmsThrowable) {
                // Keep auto-expiry successful even if admin SMS is unavailable.
            }
        }
    } catch (Throwable $throwable) {
        // Safe fallback if sync query fails.
    }
}

function emarioh_sync_due_office_visit_reminders(PDO $db): void
{
    static $synced = false;
    if ($synced || $db->inTransaction()) {
        return;
    }
    $synced = true;

    emarioh_ensure_booking_coordination_columns($db);

    try {
        $todayDate = new DateTimeImmutable('today');
        $todayIso = $todayDate->format('Y-m-d');
        $tomorrowIso = $todayDate->modify('+1 day')->format('Y-m-d');

        $statement = $db->prepare("
            SELECT
                br.*,
                COALESCE(pi.amount_paid, 0) AS invoice_amount_paid
            FROM booking_requests br
            LEFT JOIN payment_invoices pi
                ON pi.id = (
                    SELECT latest_pi.id
                    FROM payment_invoices latest_pi
                    WHERE latest_pi.booking_id = br.id
                    ORDER BY latest_pi.id DESC
                    LIMIT 1
                )
            WHERE br.status = 'approved'
              AND br.coordination_date BETWEEN :today AND :tomorrow
            ORDER BY br.coordination_date ASC, br.coordination_time ASC, br.id ASC
            LIMIT 10
        ");
        $statement->execute([
            ':today' => $todayIso,
            ':tomorrow' => $tomorrowIso,
        ]);
        $dueVisits = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($dueVisits === []) {
            return;
        }

        emarioh_ensure_admin_notifications_table($db);
        $clientLogCheckStmt = $db->prepare("
            SELECT 1
            FROM booking_status_logs
            WHERE booking_id = :booking_id
              AND to_status = 'office_visit_reminder'
            LIMIT 1
        ");
        $clientSmsCheckStmt = $db->prepare("
            SELECT 1
            FROM sms_queue
            WHERE booking_id = :booking_id
              AND status IN ('sent', 'queued')
              AND LOWER(TRIM(COALESCE(trigger_label, ''))) = 'office visit reminder'
            LIMIT 1
        ");

        foreach ($dueVisits as $booking) {
            $bookingId = (int) ($booking['id'] ?? 0);
            if ($bookingId < 1) {
                continue;
            }

            $reference = trim((string) ($booking['reference'] ?? ('BK-' . $bookingId)));
            $clientName = trim((string) ($booking['primary_contact'] ?? 'Client'));
            $eventType = trim((string) ($booking['event_type'] ?? 'Event'));
            $eventDateLabel = emarioh_format_booking_date_label((string) ($booking['event_date'] ?? ''));
            $visitLabel = emarioh_format_coordination_label(
                (string) ($booking['coordination_date'] ?? ''),
                (string) ($booking['coordination_time'] ?? '')
            );
            $isTodayVisit = trim((string) ($booking['coordination_date'] ?? '')) === $todayIso;
            $whenWord = $isTodayVisit ? 'today' : 'tomorrow';
            $isPaid = (float) ($booking['invoice_amount_paid'] ?? 0) > 0.009;
            $expiresRaw = trim((string) ($booking['reservation_expires_at'] ?? ''));
            $expiresTs = $expiresRaw !== '' ? strtotime($expiresRaw) : false;
            $deadlineNote = (!$isPaid && $expiresTs !== false)
                ? ' Please settle your down payment on or before ' . date('M j, Y', $expiresTs) . ' to keep your date locked.'
                : '';

            // 1. Client In-App Notification (once per booking)
            $clientLogCheckStmt->execute([':booking_id' => $bookingId]);
            if ($clientLogCheckStmt->fetchColumn() === false) {
                emarioh_log_booking_status(
                    $db,
                    $bookingId,
                    null,
                    'approved',
                    'office_visit_reminder',
                    'Office visit reminder',
                    substr(
                        "Reminder: Your Emarioh office visit for {$eventType} ({$eventDateLabel}) is {$whenWord} ({$visitLabel}).{$deadlineNote}",
                        0,
                        255
                    ),
                    'Auto office visit reminder'
                );
            }

            // 2. Admin In-App Notification (deduplicated by type + reference inside emarioh_create_admin_notification)
            emarioh_create_admin_notification($db, [
                'type' => 'office_visit_reminder',
                'title' => $isTodayVisit ? 'Office visit today' : 'Office visit tomorrow',
                'message' => "{$clientName} is scheduled to visit the office {$whenWord} ({$visitLabel}) for {$eventType} ({$reference}, Event: {$eventDateLabel}).",
                'href' => 'admin-events.php',
                'booking_id' => $bookingId,
                'reference' => $reference,
            ]);

            // 3. Client SMS (once per booking)
            try {
                $clientSmsCheckStmt->execute([':booking_id' => $bookingId]);
                if ($clientSmsCheckStmt->fetchColumn() === false) {
                    emarioh_send_booking_sms_template(
                        $db,
                        $booking,
                        'office_visit_reminder',
                        [
                            'trigger_label' => 'Office visit reminder',
                            'source_label' => 'Auto Visit Reminder',
                        ]
                    );
                }
            } catch (Throwable $smsThrowable) {
                // Keep page loading cleanly even if SMS gateway is unavailable.
            }

            // 4. Admin SMS (deduplicated per booking + admin mobile)
            try {
                emarioh_send_admin_booking_sms(
                    $db,
                    $booking,
                    "Emarioh Admin: Reminder — {$clientName} has an office visit {$whenWord} ({$visitLabel}) for {$eventType} ({$reference}, Event: {$eventDateLabel}).",
                    [
                        'trigger_label' => 'Admin office visit reminder',
                        'source_label' => 'Auto Visit Reminder',
                        'dedupe' => true,
                    ]
                );
            } catch (Throwable $adminSmsThrowable) {
                // Keep page loading cleanly even if admin SMS is unavailable.
            }
        }
    } catch (Throwable $throwable) {
        // Safe fallback
    }
}

function emarioh_format_coordination_label(?string $dateValue, ?string $timeValue = null): string
{
    $dateTrim = trim((string) $dateValue);
    if ($dateTrim === '') {
        return '';
    }

    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $dateTrim);
    if (!$dateObj instanceof DateTimeImmutable) {
        return '';
    }

    $label = $dateObj->format('F j, Y');
    $timeTrim = trim((string) $timeValue);
    if ($timeTrim !== '') {
        $ts = strtotime('1970-01-01 ' . $timeTrim);
        if ($ts !== false) {
            $label .= ' · ' . date('g:i A', $ts);
        }
    }

    return $label;
}

function emarioh_booking_addon_catalog(): array
{
    return [
        [
            'key' => 'car-surprise',
            'name' => 'Car Surprise',
            'icon' => 'bi-car-front-fill',
            'hint' => 'Surprise trunk/car decor & presentation setup',
        ],
        [
            'key' => 'rose-bouquet',
            'name' => 'Rose Bouquet',
            'icon' => 'bi-flower1',
            'hint' => 'Fresh arranged rose bouquet',
        ],
        [
            'key' => 'money-cake',
            'name' => 'Money Cake',
            'icon' => 'bi-cake2-fill',
            'hint' => 'Custom styled money cake arrangement',
        ],
        [
            'key' => 'money-bouquet',
            'name' => 'Money Bouquet',
            'icon' => 'bi-cash-stack',
            'hint' => 'Styled cash bouquet arrangement',
        ],
        [
            'key' => 'liquor-bouquet',
            'name' => 'Liquor Bouquet',
            'icon' => 'bi-cup-straw',
            'hint' => 'Custom bottle & floral bouquet',
        ],
        [
            'key' => 'lechon',
            'name' => 'Lechon',
            'icon' => 'bi-fire',
            'hint' => 'Whole roasted lechon (by size/kilo)',
        ],
    ];
}

function emarioh_ensure_booking_addons_table(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    if ($db->inTransaction()) {
        return;
    }

    $checked = true;

    try {
        $existing = $db->query("SHOW TABLES LIKE 'booking_addons'")->fetchColumn();
        if ($existing === false) {
            $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS booking_addons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    addon_key VARCHAR(64) NULL,
    item_name VARCHAR(150) NOT NULL,
    specs_note VARCHAR(255) NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price DECIMAL(12,2) NULL,
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('requested', 'priced') NOT NULL DEFAULT 'requested',
    paid_at DATETIME NULL,
    requested_by ENUM('client', 'admin') NOT NULL DEFAULT 'admin',
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_booking_addons_booking (booking_id),
    KEY idx_booking_addons_status (status),
    CONSTRAINT fk_booking_addons_booking
        FOREIGN KEY (booking_id) REFERENCES booking_requests(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
            );
            return;
        }

        $columns = $db->query('SHOW COLUMNS FROM booking_addons')->fetchAll(PDO::FETCH_COLUMN);
        if (is_array($columns) && !in_array('paid_at', $columns, true)) {
            $db->exec('ALTER TABLE booking_addons ADD COLUMN paid_at DATETIME NULL AFTER status');
            $db->exec("
                UPDATE booking_addons ba
                INNER JOIN payment_invoices pi
                    ON pi.id = (
                        SELECT latest_pi.id
                        FROM payment_invoices latest_pi
                        WHERE latest_pi.booking_id = ba.booking_id
                        ORDER BY latest_pi.id DESC
                        LIMIT 1
                    )
                SET ba.paid_at = COALESCE(pi.last_payment_at, pi.gateway_paid_at, NOW())
                WHERE ba.status = 'priced'
                  AND ba.paid_at IS NULL
                  AND pi.amount_paid > 0.009
                  AND pi.balance_due <= 0.009
            ");
        }
    } catch (Throwable $throwable) {
        // Safe fallback if table creation or column migration is unavailable.
    }
}

function emarioh_mark_booking_addons_paid(PDO $db, int $bookingId, ?string $paidAt = null): void
{
    if ($bookingId < 1) {
        return;
    }

    emarioh_ensure_booking_addons_table($db);
    $stamp = trim((string) $paidAt) !== '' ? trim((string) $paidAt) : date('Y-m-d H:i:s');

    try {
        $db->prepare('
            UPDATE booking_addons
            SET paid_at = :paid_at
            WHERE booking_id = :booking_id
              AND status = \'priced\'
              AND paid_at IS NULL
        ')->execute([
            ':paid_at' => $stamp,
            ':booking_id' => $bookingId,
        ]);
    } catch (Throwable $throwable) {
        // Non-fatal fallback if paid_at column is unavailable during an active transaction.
    }
}

function emarioh_serialize_booking_addon(array $row): array
{
    $status = strtolower(trim((string) ($row['status'] ?? 'requested')));
    $isPriced = $status === 'priced';
    $paidAt = trim((string) ($row['paid_at'] ?? ''));
    $isPaid = $isPriced && $paidAt !== '';
    $quantity = max(1, (int) ($row['quantity'] ?? 1));
    $unitPrice = $row['unit_price'] !== null ? round(max(0.0, (float) $row['unit_price']), 2) : null;
    $lineTotal = $isPriced ? round(max(0.0, (float) ($row['line_total'] ?? ($unitPrice !== null ? $unitPrice * $quantity : 0.0))), 2) : 0.0;

    return [
        'id' => (int) ($row['id'] ?? 0),
        'booking_id' => (int) ($row['booking_id'] ?? 0),
        'addon_key' => trim((string) ($row['addon_key'] ?? '')),
        'item_name' => trim((string) ($row['item_name'] ?? '')),
        'specs_note' => trim((string) ($row['specs_note'] ?? '')),
        'quantity' => $quantity,
        'unit_price' => $unitPrice,
        'unit_price_label' => $unitPrice !== null ? emarioh_format_money_amount($unitPrice) : 'TBD at office visit',
        'line_total' => $lineTotal,
        'line_total_label' => $isPriced ? emarioh_format_money_amount($lineTotal) : 'Pending pricing',
        'status' => $isPriced ? 'priced' : 'requested',
        'paid_at' => $isPaid ? $paidAt : null,
        'is_paid' => $isPaid,
        'requested_by' => strtolower(trim((string) ($row['requested_by'] ?? 'admin'))) === 'client' ? 'client' : 'admin',
    ];
}

function emarioh_fetch_booking_addons(PDO $db, int $bookingId): array
{
    if ($bookingId < 1) {
        return [];
    }

    emarioh_ensure_booking_addons_table($db);

    $statement = $db->prepare('
        SELECT *
        FROM booking_addons
        WHERE booking_id = :booking_id
        ORDER BY id ASC
    ');
    $statement->execute([':booking_id' => $bookingId]);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

    return is_array($rows) ? $rows : [];
}

function emarioh_fetch_booking_addons_map(PDO $db, array $bookingIds): array
{
    emarioh_ensure_booking_addons_table($db);

    $ids = array_values(array_unique(array_filter(array_map('intval', $bookingIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $statement = $db->prepare("
        SELECT *
        FROM booking_addons
        WHERE booking_id IN ($placeholders)
        ORDER BY booking_id ASC, id ASC
    ");
    $statement->execute($ids);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $map = [];
    foreach ($rows as $row) {
        $bid = (int) ($row['booking_id'] ?? 0);
        if ($bid > 0) {
            $map[$bid][] = emarioh_serialize_booking_addon($row);
        }
    }

    return $map;
}

function emarioh_calculate_booking_addons_total(array $addons): float
{
    $total = 0.0;
    foreach ($addons as $addon) {
        $status = strtolower(trim((string) ($addon['status'] ?? 'requested')));
        if ($status === 'priced') {
            $total += max(0.0, (float) ($addon['line_total'] ?? 0));
        }
    }

    return round($total, 2);
}

function emarioh_insert_client_requested_addons(PDO $db, int $bookingId, int $userId, array $addonKeys): void
{
    if ($bookingId < 1 || $addonKeys === []) {
        return;
    }

    emarioh_ensure_booking_addons_table($db);

    $catalogByKey = [];
    foreach (emarioh_booking_addon_catalog() as $item) {
        $catalogByKey[$item['key']] = $item['name'];
    }

    $seenKeys = [];
    $insertStmt = $db->prepare('
        INSERT INTO booking_addons (
            booking_id,
            addon_key,
            item_name,
            specs_note,
            quantity,
            unit_price,
            line_total,
            status,
            requested_by,
            created_by_user_id
        ) VALUES (
            :booking_id,
            :addon_key,
            :item_name,
            NULL,
            1,
            NULL,
            0.00,
            \'requested\',
            \'client\',
            :created_by_user_id
        )
    ');

    foreach ($addonKeys as $rawKey) {
        $key = strtolower(trim((string) $rawKey));
        if ($key === '' || !isset($catalogByKey[$key]) || isset($seenKeys[$key])) {
            continue;
        }
        $seenKeys[$key] = true;

        $insertStmt->execute([
            ':booking_id' => $bookingId,
            ':addon_key' => $key,
            ':item_name' => $catalogByKey[$key],
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
    }
}

function emarioh_fetch_booking_requests(PDO $db, array $options = []): array
{
    emarioh_ensure_booking_coordination_columns($db);
    emarioh_ensure_booking_addons_table($db);
    emarioh_sync_expired_unpaid_bookings($db);
    emarioh_sync_due_office_visit_reminders($db);
    emarioh_sync_past_completed_bookings($db);
    emarioh_sync_due_final_event_reminders($db);

    $sql = '
        SELECT
            br.*,
            reviewer.full_name AS reviewer_name,
            pi.id AS invoice_id,
            pi.invoice_number,
            pi.status AS invoice_status,
            pi.amount_due AS invoice_amount_due,
            pi.amount_paid AS invoice_amount_paid,
            pi.balance_due AS invoice_balance_due,
            COALESCE((
                SELECT SUM(ba.line_total)
                FROM booking_addons ba
                WHERE ba.booking_id = br.id
                  AND ba.status = \'priced\'
            ), 0.00) AS addons_total,
            COALESCE((
                SELECT COUNT(*)
                FROM booking_addons ba2
                WHERE ba2.booking_id = br.id
            ), 0) AS addons_count
        FROM booking_requests br
        LEFT JOIN users reviewer
            ON reviewer.id = br.reviewed_by_user_id
        LEFT JOIN payment_invoices pi
            ON pi.id = (
                SELECT latest_pi.id
                FROM payment_invoices latest_pi
                WHERE latest_pi.booking_id = br.id
                ORDER BY latest_pi.id DESC
                LIMIT 1
            )
    ';
    $where = [];
    $params = [];

    if (isset($options['booking_id'])) {
        $where[] = 'br.id = :booking_id';
        $params[':booking_id'] = (int) $options['booking_id'];
    }

    if (isset($options['user_id'])) {
        $where[] = 'br.user_id = :user_id';
        $params[':user_id'] = (int) $options['user_id'];
    }

    if (isset($options['event_date'])) {
        $where[] = 'br.event_date = :event_date';
        $params[':event_date'] = (string) $options['event_date'];
    }

    if (isset($options['exclude_booking_id']) && (int) $options['exclude_booking_id'] > 0) {
        $where[] = 'br.id <> :exclude_booking_id';
        $params[':exclude_booking_id'] = (int) $options['exclude_booking_id'];
    }

    if (!empty($options['statuses']) && is_array($options['statuses'])) {
        $statusPlaceholders = [];

        foreach (array_values($options['statuses']) as $index => $status) {
            $placeholder = ':status_' . $index;
            $statusPlaceholders[] = $placeholder;
            $params[$placeholder] = (string) $status;
        }

        if ($statusPlaceholders !== []) {
            $where[] = 'br.status IN (' . implode(', ', $statusPlaceholders) . ')';
        }
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $orderBy = (string) ($options['order_by'] ?? 'submitted_desc');
    $sql .= match ($orderBy) {
        'pending_queue_asc' => " ORDER BY CASE WHEN br.status = 'pending_review' THEN 0 ELSE 1 END, CASE WHEN br.status = 'pending_review' THEN br.submitted_at END ASC, br.submitted_at DESC, br.id DESC",
        'event_date_asc' => ' ORDER BY br.event_date ASC, br.event_time ASC, br.id ASC',
        'event_date_desc' => ' ORDER BY br.event_date DESC, br.event_time DESC, br.id DESC',
        'submitted_asc' => ' ORDER BY br.submitted_at ASC, br.id ASC',
        default => ' ORDER BY br.submitted_at DESC, br.id DESC',
    };

    $limit = isset($options['limit']) ? (int) $options['limit'] : 0;

    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
    }

    $statement = $db->prepare($sql);
    $statement->execute($params);

    $rows = $statement->fetchAll();
    return is_array($rows) ? $rows : [];
}

function emarioh_find_booking_by_id(PDO $db, int $bookingId): ?array
{
    $bookings = emarioh_fetch_booking_requests($db, [
        'booking_id' => $bookingId,
        'limit' => 1,
    ]);

    return $bookings[0] ?? null;
}

function emarioh_booking_min_prep_days(): int
{
    return 3;
}

function emarioh_booking_min_lead_days(): int
{
    // Today (booking day) + 3 full preparation days in between = +4 days to earliest event date.
    return emarioh_booking_min_prep_days() + 1;
}

function emarioh_booking_minimum_event_date(): DateTimeImmutable
{
    return (new DateTimeImmutable('today'))->modify('+' . emarioh_booking_min_lead_days() . ' days');
}

function emarioh_fetch_booked_event_dates(PDO $db): array
{
    emarioh_sync_expired_unpaid_bookings($db);
    $statuses = emarioh_booking_reserved_statuses();
    $statusPlaceholders = [];
    $params = [];

    foreach ($statuses as $index => $status) {
        $placeholder = ':status_' . $index;
        $statusPlaceholders[] = $placeholder;
        $params[$placeholder] = $status;
    }

    $statement = $db->prepare("
        SELECT DISTINCT DATE_FORMAT(event_date, '%Y-%m-%d') AS event_date
        FROM booking_requests
        WHERE status IN (" . implode(', ', $statusPlaceholders) . ")
        ORDER BY event_date ASC
    ");
    $statement->execute($params);

    $dates = [];

    foreach ($statement->fetchAll() as $row) {
        $eventDate = trim((string) ($row['event_date'] ?? ''));

        if ($eventDate !== '') {
            $dates[] = $eventDate;
        }
    }

    return $dates;
}

function emarioh_booking_date_has_conflict(PDO $db, string $eventDate, ?int $excludeBookingId = null, ?array $statuses = null): bool
{
    emarioh_sync_expired_unpaid_bookings($db);
    $statuses = $statuses ?? emarioh_booking_reserved_statuses();
    $statuses = array_values(array_filter(array_map(
        static fn ($status): string => trim((string) $status),
        $statuses
    )));

    if ($statuses === []) {
        return false;
    }

    $statusPlaceholders = [];
    $params = [
        ':event_date' => $eventDate,
    ];

    foreach ($statuses as $index => $status) {
        $placeholder = ':status_' . $index;
        $statusPlaceholders[] = $placeholder;
        $params[$placeholder] = $status;
    }

    $sql = "
        SELECT 1
        FROM booking_requests
        WHERE event_date = :event_date
          AND status IN (" . implode(', ', $statusPlaceholders) . ")
    ";

    if ($excludeBookingId !== null && $excludeBookingId > 0) {
        $sql .= ' AND id <> :exclude_booking_id';
        $params[':exclude_booking_id'] = $excludeBookingId;
    }

    $sql .= ' LIMIT 1';

    $statement = $db->prepare($sql);
    $statement->execute($params);

    return (bool) $statement->fetchColumn();
}

function emarioh_booking_date_lock_name(string $eventDate): string
{
    $normalizedDate = preg_replace('/[^0-9-]/', '', $eventDate) ?: 'unknown';

    return 'emarioh_booking_date_' . $normalizedDate;
}

function emarioh_acquire_booking_date_lock(PDO $db, string $eventDate, int $timeoutSeconds = 5): bool
{
    $statement = $db->prepare('SELECT GET_LOCK(:lock_name, :timeout_seconds)');
    $statement->bindValue(':lock_name', emarioh_booking_date_lock_name($eventDate), PDO::PARAM_STR);
    $statement->bindValue(':timeout_seconds', max(0, $timeoutSeconds), PDO::PARAM_INT);
    $statement->execute();

    return (int) $statement->fetchColumn() === 1;
}

function emarioh_release_booking_date_lock(PDO $db, string $eventDate): bool
{
    try {
        $statement = $db->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $statement->execute([
            ':lock_name' => emarioh_booking_date_lock_name($eventDate),
        ]);

        return (int) $statement->fetchColumn() === 1;
    } catch (Throwable $throwable) {
        return false;
    }
}

function emarioh_log_booking_status(
    PDO $db,
    int $bookingId,
    ?int $changedByUserId,
    ?string $fromStatus,
    string $toStatus,
    string $title,
    ?string $summary = null,
    ?string $notes = null
): void {
    $db->prepare('
        INSERT INTO booking_status_logs (
            booking_id,
            changed_by_user_id,
            from_status,
            to_status,
            title,
            summary,
            notes
        ) VALUES (
            :booking_id,
            :changed_by_user_id,
            :from_status,
            :to_status,
            :title,
            :summary,
            :notes
        )
    ')->execute([
        ':booking_id' => $bookingId,
        ':changed_by_user_id' => $changedByUserId,
        ':from_status' => emarioh_trim_or_null($fromStatus),
        ':to_status' => $toStatus,
        ':title' => $title,
        ':summary' => emarioh_trim_or_null($summary),
        ':notes' => emarioh_trim_or_null($notes),
    ]);
}
