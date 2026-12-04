<?php
declare(strict_types=1);

namespace App\Model\Transit;

/**
 * Interface pour les fournisseurs d'arrêts de transport.
 */
interface TransitStopProvider
{
    /**
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     * @throws TransitException
     */
    public function stopsAround(float $lat, float $lng): array;
}
