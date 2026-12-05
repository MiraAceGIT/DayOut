<?php
declare(strict_types=1);

use App\Controller\Middleware\SessionAuthenticator;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Cache\FileCache;
use App\Core\Http\Authenticator;
use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\StreamHttpClient;
use App\Core\Mail\LogMailer;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Core\SystemClock;
use App\Model\Event\EventService;
use App\Model\Transit\IdfmClient;
use App\Model\Transit\LocalStopProvider;
use App\Model\Transit\OverpassClient;
use App\Model\Transit\TransitService;

/** @return Closure(Config): Container */
return static function (Config $config): Container {
    $container = new Container();
    $container->set(Config::class, static fn (): Config => $config);
    $container->set(Connection::class, static fn (): Connection => Database::connection($config));
    $container->set(Clock::class, static fn (): Clock => new SystemClock());
    $container->set(Mailer::class, static fn (Container $c): Mailer => $c->get(LogMailer::class));
    $container->set(HttpClient::class, static fn (): HttpClient => new StreamHttpClient());
    $container->set(FileCache::class, static fn (Container $c): FileCache => new FileCache($config->cachePath, $c->get(Clock::class)));
    $container->set(Authenticator::class, static fn (Container $c): Authenticator => $c->get(SessionAuthenticator::class));

    $container->set(TransitService::class, static fn (Container $c): TransitService => new TransitService(
        $c->get(EventService::class),
        $c->get(FileCache::class),
        $config->idfmApiKey !== null ? $c->get(IdfmClient::class) : null,
        $c->get(LocalStopProvider::class),
        $c->get(OverpassClient::class),
    ));

    return $container;
};
