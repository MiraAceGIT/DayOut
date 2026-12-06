<?php
declare(strict_types=1);

use App\Controller\FaqController;
use App\Core\Http\RequireAuth;

/** @var \App\Core\Router $router */
$router->get('/faq',             [FaqController::class, 'findMany']);
$router->get('/faq/{id:[0-9a-f-]{36}}',     [FaqController::class, 'findOne']);
$router->post('/faq',            [FaqController::class, 'create'], [RequireAuth::class]);
$router->patch('/faq/{id:[0-9a-f-]{36}}',   [FaqController::class, 'update'], [RequireAuth::class]);
$router->delete('/faq/{id:[0-9a-f-]{36}}',  [FaqController::class, 'delete'], [RequireAuth::class]);

// Back-office (vues admin sous /admin/...) : toutes les questions, masquees comprises.
$router->get('/admin/faq',       [FaqController::class, 'findAll'], [RequireAuth::class]);
