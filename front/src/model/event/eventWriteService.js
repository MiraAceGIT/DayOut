import { api } from "../../core/api.js";
import { toEvent, toEvents } from "./eventMapper.js";
import { toEventPath } from "./eventRequestMapper.js";

/** @typedef {import("./event.js").Event} Event */

// Une seule page : un createur n'a pas des centaines d'evenements.
const MINE_LIMIT = 100;
const UPLOAD_TIMEOUT_MS = 30000;

/** Mes evenements, tous statuts. @param {{ signal?: AbortSignal }} [options] @returns {Promise<Event[]>} */
export async function fetchMyEvents({ signal } = {}) {
  const page = await api.get(`/events/mine?limit=${MINE_LIMIT}`, { signal });
  if (!Array.isArray(page?.items)) throw new TypeError("Invalid events response");
  return toEvents(page.items);
}

/** Un de mes evenements, brouillon compris (un admin lit aussi ceux des autres). @param {string} id @param {{ signal?: AbortSignal }} [options] */
export async function fetchMyEvent(id, { signal } = {}) {
  return toEvent(await api.get(`/events/mine/${encodeURIComponent(id)}`, { signal }));
}

/** Creation (brouillon) si `id` est null, sinon modification. @param {string|null} id @param {Record<string, unknown>} body */
export async function saveEvent(id, body) {
  return toEvent(id === null ? await api.post("/events", body) : await api.patch(toEventPath(id), body));
}

/** @param {string} id @param {File} file */
export async function uploadEventCover(id, file) {
  return toEvent(await api.put(`${toEventPath(id)}/cover`, file, { timeout: UPLOAD_TIMEOUT_MS }));
}

/** @param {string} id @param {"published" | "cancelled"} status */
export async function changeEventStatus(id, status) {
  return toEvent(await api.patch(toEventPath(id), { status }));
}

/** Brouillon seulement (un event publie s'annule). @param {string} id */
export function deleteEvent(id) {
  return api.del(toEventPath(id));
}
