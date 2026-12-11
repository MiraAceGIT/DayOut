<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

final readonly class EventRegistrationRecord
{
    public function __construct(
        public string $id,
        public string $eventId,
        public string $userId,
        public EventRegistrationStatus $status,
        public string $registeredAt,
        public string $checkInToken,
        public ?string $checkedInAt = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id:           $row['id'],
            eventId:      $row['event_id'],
            userId:       $row['user_id'],
            status:       EventRegistrationStatus::from($row['status']),
            registeredAt: $row['registered_at'],
            checkInToken: $row['check_in_token'],
            checkedInAt:  $row['checked_in_at'],
        );
    }
}
