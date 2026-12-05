<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Validator;

final readonly class JourneyQuery
{
    public const RULES = [
        'fromLat' => 'required|number|min:-90|max:90',
        'fromLng' => 'required|number|min:-180|max:180',
    ];

    /** ~10 m : assez pour l'itinéraire, sans transmettre la position exacte de l'utilisateur. */
    private const ORIGIN_DECIMALS = 4;

    public function __construct(public float $fromLat, public float $fromLng)
    {
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check($query, self::RULES);

        return new self(
            round((float) $clean['fromLat'], self::ORIGIN_DECIMALS),
            round((float) $clean['fromLng'], self::ORIGIN_DECIMALS),
        );
    }
}
