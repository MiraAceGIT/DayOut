<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class WeatherDto implements JsonSerializable
{
    /** Licence CC BY 4.0 d'Open-Meteo : le credit doit etre affiche a cote des donnees. */
    public const SOURCE = ['name' => 'Open-Meteo', 'url' => 'https://open-meteo.com/'];

    /** @param list<WeatherDayDto> $days vide sauf pour le statut forecast */
    public function __construct(
        public WeatherStatus $status,
        public bool $isOutdoor,
        public ?string $availableFrom = null,
        public array $days = [],
    ) {
        Invariant::check($this, ['availableFrom' => 'nullable|date']);
        Invariant::that($this, ($status === WeatherStatus::TooFar) === ($availableFrom !== null), 'availableFrom', 'Only for too_far');
        Invariant::listOf($this, 'days', $days, WeatherDayDto::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'status'        => $this->status->value,
            'isOutdoor'     => $this->isOutdoor,
            'availableFrom' => $this->availableFrom,
            'days'          => $this->days,
            'source'        => self::SOURCE,
        ];
    }
}
