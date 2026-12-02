<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Log\Log;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Response;
use Throwable;

final class HealthController extends Controller
{
    public const TOKEN_HEADER = 'X-Health-Token';

    public function __construct(
        private readonly Connection $db,
        private readonly Config $config,
    ) {
    }

    public function index(Request $request): Response
    {
        $data = ['api' => 'up'];
        if ($this->isMonitoring($request)) {
            $data['db'] = $this->databaseState();
        }
        $data['time'] = gmdate(DATE_ATOM);

        return $this->ok($data);
    }

    private function isMonitoring(Request $request): bool
    {
        $expected = $this->config->healthToken;
        $given = $request->header(self::TOKEN_HEADER);
        // hash_equals : comparaison en temps constant.
        return $expected !== null && $given !== null && hash_equals($expected, $given);
    }

    private function databaseState(): string
    {
        try {
            $this->db->scalar('SELECT 1');
            return 'up';
        } catch (Throwable $e) {
            Log::error('Health check: database unreachable', ['exception' => $e]);
            return 'down';
        }
    }
}
