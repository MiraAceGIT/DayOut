<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Validator;

final readonly class RouteQuery
{
    /** ~10 m : assez pour l'itinéraire, sans transmettre la position exacte de l'utilisateur. */
    public const ORIGIN_DECIMALS = 4;

    public function __construct(public TravelMode $mode, public GeoPoint $from)
    {
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return [
            'mode'    => 'required|string|in:' . implode(',', array_column(TravelMode::cases(), 'value')),
            'fromLat' => 'required|number|min:-90|max:90',
            'fromLng' => 'required|number|min:-180|max:180',
        ];
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check($query, self::rules());

        return new self(
            TravelMode::from((string) $clean['mode']),
            (new GeoPoint((float) $clean['fromLat'], (float) $clean['fromLng']))->rounded(self::ORIGIN_DECIMALS),
        );
    }
}
