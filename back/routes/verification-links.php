<?php
declare(strict_types=1);

use App\Controller\Middleware\LoginAttemptRateLimit;
use App\Controller\Middleware\LoginRateLimit;
use App\Controller\VerificationLinkController;

/** @var \App\Core\Router $router */
// Verifie le mot de passe comme la connexion : memes compteurs d'echecs.
$router->post('/verification-links', [VerificationLinkController::class, 'create'], [LoginAttemptRateLimit::class, LoginRateLimit::class]);
