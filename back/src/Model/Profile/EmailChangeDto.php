<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class EmailChangeDto implements JsonSerializable
{
    public function __construct(public string $pendingEmail, public ?string $demoConfirmationUrl)
    {
        Invariant::check($this, ['pendingEmail' => 'required|string', 'demoConfirmationUrl' => 'nullable|filled|string']);
    }

    /** @return array{pendingEmail: string, demoConfirmationUrl: ?string} */
    public function jsonSerialize(): array
    {
        return ['pendingEmail' => $this->pendingEmail, 'demoConfirmationUrl' => $this->demoConfirmationUrl];
    }
}
