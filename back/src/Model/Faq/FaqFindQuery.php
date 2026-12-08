<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;
use App\Model\Common\SearchInvariants;

final readonly class FaqFindQuery
{
    use ParsesQueryString;

    private const FILTERS = [
        'q' => 'string|max:100',
    ];

    /** @param list<string>|null $ids */
    public function __construct(
        public ?string $q = null,
        public ?array $ids = null,
        public PageRequest $page = new PageRequest(),
    ) {
        Invariant::check($this, self::filterInvariants(self::FILTERS));
        SearchInvariants::ids($this, 'ids', $ids);
        SearchInvariants::sort($this, $page, FaqDao::SORT_MAP);
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return self::FILTERS + self::pageRules(FaqDao::SORT_MAP);
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check(array_diff_key($query, ['ids' => 1]), self::rules());

        return new self(
            q:    self::text($clean['q'] ?? null),
            ids:  self::parseUuids('ids', $query['ids'] ?? null),
            page: self::page($clean, FaqDao::SORT_MAP),
        );
    }

    public function toParams(): FaqSearchParams
    {
        return new FaqSearchParams(
            text: $this->q,
            ids:  $this->ids,
            page: $this->page,
        );
    }
}
