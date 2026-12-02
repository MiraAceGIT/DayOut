<?php
declare(strict_types=1);

namespace App\Model\Enums;

/** Pages legales editables (`/legal/{type}`) ; une seule gestion pour les CGU et les mentions legales. */
enum LegalPageType: string
{
    case Cgu = 'cgu';
    case Mentions = 'mentions';

    /** Valeurs pour une regex de route ou une regle `in:`. */
    public const ROUTE_PATTERN = 'cgu|mentions';

    /** Cle de `legal_pages.slug` : le seed nomme les mentions `mentions-legales`. */
    public function slug(): string
    {
        return match ($this) {
            self::Cgu      => 'cgu',
            self::Mentions => 'mentions-legales',
        };
    }
}
