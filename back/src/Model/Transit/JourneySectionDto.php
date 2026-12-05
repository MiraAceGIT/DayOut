<?php
declare(strict_types=1);

namespace App\Model\Transit;

use JsonSerializable;

final readonly class JourneySectionDto implements JsonSerializable
{
    public const WALK = 'walk';
    public const TRANSIT = 'transit';
    public const TRANSFER = 'transfer';
    public const WAIT = 'wait';

    /** @param list<array{float, float}> $path [lat, lng] */
    public function __construct(
        public string $type,
        public int $durationSeconds,
        public ?TransitMode $mode = null,
        public ?string $line = null,
        public ?string $color = null,
        public ?string $textColor = null,
        public ?string $direction = null,
        public ?string $from = null,
        public ?string $to = null,
        public int $stopCount = 0,
        public array $path = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'type'            => $this->type,
            'durationSeconds' => $this->durationSeconds,
            'mode'            => $this->mode?->value,
            'line'            => $this->line,
            'color'           => $this->color,
            'textColor'       => $this->textColor,
            'direction'       => $this->direction,
            'from'            => $this->from,
            'to'              => $this->to,
            'stopCount'       => $this->stopCount,
            'path'            => $this->path,
        ];
    }
}
