<?php
declare(strict_types=1);

namespace App\Model\Profile;

final class EmailChangeMail
{
    public const SUBJECT = 'Confirme ta nouvelle adresse e-mail DayOut';

    public const NOTICE_SUBJECT = 'Ton adresse e-mail DayOut a été modifiée';

    public static function body(string $firstName, string $link): string
    {
        return "Bonjour {$firstName},\n\n"
            . "Pour utiliser cette adresse sur DayOut, confirme-la en ouvrant ce lien (valable 24 h, une seule fois) :\n"
            . "$link\n\n"
            . "Si tu n'as pas demandé ce changement, ignore ce message : ton adresse actuelle reste active.";
    }

    public static function notice(string $firstName, string $newEmail): string
    {
        return "Bonjour {$firstName},\n\n"
            . "L'adresse e-mail de ton compte DayOut est désormais {$newEmail}.\n\n"
            . "Si tu n'es pas à l'origine de ce changement, contacte vite l'équipe DayOut pour sécuriser ton compte.";
    }
}
