<?php
declare(strict_types=1);

use App\Controller\LegalController;
use App\Core\Router;

/** @var Router $router */
$router->get('/legal/{slug:[a-z0-9-]+}', [LegalController::class, 'show']);
