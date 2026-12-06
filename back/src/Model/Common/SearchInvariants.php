<?php
declare(strict_types=1);

namespace App\Model\Common;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use DateTimeImmutable;

/** Invariants partages par les requetes de recherche (FindQuery) et les parametres qu'elles donnent aux DAO (SearchParams). */
final class SearchInvariants
{
    public const MAX_LIST_ITEMS = 50;

    public const SLUG_RULE = 'slug|max:60';

    /**
     * UUID en minuscules : les colonnes d'id sont en ascii_bin, sensibles a la casse.
     * @param array<mixed>|null $ids
     */
    public static function ids(object $dto, string $field, ?array $ids): void
    {
        self::values($dto, $field, $ids, 'uuid');
        Invariant::that($dto, $ids === null || $ids === array_map(strtolower(...), $ids), $field, 'Must be lowercase UUIDs');
    }

    /** @param array<mixed>|null $slugs */
    public static function slugs(object $dto, string $field, ?array $slugs): void
    {
        self::values($dto, $field, $slugs, self::SLUG_RULE);
    }

    /** @param array<string, string> $sortMap */
    public static function sort(object $dto, PageRequest $page, array $sortMap): void
    {
        Invariant::that($dto, $page->sortBy === null || array_key_exists($page->sortBy, $sortMap), 'page.sortBy',
            'Must be a sort key of this resource: ' . implode(', ', array_keys($sortMap)));
    }

    public static function period(object $dto, ?DateTimeImmutable $from, ?DateTimeImmutable $to, string $field): void
    {
        Invariant::that($dto, $from === null || $to === null || $to > $from, $field, 'Must be after the start of the period');
    }

    /** Zone de recherche : centre et rayon ensemble, ou rien. */
    public static function area(object $dto, ?float $latitude, ?float $longitude, ?float $radiusKm, string $field): void
    {
        $given = count(array_filter([$latitude, $longitude, $radiusKm], static fn (?float $v): bool => $v !== null));
        Invariant::that($dto, $given === 0 || $given === 3, $field, 'Requires latitude, longitude and radius together');
    }

    /**
     * Absente (null), ou liste non vide de valeurs distinctes qui respectent la regle.
     * @param array<mixed>|null $values
     */
    private static function values(object $dto, string $field, ?array $values, string $rule): void
    {
        if ($values === null) {
            return;
        }
        Invariant::that($dto, array_is_list($values) && $values !== [] && count($values) <= self::MAX_LIST_ITEMS,
            $field, 'Must be a non-empty list of at most ' . self::MAX_LIST_ITEMS . ' items');
        Invariant::that($dto, count(array_unique($values, SORT_REGULAR)) === count($values), $field, 'Must not contain duplicates');
        foreach ($values as $i => $value) {
            try {
                Validator::check(['value' => $value], ['value' => 'required|string|' . $rule]);
            } catch (ValidationException $e) {
                Invariant::that($dto, false, "$field.$i", $e->errors['value']);
            }
        }
    }
}
