import { api } from "../../core/api.js";
import { toEvent, toEvents } from "./eventMapper.js";
import { toEventPath, toEventQuery } from "./eventRequestMapper.js";
import { DEFAULT_PAGE_LIMIT } from "../common/pageQueryMapper.js";

/** @typedef {import("./eventDto.js").EventPageDto} EventPageDto */

/** @param {{ limit?: number, offset?: number, from?: string, query?: string,
 *             origin?: { lat: number, lng: number }, radiusKm?: number, signal?: AbortSignal }} [options] */
export async function fetchUpcomingEventPage({
  limit = DEFAULT_PAGE_LIMIT, offset = 0, from, query: keyword = "", origin, radiusKm, signal,
} = {}) {
  const query = toEventQuery({ limit, offset, from, keyword, origin, radiusKm });
  /** @type {EventPageDto} */
  const page = await api.get(`/events?${query}`, { signal });
  return {
    items: toEvents(page.items), limit: page.limit, offset: page.offset, hasMore: page.hasMore, total: page.total ?? null,
  };
}

/** @param {{ limit?: number, query?: string, origin?: { lat: number, lng: number }, radiusKm?: number,
 *             signal?: AbortSignal }} [options]
 */
export async function fetchUpcomingEvents(options = {}) {
  return (await fetchUpcomingEventPage(options)).items;
}

/** @param {number|string} id
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchEvent(id, { signal } = {}) {
  /** @type {import("./eventDto.js").EventDto} */
  const dto = await api.get(toEventPath(id), { signal });
  return toEvent(dto);
}

/**
 * Enregistre un clic billetterie pour l'utilisateur connecte.
 * @param {string} id
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function recordTicketClick(id, { signal } = {}) {
  return api.post(`${toEventPath(id)}/ticket-click`, {}, { signal });
}
