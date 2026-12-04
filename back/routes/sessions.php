<?php
declare(strict_types=1);

use App\Controller\Middleware\LoginAttemptRateLimit;
use App\Controller\Middleware\LoginRateLimit;
use App\Controller\SessionController;
use App\Core\Http\Authenticate;

/** @var \App\Core\Router $router */
$router->post('/sessions', [SessionController::class, 'create'], [LoginAttemptRateLimit::class, LoginRateLimit::class]);
$router->get('/sessions/current', [SessionController::class, 'findCurrent'], [Authenticate::class]);
$router->delete('/sessions/current', [SessionController::class, 'deleteCurrent'], [Authenticate::class]);
