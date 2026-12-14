<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Category\CategoryDto;
use App\Model\Common\MoneyDto;
use App\Model\Creator\CreatorDto;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

final class EventMapper
{
    private const DB_DATETIME = 'Y-m-d H:i:s';

    private const FIELD_COLUMNS = [
        'title'              => ['title'],
        'slug'               => ['slug'],
        'description'        => ['description'],
        'coverImageUrl'      => ['cover_image_url'],
        'startAt'            => ['start_at'],
        'endAt'              => ['end_at'],
        'venueName'          => ['venue_name'],
        'addressLine'        => ['address_line'],
        'city'               => ['city'],
        'postalCode'         => ['postal_code'],
        'latitude'           => ['latitude'],
        'longitude'          => ['longitude'],
        'capacity'           => ['capacity'],
        'price'              => ['price_cents', 'currency', 'is_paid'],
        'externalTicketUrl'  => ['external_ticket_url'],
        'restrictedSchoolId' => ['restricted_school_id', 'school_restricted'],
        'isOutdoor'          => ['is_outdoor'],
    ];

    /** @param list<CategoryDto> $categories */
    public static function toDto(array $row, CreatorDto $creator, array $categories, ?EventSchoolDto $school = null): EventDto
    {
        return new EventDto(
            id: $row['id'],
            title: $row['title'],
            slug: $row['slug'],
            description: $row['description'],
            coverImageUrl: $row['cover_image_url'],
            startAt: $row['start_at'],
            endAt: $row['end_at'],
            venueName: $row['venue_name'],
            addressLine: $row['address_line'],
            city: $row['city'],
            postalCode: $row['postal_code'],
            latitude: $row['latitude'],
            longitude: $row['longitude'],
            capacity: $row['capacity'],
            registeredCount: $row['registered_count'],
            price: MoneyDto::fromCents($row['price_cents'], $row['currency']),
            externalTicketUrl: $row['external_ticket_url'],
            schoolRestricted: $school,
            isOutdoor: $row['is_outdoor'],
            status: $row['status'],
            categories: $categories,
            creator: $creator,
            ticketClicksCount: (int) ($row['ticket_clicks_count'] ?? 0),
            participationsEstimees: (float) ($row['participations_estimees'] ?? 0.0),
        );
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, CreatorDto> $creators par id
     * @param array<string, list<CategoryDto>> $categories par evenement
     * @param array<string, string> $schoolNames nom court des ecoles des evenements reserves, par id
     * @return list<EventDto>
     */
    public static function toDtos(array $rows, array $creators, array $categories, array $schoolNames = []): array
    {
        return array_map(
            static fn (array $row): EventDto => self::toDto(
                $row,
                $creators[$row['creator_id']] ?? throw new LogicException("Creator {$row['creator_id']} of event {$row['id']} not found"),
                $categories[$row['id']] ?? [],
                self::schoolOf($row, $schoolNames),
            ),
            array_values($rows),
        );
    }

    /** @param array<string, string> $schoolNames */
    private static function schoolOf(array $row, array $schoolNames): ?EventSchoolDto
    {
        $id = $row['restricted_school_id'] ?? null;
        if ($id === null) {
            return null;
        }
        return new EventSchoolDto(
            id: (string) $id,
            shortName: $schoolNames[$id] ?? throw new LogicException("School {$id} of event {$row['id']} not found"),
        );
    }

    /** @return array<string, mixed> */
    public static function toRow(EventCreateDto $dto): array
    {
        return self::columns($dto);
    }

    /** @return array<string, mixed> */
    public static function toUpdateRow(EventUpdateDto $dto): array
    {
        $names = [];
        foreach ($dto->provided as $field) {
            $names = [...$names, ...(self::FIELD_COLUMNS[$field] ?? [])];
        }
        return array_intersect_key(self::columns($dto), array_flip($names));
    }

    /** @return array<string, mixed> */
    private static function columns(EventCreateDto|EventUpdateDto $dto): array
    {
        return [
            'title'                => $dto->title,
            'slug'                 => $dto->slug,
            'description'          => $dto->description,
            'cover_image_url'      => $dto->coverImageUrl,
            'start_at'             => self::toDbDatetime($dto->startAt),
            'end_at'               => self::toDbDatetime($dto->endAt),
            'venue_name'           => $dto->venueName,
            'address_line'         => $dto->addressLine,
            'city'                 => $dto->city,
            'postal_code'          => $dto->postalCode,
            'latitude'             => $dto->latitude,
            'longitude'            => $dto->longitude,
            'capacity'             => $dto->capacity,
            'price_cents'          => $dto->price?->cents,
            'currency'             => $dto->price?->currency,
            'is_paid'              => $dto->isPaid(),
            'external_ticket_url'  => $dto->externalTicketUrl,
            'restricted_school_id' => $dto->restrictedSchoolId,
            // Toujours avec restricted_school_id : trg_events_bi/bu refuse l'un sans l'autre.
            'school_restricted'    => $dto->restrictedSchoolId !== null,
            'is_outdoor'           => $dto->isOutdoor,
        ];
    }

    private static function toDbDatetime(?string $iso): ?string
    {
        return $iso === null ? null : (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('UTC'))->format(self::DB_DATETIME);
    }
}
