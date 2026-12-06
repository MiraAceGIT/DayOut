<?php
declare(strict_types=1);

namespace App\Model\Planning;

enum LegStatus: string
{
    case Ok = 'ok';
    case Tight = 'tight';
    case Late = 'late';
    case Overlap = 'overlap';
    case Unknown = 'unknown';

    public const TIGHT_MARGIN_SECONDS = 600;

    public static function of(int $gapSeconds, ?int $travelSeconds): self
    {
        return match (true) {
            $gapSeconds < 0 => self::Overlap,
            $travelSeconds === null => self::Unknown,
            $travelSeconds > $gapSeconds => self::Late,
            $travelSeconds > 0 && $gapSeconds - $travelSeconds < self::TIGHT_MARGIN_SECONDS => self::Tight,
            default => self::Ok,
        };
    }

    public function isConflict(): bool
    {
        return $this === self::Overlap || $this === self::Late;
    }
}
