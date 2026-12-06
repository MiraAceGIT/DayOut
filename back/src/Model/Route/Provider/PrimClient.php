<?php
declare(strict_types=1);

namespace App\Model\Route\Provider;

use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\HttpClient\HttpClientException;
use App\Model\Route\RouteException;

/** Calculateur PRIM (Île-de-France Mobilités, API Navitia) : authentification, délai et erreurs en un seul endroit. */
final class PrimClient
{
    private const TIMEOUT_SECONDS = 8.0;

    /** Erreurs Navitia qui veulent dire « pas de trajet », pas « service en panne ». */
    private const NO_ROUTE_ERRORS = ['no_solution', 'no_origin', 'no_destination', 'no_origin_nor_destination', 'date_out_of_bounds'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
    ) {
    }

    /**
     * @param array<string, string|int> $query
     * @return array<mixed>
     * @throws RouteException
     */
    public function get(string $path, array $query): array
    {
        $apiKey = $this->config->idfmApiKey ?? throw RouteException::unavailable('IDFM_API_KEY not configured');

        try {
            $response = $this->http->get($this->config->primUrl . $path . '?' . http_build_query($query), ['apiKey' => $apiKey], self::TIMEOUT_SECONDS);
        } catch (HttpClientException $e) {
            throw RouteException::unavailable($e->getMessage(), $e);
        }

        $json = $response->json();
        $errorId = is_array($json) && is_array($json['error'] ?? null) ? (string) ($json['error']['id'] ?? '') : null;
        if ($errorId !== null && in_array($errorId, self::NO_ROUTE_ERRORS, true)) {
            throw RouteException::notFound();
        }
        if (!$response->isSuccess() || !is_array($json) || $errorId !== null) {
            throw RouteException::unavailable("PRIM answered HTTP {$response->status}" . ($errorId ? " ($errorId)" : ''));
        }
        return $json;
    }
}
