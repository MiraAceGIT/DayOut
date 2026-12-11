<?php
declare(strict_types=1);

/**
 * Cloture des presences : passe absents les inscrits non scannes des evenements termines.
 * A planifier toutes les 15 minutes (cron : `*\/15 * * * * php /srv/dayout/back/bin/close-attendance.php`).
 * Idempotent. Code de sortie 0 si tout va bien, 1 sinon (le detail est dans storage/logs).
 */

use App\Model\EventRegistration\Attendance\AttendanceClosureService;
use App\Core\Log\Log;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/vendor/autoload.php';

try {
    /** @var \App\Core\Config $config */
    $config = require APP_ROOT . '/config/config.php';
    /** @var Closure(\App\Core\Config): \App\Core\Container $containerFor */
    $containerFor = require APP_ROOT . '/config/container.php';

    $count = $containerFor($config)->get(AttendanceClosureService::class)->closeEndedEvents();
    fwrite(STDOUT, "$count inscription(s) passee(s) absente(s)\n");
    exit(0);
} catch (Throwable $e) {
    Log::critical('Attendance closure failed', ['exception' => $e]);
    fwrite(STDERR, "Echec de la cloture des presences : voir storage/logs\n");
    exit(1);
}
