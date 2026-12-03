<?php
/**
 * Write config/custom.config.php from .env.
 * custom.config.php is gitignored. Apache reads it, so keep it group-readable
 * by www-data and not world-readable.
 */
$root = dirname(__DIR__);
$envFile = $root . '/.env';
$template = $root . '/config/config.php';
$target = $root . '/config/custom.config.php';

if (!is_file($envFile)) {
    fwrite(STDERR, "Missing {$envFile}\n");
    exit(1);
}

$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    $eq = strpos($line, '=');
    if ($eq === false) {
        continue;
    }
    $env[substr($line, 0, $eq)] = substr($line, $eq + 1);
}

$map = [
    'SI_DATABASE_ADAPTER' => 'database.adapter',
    'SI_DATABASE_UTF8' => 'database.utf8',
    'SI_DB_HOST' => 'database.params.host',
    'SI_DB_USER' => 'database.params.username',
    'SI_DB_PASSWORD' => 'database.params.password',
    'SI_DB_NAME' => 'database.params.dbname',
    'SI_DB_PORT' => 'database.params.port',
    'SI_AUTHENTICATION_ENABLED' => 'authentication.enabled',
    'SI_AUTHENTICATION_ALLOW_PUBLIC_DOMAIN_REGISTRATION' => 'authentication.allow_public_domain_registration',
    'SI_EMAIL_DRIVER' => 'email.driver',
    'SI_EMAIL_HOST' => 'email.host',
    'SI_EMAIL_SMTP_AUTH' => 'email.smtp_auth',
    'SI_EMAIL_USERNAME' => 'email.username',
    'SI_EMAIL_PASSWORD' => 'email.password',
    'SI_EMAIL_SMTPPORT' => 'email.smtpport',
    'SI_EMAIL_SECURE' => 'email.secure',
    'SI_EMAIL_USE_LOCAL_SENDMAIL' => 'email.use_local_sendmail',
    'SI_EMAIL_MAILJINNY_URL' => 'email.mailjinny_url',
    'SI_EMAIL_MAILJINNY_KEY' => 'email.mailjinny_key',
    'SI_GATEWAY_SECRETS_KEY' => 'encryption.gateway_secrets.key',
    'SI_NONCE_KEY' => 'nonce.key',
    'SI_NONCE_TIMELIMIT' => 'nonce.timelimit',
    'SI_DEBUG_LEVEL' => 'debug.level',
    'SI_DEBUG_ERROR_REPORTING' => 'debug.error_reporting',
    'SI_PHP_DATE_TIMEZONE' => 'phpSettings.date.timezone',
    'SI_PHP_DISPLAY_STARTUP_ERRORS' => 'phpSettings.display_startup_errors',
    'SI_PHP_DISPLAY_ERRORS' => 'phpSettings.display_errors',
    'SI_PHP_LOG_ERRORS' => 'phpSettings.log_errors',
    'SI_PHP_ERROR_LOG' => 'phpSettings.error_log',
];

$content = file_get_contents($template);
if ($content === false) {
    fwrite(STDERR, "Unable to read config template\n");
    exit(1);
}

$format = static function (string $value): string {
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '""';
    }
    if (preg_match('/^(true|false|yes|no|null)$/i', $trimmed) || preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/', $trimmed)) {
        return $trimmed;
    }
    return '"' . addcslashes($value, '\\"') . '"';
};

foreach ($map as $envKey => $iniKey) {
    if (!array_key_exists($envKey, $env)) {
        continue;
    }
    $replacement = sprintf("%-35s = %s", $iniKey, $format($env[$envKey]));
    $pattern = '/^' . preg_quote($iniKey, '/') . '[[:space:]]*=.*$/m';
    $updated = preg_replace($pattern, $replacement, $content, 1, $count);
    if ($count === 1) {
        $content = $updated;
        continue;
    }
    $content = rtrim($content) . "\n" . $replacement . "\n";
}

if (file_put_contents($target, $content) === false) {
    fwrite(STDERR, "Unable to write {$target}\n");
    exit(1);
}
chmod($target, 0640);
echo "Wrote config/custom.config.php\n";
