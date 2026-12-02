<?php
declare(strict_types=1);

use App\Core\Router;

/**
 * `require` et non `require_once` : un second Router (tests) doit recharger toutes les routes.
 *
 * @var Router $router
 */
require __DIR__ . '/health.php';

$router->group('/v1', [], static function (Router $router): void {
    foreach (glob(__DIR__ . '/*.php') ?: [] as $file) {
        if (!in_array(basename($file), ['api.php', 'docs.php', 'health.php'], true)) {
            require $file;
        }
    }
});
