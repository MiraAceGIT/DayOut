<?php
declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Controller\HealthController;
use App\Core\Config;
use App\Core\Orm\Connection;
use App\Core\Request;
use PDO;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class HealthControllerTest extends TestCase
{
    private static function data(HealthController $controller, array $headers = []): array
    {
        return (array) self::payload($controller->index(new Request('GET', '/health', headers: $headers)))['data'];
    }

    /** Sans jeton valide, la base n'est meme pas contactee : rien a mesurer, rien a reveler. */
    public function testPublicHealthNeverTouchesTheDatabase(): void
    {
        $withToken = new HealthController(TestContainer::noDatabase(), new Config(healthToken: 'jeton-secret'));
        $this->assertSame(['api', 'time'], array_keys(self::data($withToken)));
        $this->assertSame(['api', 'time'], array_keys(self::data($withToken, ['x-health-token' => 'jeton-secreT'])));

        $withoutToken = new HealthController(TestContainer::noDatabase(), new Config());
        $this->assertSame(['api', 'time'], array_keys(self::data($withoutToken, ['x-health-token' => ''])), 'no token configured');
    }

    public function testTheMonitoringTokenRevealsTheDatabaseState(): void
    {
        $controller = new HealthController(new Connection(new PDO('sqlite::memory:')), new Config(healthToken: 'jeton-secret'));
        $data = self::data($controller, ['x-health-token' => 'jeton-secret']);
        $this->assertSame(['api' => 'up', 'db' => 'up'], array_intersect_key($data, ['api' => 1, 'db' => 1]));
    }
}
