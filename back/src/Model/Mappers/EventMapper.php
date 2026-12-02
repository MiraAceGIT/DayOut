<?php
declare(strict_types=1);

namespace App\Model\Mappers;

use App\Model\Dto\Event\EventCreateDto;
use App\Model\Dto\Event\EventDto;
use App\Model\Dto\Event\EventUpdateDto;
use App\Model\Dto\MoneyDto;
use DateTimeImmutable;
use DateTimeZone;

/** Ligne `events` (snake_case, prix en centimes) <-> DTO (camelCase, prix MoneyDto) : seule traduction du contrat. */
final class EventMapper
{
    private const DB_DATETIME = 'Y-m-d H:i:s';

    /**
     * Champ JSON (camelCase) => colonnes de `events` ecrites quand il est envoye. `price` ecrit aussi `is_paid`
     * (derive du montant) ; `restrictedSchoolId` aussi `school_restricted` (trg_events_bi/bu refuse l'un sans l'autre).
     */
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
    ];

    public static function toDto(array $row): EventDto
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
            // is_paid reste en base (index, triggers) mais la reponse le derive du montant : une seule verite.
            price: MoneyDto::fromCents($row['price_cents'], $row['currency']),
            externalTicketUrl: $row['external_ticket_url'],
            schoolRestricted: $row['school_restricted'],
            status: $row['status'],
            categories: CategoryMapper::toDtos($row['categories'] ?? []),
            creator: CreatorMapper::toDto($row),
        );
    }

    /** @return list<EventDto> */
    public static function toDtos(array $rows): array
    {
        return array_map(self::toDto(...), array_values($rows));
    }

    /**
     * Colonnes de `events` pour Event::create() ; creator_id et status vont dans `$server`.
     *
     * @return array<string, mixed>
     */
    public static function toRow(EventCreateDto $dto): array
    {
        return self::columns($dto);
    }

    /**
     * Seulement les colonnes des champs envoyes (`provided`).
     *
     * @return array<string, mixed>
     */
    public static function toUpdateRow(EventUpdateDto $dto): array
    {
        $names = [];
        foreach ($dto->provided as $field) {
            $names = [...$names, ...(self::FIELD_COLUMNS[$field] ?? [])];
        }
        return array_intersect_key(self::columns($dto), array_flip($names));
    }

    /**
     * Seule liste des colonnes ecrites, pour la creation comme pour la mise a jour.
     *
     * @return array<string, mixed>
     */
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
        ];
    }

    private static function toDbDatetime(?string $iso): ?string
    {
        return $iso === null ? null : (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('UTC'))->format(self::DB_DATETIME);
    }
}
