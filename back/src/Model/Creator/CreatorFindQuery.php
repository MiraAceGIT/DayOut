<?php
declare(strict_types=1);

namespace App\Model\Creator;

use App\Core\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;
use DateTimeImmutable;

final readonly class CreatorFindQuery
{
    use ParsesQueryString;

    private const FILTERS = [
        'q'                 => 'string|max:100',
        'schoolId'          => 'int|min:1',
        'hasUpcomingEvents' => 'bool',
        'from'              => 'datetime',
    ];

    /** @param list<string>|null $ids */
    public function __construct(
        public ?string $q = null,
        public ?int $schoolId = null,
        public ?array $ids = null,
        public bool $hasUpcomingEvents = false,
        public ?DateTimeImmutable $from = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return self::FILTERS + self::pageRules(CreatorDao::SORT_MAP);
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check(array_diff_key($query, ['ids' => 1]), self::rules());

        return new self(
            q:                 self::text($clean['q'] ?? null),
            schoolId:          $clean['schoolId'] ?? null,
            ids:               self::parseUuids('ids', $query['ids'] ?? null),
            hasUpcomingEvents: $clean['hasUpcomingEvents'] ?? false,
            from:              self::date($clean['from'] ?? null),
            page:              self::page($clean, CreatorDao::SORT_MAP),
        );
    }

    public function toParams(?DateTimeImmutable $now = null): CreatorSearchParams
    {
        return new CreatorSearchParams(
            text:                  $this->q,
            schoolId:              $this->schoolId,
            ids:                   $this->ids,
            withEventsEndingAfter: $this->hasUpcomingEvents ? ($this->from ?? $now ?? new DateTimeImmutable()) : null,
            page:                  $this->page,
        );
    }
}
