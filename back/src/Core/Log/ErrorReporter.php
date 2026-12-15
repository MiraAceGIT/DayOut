<?php
declare(strict_types=1);

namespace App\Core\Log;

use Sentry\Integration\EnvironmentIntegration;
use Sentry\Integration\FrameContextifierIntegration;
use Sentry\Severity;
use Sentry\State\IsolationScope;
use Sentry\Transport\TransportInterface;
use Throwable;

use function Sentry\captureException;
use function Sentry\captureMessage;
use function Sentry\init;
use function Sentry\withIsolationScope;

/**
 * Envoie a Sentry les erreurs qui deviennent un 500 (ExceptionRenderer, ErrorHandler).
 * Sans SENTRY_DSN, ne fait rien. Les erreurs metier (4xx) n'y vont pas : elles restent dans les logs.
 */
final class ErrorReporter
{
    private static bool $enabled = false;

    /** @param TransportInterface|null $transport remplace l'envoi HTTP (tests) */
    public static function configure(?string $dsn, string $environment, string $appRoot, ?TransportInterface $transport = null): void
    {
        self::$enabled = $dsn !== null;
        if (!self::$enabled) {
            return;
        }
        init([
            'dsn' => $dsn,
            'environment' => $environment,
            // Pas d'ecouteurs d'erreurs propres a Sentry (ErrorHandler reste seul) ni de donnees de requete
            // (IP, cookies, corps) : seulement la pile d'appels et la version de PHP.
            'default_integrations' => false,
            'integrations' => [new FrameContextifierIntegration(), new EnvironmentIntegration()],
            'prefixes' => [$appRoot],
            'in_app_exclude' => [$appRoot . '/vendor'],
            // Envoye pendant la reponse 500 : Sentry injoignable ne doit pas la bloquer.
            'http_connect_timeout' => 1,
            'http_timeout' => 2,
            'transport' => $transport,
        ]);
    }

    public static function disable(): void
    {
        self::$enabled = false;
    }

    public static function exception(Throwable $e): void
    {
        self::send(static fn () => captureException($e));
    }

    public static function fatal(string $message): void
    {
        self::send(static fn () => captureMessage($message, Severity::fatal()));
    }

    /** @param callable(): mixed $capture */
    private static function send(callable $capture): void
    {
        if (!self::$enabled) {
            return;
        }
        try {
            withIsolationScope(static function (IsolationScope $scope) use ($capture): void {
                // Meme identifiant que les logs et l'en-tete X-Request-Id : on retrouve la requete des deux cotes.
                $scope->setTag('request_id', Log::requestId());
                $capture();
            });
        } catch (Throwable $e) {
            Log::warning('Error not sent to Sentry', ['exception' => $e]);
        }
    }
}
