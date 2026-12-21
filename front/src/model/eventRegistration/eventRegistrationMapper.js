import { toEvent } from "../event/eventMapper.js";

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

/** @param {EventRegistrantsDto} dto @returns {EventRegistrants} */
export function toEventRegistrants(dto) {
  return {
    event: toEvent(dto.event),
    presenceRecorded: dto.presenceRecorded === true,
    items: dto.items.map(({ id, firstName, lastName, school, registeredAt, presence }) =>
      ({ id, firstName, lastName, school, registeredAt, presence })),
  };
}

/** @param {EventRegistrationDto[]} dtos @returns {EventRegistration[]} */
export function toEventRegistrations(dtos) {
  return dtos.map(toEventRegistration);
}
