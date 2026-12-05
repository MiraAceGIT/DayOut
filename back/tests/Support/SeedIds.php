<?php
declare(strict_types=1);

namespace Tests\Support;

/** Identifiants de infra/sql/seed.sql : prefixe par table (a0 ecoles, c0 utilisateurs, d0 evenements, f8 FAQ) + numero. */
final class SeedIds
{
    public const ADMIN = 'c0000000-0000-0000-0000-000000000001';
    public const BDE_ISEP = 'c0000000-0000-0000-0000-000000000002';   // createur
    public const ORGA_EPITA = 'c0000000-0000-0000-0000-000000000003'; // createur
    public const EPITECH = 'c0000000-0000-0000-0000-000000000004';    // createur
    public const PENDING = 'c0000000-0000-0000-0000-000000000005';    // demande createur en attente
    public const YOVANNE = 'c0000000-0000-0000-0000-000000000006';    // participant ISEP

    public static function school(int $number): string
    {
        return self::id('a0', $number);
    }

    public static function user(int $number): string
    {
        return self::id('c0', $number);
    }

    public static function event(int $number): string
    {
        return self::id('d0', $number);
    }

    public static function faq(int $number): string
    {
        return self::id('f8', $number);
    }

    /** Numero d'un identifiant du seed, pour des assertions lisibles. */
    public static function numberOf(string $id): int
    {
        return (int) substr($id, -12);
    }

    private static function id(string $prefix, int $number): string
    {
        return sprintf('%s000000-0000-0000-0000-%012d', $prefix, $number);
    }
}
