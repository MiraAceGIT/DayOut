<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

/**
 * Bareme du score de fiabilite (D14) : le seul endroit ou changer une valeur.
 * Le seuil de pause est aussi dans le trigger d'inscription (migration 20261213192756_reliability_score).
 */
final class ReliabilityRules
{
    public const START_SCORE = 60;
    public const MIN_SCORE = 0;
    public const MAX_SCORE = 100;

    public const PRESENCE = 5;
    public const ABSENCE = -15;
    public const LATE_CANCELLATION = -5;
    public const LATE_CANCELLATION_HOURS = 24;

    /** Joker : la premiere absence de chaque annee scolaire ne coute rien ; l'annee commence le 1er septembre. */
    public const SCHOOL_YEAR_START_MONTH = 9;

    /** Score minimal de chaque niveau ; sous IRREGULAR_MIN, le compte est suspendu (en pause). */
    public const EXEMPLARY_MIN = 75;
    public const RELIABLE_MIN = 50;
    public const IRREGULAR_MIN = 30;

    /** Niveau Nouveau tant que le membre a moins de 3 evenements passes (presences et absences). */
    public const NEWCOMER_EVENTS = 3;

    public const PAUSE_DAYS = 7;
    /** Fin de pause : niveau En progres, une absence de plus ne suffit pas a y retourner (45 - 15 = 30). */
    public const SCORE_AFTER_PAUSE = 45;
}
