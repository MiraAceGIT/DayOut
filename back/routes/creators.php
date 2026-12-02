<?php
declare(strict_types=1);

use App\Controller\CreatorController;
use App\Controller\Middleware\PublicSearchRateLimit;

/** @var \App\Core\Router $router */

$router->get('/creators', [CreatorController::class, 'findMany'], [PublicSearchRateLimit::class]);
