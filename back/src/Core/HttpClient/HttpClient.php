<?php
declare(strict_types=1);

namespace App\Core\HttpClient;

interface HttpClient
{
    /**
     * @param array<string, string> $headers
     * @throws HttpClientException réseau, délai dépassé ou réponse trop grosse ; le message ne contient jamais l'URL
     */
    public function get(string $url, array $headers, float $timeoutSeconds): HttpResponse;
}
