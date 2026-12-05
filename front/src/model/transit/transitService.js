import { api } from "../../core/api.js";
import { toEventPath } from "../event/eventRequestMapper.js";
import { toJourney } from "./journeyMapper.js";

/** @typedef {import("./journeyMapper.js").Journey} Journey */

/** ~10 m : assez pour l'itineraire, sans transmettre la position exacte de l'utilisateur. */
const ORIGIN_DECIMALS = 4;

/**
 * @param {number|string} eventId
 * @param {{ lat: number, lng: number }} origin
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Journey>}
 */
export async function fetchJourney(eventId, origin, { signal } = {}) {
  const query = new URLSearchParams({ fromLat: origin.lat.toFixed(ORIGIN_DECIMALS), fromLng: origin.lng.toFixed(ORIGIN_DECIMALS) });
  return toJourney(await api.get(`${toEventPath(eventId)}/journey?${query}`, { signal }));
}
