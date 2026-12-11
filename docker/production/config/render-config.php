<?php
/**
 * Writes config/config.php from the environment.
 *
 * var_export is used on purpose: passwords and names end up in a PHP array
 * literal, so quotes and backslashes cannot break the file the way they can
 * with plain text substitution.
 */

$env = function ($key, $default = null) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$bool = function ($key, $default) use ($env) {
    $value = $env($key);
    if ($value === null) {
        return $default;
    }
    return in_array(strtolower((string) $value), array('1', 'true', 'yes', 'on'), true);
};

$bytes = function ($key, $default) use ($env) {
    $value = $env($key);
    if ($value === null) {
        return $default;
    }
    if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*([kmgt]?)i?b?\s*$/i', $value, $m)) {
        $factors = array('' => 1, 'k' => 1024, 'm' => 1048576, 'g' => 1073741824, 't' => 1099511627776);
        return (int) round((float) $m[1] * $factors[strtolower($m[2])]);
    }
    return (int) $value;
};

$config = array(
    'site_url'        => rtrim($env('SITE_URL', 'http://localhost:8080'), '/'),
    'site_name'       => $env('SITE_NAME', 'FileSender'),
    'default_language' => $env('DEFAULT_LANGUAGE', 'en'),
    'admin'           => $env('ADMIN_EMAIL', ''),
    'admin_email'     => $env('ADMIN_EMAIL', ''),
    'email_reply_to'  => $env('MAIL_REPLY_TO', $env('MAIL_FROM', 'no-reply@example.org')),

    'db_type'         => 'mysql',
    'db_host'         => $env('DB_HOST', 'db'),
    'db_port'         => (int) $env('DB_PORT', 3306),
    'db_database'     => $env('DB_NAME', 'filesender'),
    'db_username'     => $env('DB_USERNAME', 'filesender'),
    'db_password'     => (string) $env('DB_PASSWORD', ''),

    'email_from'      => $env('MAIL_FROM', 'no-reply@example.org'),

    'auth_sp_type'    => $env('AUTH_SP_TYPE', 'saml'),

    'max_transfer_size' => $bytes('MAX_TRANSFER_SIZE', 107374182400),
    'encryption_mandatory' => $bool('ENCRYPTION_MANDATORY', false),
    'terasender_enabled' => $bool('TERASENDER_ENABLED', true),

    'storage_filesystem_path' => '/opt/filesender/files',
);

// The cron script and SimpleSAMLphp need to know the host without a request
// context, otherwise they warn on every run and build links from localhost.
$config['site_hostname'] = parse_url($config['site_url'], PHP_URL_HOST) ?: 'localhost';

// FileSender forces https by default. That is right for a deployment behind a
// terminator, and wrong for a stack that is deliberately served over http,
// where it produces a redirect loop of its own making: the request comes in as
// http, is redirected to https, and nothing listens there. Follow the scheme in
// SITE_URL instead, so the configuration says what it means.
$config['force_ssl'] = (parse_url($config['site_url'], PHP_URL_SCHEME) === 'https');

if ($env('DB_USERNAME_ADMIN') !== null) {
    $config['db_username_admin'] = $env('DB_USERNAME_ADMIN');
    $config['db_password_admin'] = (string) $env('DB_PASSWORD_ADMIN', '');
}

// Anything the environment interface does not cover (SAMl details, S3,
// retention, guest settings) belongs in the extra config file, which is
// mounted into the container and appended verbatim.
$extra = '/opt/filesender/config-extra.php';
if (is_file($extra) && is_readable($extra)) {
    $extraConfig = include $extra;
    if (is_array($extraConfig)) {
        $config = array_merge($config, $extraConfig);
    }
}

$target = '/opt/filesender/config/config.php';
$body = "<?php\n"
      . "/* Generated at container start from the environment. Do not edit. */\n"
      . '$config = ' . var_export($config, true) . ";\n";

if (file_put_contents($target, $body) === false) {
    fwrite(STDERR, "cannot write {$target}\n");
    exit(1);
}
chmod($target, 0640);
@chown($target, 'www-data');
echo "configuration written to {$target}\n";
