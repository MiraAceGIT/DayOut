<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Core\Validation\Invariant;
use JsonSerializable;

/** Un jour de l'evenement. Sans prevision (trop loin ou donnee manquante), seuls date et availableFrom sont remplis. */
final readonly class WeatherDayDto implements JsonSerializable
{
    /** @param list<WeatherHourDto> $hours creneaux pendant l'evenement ce jour-la */
    public function __construct(
        public string $date,
        public bool $available,
        public ?string $availableFrom = null,
        public ?int $weatherCode = null,
        public ?int $temperatureMin = null,
        public ?int $temperatureMax = null,
        public ?int $precipitationProbability = null,
        public ?int $windSpeedMax = null,
        public bool $rainLikely = false,
        public array $hours = [],
    ) {
        Invariant::check($this, ['date' => 'date', 'availableFrom' => 'nullable|date',
            'precipitationProbability' => 'nullable|int|min:0|max:100', 'windSpeedMax' => 'nullable|int|min:0']);
        Invariant::that($this, !$available || $weatherCode !== null, 'weatherCode', 'Required when available');
        Invariant::listOf($this, 'hours', $hours, WeatherHourDto::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'date'                     => $this->date,
            'available'                => $this->available,
            'availableFrom'            => $this->availableFrom,
            'weatherCode'              => $this->weatherCode,
            'temperatureMin'           => $this->temperatureMin,
            'temperatureMax'           => $this->temperatureMax,
            'precipitationProbability' => $this->precipitationProbability,
            'windSpeedMax'             => $this->windSpeedMax,
            'rainLikely'               => $this->rainLikely,
            'hours'                    => $this->hours,
        ];
    }
}
