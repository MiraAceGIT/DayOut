<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Common;

use App\Model\Category\CategoryDto;
use App\Model\Common\MoneyDto;
use App\Model\Common\PageDto;
use App\Model\Creator\CreatorDto;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventDto;
use App\Model\Event\EventUpdateDto;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqDto;
use App\Model\Faq\FaqUpdateDto;
use App\Model\Planning\LegStatus;
use App\Model\Planning\PlanningCreateDto;
use App\Model\Planning\PlanningDto;
use App\Model\Planning\PlanningLegDto;
use App\Model\Planning\PlanningSummaryDto;
use App\Model\Planning\PlanningUpdateDto;
use App\Model\Route\GeoPoint;
use App\Model\Route\RouteDto;
use App\Model\Route\RouteSectionDto;
use App\Model\Route\SectionType;
use App\Model\Route\TravelMode;
use App\Model\Route\TravelTime\TravelSource;
use App\Model\Route\TravelTime\TravelTime;
use App\Model\School\SchoolDto;
use App\Model\Session\LoginDto;
use App\Model\Session\SessionDto;
use App\Model\Session\SessionSchoolDto;
use App\Model\Session\SessionUserDto;
use App\Model\Session\VerificationLinkDto;
use App\Model\User\CreatorStatus;
use App\Model\User\Registration\RegisteredUserDto;
use App\Model\User\Registration\UserCreateDto;
use App\Model\User\Role;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

/**
 * Chaque DTO refuse d'exister dans un etat invalide, meme construit a la main (sans fromArray). Un cas valide par DTO
 * verifie que les invariants ne bloquent pas les donnees normales.
 */
final class DtoInvariantsTest extends TestCase
{
    private const ID = '01a19467-0000-7000-8000-000000000001';

    private const OTHER_ID = '01a19467-0000-7000-8000-000000000002';

    private static function creator(string $id = self::ID): CreatorDto
    {
        return new CreatorDto($id, 'Garage ISEP', null, null, null);
    }

    /** @param array<string, mixed> $overrides */
    private static function event(array $overrides = []): EventDto
    {
        $fields = $overrides + [
            'id' => self::ID, 'title' => 'Concert', 'slug' => 'concert', 'description' => 'd', 'coverImageUrl' => null,
            'startAt' => '2027-01-16T18:00:00+00:00', 'endAt' => '2027-01-16T21:00:00+00:00', 'venueName' => null,
            'addressLine' => null, 'city' => 'Paris', 'postalCode' => null, 'latitude' => 48.85, 'longitude' => 2.35,
            'capacity' => null, 'registeredCount' => 0, 'price' => new MoneyDto(0), 'externalTicketUrl' => null,
            'schoolRestricted' => false, 'status' => 'published', 'categories' => [new CategoryDto('soiree', 'Soiree')],
            'creator' => self::creator(),
        ];
        return new EventDto(...$fields);
    }

    /** @param array<string, mixed> $overrides */
    private static function user(array $overrides = []): UserCreateDto
    {
        return new UserCreateDto(...$overrides + [
            'profile' => Role::Participant, 'firstName' => 'Alice', 'lastName' => 'Martin', 'email' => 'alice@isep.fr',
            'schoolId' => self::ID, 'password' => 'SoireeDayOut2026', 'interests' => ['soiree'],
        ]);
    }

    /** @param array<string, callable(): mixed> $cases */
    private function assertAllRejected(array $cases): void
    {
        foreach ($cases as $name => $build) {
            $this->assertThrows(LogicException::class, $build, $name);
        }
    }

    public function testValidDtosAreBuilt(): void
    {
        $travel = new TravelTime(TravelMode::Walking, 600, 800, TravelSource::Routing, [[48.85, 2.35], [48.86, 2.36]]);
        $leg = new PlanningLegDto(self::ID, self::OTHER_ID, 1800, $travel, LegStatus::Ok);
        $section = new RouteSectionDto(SectionType::Walk, 60, 80, path: [[48.85, 2.35]]);
        $now = new DateTimeImmutable('2027-01-16T10:00:00+00:00');

        $built = [
            new GeoPoint(-90.0, 180.0),
            self::event(),
            self::event(['latitude' => null, 'longitude' => null, 'capacity' => 10, 'status' => 'archived']),
            new PageDto([new CategoryDto('soiree', 'Soiree')], 20, 0, false, 1),
            new FaqDto(self::ID, 'Q ?', 'R.', 0, true),
            new SchoolDto(self::ID, 'ISEP', 'ISEP', 'isep.fr', 'Paris', 48.82, 2.27),
            new SessionDto(new SessionUserDto(self::ID, 'Alice', Role::Participant, CreatorStatus::None,
                new SessionSchoolDto(self::ID, 'ISEP', null, null)), 'csrf', '2027-01-16T10:30:00+00:00'),
            new VerificationLinkDto('http://localhost:8000/confirm-email?token=x'),
            new RegisteredUserDto('alice@isep.fr', 'Alice', Role::Participant, CreatorStatus::None, false),
            new RouteDto(TravelMode::Walking, 60, 80, $now, $now->modify('+1 minute'), 0, [$section]),
            new PlanningSummaryDto(self::ID, 'Samedi', '2027-01-16', TravelMode::Transit, 2),
            new PlanningDto(self::ID, 'Samedi', '2027-01-16', TravelMode::Transit, [self::event(), self::event(['id' => self::OTHER_ID])], [$leg]),
            new PlanningLegDto(self::ID, self::OTHER_ID, -600, null, LegStatus::Overlap),
            new PlanningCreateDto('Samedi', '2027-01-16'),
            new PlanningUpdateDto(['travelMode'], travelMode: TravelMode::Cycling),
            new FaqCreateDto('Q ?', 'R.'),
            new FaqUpdateDto(['active'], active: false),
            new LoginDto('alice@isep.fr', 'x'),
            new EventCreateDto('Concert', 'concert', 'd', '2027-01-16T18:00:00Z', '2027-01-16T21:00:00Z'),
            new EventUpdateDto(['status'], status: 'cancelled'),
            new EventUpdateDto(['coverImageUrl'], coverImageUrl: null),
            self::user(),
            self::user(['profile' => Role::Creator, 'organizationName' => 'BDE']),
            self::user(['profile' => Role::Creator, 'individual' => true]),
        ];
        $this->assertSame(24, count($built));
    }

    public function testOutputDtosRejectImpossibleValues(): void
    {
        $now = new DateTimeImmutable('2027-01-16T10:00:00+00:00');
        $this->assertAllRejected([
            'latitude out of range'      => fn () => new GeoPoint(91.0, 2.0),
            'category slug'              => fn () => new CategoryDto('Soiree !', 'Soiree'),
            'empty category label'       => fn () => new CategoryDto('soiree', ' '),
            'negative money'             => fn () => new MoneyDto(-1),
            'unknown currency'           => fn () => new MoneyDto(100, 'USD'),
            'page offset'                => fn () => new PageDto([], 20, -1, false, 0),
            'page items over limit'      => fn () => new PageDto([new CategoryDto('a', 'A'), new CategoryDto('b', 'B')], 1, 0, true, 2),
            'creator id'                 => fn () => self::creator('u'),
            'event id'                   => fn () => self::event(['id' => '42']),
            'event dates reversed'       => fn () => self::event(['endAt' => '2027-01-16T17:00:00+00:00']),
            'event date format'          => fn () => self::event(['startAt' => '2027-01-16 18:00:00']),
            'event status'               => fn () => self::event(['status' => 'deleted']),
            'event half coordinates'     => fn () => self::event(['longitude' => null]),
            'event capacity'             => fn () => self::event(['capacity' => 0]),
            'event registrations'        => fn () => self::event(['registeredCount' => -1]),
            'event categories'           => fn () => self::event(['categories' => ['soiree']]),
            'faq order'                  => fn () => new FaqDto(self::ID, 'Q', 'R', -1, true),
            'school domain'              => fn () => new SchoolDto(self::ID, 'ISEP', null, '', null),
            'session expiry'             => fn () => new SessionDto(new SessionUserDto(self::ID, 'A', Role::Admin, CreatorStatus::None), 'c', 'demain'),
            'session user id'            => fn () => new SessionUserDto('1', 'A', Role::Admin, CreatorStatus::None),
            'session school longitude'   => fn () => new SessionSchoolDto(self::ID, 'ISEP', 48.0, 181.0),
            'empty demo link'            => fn () => new VerificationLinkDto(''),
            'registered email'           => fn () => new RegisteredUserDto('pas-un-email', 'A', Role::Participant, CreatorStatus::None, false),
            'route arrives before'       => fn () => new RouteDto(TravelMode::Walking, 60, 80, $now, $now->modify('-1 minute'), 0, []),
            'route sections'             => fn () => new RouteDto(TravelMode::Walking, 60, 80, $now, $now, 0, ['walk']), // @phpstan-ignore argument.type (type faux voulu)
            'section duration'           => fn () => new RouteSectionDto(SectionType::Walk, -1),
            'section path'               => fn () => new RouteSectionDto(SectionType::Walk, 60, path: [[48.85, 200.0]]),
            'travel distance'            => fn () => new TravelTime(TravelMode::Walking, 60, -5, TravelSource::Estimate),
            'planning day'               => fn () => new PlanningSummaryDto(self::ID, 'Samedi', '2027-02-30', TravelMode::Transit, 0),
            'planning name'              => fn () => new PlanningSummaryDto(self::ID, str_repeat('a', 121), '2027-01-16', TravelMode::Transit, 0),
            'planning event count'       => fn () => new PlanningSummaryDto(self::ID, 'Samedi', '2027-01-16', TravelMode::Transit, -1),
            'planning legs without events' => fn () => new PlanningDto(self::ID, 'Samedi', '2027-01-16', TravelMode::Transit, [],
                [new PlanningLegDto(self::ID, self::OTHER_ID, 0, null, LegStatus::Unknown)]),
            'planning events'            => fn () => new PlanningDto(self::ID, 'Samedi', '2027-01-16', TravelMode::Transit, ['x'], []), // @phpstan-ignore argument.type (type faux voulu)
            'leg to itself'              => fn () => new PlanningLegDto(self::ID, self::ID, 0, null, LegStatus::Unknown),
            'leg ok without travel'      => fn () => new PlanningLegDto(self::ID, self::OTHER_ID, 600, null, LegStatus::Ok),
        ]);
    }

    public function testInputDtosRejectWhatFromArrayWouldHaveRefused(): void
    {
        $this->assertAllRejected([
            'planning name blank'        => fn () => new PlanningCreateDto('  ', '2027-01-16'),
            'planning day'               => fn () => new PlanningCreateDto('Samedi', '16/01/2027'),
            'planning update empty'      => fn () => new PlanningUpdateDto([]),
            'planning update unknown'    => fn () => new PlanningUpdateDto(['day']),
            'planning update name blank' => fn () => new PlanningUpdateDto(['name'], name: ''),
            'planning update mode'       => fn () => new PlanningUpdateDto(['travelMode']),
            'faq question'               => fn () => new FaqCreateDto('', 'R.'),
            'faq order'                  => fn () => new FaqCreateDto('Q', 'R.', -1),
            'faq update empty'           => fn () => new FaqUpdateDto([]),
            'faq update question'        => fn () => new FaqUpdateDto(['question'], question: null),
            'login email'                => fn () => new LoginDto('alice', 'x'),
            'login password'             => fn () => new LoginDto('alice@isep.fr', ''),
            'event slug'                 => fn () => new EventCreateDto('Concert', 'Mon Concert', 'd', '2027-01-16T18:00:00Z', '2027-01-16T21:00:00Z'),
            'event dates'                => fn () => new EventCreateDto('Concert', 'concert', 'd', '2027-01-16T21:00:00Z', '2027-01-16T18:00:00Z'),
            'event http image'           => fn () => new EventCreateDto('Concert', 'concert', 'd', '2027-01-16T18:00:00Z', '2027-01-16T21:00:00Z',
                coverImageUrl: 'http://localhost/a.png'),
            'free event with ticketing'  => fn () => new EventCreateDto('Concert', 'concert', 'd', '2027-01-16T18:00:00Z', '2027-01-16T21:00:00Z',
                externalTicketUrl: 'https://billetterie.example.com/x'),
            'event update status mixed'  => fn () => new EventUpdateDto(['status', 'title'], title: 'x', status: 'cancelled'),
            'event update status value'  => fn () => new EventUpdateDto(['status'], status: 'draft'),
            'event update price'         => fn () => new EventUpdateDto(['price']),
            'user email'                 => fn () => self::user(['email' => 'alice']),
            'user password too short'    => fn () => self::user(['password' => 'Court1']),
            'user school'                => fn () => self::user(['schoolId' => 'isep']),
            'user radius'                => fn () => self::user(['searchRadiusKm' => 50]),
            'user no interest'           => fn () => self::user(['interests' => []]),
            'user empty interest'        => fn () => self::user(['interests' => ['']]),
            'participant organization'   => fn () => self::user(['organizationName' => 'BDE']),
            'creator without organization' => fn () => self::user(['profile' => Role::Creator]),
        ]);
    }
}
