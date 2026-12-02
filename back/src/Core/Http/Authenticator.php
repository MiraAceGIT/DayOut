<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Request;

/**
 * Qui fait la requete. Interface du Core, implementee par l'application (sessions en base) et choisie dans
 * config/container.php : RequireAuth et Authenticate ne connaissent ni la base ni les cookies.
 */
interface Authenticator
{
    /**
     * Requete avec RequireAuth::USER_ID et USER_ROLE si une session valide l'accompagne, telle quelle sinon.
     * HttpException si la session est valide mais la requete suspecte (ecriture sans jeton CSRF).
     */
    public function authenticate(Request $request): Request;
}
