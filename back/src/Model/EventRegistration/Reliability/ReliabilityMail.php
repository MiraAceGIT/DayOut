<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use App\Shared\DateFormatter;

/** Mail envoye au debut d'une pause des inscriptions gratuites (niveau Suspendu). */
final class ReliabilityMail
{
    public static function pauseSubject(): string
    {
        return 'Tes inscriptions gratuites sont suspendues';
    }

    public static function pauseBody(string $firstName, StartedPause $pause, string $frontUrl): string
    {
        $released = $pause->releasedEvents === [] ? '' : "Tes inscriptions gratuites à venir ont été libérées pour d'autres étudiants :\n"
            . implode('', array_map(static fn (string $title): string => '- ' . str_replace(["\r", "\n"], ' ', $title) . "\n", $pause->releasedEvents))
            . "\n";

        return "Bonjour {$firstName},\n\n"
            . "Tu as manqué plusieurs événements auxquels tu étais inscrit : tes inscriptions aux événements gratuits "
            . 'sont suspendues jusqu\'au ' . DateFormatter::longDate($pause->until) . ".\n\n"
            . "En attendant, tu peux toujours consulter DayOut, réserver des événements payants sur leur billetterie "
            . "et organiser tes propres événements.\n\n"
            . $released
            . "Ensuite, tu repars au niveau « En progrès » : "
            . "chaque présence te fait remonter.\n\n"
            . "Une absence à contester ? Écris à l'équipe DayOut depuis la page Contact ({$frontUrl}/contact) : elle peut la corriger.\n\n"
            . "Ton niveau et ton score sont dans ton profil : {$frontUrl}/profile\n\n"
            . 'À bientôt sur DayOut !';
    }
}
