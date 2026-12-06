<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Validation\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;
use App\Model\Common\SearchInvariants;

final readonly class PlanningFindQuery
{
    use ParsesQueryString;

    public function __construct(public PageRequest $page = new PageRequest())
    {
        SearchInvariants::sort($this, $page, PlanningDao::SORT_MAP);
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return self::pageRules(PlanningDao::SORT_MAP);
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        return new self(self::page(Validator::check($query, self::rules()), PlanningDao::SORT_MAP));
    }
}
