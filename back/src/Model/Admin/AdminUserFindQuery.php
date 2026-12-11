<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Validation\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;

final readonly class AdminUserFindQuery
{
    use ParsesQueryString;

    private const FILTERS = [
        'q'        => 'string|max:100',
        'role'     => 'in:participant,creator,admin',
        'schoolId' => 'uuid',
    ];

    public function __construct(
        public ?string $q = null,
        public ?string $role = null,
        public ?string $schoolId = null,
        public PageRequest $page = new PageRequest(),
    ) {
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return self::FILTERS + self::pageRules(AdminUserDao::SORT_MAP);
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check($query, self::rules());

        return new self(
            q:        self::text($clean['q'] ?? null),
            role:     $clean['role'] ?? null,
            schoolId: isset($clean['schoolId']) ? strtolower($clean['schoolId']) : null,
            page:     self::page($clean, AdminUserDao::SORT_MAP),
        );
    }
}
