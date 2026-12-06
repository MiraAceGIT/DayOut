<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;
use App\Shared\Geo;

final readonly class RouteQuery
{
    /** ~10 m : assez pour l'itinéraire, sans transmettre la position exacte de l'utilisateur. */
    public const ORIGIN_DECIMALS = 4;

    /** `from` est deja arrondi : la position exacte de l'utilisateur ne sort jamais de cet objet (cache, logs, fournisseurs). */
    public function __construct(public TravelMode $mode, public GeoPoint $from)
    {
        Invariant::that($this, $from == $from->rounded(self::ORIGIN_DECIMALS), 'from',
            'Must be rounded to ' . self::ORIGIN_DECIMALS . ' decimals');
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return [
            'mode'    => 'required|string|in:' . implode(',', array_column(TravelMode::cases(), 'value')),
            'fromLat' => 'required|' . Geo::LATITUDE_RULE,
            'fromLng' => 'required|' . Geo::LONGITUDE_RULE,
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
