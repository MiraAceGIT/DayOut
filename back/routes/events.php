<?php
declare(strict_types=1);

use App\Controller\EventController;
use App\Controller\Middleware\PublicSearchRateLimit;
use App\Controller\TransitController;
use App\Core\Http\RequireAuth;

/** @var \App\Core\Router $router */

$router->get('/events',          [EventController::class, 'findMany'], [PublicSearchRateLimit::class]);
$router->get('/events/{id:[0-9a-f-]{36}}', [EventController::class, 'findOne']);
$router->get('/events/{id:[0-9a-f-]{36}}/transit-stops', [TransitController::class, 'findNearEvent'], [PublicSearchRateLimit::class]);
$router->get('/events/{id:[0-9a-f-]{36}}/journey', [TransitController::class, 'findJourney'], [PublicSearchRateLimit::class]);
$router->post('/events',            [EventController::class, 'create'], [RequireAuth::class]);
$router->patch('/events/{id:[0-9a-f-]{36}}',  [EventController::class, 'update'], [RequireAuth::class]);
$router->delete('/events/{id:[0-9a-f-]{36}}', [EventController::class, 'delete'], [RequireAuth::class]);
