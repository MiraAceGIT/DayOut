<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route\Provider;

use App\Core\Cache\FileCache;
use App\Model\Route\Provider\CircuitBreaker;
use App\Model\Route\RouteException;
use Tests\Support\FixedClock;
use Tests\TestCase;

final class CircuitBreakerTest extends TestCase
{
    public function testOpensAfterRepeatedOutagesThenRetriesOnceTheDelayIsOver(): void
    {
        $clock = new FixedClock();
        $circuit = new CircuitBreaker(new FileCache(getenv('TEST_TMP_DIR') . '/circuit-' . bin2hex(random_bytes(4)), $clock), $clock);
        $calls = 0;
        $outage = function () use (&$calls): never {
            $calls++;
            throw RouteException::unavailable('down');
        };

        for ($i = 0; $i < 4; $i++) {
            $this->assertThrows(RouteException::class, fn () => $circuit->call('prim', $outage));
        }
        $this->assertSame(3, $calls, 'the 4th call is refused without reaching the provider');

        $this->assertThrows(RouteException::class, fn () => $circuit->call('prim', static fn (): never => throw RouteException::notFound()));
        $this->assertSame(3, $calls);

        $clock->advance('PT61S');
        $this->assertSame('ok', $circuit->call('prim', static fn (): string => 'ok'));
        $this->assertSame('osrm', $circuit->call('osrm', static fn (): string => 'osrm'), 'each provider has its own circuit');
    }

    public function testANotFoundDoesNotCountAsAnOutage(): void
    {
        $clock = new FixedClock();
        $circuit = new CircuitBreaker(new FileCache(getenv('TEST_TMP_DIR') . '/circuit-' . bin2hex(random_bytes(4)), $clock), $clock);
        for ($i = 0; $i < 5; $i++) {
            $this->assertThrows(RouteException::class, fn () => $circuit->call('prim', static fn (): never => throw RouteException::notFound()));
        }
        $this->assertSame('ok', $circuit->call('prim', static fn (): string => 'ok'));
    }
}
