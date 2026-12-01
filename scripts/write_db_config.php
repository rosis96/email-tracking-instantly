<?php
declare(strict_types=1);

/*
 * Writes config/database.php from environment variables, for container hosts such as Railway.
 *   MYSQLHOST, MYSQLPORT, MYSQLUSER, MYSQLPASSWORD, MYSQLDATABASE
 * (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE are accepted as alternatives.)
 * Does nothing when no host variable is set, so local installs keep their own config file.
 * Never prints the password.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function env_first(string ...$names): ?string
{
    foreach ($names as $name) {
        $v = getenv($name);
        if ($v !== false && $v !== '') {
            return $v;
        }
    }
    return null;
}

$host = env_first('MYSQLHOST', 'DB_HOST');
if ($host === null) {
    fwrite(STDOUT, "write_db_config: no MYSQLHOST/DB_HOST set, leaving config/database.php unchanged.\n");
    exit(0);
}

$config = [
    'host' => $host,
    'port' => (int)(env_first('MYSQLPORT', 'DB_PORT') ?? '3306'),
    'database' => env_first('MYSQLDATABASE', 'DB_DATABASE') ?? 'revcadence_campaign_os',
    'username' => env_first('MYSQLUSER', 'DB_USERNAME') ?? 'root',
    'password' => env_first('MYSQLPASSWORD', 'DB_PASSWORD') ?? '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];

$target = dirname(__DIR__) . '/config/database.php';
$php = "<?php\ndeclare(strict_types=1);\n\n// Generated at container start by scripts/write_db_config.php. Do not edit.\nreturn " . var_export($config, true) . ";\n";

if (file_put_contents($target, $php, LOCK_EX) === false) {
    fwrite(STDERR, "write_db_config: could not write $target\n");
    exit(1);
}
@chmod($target, 0600);
fwrite(STDOUT, sprintf("write_db_config: wrote config/database.php (host %s, port %d, database %s).\n", $config['host'], $config['port'], $config['database']));
