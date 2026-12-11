<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
use App\Model\EventRegistration\Attendance\CheckInToken;
use App\Shared\DateFormatter;

final class EventRegistrationMail
{
    public static function subject(EventDto $event): string
    {
        return 'Inscription confirmée : ' . str_replace(["\r", "\n"], ' ', $event->title);
    }

    public static function body(string $firstName, EventDto $event, string $checkInToken, string $frontUrl): string
    {
        $place = implode(', ', array_filter([
            $event->venueName,
            $event->addressLine,
            trim(($event->postalCode ?? '') . ' ' . ($event->city ?? '')),
        ], static fn (?string $part): bool => $part !== null && $part !== ''));

        return "Bonjour {$firstName},\n\n"
            . "Ton inscription est confirmée :\n\n"
            . "{$event->title}\n"
            . 'Le ' . DateFormatter::longDateTime($event->startAt) . "\n"
            . ($place !== '' ? "$place\n" : '')
            . "\nDétail de l'événement : {$frontUrl}/event?id=" . rawurlencode($event->id) . "\n"
            . "\nLe jour J, présente à l'entrée le QR code affiché dans « Mes événements » : {$frontUrl}/my-registrations\n"
            . 'Si le QR code ne passe pas, donne ce code d\'entrée : ' . CheckInToken::format($checkInToken) . "\n"
            . "Il est personnel : ne le partage pas, il ne peut être validé qu'une seule fois.\n\n"
            . "Un empêchement ? Désinscris-toi depuis la page de l'événement avant son début : ta place sera "
            . "libérée pour un autre étudiant et ce ne sera pas compté comme une absence.\n\n"
            . 'À bientôt sur DayOut !';
    }
}
