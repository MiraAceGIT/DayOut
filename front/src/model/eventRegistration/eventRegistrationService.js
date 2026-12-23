import { api } from "../../core/api.js";
import { isApiError } from "../../core/errors.js";
import { toEventRegistrants, toEventRegistration, toEventRegistrations } from "./eventRegistrationMapper.js";

/** @typedef {import("./eventRegistration.js").EventRegistration} EventRegistration */

/** "registration" au singulier : l'inscription du compte connecte. @param {string} eventId */
function registrationPath(eventId) {
  return `/events/${encodeURIComponent(eventId)}/registration`;
}

/**
 * Mon inscription a cet evenement, ou null si je n'y suis pas inscrit (404 REGISTRATION_NOT_FOUND : cas normal).
 * @param {string} eventId
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<EventRegistration|null>}
 */
export async function fetchMyRegistration(eventId, { signal } = {}) {
  try {
    return toEventRegistration(await api.get(registrationPath(eventId), { signal }));
  } catch (error) {
    if (isApiError(error) && error.code === "REGISTRATION_NOT_FOUND") return null;
    throw error;
  }
}

/** @param {string} eventId @returns {Promise<EventRegistration>} l'inscription, avec l'evenement et ses places a jour */
export async function registerToEvent(eventId) {
  return toEventRegistration(await api.post(registrationPath(eventId)));
}

/** @param {string} eventId @returns {Promise<void>} */
export async function unregisterFromEvent(eventId) {
  await api.del(registrationPath(eventId));
}

/**
 * Mes evenements a venir, en cours compris, du plus proche au plus lointain.
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<EventRegistration[]>}
 */
export async function fetchMyUpcomingRegistrations({ signal } = {}) {
  const list = await api.get("/me/registrations", { signal });
  if (!Array.isArray(list?.items)) throw new TypeError("Invalid registrations response");
  return toEventRegistrations(list.items);
}

/**
 * Suivi des inscrits d'un de mes evenements (createur de l'evenement ou admin), du plus ancien au plus recent.
 * @param {string} eventId
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<import("./eventRegistration.js").EventRegistrants>}
 */
export async function fetchEventRegistrants(eventId, { signal } = {}) {
  const dto = await api.get(`/events/${encodeURIComponent(eventId)}/registrations`, { signal });
  if (!Array.isArray(dto?.items)) throw new TypeError("Invalid registrants response");
  return toEventRegistrants(dto);
}
