<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Validation\Validator;

/** Correction d'une absence par un admin : un motif court, aucun justificatif stocke (donnee de sante, RGPD). */
final readonly class AbsenceCorrectionDto
{
    public const RULES = [
        'reason' => 'required|string|min:3|max:255',
    ];

    public function __construct(public string $reason)
    {
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);

        return new self(trim($clean['reason']));
    }
}
