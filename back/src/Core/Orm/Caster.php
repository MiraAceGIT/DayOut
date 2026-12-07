<?php
declare(strict_types=1);

namespace App\Core\Orm;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LogicException;

final class Caster
{
    /** @param array<string, string> $casts */
    public static function apply(array $row, array $casts, string $owner): array
    {
        foreach ($casts as $column => $type) {
            if (!array_key_exists($column, $row) || $row[$column] === null) {
                continue;
            }
            $row[$column] = self::cast($row[$column], $type, "$owner::$column");
        }
        return $row;
    }

    public static function cast(mixed $value, string $type, string $context): mixed
    {
        return match ($type) {
            'string'   => (string) $value,
            'int'      => (int) $value,
            'float'    => (float) $value,
            'bool'     => (bool) $value,
            'datetime' => (new DateTimeImmutable((string) $value, new DateTimeZone('UTC')))
                ->format(DateTimeInterface::ATOM),
            'json'     => json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR),
            default    => throw new LogicException("Unknown cast '$type' on $context"),
        };
    }
}
