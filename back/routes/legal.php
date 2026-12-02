<?php
declare(strict_types=1);

use App\Controller\LegalController;
use App\Core\Http\RequireAuth;
use App\Model\Enums\LegalPageType;

/** @var \App\Core\Router $router */
$router->get('/legal/{type:' . LegalPageType::ROUTE_PATTERN . '}',   [LegalController::class, 'findOne']);
$router->patch('/legal/{type:' . LegalPageType::ROUTE_PATTERN . '}', [LegalController::class, 'update'], [RequireAuth::class]);
