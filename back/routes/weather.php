<?php
declare(strict_types=1);

use App\Controller\WeatherController;
use App\Core\Router;

/** @var Router $router */
$router->get('/events/{id:[0-9a-f-]{36}}/weather', [WeatherController::class, 'findForEvent']);
