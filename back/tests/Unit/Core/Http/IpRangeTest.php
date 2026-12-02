<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use App\Core\Http\IpRange;
use Tests\TestCase;

final class IpRangeTest extends TestCase
{
    /** Journal d'audit : reseau /24 (IPv4) ou /48 (IPv6), jamais l'adresse d'un abonne. */
    public function testAnonymizeKeepsOnlyTheNetwork(): void
    {
        $this->assertSame('203.0.113.0/24', IpRange::anonymize('203.0.113.77'));
        $this->assertSame('127.0.0.0/24', IpRange::anonymize('127.0.0.1'));
        $this->assertSame('2001:db8:85a3::/48', IpRange::anonymize('2001:db8:85a3:8d3:1319:8a2e:370:7348'));
        $this->assertSame('198.51.100.0/24', IpRange::anonymize('::ffff:198.51.100.4'), 'IPv4 seen as IPv6');
        $this->assertSame(null, IpRange::anonymize('pas-une-ip'));
        $this->assertSame(null, IpRange::anonymize(''));
    }
}
