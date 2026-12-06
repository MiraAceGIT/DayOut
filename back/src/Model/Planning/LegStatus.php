<?php
declare(strict_types=1);

namespace App\Model\Planning;

enum LegStatus: string
{
    case Ok = 'ok';
    /** Arrivee a l'heure, mais avec moins de TIGHT_MARGIN_SECONDS de marge. */
    case Tight = 'tight';
    /** Le trajet dure plus longtemps que le temps libre entre les deux evenements. */
    case Late = 'late';
    /** Le suivant commence avant la fin du precedent. */
    case Overlap = 'overlap';
    /** Un des deux lieux n'a pas de coordonnees : trajet inconnu. */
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
