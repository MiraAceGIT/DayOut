<?php
declare(strict_types=1);

namespace Tests\Integration\Core\Http;

use Tests\HttpTestCase;

final class KernelTest extends HttpTestCase
{
    public function testEveryResponseCarriesRequestIdAndSecurityHeaders(): void
    {
        foreach (['/health' => 'application/json; charset=utf-8', '/does-not-exist' => 'application/problem+json; charset=utf-8'] as $path => $type) {
            $response = $this->get($path);
            $this->assertTrue(preg_match('/^[0-9a-f]{16}$/', (string) $response->header('X-Request-Id')) === 1, "X-Request-Id on $path");
            $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
            $this->assertSame('DENY', $response->header('X-Frame-Options'));
            $this->assertStringContains("default-src 'none'", (string) $response->header('Content-Security-Policy'));
            $this->assertSame($type, $response->header('Content-Type'), $path);
        }
    }

    /** expose_php=On (defaut de PHP, et de XAMPP) ajoute X-Powered-By : Response::send() le retire. */
    public function testPhpVersionIsNotDisclosed(): void
    {
        foreach (['/health', '/does-not-exist', '/v1/events/1'] as $path) {
            $this->assertSame(null, $this->get($path)->header('X-Powered-By'), $path);
        }
        $this->assertSame(null, $this->get('/health')->header('Strict-Transport-Security'), 'no HSTS outside production');
    }
}
