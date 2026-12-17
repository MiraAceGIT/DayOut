<?php
declare(strict_types=1);

use App\Controller\ContactMessageController;
use App\Core\Http\Authenticate;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;

/** @var \App\Core\Router $router */
$router->post('/contact-messages', [ContactMessageController::class, 'create'], [Authenticate::class]);

// Back-office (vues admin sous /admin/...).
$router->get('/admin/contact-messages',                       [ContactMessageController::class, 'findMany'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->get('/admin/contact-messages/{id:[0-9a-f-]{36}}',    [ContactMessageController::class, 'findOne'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
$router->patch('/admin/contact-messages/{id:[0-9a-f-]{36}}',  [ContactMessageController::class, 'update'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
