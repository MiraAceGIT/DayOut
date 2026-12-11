<?php
declare(strict_types=1);

namespace Tests\Unit\Model\EventRegistration;

use App\Model\Event\EventDto;
use App\Model\Event\EventMapper;
use App\Model\EventRegistration\EventRegistrationMail;
use Tests\TestCase;
use Tests\Unit\Model\Event\EventMapperTest;

final class EventRegistrationMailTest extends TestCase
{
    private const FRONT = 'http://front.test';

    private const TOKEN = '3f9a1c0b77de0a419b2ec5f04d18e6a3';

    /** @param array<string, mixed> $row */
    private static function event(array $row = []): EventDto
    {
        return EventMapper::toDto(EventMapperTest::eventRow($row + [
            'title' => 'Atelier gratuit', 'start_at' => '2026-12-12T08:30:00+00:00', 'end_at' => '2026-12-12T10:30:00+00:00',
            'venue_name' => 'Jardin du Luxembourg', 'address_line' => 'Rue de Medicis', 'postal_code' => '75006', 'city' => 'Paris',
        ]), EventMapperTest::creator(), []);
    }

    public function testTheMailSaysWhatWhenWhereAndLinksToTheEvent(): void
    {
        $event = self::event();
        $body = EventRegistrationMail::body('Jakub', $event, self::TOKEN, self::FRONT);

        $this->assertSame('Inscription confirmée : Atelier gratuit', EventRegistrationMail::subject($event));
        $this->assertStringContains("Bonjour Jakub,\n", $body);
        $this->assertStringContains("Atelier gratuit\nLe samedi 12 décembre 2026 à 9 h 30\n", $body);
        $this->assertStringContains("Jardin du Luxembourg, Rue de Medicis, 75006 Paris\n", $body);
        $this->assertStringContains(self::FRONT . '/event?id=' . $event->id . "\n", $body);
        $this->assertStringContains(self::FRONT . "/my-registrations\n", $body);
    }

    public function testTheMailGivesTheCheckInCodeInReadableGroups(): void
    {
        $body = EventRegistrationMail::body('Jakub', self::event(), self::TOKEN, self::FRONT);

        $this->assertStringContains("code d'entrée : 3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3\n", $body);
        $this->assertStringContains('le QR code affiché dans « Mes événements »', $body);
    }

    public function testAnIncompletePlaceKeepsOnlyItsKnownParts(): void
    {
        $body = EventRegistrationMail::body('Jakub', self::event(['venue_name' => null, 'address_line' => null]), self::TOKEN, self::FRONT);

        $this->assertStringContains("à 9 h 30\n75006 Paris\n", $body);
        $this->assertStringNotContains(', 75006', $body);
    }

    public function testTheHtmlMailShowsTheQrCodeImageAndEscapesEventData(): void
    {
        $event = self::event(['title' => 'Soirée <script>alert(1)</script> & co']);
        $message = EventRegistrationMail::message('jakub@isep.fr', 'Jakub "J"', $event, self::TOKEN, self::FRONT, 'PNGBYTES');

        $this->assertSame([EventRegistrationMail::QR_IMAGE], array_map(static fn ($i): string => $i->name, $message->images));
        $this->assertStringContains('src="cid:' . EventRegistrationMail::QR_IMAGE . '"', (string) $message->html);
        $this->assertStringContains('3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3', (string) $message->html, 'code kept as a fallback');
        $this->assertStringContains('Soirée &lt;script&gt;alert(1)&lt;/script&gt; &amp; co', (string) $message->html);
        $this->assertStringContains('Bonjour Jakub &quot;J&quot;,', (string) $message->html);
        $this->assertStringNotContains('<script>', (string) $message->html);
        $this->assertStringContains("code d'entrée : 3f9a", $message->text, 'text version for clients without HTML');
    }

    public function testWithoutAnImageTheMailStillGivesTheCode(): void
    {
        $message = EventRegistrationMail::message('jakub@isep.fr', 'Jakub', self::event(), self::TOKEN, self::FRONT, null);

        $this->assertSame([], $message->images);
        $this->assertStringNotContains('cid:', (string) $message->html);
        $this->assertStringContains('3f9a 1c0b', (string) $message->html);
    }

    public function testATitleCannotAddLinesToTheSubject(): void
    {
        $subject = EventRegistrationMail::subject(self::event(['title' => "Soiree\r\nBcc: pirate@example.com"]));

        $this->assertStringNotContains("\n", $subject);
        $this->assertStringNotContains("\r", $subject);
    }
}
