<?php
declare(strict_types=1);

use App\Controller\Middleware\RouteRateLimit;
use App\Controller\PlanningController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;

/** @var \App\Core\Router $router */
$member = RequireRole::only(Role::Participant->value, Role::Creator->value);

$router->get('/plannings',                  [PlanningController::class, 'findMany'], [RequireAuth::class, $member]);
$router->post('/plannings',                 [PlanningController::class, 'create'], [RequireAuth::class, $member]);
$router->get('/plannings/{id:[0-9a-f-]{36}}',    [PlanningController::class, 'findOne'], [RequireAuth::class, $member]);
$router->patch('/plannings/{id:[0-9a-f-]{36}}',  [PlanningController::class, 'update'], [RequireAuth::class, $member]);
$router->delete('/plannings/{id:[0-9a-f-]{36}}', [PlanningController::class, 'delete'], [RequireAuth::class, $member]);
$router->get('/plannings/{id:[0-9a-f-]{36}}/legs', [PlanningController::class, 'findLegs'], [RequireAuth::class, $member, RouteRateLimit::class]);
$router->put('/plannings/{id:[0-9a-f-]{36}}/events/{eventId:[0-9a-f-]{36}}',
    [PlanningController::class, 'addEvent'], [RequireAuth::class, $member]);
$router->delete('/plannings/{id:[0-9a-f-]{36}}/events/{eventId:[0-9a-f-]{36}}',
    [PlanningController::class, 'removeEvent'], [RequireAuth::class, $member]);
