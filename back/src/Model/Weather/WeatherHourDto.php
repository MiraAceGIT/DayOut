<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Core\Validation\Invariant;
use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;

final readonly class WeatherHourDto implements JsonSerializable
{
    public function __construct(
        public DateTimeImmutable $time,
        public int $weatherCode,
        public int $temperature,
        public int $precipitationProbability,
    ) {
        Invariant::check($this, ['weatherCode' => 'int|min:0', 'precipitationProbability' => 'int|min:0|max:100']);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'time'                     => $this->time->format(DateTimeInterface::ATOM),
            'weatherCode'              => $this->weatherCode,
            'temperature'              => $this->temperature,
            'precipitationProbability' => $this->precipitationProbability,
        ];
    }
}
