<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
use App\Model\EventRegistration\Reliability\ReliabilityLevel;

final class EventRegistrationMapper
{
    public static function toDto(EventRegistrationRecord $registration, EventDto $event): EventRegistrationDto
    {
        return new EventRegistrationDto(
            id:           $registration->id,
            status:       $registration->status->value,
            registeredAt: $registration->registeredAt,
            event:        $event,
        );
    }

    /**
     * Ligne de EventRegistrationDao::findActiveRegistrantsByEvent ; presence seulement une fois relevee ;
     * niveau et score de fiabilite du membre (ReliabilityService::levelsAndScoresOf).
     *
     * @param array{level: ReliabilityLevel, score: int}|null $reliability
     */
    public static function toRegistrantDto(array $row, bool $withPresence, ?array $reliability): RegistrantDto
    {
        return new RegistrantDto(
            id:           $row['id'],
            firstName:    $row['first_name'],
            lastName:     $row['last_name'],
            school:       $row['school_name'],
            registeredAt: $row['registered_at'],
            presence:     $withPresence ? EventRegistrationDomainService::presenceOf(EventRegistrationStatus::from($row['status'])) : null,
            reliabilityLevel: $reliability['level']->value ?? null,
            reliabilityScore: $reliability['score'] ?? null,
        );
    }
}
