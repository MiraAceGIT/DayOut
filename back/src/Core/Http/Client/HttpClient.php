<?php
declare(strict_types=1);

namespace App\Core\Http\Client;

interface HttpClient
{
    /**
     * @param array<string, string> $fields
     * @throws HttpClientException reseau, delai depasse, statut hors 2xx ou reponse trop grosse
     */
    public function postForm(string $url, array $fields, float $timeoutSeconds): string;

    /**
     * @param array<string, string> $headers
     * @throws HttpClientException reseau, delai depasse, statut hors 2xx ou reponse trop grosse
     */
    public function get(string $url, array $headers, float $timeoutSeconds): string;
}
