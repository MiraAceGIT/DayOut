<?php
declare(strict_types=1);

App\Core\Env::load(APP_ROOT . '/.env');

$config = App\Core\Config::fromEnv(APP_ROOT);

date_default_timezone_set($config->timezone);

ini_set('display_errors', '0');
error_reporting($config->debug ? E_ALL : E_ALL & ~E_NOTICE & ~E_DEPRECATED);

App\Core\Log\Log::configure(
    $config->logLevel,
    $config->logPath,
    $config->logRetentionDays,
    $config->auditRetentionDays,
    [$config->dbPassword],
);

App\Core\Log\ErrorReporter::configure($config->sentryDsn, $config->appEnv, APP_ROOT);

return $config;
