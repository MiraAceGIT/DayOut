<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Model\EventRegistration\Reliability\ReliabilityDomainService;
use App\Model\EventRegistration\Reliability\ReliabilityLevel;
use JsonSerializable;

final readonly class AdminUserDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $schoolName,
        public string $role,
        public bool $suspended,
        public string $createdAt,
        public int $reliabilityScore,
        public ReliabilityLevel $reliabilityLevel,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self($row['id'], $row['first_name'], $row['last_name'], $row['email'], $row['school_name'],
            $row['role'], $row['banned'], $row['created_at'], $row['reliability_score'],
            ReliabilityDomainService::level($row['reliability_score'], $row['past_events']));
    }

    /** @return array{id: string, firstName: string, lastName: string, email: string, schoolName: ?string, role: string, suspended: bool, createdAt: string, reliabilityScore: int, reliabilityLevel: string} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'email' => $this->email,
            'schoolName' => $this->schoolName,
            'role' => $this->role,
            'suspended' => $this->suspended,
            'createdAt' => $this->createdAt,
            'reliabilityScore' => $this->reliabilityScore,
            'reliabilityLevel' => $this->reliabilityLevel->value,
        ];
    }
}
