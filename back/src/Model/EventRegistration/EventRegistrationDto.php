<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
use JsonSerializable;

final readonly class EventRegistrationDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $status,
        public string $registeredAt,
        public string $checkInToken,
        public EventDto $event,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'id'           => $this->id,
            'status'       => $this->status,
            'registeredAt' => $this->registeredAt,
            'checkInToken' => $this->checkInToken,
            'event'        => $this->event,
        ];
    }
}
