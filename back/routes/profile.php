<?php
declare(strict_types=1);

use App\Controller\Middleware\AvatarUploadRateLimit;
use App\Controller\Middleware\EmailChangeRateLimit;
use App\Controller\Middleware\PasswordCheckRateLimit;
use App\Controller\ProfileController;
use App\Core\Http\RequireAuth;

/** @var \App\Core\Router $router */
$router->get('/users/me',                    [ProfileController::class, 'findMine'], [RequireAuth::class]);
$router->patch('/users/me',                  [ProfileController::class, 'update'], [RequireAuth::class]);
$router->put('/users/me/avatar',             [ProfileController::class, 'updateAvatar'], [RequireAuth::class, AvatarUploadRateLimit::class]);
$router->delete('/users/me/avatar',          [ProfileController::class, 'deleteAvatar'], [RequireAuth::class]);
$router->put('/users/me/password',           [ProfileController::class, 'updatePassword'], [RequireAuth::class, PasswordCheckRateLimit::class]);
$router->post('/users/me/email-changes',     [ProfileController::class, 'createEmailChange'], [RequireAuth::class, EmailChangeRateLimit::class, PasswordCheckRateLimit::class]);
$router->post('/users/me/creator-request',   [ProfileController::class, 'createCreatorRequest'], [RequireAuth::class]);
$router->post('/users/me/deletion',          [ProfileController::class, 'delete'], [RequireAuth::class, PasswordCheckRateLimit::class]);
