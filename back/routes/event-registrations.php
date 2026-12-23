<?php
declare(strict_types=1);

use App\Controller\EventRegistrationController;
use App\Controller\ReliabilityController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Model\User\Role;

/** @var \App\Core\Router $router */
$member = RequireRole::only(Role::Participant->value, Role::Creator->value);

$router->get('/events/{id:[0-9a-f-]{36}}/registration',    [EventRegistrationController::class, 'findMine'],     [RequireAuth::class, $member]);
$router->post('/events/{id:[0-9a-f-]{36}}/registration',   [EventRegistrationController::class, 'register'],     [RequireAuth::class, $member]);
$router->delete('/events/{id:[0-9a-f-]{36}}/registration', [EventRegistrationController::class, 'unregister'],   [RequireAuth::class, $member]);
$router->get('/me/registrations',                          [EventRegistrationController::class, 'findUpcoming'], [RequireAuth::class, $member]);
$router->get('/me/reliability',                            [ReliabilityController::class, 'findMine'],           [RequireAuth::class, $member]);
// Suivi des inscrits (SCRUM-77) : createur de l'evenement, ou admin (moderation, comme PATCH / DELETE d'un evenement).
$router->get('/events/{id:[0-9a-f-]{36}}/registrations',   [EventRegistrationController::class, 'findForEvent'], [RequireAuth::class, new RequireRole(Role::Creator->value)]);
