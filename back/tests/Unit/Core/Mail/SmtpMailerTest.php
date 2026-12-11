<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Mail;

use App\Core\Mail\InlineImage;
use App\Core\Mail\MailMessage;
use App\Core\Mail\SmtpMailer;
use InvalidArgumentException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

final class SmtpMailerTest extends TestCase
{
    private const FROM = 'DayOut <no-reply@dayout.example>';

    public function testATextMailIsSentAsIs(): void
    {
        $transport = self::transport();
        (new SmtpMailer($transport, Address::create(self::FROM)))->send(new MailMessage('lina@isep.fr', 'Bonjour', 'Texte'));

        $mime = $transport->sent[0];
        $this->assertStringContains('From: DayOut <no-reply@dayout.example>', $mime);
        $this->assertStringContains('To: lina@isep.fr', $mime);
        $this->assertStringContains('Subject: Bonjour', $mime);
        $this->assertStringContains('Texte', $mime);
        $this->assertStringNotContains('text/html', $mime);
    }

    public function testAnImageIsEmbeddedAndShownByTheHtmlBody(): void
    {
        $message = new MailMessage('lina@isep.fr', 'QR', 'Texte', '<img src="cid:qr">', [new InlineImage('qr', 'PNGBYTES')]);

        $mime = SmtpMailer::toEmail($message, Address::create(self::FROM))->toString();

        $this->assertStringContains('multipart/related', $mime, 'the image travels with the HTML');
        $this->assertStringContains('multipart/alternative', $mime, 'text version kept');
        $this->assertSame(1, preg_match('/Content-ID: <([^>]+)>/', $mime, $id), 'inline part');
        $this->assertStringContains('Content-Disposition: inline', $mime);
        $this->assertStringContains('src=3D"cid:' . $id[1] . '"', $mime, 'HTML points at the embedded part');
        $this->assertStringContains(base64_encode('PNGBYTES'), $mime);
    }

    public function testAMessageCannotBeMalformed(): void
    {
        $image = new InlineImage('qr', 'PNG');
        $this->assertThrows(InvalidArgumentException::class, fn () => new MailMessage('a@b.fr', "Sujet\r\nBcc: x@y.fr", 'Texte'));
        $this->assertThrows(InvalidArgumentException::class, fn () => new MailMessage('a@b.fr', 'Sujet', 'Texte', null, [$image]));
        $this->assertThrows(InvalidArgumentException::class, fn () => new MailMessage('a@b.fr', 'Sujet', 'Texte', '<p>sans image</p>', [$image]));
        $this->assertThrows(InvalidArgumentException::class, fn () => new InlineImage('../qr', 'PNG'));
        $this->assertThrows(InvalidArgumentException::class, fn () => new InlineImage('qr', 'PNG', 'image/svg+xml'));
        $this->assertThrows(InvalidArgumentException::class, fn () => new InlineImage('qr', ''));
    }

    /** @return TransportInterface&object{sent: list<string>} */
    private static function transport(): TransportInterface
    {
        return new class implements TransportInterface {
            /** @var list<string> */
            public array $sent = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $this->sent[] = $message->toString();
                return null;
            }

            public function __toString(): string
            {
                return 'memory://';
            }
        };
    }
}
