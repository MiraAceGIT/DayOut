<?php
declare(strict_types=1);

use App\Controller\Middleware\RouteRateLimit;
use App\Controller\PlanningController;
use App\Core\Http\RequireAuth;

/** @var \App\Core\Router $router */
$router->get('/plannings',                  [PlanningController::class, 'findMany'], [RequireAuth::class]);
$router->post('/plannings',                 [PlanningController::class, 'create'], [RequireAuth::class]);
$router->get('/plannings/{id:[0-9a-f-]{36}}',    [PlanningController::class, 'findOne'], [RequireAuth::class]);
$router->patch('/plannings/{id:[0-9a-f-]{36}}',  [PlanningController::class, 'update'], [RequireAuth::class]);
$router->delete('/plannings/{id:[0-9a-f-]{36}}', [PlanningController::class, 'delete'], [RequireAuth::class]);
$router->get('/plannings/{id:[0-9a-f-]{36}}/legs', [PlanningController::class, 'findLegs'], [RequireAuth::class, RouteRateLimit::class]);
$router->put('/plannings/{id:[0-9a-f-]{36}}/events/{eventId:[0-9a-f-]{36}}',
    [PlanningController::class, 'addEvent'], [RequireAuth::class]);
$router->delete('/plannings/{id:[0-9a-f-]{36}}/events/{eventId:[0-9a-f-]{36}}',
    [PlanningController::class, 'removeEvent'], [RequireAuth::class]);
