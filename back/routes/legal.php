<?php
declare(strict_types=1);

use App\Controller\LegalController;
use App\Core\Http\RequireAuth;
use App\Core\Http\RequireRole;
use App\Core\Router;
use App\Model\User\Role;

/** @var Router $router */
$router->get('/legal/{slug:[a-z0-9-]+}', [LegalController::class, 'show']);
// Back-office des pages legales (SCRUM-80 : CGU) : meme route pour chaque page, par son slug.
$router->patch('/legal/{slug:[a-z0-9-]+}', [LegalController::class, 'update'], [RequireAuth::class, new RequireRole(Role::Admin->value)]);
