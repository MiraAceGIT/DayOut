import { cleanKeyword } from "../common/keyword.js";
import { toPageQuery } from "../common/pageQueryMapper.js";

export const MIN_RADIUS_KM = 1;
export const MAX_RADIUS_KM = 20;
// Position arrondie a ~100 m : elle part dans l'URL (logs serveur, proxys).
const ORIGIN_DECIMALS = 3;

/**
 * @typedef {object} EventQuery
 * @property {number} [limit]
 * @property {number} [offset]
 * @property {string} [from]
 * @property {string} [keyword]
 * @property {{ lat: number, lng: number }} [origin]
 * @property {number} [radiusKm]
 */

/** @param {EventQuery} [options] */
export function toEventQuery({ limit, offset = 0, from, keyword = "", origin, radiusKm } = {}) {
  const query = toPageQuery({ limit, offset });
  if (from) query.set("from", from);
  const q = cleanKeyword(keyword);
  if (q) query.set("q", q);
  if (origin && Number.isFinite(origin.lat) && Number.isFinite(origin.lng) && Number.isFinite(radiusKm)) {
    const clamped = Math.min(MAX_RADIUS_KM, Math.max(MIN_RADIUS_KM, /** @type {number} */ (radiusKm)));
    query.set("lat", String(Number(origin.lat.toFixed(ORIGIN_DECIMALS))));
    query.set("lng", String(Number(origin.lng.toFixed(ORIGIN_DECIMALS))));
    query.set("radius", String(clamped));
  }
  return query;
}

// L'API valide l'id ; l'encoder l'empeche de viser une autre route (`../faq`, `1?x=2`).
/** @param {number|string} id */
export function toEventPath(id) {
  return `/events/${encodeURIComponent(String(id))}`;
}
