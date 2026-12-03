<?php
declare(strict_types=1);

namespace App\Model\Transit;

enum TransitMode: string
{
    case Metro = 'metro';
    case Train = 'train';
    case Tram = 'tram';
    case Bus = 'bus';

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
