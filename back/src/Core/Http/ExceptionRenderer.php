<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use App\Core\HttpException;
use App\Core\Log\Log;
use App\Core\Response;
use App\Core\Validation\ValidationException;
use PDOException;
use Throwable;

final class ExceptionRenderer
{
    public static function render(Throwable $e, string $instance = ''): Response
    {
        if ($e instanceof PDOException) {
            $mapped = DbErrorMapper::toHttpException($e);
            if ($mapped !== null) {
                // errno seul : le message natif de MariaDB peut citer la valeur refusee (email en doublon...).
                Log::info('Database rule violated', ['errno' => (int) ($e->errorInfo[1] ?? 0), 'code' => $mapped->errorCode]);
                $e = $mapped;
            }
        }
        $requestId = Log::requestId();
        if ($e instanceof HttpException) {
            $response = Response::problem($e->status, $e->errorCode, $e->getMessage(), $instance, $requestId, [], $e->details);
            foreach ($e->headers as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
            return $response;
        }
        if ($e instanceof ValidationException) {
            return Response::problem(422, 'VALIDATION_ERROR', $e->getMessage(), $instance, $requestId, self::fieldErrors($e->errors));
        }
        if ($e instanceof BusinessException) {
            Log::info('Business rule violated', ['class' => $e::class, 'code' => $e->errorCode] + $e->details + $e->context);
            $response = Response::problem(self::statusFor($e->kind), $e->errorCode, $e->getMessage(), $instance, $requestId, [], $e->details);
            // RFC 9110 : un 401 dit comment s'authentifier, un 503 quand revenir.
            return match (true) {
                $e->kind === ErrorKind::Unauthorized => $response->withHeader('WWW-Authenticate', 'Bearer'),
                $e->kind === ErrorKind::Unavailable && is_int($e->details['retryAfter'] ?? null)
                    => $response->withHeader('Retry-After', (string) $e->details['retryAfter']),
                default => $response,
            };
        }

        Log::error('Unhandled exception', ['exception' => $e]);
        return Response::problem(500, 'INTERNAL_ERROR', 'Something went wrong', $instance, $requestId);
    }

    /**
     * @param array<string, string> $errors
     * @return list<array{field: string, message: string}>
     */
    private static function fieldErrors(array $errors): array
    {
        $list = [];
        foreach ($errors as $field => $message) {
            $list[] = ['field' => (string) $field, 'message' => $message];
        }
        return $list;
    }

    private static function statusFor(ErrorKind $kind): int
    {
        return match ($kind) {
            ErrorKind::NotFound  => 404,
            ErrorKind::Forbidden => 403,
            ErrorKind::Conflict  => 409,
            ErrorKind::Invalid   => 422,
            ErrorKind::Gone      => 410,
            ErrorKind::Unavailable => 503,
            ErrorKind::Unauthorized => 401,
        };
    }
}
