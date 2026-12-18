<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\Validation\Validator;
use App\Model\Common\PageRequest;
use App\Model\Common\ParsesQueryString;

/** Ordre fixe (non traites d'abord, plus recents ensuite) : seule la fenetre se choisit. */
final readonly class ContactMessageFindQuery
{
    use ParsesQueryString;

    private const SORT_BY = 'createdAt';

    private const SORT_DIR = 'desc';

    public function __construct(
        public PageRequest $page = new PageRequest(sortBy: self::SORT_BY, sortDir: self::SORT_DIR),
    ) {
    }

    /** @return array<string, string> */
    public static function rules(): array
    {
        return array_intersect_key(self::pageRules(ContactMessageDao::SORT_MAP), array_flip(['limit', 'offset']));
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $clean = Validator::check($query, self::rules());

        return new self(new PageRequest(
            sortBy: self::SORT_BY,
            sortDir: self::SORT_DIR,
            limit: $clean['limit'] ?? PageRequest::DEFAULT_LIMIT,
            offset: $clean['offset'] ?? 0,
        ));
    }
}
