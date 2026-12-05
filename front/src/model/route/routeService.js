import { api } from "../../core/api.js";
import { toEventPath } from "../event/eventRequestMapper.js";
import { ORIGIN_DECIMALS, toRoute } from "./routeMapper.js";

/** @typedef {import("./routeMapper.js").Route} Route */
/** @typedef {import("./routeMapper.js").TravelMode} TravelMode */

/**
 * Meilleur itinéraire vers l'événement ; le serveur choisit le calculateur (PRIM ou OSRM).
 * @param {string} eventId
 * @param {TravelMode} mode
 * @param {{ lat: number, lng: number }} origin
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Route>}
 */
export async function fetchRoute(eventId, mode, origin, { signal } = {}) {
  const query = new URLSearchParams({ mode, fromLat: origin.lat.toFixed(ORIGIN_DECIMALS), fromLng: origin.lng.toFixed(ORIGIN_DECIMALS) });
  const [best] = await api.get(`${toEventPath(eventId)}/routes?${query}`, { signal });
  return toRoute(best);
}
