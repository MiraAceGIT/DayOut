<?php
declare(strict_types=1);

use App\Core\Router;

/**
 * Contrat metier sous /v1 (ADR 0002) : chaque fichier de routes, hors exploitation, est charge dans ce groupe.
 * Restent a la racine : /health (ici) et /docs, /openapi.json (docs.php, charge par public/index.php seulement si
 * DOCS_ENABLED). Les anciennes routes sans prefixe n'existent plus (404) : pas de double contrat.
 * `require` et non `require_once` : un second Router (tests) recharge bien toutes les routes.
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
