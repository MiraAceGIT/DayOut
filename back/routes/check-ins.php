<?php
declare(strict_types=1);

use App\Controller\CheckInController;
use App\Controller\Middleware\CheckInRateLimit;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;

/** @var \App\Core\Router $router */

$router->post('/events/{id:[0-9a-f-]{36}}/check-ins', [CheckInController::class, 'create'],
    [RequireAuth::class, new RequireRole(Role::Creator->value), CheckInRateLimit::class]);
