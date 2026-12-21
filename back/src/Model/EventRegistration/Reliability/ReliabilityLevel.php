<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

/**
 * Niveau de fiabilite d'un membre, d'apres son score. Les libelles affiches sont dans le front (« En progres » pour
 * Irregular, « Suspendu » pour Paused). Seul Paused bloque les inscriptions gratuites ; pas de limite par niveau.
 */
enum ReliabilityLevel: string
{
    case Exemplary = 'exemplary';
    case Reliable = 'reliable';
    case Newcomer = 'newcomer';
    case Irregular = 'irregular';
    case Paused = 'paused';
}
