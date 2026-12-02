<?php
declare(strict_types=1);

namespace App\Model\Event;

enum EventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Cancelled = 'cancelled';
    case Archived = 'archived';

    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Published;
    }

    public function isDeletable(): bool
    {
        return $this === self::Draft;
    }

    public function requiredFrom(): ?self
    {
        return match ($this) {
            self::Published => self::Draft,
            self::Cancelled => self::Published,
            default         => null,
        };
    }
}
