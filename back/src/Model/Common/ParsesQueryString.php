<?php
declare(strict_types=1);

namespace App\Model\Common;

use App\Core\Validation\ValidationException;
use DateTimeImmutable;

trait ParsesQueryString
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    /**
     * Regles des filtres texte et scalaires, appliquees aux proprietes : un filtre absent vaut null, un texte jamais vide.
     * @param array<string, string> $filters
     * @return array<string, string>
     */
    private static function filterInvariants(array $filters): array
    {
        return array_map(static fn (string $rule): string => 'nullable|' . (str_starts_with($rule, 'string') ? 'filled|' : '') . $rule, $filters);
    }

    /**
     * @param array<string, string> $sortMap
     * @return array<string, string>
     */
    private static function pageRules(array $sortMap): array
    {
        return [
            'sortBy'   => 'in:' . implode(',', array_keys($sortMap)),
            'sortDir'  => 'in:asc,desc',
            'limit'    => 'int|min:1|max:' . PageRequest::MAX_LIMIT,
            'offset'   => 'int|min:0|max:' . PageRequest::MAX_OFFSET,
        ];
    }

    /**
     * @param array<string, mixed> $clean
     * @param array<string, string> $sortMap
     */
    private static function page(array $clean, array $sortMap): PageRequest
    {
        return new PageRequest(
            sortBy:  $clean['sortBy'] ?? array_key_first($sortMap),
            sortDir: $clean['sortDir'] ?? 'asc',
            limit:   $clean['limit'] ?? PageRequest::DEFAULT_LIMIT,
            offset:  $clean['offset'] ?? 0,
        );
    }

    /** @return list<string>|null */
    private static function parseUuids(string $field, mixed $value): ?array
    {
        $parts = self::csv($field, $value);
        if ($parts === null) {
            return null;
        }
        $uuids = [];
        foreach ($parts as $part) {
            $uuid = strtolower($part);
            if (preg_match(self::UUID_PATTERN, $uuid) !== 1) {
                throw ValidationException::field($field, 'Must be a comma-separated list of UUIDs');
            }
            $uuids[] = $uuid;
        }
        return array_values(array_unique($uuids));
    }

    private static function uuid(string $field, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $uuid = is_string($value) ? strtolower(trim($value)) : '';
        if (preg_match(self::UUID_PATTERN, $uuid) !== 1) {
            throw ValidationException::field($field, 'Must be a UUID');
        }
        return $uuid;
    }

    /** @return list<string>|null */
    private static function parseSlugs(string $field, mixed $value): ?array
    {
        $parts = self::csv($field, $value);
        if ($parts === null) {
            return null;
        }
        foreach ($parts as $part) {
            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $part) !== 1 || strlen($part) > 60) {
                throw ValidationException::field($field, 'Must be a comma-separated list of slugs');
            }
        }
        return array_values(array_unique($parts));
    }

    /** @return list<string>|null */
    private static function csv(string $field, mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value) || array_filter($value, static fn (mixed $v): bool => !is_string($v)) !== []) {
            throw ValidationException::field($field, 'Must be a comma-separated list');
        }
        $parts = array_values(array_filter(array_map('trim', $value), static fn (string $v): bool => $v !== ''));
        if (count($parts) > SearchInvariants::MAX_LIST_ITEMS) {
            throw ValidationException::field($field, 'Must contain at most ' . SearchInvariants::MAX_LIST_ITEMS . ' items');
        }
        return $parts === [] ? null : $parts;
    }

    private static function date(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value);
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);
        return $value === '' ? null : $value;
    }
}
