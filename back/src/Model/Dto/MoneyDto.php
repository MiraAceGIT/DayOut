<?php
declare(strict_types=1);

namespace App\Model\Dto;

use App\Core\ValidationException;
use App\Core\Validator;
use JsonSerializable;

/**
 * Montant du contrat (ADR 0002 §4) : `{ "amount": "15.00", "currency": "EUR" }`, montant en chaine decimale a deux
 * decimales, jamais un nombre flottant. La base garde des centimes entiers (`price_cents`) : la conversion se fait ici,
 * par manipulation de chaine, sans aucun calcul flottant.
 */
final readonly class MoneyDto implements JsonSerializable
{
    public const CURRENCY = 'EUR';

    /** Seules devises acceptees en ecriture. */
    public const CURRENCIES = [self::CURRENCY];

    /** Entier positif sans zero initial superflu, au plus deux decimales : "0", "15", "15.5", "15.00". */
    private const AMOUNT_PATTERN = '/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D';

    public function __construct(
        public int $cents,
        public string $currency = self::CURRENCY,
    ) {
    }

    public static function fromCents(int $cents, string $currency = self::CURRENCY): self
    {
        return new self($cents, $currency);
    }

    /**
     * Objet `{ amount, currency }` recu du client -> centimes. Erreurs sous `$field.amount` / `$field.currency`
     * (chemin pointe, ADR 0002 §3), toutes rapportees en une fois.
     *
     * @throws ValidationException
     */
    public static function fromInput(mixed $input, string $field = 'price'): self
    {
        if (!is_array($input) || array_is_list($input) && $input !== []) {
            throw ValidationException::field($field, 'Must be an object { amount, currency }');
        }
        $errors = [];
        $amount = $input['amount'] ?? null;
        $cents = null;
        if ($amount === null) {
            $errors["$field.amount"] = 'This field is required';
        } elseif (!is_string($amount)) {
            $errors["$field.amount"] = 'Must be a decimal string such as "15.00"';
        } else {
            $cents = self::parseCents($amount);
            if ($cents === null) {
                $errors["$field.amount"] = 'Must be a decimal string with at most 2 decimals, between "0.00" and "'
                    . self::format((int) Validator::INT_UNSIGNED_MAX) . '"';
            }
        }
        $currency = $input['currency'] ?? null;
        if ($currency === null) {
            $errors["$field.currency"] = 'This field is required';
        } elseif (!is_string($currency) || !in_array($currency, self::CURRENCIES, true)) {
            $errors["$field.currency"] = 'Must be one of: ' . implode(', ', self::CURRENCIES);
        }
        if ($errors !== [] || $cents === null || !is_string($currency)) {
            throw new ValidationException($errors);
        }
        return new self($cents, $currency);
    }

    /**
     * "15.5" -> 1550, sans flottant : partie entiere et decimales (completees a 2) concatenees. Null si le format
     * est invalide ou si le montant depasse la colonne INT UNSIGNED de la base.
     */
    public static function parseCents(string $amount): ?int
    {
        if (preg_match(self::AMOUNT_PATTERN, $amount, $m) !== 1) {
            return null;
        }
        $digits = ltrim($m[1] . str_pad($m[2] ?? '', 2, '0'), '0');
        if ($digits === '') {
            return 0;
        }
        $max = Validator::INT_UNSIGNED_MAX;
        // Comparaison de chaines de chiffres (meme longueur) : pas de debordement d'entier, meme sur 32 bits.
        if (strlen($digits) > strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            return null;
        }
        return (int) $digits;
    }

    /** 1550 -> "15.50" : deux decimales, toujours. */
    public static function format(int $cents): string
    {
        $digits = str_pad((string) $cents, 3, '0', STR_PAD_LEFT);
        return substr($digits, 0, -2) . '.' . substr($digits, -2);
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    /** @return array{amount: string, currency: string} */
    public function jsonSerialize(): array
    {
        return ['amount' => self::format($this->cents), 'currency' => $this->currency];
    }
}
