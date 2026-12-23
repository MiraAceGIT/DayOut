<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonSerializable;

/** Une absence relevee (back-office) et sa correction eventuelle. */
final readonly class AbsenceDto implements JsonSerializable
{
    public function __construct(
        public string $registrationId,
        public string $eventId,
        public string $eventTitle,
        public string $eventStartAt,
        public int $points,
        public ?string $correctionReason,
        public ?string $correctedAt,
    ) {
    }

    /** @param array<string, mixed> $row ligne de ReliabilityDao::findAbsences */
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['registration_id'],
            (string) $row['event_id'],
            (string) $row['event_title'],
            self::atom($row['event_start_at']),
            (int) $row['score_delta'],
            $row['correction_reason'] === null ? null : (string) $row['correction_reason'],
            $row['corrected_at'] === null ? null : self::atom($row['corrected_at']),
        );
    }

    /** @return array{registrationId: string, eventId: string, eventTitle: string, eventStartAt: string, points: int, corrected: bool, correctionReason: ?string, correctedAt: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'registrationId' => $this->registrationId,
            'eventId' => $this->eventId,
            'eventTitle' => $this->eventTitle,
            'eventStartAt' => $this->eventStartAt,
            'points' => $this->points,
            'corrected' => $this->correctedAt !== null,
            'correctionReason' => $this->correctionReason,
            'correctedAt' => $this->correctedAt,
        ];
    }

    private static function atom(mixed $value): string
    {
        return (new DateTimeImmutable((string) $value, new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM);
    }
}
