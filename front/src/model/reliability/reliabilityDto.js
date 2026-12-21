/** @typedef {"exemplary"|"reliable"|"newcomer"|"irregular"|"paused"} ReliabilityLevelDto */

/**
 * Niveau et score du compte connecte (GET /me/reliability).
 * @typedef {object} MyReliabilityDto
 * @property {ReliabilityLevelDto} level
 * @property {number} score
 * @property {string|null} pausedUntil
 */

/**
 * Fiche du back-office (GET /admin/users/{id}/absences).
 * @typedef {object} AdminReliabilityDto
 * @property {number} score
 * @property {ReliabilityLevelDto} level
 * @property {string|null} pausedUntil
 * @property {AbsenceDto[]} absences
 */

/**
 * @typedef {object} AbsenceDto
 * @property {string} registrationId
 * @property {string} eventId
 * @property {string} eventTitle
 * @property {string} eventStartAt
 * @property {number} points
 * @property {boolean} corrected
 * @property {string|null} correctionReason
 * @property {string|null} correctedAt
 */

export {};
