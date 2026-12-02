<?php
declare(strict_types=1);

namespace App\Model\Mails;

/**
 * Mail envoye quand on tente de s'inscrire avec une adresse qui a deja un compte : POST /v1/users repond comme pour une
 * inscription, seul le proprietaire de la boite apprend que le compte existe. Aucun texte saisi dans le formulaire
 * (prenom...) n'y figure : un inconnu ne doit pas pouvoir ecrire dans la boite d'un autre.
 */
final class AccountExistsMail
{
    public const SUBJECT = 'Tu as déjà un compte DayOut';

    public static function body(string $frontUrl): string
    {
        return "Bonjour,\n\n"
            . "Quelqu'un (toi, sans doute) vient de demander la création d'un compte DayOut avec cette adresse e-mail, "
            . "qui a déjà un compte. Aucun nouveau compte n'a été créé.\n\n"
            . "Si c'est toi : connecte-toi sur $frontUrl. Si tu n'as pas encore confirmé ton adresse, utilise le lien "
            . "reçu lors de ta première inscription (valable 24 h) ; passé ce délai, tu pourras t'inscrire à nouveau.\n\n"
            . "Si tu n'es pas à l'origine de cette demande, ignore ce message : ton compte n'a pas été modifié.";
    }
}
