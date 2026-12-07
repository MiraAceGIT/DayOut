<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;
use App\Model\Route\TravelMode;

final readonly class PlanningCreateDto
{
    public const NAME_RULE = 'required|string|max:120';

    /** @return array<string, string> */
    public static function rules(): array
    {
        return [
            'name'       => self::NAME_RULE,
            'day'        => 'required|date',
            'travelMode' => 'string|in:' . implode(',', array_column(TravelMode::cases(), 'value')),
        ];
    }

    public function __construct(
        public string $name,
        public string $day,
        public TravelMode $travelMode = TravelMode::Transit,
    ) {
        Invariant::check($this, array_intersect_key(self::rules(), ['name' => 1, 'day' => 1]));
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::rules());

        return new self(
            name: trim($clean['name']),
            day: $clean['day'],
            travelMode: TravelMode::from($clean['travelMode'] ?? TravelMode::Transit->value),
        );
    }
}
