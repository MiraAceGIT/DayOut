import { api } from "../../core/api.js";
import { toEventRegistrations } from "../mappers/event/eventRegistrationsMapper.js";
import { toEventPath } from "../mappers/event/eventRequestMapper.js";

/** @typedef {import("../dto/eventRegistrationsDto.js").EventRegistrationsDto} EventRegistrationsDto */

/**
 * Inscrits d'un event : reserve a son createur et aux administrateurs (401 / 403 sinon).
 * @param {number|string} id
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchEventRegistrations(id, { signal } = {}) {
  /** @type {EventRegistrationsDto} */
  const dto = await api.get(`${toEventPath(id)}/registrations`, { signal });
  return toEventRegistrations(dto);
}
