<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use JsonSerializable;

/** Fiche fiabilite d'un membre pour le back-office : score chiffre, niveau, pause et absences. */
final readonly class AdminReliabilityDto implements JsonSerializable
{
    /** @param list<AbsenceDto> $absences */
    public function __construct(
        public int $score,
        public ReliabilityLevel $level,
        public ?string $pausedUntil,
        public array $absences,
    ) {
    }

    /** @return array{score: int, level: string, pausedUntil: ?string, absences: list<AbsenceDto>} */
    public function jsonSerialize(): array
    {
        return [
            'score' => $this->score,
            'level' => $this->level->value,
            'pausedUntil' => $this->pausedUntil,
            'absences' => $this->absences,
        ];
    }
}
