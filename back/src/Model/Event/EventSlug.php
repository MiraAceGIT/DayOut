<?php
declare(strict_types=1);

namespace App\Model\Event;

/** Slug d'un event, genere par le serveur depuis le titre : « Soirée de rentrée » -> soiree-de-rentree, puis -2, -3... */
final class EventSlug
{
    private const MAX_BASE = 180;

    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss',
    ];

    public static function base(string $title): string
    {
        $ascii = strtr(mb_strtolower($title), self::ACCENTS);
        $base = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), 0, self::MAX_BASE), '-');

        return $base === '' ? 'evenement' : $base;
    }

    /** Premier slug libre : `base`, sinon `base-2`, `base-3`... @param list<string> $taken */
    public static function firstFree(string $base, array $taken): string
    {
        $taken = array_flip($taken);
        $slug = $base;
        for ($n = 2; isset($taken[$slug]); $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
