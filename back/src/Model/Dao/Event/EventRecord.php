<?php
declare(strict_types=1);

namespace App\Model\Dao\Event;

use App\Model\Enums\EventStatus;

final readonly class EventRecord
{
    public function __construct(
        public int $id,
        public int $creatorId,
        public EventStatus $status,
        public string $startAt,
        public string $endAt,
        public bool $isPaid,
        public int $priceCents,
        public int $registeredCount,
        public ?string $externalTicketUrl = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id:              $row['id'],
            creatorId:       $row['creator_id'],
            status:          EventStatus::from($row['status']),
            startAt:         $row['start_at'],
            endAt:           $row['end_at'],
            isPaid:          $row['is_paid'],
            priceCents:      $row['price_cents'],
            registeredCount: $row['registered_count'],
            externalTicketUrl: $row['external_ticket_url'],
        );
    }
}
