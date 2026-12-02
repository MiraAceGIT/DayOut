<?php
declare(strict_types=1);

namespace Tests\Support;

/** Identifiants publics (UUID v7) fixes des comptes de infra/sql/seed.sql. */
final class SeedIds
{
    public const ADMIN = '01a19467-ebe8-7861-9998-7edaa05cdf57';      // user 1
    public const BDE_ISEP = '01a19467-efd0-7cb8-b5c0-682a6cd52880';   // user 2, createur
    public const ORGA_EPITA = '01a19467-f3b8-7e71-aadf-ab3aa738e912'; // user 3, createur
    public const EPITECH = '01a19467-f7a0-77d5-a2c2-7f494146a364';    // user 4, createur
    public const PENDING = '01a19467-fb88-7fd9-a8cb-22297d79dbfb';    // user 5, demande createur en attente
}
