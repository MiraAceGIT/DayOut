<?php
declare(strict_types=1);

namespace App\Core\Http\Client;

interface HttpClient
{
    /**
     * Tout statut HTTP est renvoyé : l'appelant lit le corps d'erreur de l'API (ex. Navitia `no_solution` en 404).
     *
     * @param array<string, string> $headers
     * @throws HttpClientException réseau, délai dépassé ou réponse trop grosse ; le message ne contient jamais l'URL
     */
    public function get(string $url, array $headers, float $timeoutSeconds): HttpResponse;
}
