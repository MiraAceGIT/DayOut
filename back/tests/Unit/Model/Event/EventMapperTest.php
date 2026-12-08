<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\Validation\ValidationException;
use App\Model\Category\CategoryDto;
use App\Model\Creator\CreatorDto;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventDto;
use App\Model\Event\EventMapper;
use App\Model\Event\EventUpdateDto;
use LogicException;
use Tests\Support\Ids;
use Tests\TestCase;

final class EventMapperTest extends TestCase
{
    public const CREATOR_ID = '01a19467-efd0-7cb8-b5c0-682a6cd52880';

    public static function eventRow(array $overrides = []): array
    {
        return $overrides + [
            'id' => Ids::of(1), 'creator_id' => self::CREATOR_ID, 'title' => 'Soiree', 'slug' => 'soiree', 'description' => 'Desc',
            'cover_image_url' => null, 'start_at' => '2026-11-07T20:00:00+00:00', 'end_at' => '2026-11-08T02:00:00+00:00',
            'venue_name' => 'Le Rex', 'address_line' => '5 bd Poissonniere', 'city' => 'Paris', 'postal_code' => '75002',
            'latitude' => 48.8689, 'longitude' => 2.341, 'capacity' => 250, 'registered_count' => 12,
            'price_cents' => 1500, 'currency' => 'EUR', 'is_paid' => true, 'external_ticket_url' => null,
            'school_restricted' => true, 'is_outdoor' => false, 'restricted_school_id' => Ids::of(1), 'status' => 'published',
            'published_at' => '2026-10-01T09:00:00+00:00', 'created_at' => '2026-10-01T09:00:00+00:00',
        ];
    }

    public static function creator(): CreatorDto
    {
        return new CreatorDto(self::CREATOR_ID, 'BDE ISEP', null, null, 'ISEP');
    }

    /**
     * @param array<string, mixed> $row
     * @param list<CategoryDto> $categories
     */
    private static function toDto(array $row, array $categories = []): EventDto
    {
        return EventMapper::toDto($row, self::creator(), $categories);
    }

    public function testEventDtoExposesOnlyPublicFieldsInCamelCase(): void
    {
        $dto = self::toDto(self::eventRow(), [new CategoryDto('bde', 'BDE / Assoc')]);
        $json = $dto->jsonSerialize();

        $this->assertSame([
            'id', 'title', 'slug', 'description', 'coverImageUrl', 'startAt', 'endAt', 'venueName',
            'addressLine', 'city', 'postalCode', 'latitude', 'longitude', 'capacity', 'registeredCount',
            'isPaid', 'price', 'externalTicketUrl', 'schoolRestricted', 'isOutdoor', 'status', 'categories', 'creator',
        ], array_keys($json));
        $this->assertSame('BDE ISEP', $json['creator']->displayName);
        $this->assertSame(12, $json['registeredCount']);
        $this->assertSame(48.8689, $json['latitude']);
        $this->assertSame('{"slug":"bde","label":"BDE / Assoc"}', json_encode($json['categories'][0], JSON_UNESCAPED_SLASHES));
    }

    public function testPriceIsADecimalStringAndIsPaidIsDerived(): void
    {
        $json = json_decode((string) json_encode(self::toDto(self::eventRow())), true);
        $this->assertSame(['amount' => '15.00', 'currency' => 'EUR'], $json['price']);
        $this->assertSame(true, $json['isPaid']);
        foreach (['price_cents', 'priceCents', 'currency', 'is_paid'] as $key) {
            $this->assertArrayNotHasKey($key, $json, $key);
        }

        $free = json_decode((string) json_encode(self::toDto(self::eventRow(['price_cents' => 0, 'is_paid' => false]))), true);
        $this->assertSame([false, ['amount' => '0.00', 'currency' => 'EUR']], [$free['isPaid'], $free['price']]);
        $odd = json_decode((string) json_encode(self::toDto(self::eventRow(['price_cents' => 5]))), true);
        $this->assertSame('0.05', $odd['price']['amount']);
    }

    public function testCreatorIsExposedByItsUuid(): void
    {
        $json = json_decode((string) json_encode(self::toDto(self::eventRow())), true);

        $this->assertSame([
            'id' => self::CREATOR_ID, 'displayName' => 'BDE ISEP', 'description' => null, 'avatarUrl' => null, 'schoolName' => 'ISEP',
        ], $json['creator']);
        $this->assertArrayNotHasKey('creatorId', $json);
        $this->assertArrayNotHasKey('creator_id', $json);
    }

    public function testSchoolRestrictedHoldsTheSchoolOrNull(): void
    {
        $creators = [self::CREATOR_ID => self::creator()];
        $json = json_decode((string) json_encode(EventMapper::toDtos([self::eventRow()], $creators, [], [Ids::of(1) => 'ISEP'])[0]), true);
        $this->assertSame(['id' => Ids::of(1), 'shortName' => 'ISEP'], $json['schoolRestricted']);

        $open = EventMapper::toDtos([self::eventRow(['school_restricted' => false, 'restricted_school_id' => null])], $creators, []);
        $this->assertSame(null, $open[0]->schoolRestricted, 'open to every school');

        $this->assertThrows(LogicException::class, fn () => EventMapper::toDtos([self::eventRow()], $creators, []), 'school not loaded');
    }

    public function testEventWithoutCategoriesNorCoordinates(): void
    {
        $dto = self::toDto(self::eventRow(['latitude' => null, 'longitude' => null, 'capacity' => null]));

        $this->assertSame([], $dto->categories);
        $this->assertSame(null, $dto->latitude);
        $this->assertSame(null, $dto->capacity);
    }

    public function testToDtosAttachesEachEventItsCreatorAndCategories(): void
    {
        $creators = [self::CREATOR_ID => self::creator()];
        $dtos = EventMapper::toDtos([
            5 => self::eventRow(['id' => Ids::of(1)]),
            9 => self::eventRow(['id' => Ids::of(2)]),
        ], $creators, [Ids::of(2) => [new CategoryDto('sport', 'Sport')]], [Ids::of(1) => 'ISEP']);

        $this->assertSame([Ids::of(1), Ids::of(2)], array_map(static fn ($dto): string => $dto->id, $dtos), 'list, row order kept');
        $this->assertSame([], $dtos[0]->categories, 'event without categories');
        $this->assertSame('sport', $dtos[1]->categories[0]->slug);
        $this->assertSame('BDE ISEP', $dtos[1]->creator->displayName);
        $this->assertSame([], EventMapper::toDtos([], $creators, []));
        $this->assertThrows(LogicException::class, fn () => EventMapper::toDtos([self::eventRow()], [], []), 'creator missing');
    }

    private static function input(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Soiree', 'slug' => 'soiree', 'description' => 'Desc',
            'startAt' => '2026-11-07T21:00:00+01:00', 'endAt' => '2026-11-08T02:00:00Z',
        ];
    }

    public function testCreateDtoAppliesColumnDefaultsAndIgnoresServerFields(): void
    {
        $dto = EventCreateDto::fromArray(self::input([
            'latitude' => '48.8689', 'id' => Ids::of(99), 'creatorId' => Ids::of(1), 'status' => 'published', 'registeredCount' => 500,
        ]));

        $this->assertSame(48.8689, $dto->latitude, 'numeric string cast to float');
        $this->assertSame(0, $dto->price->cents);
        $this->assertSame('EUR', $dto->price->currency);
        $this->assertSame(false, $dto->isPaid());
        $this->assertSame(null, $dto->restrictedSchoolId);
    }

    public function testCreateDtoRejectsInvalidBodiesWith422PerField(): void
    {
        $cases = [
            'title'              => [self::input(['title' => '']), 'This field is required'],
            'endAt'              => [self::input(['endAt' => '2026-11-07T19:00:00Z']), 'Must be after startAt'],
            'latitude'           => [self::input(['latitude' => 91]), 'Must be at most 90'],
            'price.currency'     => [self::input(['price' => ['amount' => '10.00', 'currency' => 'EURO']]), 'Must be one of: EUR'],
            'slug'               => [self::input(['slug' => 'Soiree Rentree']), 'Must be lowercase letters, digits and single dashes'],
            'description'        => [self::input(['description' => str_repeat('a', 16001)]), 'Must be at most 16000 characters'],
            'restrictedSchoolId' => [self::input(['restrictedSchoolId' => 3]), 'Must be a valid UUID'],
            'capacity'           => [self::input(['capacity' => 0]), 'Must be at least 1'],
            'coverImageUrl'      => [self::input(['coverImageUrl' => 'javascript:alert(1)']), 'Must be a public https URL'],
            'isPaid'             => [self::input(['isPaid' => true]), 'Derived from price.amount (paid when greater than 0): do not send it'],
        ];
        foreach ($cases as $field => [$body, $message]) {
            $e = $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray($body), $field);
            $this->assertSame($message, $e->errors[$field] ?? null, $field);
        }
    }

    public function testPriceAmountIsStrictlyValidated(): void
    {
        foreach (['1.999', '-1', 'abc', '', '1,50', '1.', '.5', '01.00', '1e3', ' 1.00', '42949672.96', '99999999999'] as $amount) {
            $e = $this->assertThrows(ValidationException::class,
                fn () => EventCreateDto::fromArray(self::input(['price' => ['amount' => $amount, 'currency' => 'EUR']])), $amount);
            $this->assertSame(['price.amount'], array_keys($e->errors), $amount);
        }
        foreach ([15, 15.5, null] as $amount) {
            $e = $this->assertThrows(ValidationException::class,
                fn () => EventCreateDto::fromArray(self::input(['price' => ['amount' => $amount, 'currency' => 'EUR']])), (string) json_encode($amount));
            $this->assertSame(['price.amount'], array_keys($e->errors), 'a JSON number is refused: ' . json_encode($amount));
        }
        foreach (['USD', 'eur', null, 1] as $currency) {
            $e = $this->assertThrows(ValidationException::class,
                fn () => EventCreateDto::fromArray(self::input(['price' => ['amount' => '1.00', 'currency' => $currency]])), (string) json_encode($currency));
            $this->assertSame(['price.currency'], array_keys($e->errors), (string) json_encode($currency));
        }
        $e = $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray(self::input(['price' => '15.00'])));
        $this->assertSame(['price'], array_keys($e->errors), 'price must be an object');
    }

    public function testAmountIsConvertedToCentsWithoutFloats(): void
    {
        $cases = ['15.00' => 1500, '15' => 1500, '15.5' => 1550, '0.1' => 10, '0.29' => 29, '19.99' => 1999, '0' => 0, '0.00' => 0,
            '42949672.95' => 4294967295];
        foreach ($cases as $amount => $cents) {
            $dto = EventCreateDto::fromArray(self::input(['price' => ['amount' => (string) $amount, 'currency' => 'EUR'],
                'externalTicketUrl' => $cents > 0 ? 'https://billetterie.example/x' : null]));
            $this->assertSame($cents, $dto->price->cents, (string) $amount);
            $this->assertSame($cents > 0, $dto->isPaid(), "isPaid derived from $amount");
        }
    }

    public function testTicketUrlRuleUsesTheDerivedPaidFlag(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => EventCreateDto::fromArray(self::input([
            'price' => ['amount' => '0.00', 'currency' => 'EUR'], 'externalTicketUrl' => 'https://billetterie.example/x'])));
        $this->assertSame(['externalTicketUrl' => 'Must be empty for a free event'], $e->errors);

        $draft = EventCreateDto::fromArray(self::input(['price' => ['amount' => '12.50', 'currency' => 'EUR']]));
        $this->assertSame([true, 1250, null], [$draft->isPaid(), $draft->price->cents, $draft->externalTicketUrl], 'a draft may wait for its ticket url');
    }

    public function testToRowWritesDbDatetimesAndDerivesSchoolRestriction(): void
    {
        $row = EventMapper::toRow(EventCreateDto::fromArray(self::input()));

        $this->assertSame('2026-11-07 20:00:00', $row['start_at'], 'converted to UTC');
        $this->assertSame('2026-11-08 02:00:00', $row['end_at'], 'Z suffix');
        $this->assertSame(false, $row['school_restricted']);
        $this->assertSame(null, $row['restricted_school_id']);
        $this->assertSame([0, 'EUR', false], [$row['price_cents'], $row['currency'], $row['is_paid']]);
        foreach (['id', 'registered_count', 'creator_id', 'status', 'categories'] as $key) {
            $this->assertFalse(array_key_exists($key, $row), "toRow writes $key");
        }

        $restricted = EventMapper::toRow(EventCreateDto::fromArray(self::input(['restrictedSchoolId' => Ids::of(3),
            'price' => ['amount' => '9.90', 'currency' => 'EUR']])));
        $this->assertSame(true, $restricted['school_restricted']);
        $this->assertSame(Ids::of(3), $restricted['restricted_school_id']);
        $this->assertSame([990, 'EUR', true], [$restricted['price_cents'], $restricted['currency'], $restricted['is_paid']]);
    }

    public function testUpdateDtoKeepsOnlySentFieldsAndDistinguishesNullFromAbsent(): void
    {
        $dto = EventUpdateDto::fromArray(['title' => 'Nouveau titre', 'coverImageUrl' => null, 'id' => Ids::of(99), 'creatorId' => Ids::of(1)]);

        $this->assertSame(['title', 'coverImageUrl'], $dto->provided, 'server fields ignored');
        $this->assertSame('Nouveau titre', $dto->title);
        $this->assertTrue($dto->has('coverImageUrl'));
        $this->assertFalse($dto->has('city'));
        $this->assertSame(null, $dto->isPaid(), 'price not sent');
        $this->assertSame(['title' => 'Nouveau titre', 'cover_image_url' => null], EventMapper::toUpdateRow($dto));
    }

    public function testUpdateDtoRejectsInvalidOrEmptyBodies(): void
    {
        $cases = [
            'body'         => [[], 'No writable field'],
            'title'        => [['title' => null], 'This field cannot be null'],
            'latitude'     => [['latitude' => 91], 'Must be at most 90'],
            'endAt'        => [['startAt' => '2026-11-07T21:00:00Z', 'endAt' => '2026-11-07T20:00:00Z'], 'Must be after startAt'],
            'price'        => [['price' => null], 'This field cannot be null'],
            'price.amount' => [['price' => ['amount' => '1.999', 'currency' => 'EUR']], 'at most 2 decimals'],
            'isPaid'       => [['isPaid' => false], 'Derived from price.amount'],
        ];
        foreach ($cases as $field => [$body, $message]) {
            $e = $this->assertThrows(ValidationException::class, fn () => EventUpdateDto::fromArray($body), $field);
            $this->assertStringContains($message, $e->errors[$field] ?? '', $field);
        }
        $this->assertSame(['endAt'], EventUpdateDto::fromArray(['endAt' => '2026-11-07T20:00:00Z'])->provided);
    }

    public function testUpdateRowConvertsDatesPriceAndKeepsSchoolRestrictionConsistent(): void
    {
        $row = EventMapper::toUpdateRow(EventUpdateDto::fromArray(['startAt' => '2026-11-07T21:00:00+01:00', 'restrictedSchoolId' => Ids::of(3)]));
        $this->assertSame(['start_at' => '2026-11-07 20:00:00', 'restricted_school_id' => Ids::of(3), 'school_restricted' => true], $row);

        $open = EventMapper::toUpdateRow(EventUpdateDto::fromArray(['restrictedSchoolId' => null]));
        $this->assertSame(['restricted_school_id' => null, 'school_restricted' => false], $open);

        $price = EventMapper::toUpdateRow(EventUpdateDto::fromArray(['price' => ['amount' => '7.5', 'currency' => 'EUR']]));
        $this->assertSame(['price_cents' => 750, 'currency' => 'EUR', 'is_paid' => true], $price, 'is_paid follows the amount');
    }
}
