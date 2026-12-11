<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Mail\InlineImage;
use App\Core\Mail\MailMessage;
use App\Model\Event\EventDto;
use App\Model\EventRegistration\Attendance\CheckInToken;
use App\Shared\DateFormatter;

final class EventRegistrationMail
{
    public const QR_IMAGE = 'check-in-qr.png';

    /** @param ?string $qrPng QR code du jeton ; null : le mail part quand meme, avec le code en texte. */
    public static function message(
        string $to,
        string $firstName,
        EventDto $event,
        string $checkInToken,
        string $frontUrl,
        ?string $qrPng,
    ): MailMessage {
        return new MailMessage(
            $to,
            self::subject($event),
            self::body($firstName, $event, $checkInToken, $frontUrl),
            self::html($firstName, $event, $checkInToken, $frontUrl, $qrPng !== null),
            $qrPng === null ? [] : [new InlineImage(self::QR_IMAGE, $qrPng)],
        );
    }

    public static function subject(EventDto $event): string
    {
        return 'Inscription confirmée : ' . str_replace(["\r", "\n"], ' ', $event->title);
    }

    public static function body(string $firstName, EventDto $event, string $checkInToken, string $frontUrl): string
    {
        $place = self::place($event);

        return "Bonjour {$firstName},\n\n"
            . "Ton inscription est confirmée :\n\n"
            . "{$event->title}\n"
            . 'Le ' . DateFormatter::longDateTime($event->startAt) . "\n"
            . ($place !== '' ? "$place\n" : '')
            . "\nDétail de l'événement : " . self::eventUrl($event, $frontUrl) . "\n"
            . "\nLe jour J, présente à l'entrée le QR code affiché dans « Mes événements » : {$frontUrl}/my-registrations\n"
            . 'Si le QR code ne passe pas, donne ce code d\'entrée : ' . CheckInToken::format($checkInToken) . "\n"
            . "Il est personnel : ne le partage pas, il ne peut être validé qu'une seule fois.\n\n"
            . "Un empêchement ? Désinscris-toi depuis la page de l'événement avant son début : ta place sera "
            . "libérée pour un autre étudiant et ce ne sera pas compté comme une absence.\n\n"
            . 'À bientôt sur DayOut !';
    }

    public static function html(string $firstName, EventDto $event, string $checkInToken, string $frontUrl, bool $withQrImage): string
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $muted = 'color:#6b6280;font-size:14px';
        $link = 'color:#ae4705';
        $place = self::place($event);
        $qr = $withQrImage
            ? '<p style="margin:24px 0 8px;text-align:center"><img src="cid:' . self::QR_IMAGE . '" width="240" height="240"'
                . ' alt="QR code d’entrée" style="display:inline-block;border:0"></p>'
            : '';

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>' . $e(self::subject($event)) . '</title></head>'
            . '<body style="margin:0;padding:24px;background:#f7f5fa;font-family:Arial,Helvetica,sans-serif;color:#241238">'
            . '<div style="max-width:560px;margin:0 auto;padding:24px;background:#ffffff;border-radius:14px">'
            . '<p>Bonjour ' . $e($firstName) . ',</p>'
            . '<p>Ton inscription est confirmée :</p>'
            . '<p style="font-size:18px;font-weight:bold;margin-bottom:4px">' . $e($event->title) . '</p>'
            . '<p style="margin-top:0">Le ' . $e(DateFormatter::longDateTime($event->startAt))
            . ($place !== '' ? '<br>' . $e($place) : '') . '</p>'
            . '<p><a href="' . $e(self::eventUrl($event, $frontUrl)) . '" style="' . $link . '">Détail de l’événement</a></p>'
            . '<h2 style="font-size:16px;margin-top:24px">Ton entrée</h2>'
            . '<p>Le jour J, présente ce QR code à l’entrée. Il est aussi dans '
            . '<a href="' . $e($frontUrl . '/my-registrations') . '" style="' . $link . '">« Mes événements »</a>.</p>'
            . $qr
            . '<p style="text-align:center">Code d’entrée si le QR code ne passe pas :<br>'
            . '<strong style="font-family:Consolas,Menlo,monospace;font-size:16px;letter-spacing:1px">'
            . $e(CheckInToken::format($checkInToken)) . '</strong></p>'
            . '<p style="' . $muted . '">Il est personnel : ne le partage pas, il ne peut être validé qu’une seule fois.</p>'
            . '<p style="' . $muted . '">Un empêchement ? Désinscris-toi depuis la page de l’événement avant son début : '
            . 'ta place sera libérée pour un autre étudiant et ce ne sera pas compté comme une absence.</p>'
            . '<p>À bientôt sur DayOut !</p>'
            . '</div></body></html>';
    }

    private static function place(EventDto $event): string
    {
        return implode(', ', array_filter([
            $event->venueName,
            $event->addressLine,
            trim(($event->postalCode ?? '') . ' ' . ($event->city ?? '')),
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }

    private static function eventUrl(EventDto $event, string $frontUrl): string
    {
        return "{$frontUrl}/event?id=" . rawurlencode($event->id);
    }
}
