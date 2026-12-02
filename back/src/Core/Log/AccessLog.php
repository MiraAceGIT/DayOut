<?php
declare(strict_types=1);

namespace App\Core\Log;

final class AccessLog
{
    public static function register(float $startedAt): void
    {
        register_shutdown_function(static function () use ($startedAt): void {
            Log::info('HTTP request', [
                'status'     => (int) http_response_code(),
                'durationMs' => round((microtime(true) - $startedAt) * 1000, 1),
            ]);
        });
    }
}
