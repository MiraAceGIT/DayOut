<?php
declare(strict_types=1);

namespace App\Model\Transit;

enum TransitMode: string
{
    case Metro = 'metro';
    case Train = 'train';
    case Tram = 'tram';
    case Bus = 'bus';

    /** Colonne `mode` du référentiel IDFM « arrets-lignes » ; téléphériques et funiculaires ignorés. */
    public static function fromIdfm(string $mode): ?self
    {
        return match ($mode) {
            'Metro' => self::Metro,
            'RapidTransit', 'regionalRail', 'LocalTrain', 'RailShuttle' => self::Train,
            'Tramway' => self::Tram,
            'Bus' => self::Bus,
            default => null,
        };
    }

    /** `physical_mode` affiché par Navitia (« Métro », « RER », « Train Transilien », « Tramway », « Bus »…). */
    public static function fromNavitia(string $physicalMode): ?self
    {
        $mode = mb_strtolower($physicalMode);
        return match (true) {
            str_contains($mode, 'métro') || str_contains($mode, 'metro') => self::Metro,
            str_contains($mode, 'rer') || str_contains($mode, 'train') || str_contains($mode, 'transilien') => self::Train,
            str_contains($mode, 'tram') => self::Tram,
            str_contains($mode, 'bus') || str_contains($mode, 'navette') => self::Bus,
            default => null,
        };
    }

    /** @param array<string, string> $tags balises OpenStreetMap */
    public static function fromTags(array $tags): ?self
    {
        $railway = $tags['railway'] ?? null;
        $station = $tags['station'] ?? null;
        return match (true) {
            $station === 'subway' || ($tags['subway'] ?? null) === 'yes' => self::Metro,
            $station === 'light_rail' || $railway === 'tram_stop' || ($tags['tram'] ?? null) === 'yes' => self::Tram,
            $railway === 'station' || $railway === 'halt' => self::Train,
            ($tags['highway'] ?? null) === 'bus_stop' || ($tags['bus'] ?? null) === 'yes' => self::Bus,
            default => null,
        };
    }
}
