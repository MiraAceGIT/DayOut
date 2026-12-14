<?php
declare(strict_types=1);

use App\Controller\EventController;
use App\Controller\Middleware\PublicSearchRateLimit;
use App\Controller\Middleware\RouteRateLimit;
use App\Controller\RouteController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;
use App\Controller\PaidEventClickController;

/** @var \App\Core\Router $router */

$router->get('/events',          [EventController::class, 'findMany'], [PublicSearchRateLimit::class]);
$router->get('/events/mine',     [EventController::class, 'findMine'], [RequireAuth::class]);
$router->get('/events/mine/{id:[0-9a-f-]{36}}', [EventController::class, 'findMineById'], [RequireAuth::class]);
$router->get('/events/{id:[0-9a-f-]{36}}', [EventController::class, 'findOne']);
$router->get('/events/{id:[0-9a-f-]{36}}/routes', [RouteController::class, 'findToEvent'], [RouteRateLimit::class]);
$router->post('/events',            [EventController::class, 'create'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
$router->patch('/events/{id:[0-9a-f-]{36}}',  [EventController::class, 'update'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
$router->delete('/events/{id:[0-9a-f-]{36}}', [EventController::class, 'delete'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
$router->put('/events/{id:[0-9a-f-]{36}}/cover', [EventController::class, 'updateCover'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
$router->post('/events/{id:[0-9a-f-]{36}}/ticket-click', [PaidEventClickController::class, 'record'], [RequireAuth::class]);
