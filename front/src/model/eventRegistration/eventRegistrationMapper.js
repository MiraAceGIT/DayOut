import { toEvent } from "../event/eventMapper.js";

/** @typedef {import("./eventRegistrationDto.js").EventRegistrationDto} EventRegistrationDto */
/** @typedef {import("./eventRegistration.js").EventRegistration} EventRegistration */

/** @param {EventRegistrationDto} dto @returns {EventRegistration} */
export function toEventRegistration(dto) {
  return {
    id: dto.id,
    status: dto.status,
    registeredAt: dto.registeredAt,
    checkInToken: dto.checkInToken,
    event: toEvent(dto.event),
  };
}

/** @param {EventRegistrationDto[]} dtos @returns {EventRegistration[]} */
export function toEventRegistrations(dtos) {
  return dtos.map(toEventRegistration);
}
