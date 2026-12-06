<?php
declare(strict_types=1);

namespace App\Core\Validation;

use LogicException;

/**
 * Un DTO verifie ses invariants dans son constructeur : il n'existe jamais dans un etat invalide, quel que soit le
 * chemin qui le construit. Une violation est un bug ou une donnee corrompue (500, journalisee), pas une erreur du
 * client : celles-la sont levees avant, en 422, par fromArray. Les messages citent les champs, jamais les valeurs
 * (ni e-mail ni mot de passe dans les logs).
 */
final class Invariant
{
    /** @param array<string, string> $rules regles du Validator, appliquees aux proprietes publiques de l'objet */
    public static function check(object $dto, array $rules): void
    {
        try {
            Validator::check(get_object_vars($dto), $rules);
        } catch (ValidationException $e) {
            throw self::violation($dto, $e->errors);
        }
    }

    public static function that(object $dto, bool $condition, string $field, string $message): void
    {
        if (!$condition) {
            throw self::violation($dto, [$field => $message]);
        }
    }

    /**
     * @param array<mixed> $items
     * @param class-string $class
     */
    public static function listOf(object $dto, string $field, array $items, string $class): void
    {
        self::that($dto, array_is_list($items), $field, 'Must be a list');
        foreach ($items as $i => $item) {
            self::that($dto, $item instanceof $class, "$field.$i", "Must be a $class");
        }
    }

    /**
     * Trace [latitude, longitude] d'un itineraire.
     * @param array<mixed> $path
     */
    public static function path(object $dto, string $field, array $path): void
    {
        self::that($dto, array_is_list($path), $field, 'Must be a list');
        foreach ($path as $i => $point) {
            self::that($dto, is_array($point) && array_is_list($point) && count($point) === 2
                && is_float($point[0]) && abs($point[0]) <= 90 && is_float($point[1]) && abs($point[1]) <= 180,
                "$field.$i", 'Must be a [latitude, longitude] pair');
        }
    }

    /** @param array<string, string> $errors */
    private static function violation(object $dto, array $errors): LogicException
    {
        $fields = implode('; ', array_map(static fn (string $field, string $message): string => "$field: $message",
            array_keys($errors), $errors));
        return new LogicException('Invalid ' . $dto::class . " ($fields)");
    }
}
