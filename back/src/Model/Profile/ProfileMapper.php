<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\User\CreatorStatus;
use App\Model\User\Role;

final class ProfileMapper
{
    /**
     * @param array<string, mixed> $row
     * @param list<string> $interests
     */
    public static function toDto(array $row, array $interests, ?string $pendingEmail): ProfileDto
    {
        $school = $row['school_id'] === null ? null : new ProfileSchoolDto(
            (string) $row['school_id'],
            (string) $row['school_name'],
            $row['school_short_name'] === null ? null : (string) $row['school_short_name'],
        );

        return new ProfileDto(
            id: (string) $row['id'],
            firstName: (string) $row['first_name'],
            lastName: (string) $row['last_name'],
            email: (string) $row['email'],
            avatarUrl: $row['avatar_url'] === null ? null : (string) $row['avatar_url'],
            pendingEmail: $pendingEmail,
            role: Role::from((string) $row['role']),
            creatorStatus: CreatorStatus::from((string) $row['creator_status']),
            school: $school,
            interests: $interests,
            searchRadiusKm: (int) $row['search_radius_km'],
        );
    }
}
