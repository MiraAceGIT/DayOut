<?php
declare(strict_types=1);

use App\Controller\AdminController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;

/** @var \App\Core\Router $router */
$router->get('/admin/stats',                          [AdminController::class, 'stats'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->get('/admin/users',                          [AdminController::class, 'findUsers'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->patch('/admin/users/{id:[0-9a-f-]{36}}',     [AdminController::class, 'updateUser'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->delete('/admin/users/{id:[0-9a-f-]{36}}',    [AdminController::class, 'deleteUser'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->get('/admin/users/{id:[0-9a-f-]{36}}/absences', [AdminController::class, 'findAbsences'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->post('/admin/users/{id:[0-9a-f-]{36}}/absences/{registrationId:[0-9a-f-]{36}}/correction',
    [AdminController::class, 'correctAbsence'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
