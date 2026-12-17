<?php
declare(strict_types=1);

use App\Controller\EventRegistrationController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;
/** @var \App\Core\Router $router */

$router->get('/events/{id:[0-9a-f-]{36}}/registration',    [EventRegistrationController::class, 'findMine'],     [RequireAuth::class]);
$router->post('/events/{id:[0-9a-f-]{36}}/registration',   [EventRegistrationController::class, 'register'],     [RequireAuth::class]);
$router->delete('/events/{id:[0-9a-f-]{36}}/registration', [EventRegistrationController::class, 'unregister'],   [RequireAuth::class]);
$router->get('/me/registrations',                          [EventRegistrationController::class, 'findUpcoming'], [RequireAuth::class]);
// Suivi des inscrits (SCRUM-77) : createur de l'evenement ou admin.
$router->get('/events/{id:[0-9a-f-]{36}}/registrations',   [EventRegistrationController::class, 'findForEvent'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
