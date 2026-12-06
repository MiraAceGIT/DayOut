import { api } from "../../core/api.js";
import { MAX_PAGE_LIMIT } from "../../core/apiLimits.js";
import { toPlanning, toPlanningCreateDto, toPlanningLegs, toPlanningSummary } from "./planningMapper.js";

/** @typedef {import("./planning.js").Planning} Planning */
/** @typedef {import("./planning.js").PlanningSummary} PlanningSummary */
/** @typedef {import("./planning.js").PlanningLeg} PlanningLeg */
/** @typedef {import("../route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {{ signal?: AbortSignal }} RequestOptions */

/** @param {string} id */
const planningPath = (id) => `/plannings/${encodeURIComponent(id)}`;

/**
 * Tous mes plannings (le plafond d'une page suffit : quelques plannings par étudiant).
 * @param {RequestOptions} [options]
 * @returns {Promise<PlanningSummary[]>}
 */
export async function fetchPlannings({ signal } = {}) {
  /** @type {import("./planningDto.js").PlanningPageDto} */
  const page = await api.get(`/plannings?${new URLSearchParams({ sortBy: "day", limit: String(MAX_PAGE_LIMIT) })}`, { signal });
  return page.items.map(toPlanningSummary);
}

/** Trajets estimés à vol d'oiseau. @param {string} id @param {RequestOptions} [options] @returns {Promise<Planning>} */
export async function fetchPlanning(id, { signal } = {}) {
  return toPlanning(await api.get(planningPath(id), { signal }));
}

/** Trajets par itinéraire (OSRM, PRIM). @param {string} id @param {RequestOptions} [options] @returns {Promise<PlanningLeg[]>} */
export async function fetchPlanningLegs(id, { signal } = {}) {
  return toPlanningLegs(await api.get(`${planningPath(id)}/legs`, { signal }));
}

/** @param {{ name: string, day: string, travelMode?: TravelMode }} planning @param {RequestOptions} [options] @returns {Promise<Planning>} */
export async function createPlanning(planning, { signal } = {}) {
  return toPlanning(await api.post("/plannings", toPlanningCreateDto(planning), { signal }));
}

/** @param {string} id @param {import("./planningDto.js").PlanningUpdateDto} changes @param {RequestOptions} [options] @returns {Promise<Planning>} */
export async function updatePlanning(id, changes, { signal } = {}) {
  return toPlanning(await api.patch(planningPath(id), changes, { signal }));
}

/** @param {string} id @param {RequestOptions} [options] */
export async function deletePlanning(id, { signal } = {}) {
  await api.del(planningPath(id), { signal });
}

/** Idempotent. @param {string} id @param {string} eventId @param {RequestOptions} [options] @returns {Promise<Planning>} */
export async function addEventToPlanning(id, eventId, { signal } = {}) {
  return toPlanning(await api.put(`${planningPath(id)}/events/${encodeURIComponent(eventId)}`, undefined, { signal }));
}

/** @param {string} id @param {string} eventId @param {RequestOptions} [options] @returns {Promise<Planning>} */
export async function removeEventFromPlanning(id, eventId, { signal } = {}) {
  return toPlanning(await api.del(`${planningPath(id)}/events/${encodeURIComponent(eventId)}`, { signal }));
}
