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
    /** En-tete qui porte HEALTH_TOKEN (supervision) : seul moyen de voir l'etat de la base. */
    public const TOKEN_HEADER = 'X-Health-Token';

    public function __construct(
        private readonly Connection $db,
        private readonly Config $config,
    ) {
    }

    /**
     * Public : l'API repond, rien de plus (ni la base ni son etat : inutile a un visiteur, utile a un attaquant).
     * Avec le bon jeton (HEALTH_TOKEN), l'etat de la base en plus ; sans jeton configure, jamais.
     */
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
        // hash_equals : duree de comparaison independante du contenu (pas de devinette caractere par caractere).
        return $expected !== null && $given !== null && hash_equals($expected, $given);
    }

    private function databaseState(): string
    {
        try {
            $this->db->scalar('SELECT 1');
            return 'up';
        } catch (Throwable $e) {
            // /health doit toujours repondre, meme BDD down.
            Log::error('Health check: database unreachable', ['exception' => $e]);
            return 'down';
        }
    }
}
