<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
use JsonSerializable;

/**
 * Suivi des inscrits (SCRUM-77) : l'evenement complet (places, `registeredCount`, et les statistiques de
 * billetterie quand EventDto les porte) et ses inscriptions actives, de la plus ancienne a la plus recente.
 */
final readonly class EventRegistrantsDto implements JsonSerializable
{
    /** @param list<RegistrantDto> $items */
    public function __construct(
        public EventDto $event,
        public array $items,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'event' => $this->event,
            'items' => $this->items,
        ];
    }
}
