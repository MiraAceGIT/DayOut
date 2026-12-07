<?php
declare(strict_types=1);

use App\Controller\AdminController;
use App\Core\Http\RequireAuth;

/** @var \App\Core\Router $router */
$router->get('/admin/stats',                          [AdminController::class, 'stats'], [RequireAuth::class]);
$router->get('/admin/users',                          [AdminController::class, 'findUsers'], [RequireAuth::class]);
$router->patch('/admin/users/{id:[0-9a-f-]{36}}',     [AdminController::class, 'updateUser'], [RequireAuth::class]);
$router->delete('/admin/users/{id:[0-9a-f-]{36}}',    [AdminController::class, 'deleteUser'], [RequireAuth::class]);
