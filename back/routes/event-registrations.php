<?php
declare(strict_types=1);

use App\Controller\EventRegistrationController;
use App\Core\Http\RequireAuth;

$router->get('/events/{id:[0-9a-f-]{36}}/registration',    [EventRegistrationController::class, 'findOne'],      [RequireAuth::class]);
$router->post('/events/{id:[0-9a-f-]{36}}/registration',   [EventRegistrationController::class, 'create'],       [RequireAuth::class]);
$router->delete('/events/{id:[0-9a-f-]{36}}/registration', [EventRegistrationController::class, 'delete'],       [RequireAuth::class]);
$router->get('/me/registrations',                          [EventRegistrationController::class, 'findUpcoming'], [RequireAuth::class]);
