<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
use JsonSerializable;

/**
 * Suivi des inscrits (SCRUM-77) : l'evenement complet (places, `registeredCount`, et pour un evenement payant les
 * statistiques de billetterie quand EventDto les porte, SCRUM-76) et ses inscriptions actives, de la plus ancienne a
 * la plus recente. `presenceRecorded` : evenement gratuit termine, chaque inscrit a alors sa presence.
 */
final readonly class EventRegistrantsDto implements JsonSerializable
{
    /** @param list<RegistrantDto> $items */
    public function __construct(
        public EventDto $event,
        public bool $presenceRecorded,
        public array $items,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'event'            => $this->event,
            'presenceRecorded' => $this->presenceRecorded,
            'items'            => $this->items,
        ];
    }
}
