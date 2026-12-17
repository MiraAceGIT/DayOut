<?php
declare(strict_types=1);

use App\Controller\EmailChangeController;
use App\Controller\Middleware\EmailVerificationRateLimit;

/** @var \App\Core\Router $router */
$router->post('/email-change-confirmations', [EmailChangeController::class, 'confirm'], [EmailVerificationRateLimit::class]);
