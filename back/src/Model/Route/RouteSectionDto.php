<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class RouteSectionDto implements JsonSerializable
{
    /** @param list<array{float, float}> $path [latitude, longitude] */
    public function __construct(
        public SectionType $type,
        public int $durationSeconds,
        public ?int $distanceMeters = null,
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
        Invariant::check($this, [
            'durationSeconds' => 'int|min:0',
            'distanceMeters'  => 'nullable|int|min:0',
            'stopCount'       => 'int|min:0',
        ]);
        Invariant::path($this, 'path', $path);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'type'            => $this->type->value,
            'durationSeconds' => $this->durationSeconds,
            'distanceMeters'  => $this->distanceMeters,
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

    /** @param array<string, mixed> $data forme de jsonSerialize() (relue depuis le cache) */
    public static function fromArray(array $data): self
    {
        return new self(
            SectionType::from((string) $data['type']),
            (int) $data['durationSeconds'],
            isset($data['distanceMeters']) ? (int) $data['distanceMeters'] : null,
            isset($data['mode']) ? TransitMode::from((string) $data['mode']) : null,
            isset($data['line']) ? (string) $data['line'] : null,
            isset($data['color']) ? (string) $data['color'] : null,
            isset($data['textColor']) ? (string) $data['textColor'] : null,
            isset($data['direction']) ? (string) $data['direction'] : null,
            isset($data['from']) ? (string) $data['from'] : null,
            isset($data['to']) ? (string) $data['to'] : null,
            (int) $data['stopCount'],
            array_values(array_map(static fn (mixed $p): array => [(float) $p[0], (float) $p[1]], (array) $data['path'])),
        );
    }
}
