<?php
declare(strict_types=1);

use App\Controller\Middleware\LoginAttemptRateLimit;
use App\Controller\Middleware\LoginRateLimit;
use App\Controller\VerificationLinkController;

/** @var \App\Core\Router $router */
$router->post('/verification-links', [VerificationLinkController::class, 'create'], [LoginAttemptRateLimit::class, LoginRateLimit::class]);
