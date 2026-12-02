<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Container;
use App\Core\Router;

final class AppRouter
{
    /** Routes de l'application, comme public/index.php avec DOCS_ENABLED : routes/api.php (/health, /v1/...) puis docs. */
    public static function load(?Container $container = null): Router
    {
        $router = new Router($container ?? TestContainer::create());
        require APP_ROOT . '/routes/api.php';
        require APP_ROOT . '/routes/docs.php';
        return $router;
    }
}
