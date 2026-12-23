import { toEvent } from "../event/eventMapper.js";
import { RELIABILITY_LEVELS } from "../reliability/reliability.js";

/** @typedef {import("./eventRegistrationDto.js").EventRegistrationDto} EventRegistrationDto */
/** @typedef {import("./eventRegistration.js").EventRegistration} EventRegistration */

/** @param {EventRegistrationDto} dto @returns {EventRegistration} */
export function toEventRegistration(dto) {
  return {
    id: dto.id,
    status: dto.status,
    registeredAt: dto.registeredAt,
    event: toEvent(dto.event),
  };
}

/** @typedef {import("./eventRegistrationDto.js").EventRegistrantsDto} EventRegistrantsDto */
/** @typedef {import("./eventRegistration.js").EventRegistrants} EventRegistrants */
/** @typedef {import("../reliability/reliability.js").ReliabilityLevel} ReliabilityLevel */

/** Niveau connu, sinon null (rien a afficher). @param {unknown} value @returns {ReliabilityLevel|null} */
function toLevelOrNull(value) {
  return RELIABILITY_LEVELS.includes(/** @type {ReliabilityLevel} */ (value)) ? /** @type {ReliabilityLevel} */ (value) : null;
}

/** Score entier entre 0 et 100, sinon null. @param {unknown} value @returns {number|null} */
function toScoreOrNull(value) {
  return Number.isInteger(value) ? Math.min(100, Math.max(0, /** @type {number} */ (value))) : null;
}

/** @param {EventRegistrantsDto} dto @returns {EventRegistrants} */
export function toEventRegistrants(dto) {
  return {
    event: toEvent(dto.event),
    presenceRecorded: dto.presenceRecorded === true,
    items: dto.items.map(({ id, firstName, lastName, school, registeredAt, presence, reliabilityLevel, reliabilityScore }) =>
      ({ id, firstName, lastName, school, registeredAt, presence,
        reliabilityLevel: toLevelOrNull(reliabilityLevel), reliabilityScore: toScoreOrNull(reliabilityScore) })),
  };
}

/** @param {EventRegistrationDto[]} dtos @returns {EventRegistration[]} */
export function toEventRegistrations(dtos) {
  return dtos.map(toEventRegistration);
}
