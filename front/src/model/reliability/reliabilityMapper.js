import { RELIABILITY_LEVELS } from "./reliability.js";

/** @typedef {import("./reliabilityDto.js").MyReliabilityDto} MyReliabilityDto */
/** @typedef {import("./reliabilityDto.js").AdminReliabilityDto} AdminReliabilityDto */
/** @typedef {import("./reliabilityDto.js").AbsenceDto} AbsenceDto */
/** @typedef {import("./reliability.js").MyReliability} MyReliability */
/** @typedef {import("./reliability.js").AdminReliability} AdminReliability */
/** @typedef {import("./reliability.js").Absence} Absence */
/** @typedef {import("./reliability.js").ReliabilityLevel} ReliabilityLevel */

/** @param {unknown} value @returns {ReliabilityLevel} */
function toLevel(value) {
  if (!RELIABILITY_LEVELS.includes(/** @type {ReliabilityLevel} */ (value))) throw new TypeError(`Unknown reliability level: ${String(value)}`);
  return /** @type {ReliabilityLevel} */ (value);
}

/** @param {string|null} value @returns {Date|null} */
function toDateOrNull(value) {
  return value === null ? null : new Date(value);
}

/** Score entier ramene entre 0 et 100. @param {unknown} value */
function toScore(value) {
  return Number.isInteger(value) ? Math.min(100, Math.max(0, /** @type {number} */ (value))) : 0;
}

/** @param {MyReliabilityDto} dto @returns {MyReliability} */
export function toMyReliability(dto) {
  return {
    level: toLevel(dto.level),
    score: toScore(dto.score),
    pausedUntil: toDateOrNull(dto.pausedUntil),
  };
}

/** @param {AbsenceDto} dto @returns {Absence} */
export function toAbsence(dto) {
  return {
    registrationId: dto.registrationId,
    eventId: dto.eventId,
    eventTitle: dto.eventTitle,
    eventStartAt: new Date(dto.eventStartAt),
    points: Number(dto.points) || 0,
    corrected: dto.corrected === true,
    correctionReason: dto.correctionReason ?? null,
    correctedAt: toDateOrNull(dto.correctedAt),
  };
}

/** @param {AdminReliabilityDto} dto @returns {AdminReliability} */
export function toAdminReliability(dto) {
  if (!Array.isArray(dto?.absences)) throw new TypeError("Invalid reliability response");
  return {
    score: Number(dto.score) || 0,
    level: toLevel(dto.level),
    pausedUntil: toDateOrNull(dto.pausedUntil),
    absences: dto.absences.map(toAbsence),
  };
}
