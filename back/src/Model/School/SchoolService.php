<?php
declare(strict_types=1);

namespace App\Model\School;

final class SchoolService
{
    public function __construct(private readonly SchoolDao $schools)
    {
    }

    /** @return list<SchoolDto> */
    public function findActive(): array
    {
        return SchoolMapper::toDtos($this->schools->listActive());
    }

    /**
     * Nom court (ou nom complet a defaut) d'ecoles actives ou non, en une requete : un evenement reserve garde son ecole.
     * @param list<string> $ids
     * @return array<string, string> par id
     */
    public function findShortNamesByIds(array $ids): array
    {
        return array_map(
            static fn (array $row): string => (string) ($row['short_name'] ?? $row['name']),
            $this->schools->listNamesByIds($ids),
        );
    }

    public function emailDomainOfActive(string $id): ?string
    {
        $school = $this->schools->findActiveById($id);
        return $school === null ? null : (string) $school['email_domain'];
    }

    public function isAllowedEmailDomain(string $domain): bool
    {
        return $this->schools->activeDomainExists($domain);
    }
}
