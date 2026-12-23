/** @typedef {import("./reliabilityDto.js").ReliabilityLevelDto} ReliabilityLevel */

/**
 * @typedef {object} MyReliability
 * @property {ReliabilityLevel} level
 * @property {number} score      score de fiabilite, de 0 a 100
 * @property {Date|null} pausedUntil fin de la pause, null hors pause
 */

/**
 * @typedef {object} Absence
 * @property {string} registrationId
 * @property {string} eventId
 * @property {string} eventTitle
 * @property {Date} eventStartAt
 * @property {number} points     points perdus (0 avec le joker du premier evenement)
 * @property {boolean} corrected
 * @property {string|null} correctionReason
 * @property {Date|null} correctedAt
 */

/**
 * @typedef {object} AdminReliability
 * @property {number} score
 * @property {ReliabilityLevel} level
 * @property {Date|null} pausedUntil
 * @property {Absence[]} absences
 */

export const RELIABILITY_LEVELS = /** @type {const} */ (["exemplary", "reliable", "newcomer", "irregular", "paused"]);
