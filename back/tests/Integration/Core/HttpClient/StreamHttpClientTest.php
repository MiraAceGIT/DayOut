<?php
declare(strict_types=1);

namespace Tests\Integration\Core\HttpClient;

use App\Core\HttpClient\HttpClientException;
use App\Core\HttpClient\StreamHttpClient;
use Tests\TestCase;

/** Contre le serveur de test : vraie pile HTTP de PHP, sans réseau externe. */
final class StreamHttpClientTest extends TestCase
{
    private static function url(string $path): string
    {
        return rtrim((string) getenv('TEST_BASE_URL'), '/') . $path;
    }

    public function testReturnsTheStatusAndBodyEvenForAnError(): void
    {
        $client = new StreamHttpClient();

        $ok = $client->get(self::url('/health'), [], 5.0);
        $this->assertSame(200, $ok->status);
        $this->assertTrue($ok->isSuccess());
        $this->assertSame('up', $ok->json()['data']['api'] ?? null);

        $missing = $client->get(self::url('/v1/nope'), [], 5.0);
        $this->assertSame([404, false, 'NOT_FOUND'], [$missing->status, $missing->isSuccess(), $missing->json()['code'] ?? null]);
    }

    public function testANetworkErrorNamesTheHostButNeverTheUrl(): void
    {
        $e = $this->assertThrows(HttpClientException::class,
            fn () => (new StreamHttpClient())->get('http://127.0.0.1:9/route?from=2.336400;48.860600', [], 2.0));

        $this->assertStringContains('127.0.0.1', $e->getMessage());
        $this->assertStringNotContains('48.86', $e->getMessage());
        $this->assertStringNotContains('route?', $e->getMessage());
    }
}
