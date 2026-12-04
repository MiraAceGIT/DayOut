<?php
declare(strict_types=1);

namespace App\Model\Session;

use JsonSerializable;

/** Reponse de POST /v1/verification-links : le lien lui-meme seulement en mode demo (MAIL_DEMO). */
final readonly class VerificationLinkDto implements JsonSerializable
{
    public function __construct(public ?string $demoConfirmationUrl)
    {
    }

    /** @return array{demoConfirmationUrl: ?string} */
    public function jsonSerialize(): array
    {
        return ['demoConfirmationUrl' => $this->demoConfirmationUrl];
    }
}
