<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use App\Model\Route\TravelMode;

/** Le jour ne change pas : les evenements deja ajoutes ne seraient plus forcement ce jour-la. */
final readonly class PlanningUpdateDto
{
    /** @return array<string, string> */
    public static function rules(): array
    {
        return Validator::forUpdate(array_intersect_key(PlanningCreateDto::rules(), ['name' => 1, 'travelMode' => 1]));
    }

    /** @param list<string> $provided */
    public function __construct(
        public array $provided = [],
        public ?string $name = null,
        public ?TravelMode $travelMode = null,
    ) {
        $rules = array_diff_key(self::rules(), ['travelMode' => 1]);
        Invariant::that($this, $provided !== [] && array_diff($provided, array_keys(self::rules())) === [], 'provided',
            'Must list at least one writable field');
        Invariant::check($this, array_intersect_key($rules, array_flip($provided)));
        Invariant::that($this, in_array('travelMode', $provided, true) === ($travelMode !== null), 'travelMode', 'Must match provided');
    }

    public static function fromArray(array $json): self
    {
        $rules = self::rules();
        $clean = Validator::check($json, $rules);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys($rules)) . ')');
        }

        return new self(
            provided: array_keys($clean),
            name: isset($clean['name']) ? trim($clean['name']) : null,
            travelMode: isset($clean['travelMode']) ? TravelMode::from($clean['travelMode']) : null,
        );
    }
}
