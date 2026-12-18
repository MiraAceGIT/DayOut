import { cleanKeyword } from "../common/keyword.js";
import { toPageQuery } from "../common/pageQueryMapper.js";
import { dateRangeOf } from "./eventFilters.js";

export const MIN_RADIUS_KM = 1;
export const MAX_RADIUS_KM = 20;
// Position arrondie a ~100 m : elle part dans l'URL (logs serveur, proxys).
const ORIGIN_DECIMALS = 3;

/** Tris de la liste des evenements : le premier est celui de l'API par defaut (date de debut). */
export const LIST_SORTS = Object.freeze(["date", "price", "recent"]);
/** @type {Record<string, [string, string]>} */
const SORT_PARAMS = { price: ["price", "asc"], recent: ["createdAt", "desc"] };

/**
 * @typedef {object} EventQuery
 * @property {number} [limit]
 * @property {number} [offset]
 * @property {string} [from]
 * @property {string} [keyword]
 * @property {{ lat: number, lng: number }} [origin]
 * @property {number} [radiusKm]
 * @property {import("./eventFilterParams.js").FilterState} [filters]
 * @property {Date} [now]
 */

/** @param {EventQuery} [options] */
export function toEventQuery({ limit, offset = 0, from, keyword = "", origin, radiusKm, filters, now = new Date() } = {}) {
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
  if (filters) setFilters(query, filters, now);
  return query;
}

/** @param {URLSearchParams} query @param {import("./eventFilterParams.js").FilterState} filters @param {Date} now */
function setFilters(query, filters, now) {
  const { free, available, categories, sort } = filters;
  const range = dateRangeOf(filters, now);
  if (range?.start) query.set("startFrom", range.start.toISOString());
  if (range?.end) query.set("startTo", range.end.toISOString());
  if (free) query.set("isFree", "true");
  if (available) query.set("available", "true");
  if (categories.size > 0) query.set("categories", [...categories].join(","));
  const order = SORT_PARAMS[sort];
  if (order) {
    query.set("sortBy", order[0]);
    query.set("sortDir", order[1]);
  }
}

// L'API valide l'id ; l'encoder l'empeche de viser une autre route (`../faq`, `1?x=2`).
/** @param {number|string} id */
export function toEventPath(id) {
  return `/events/${encodeURIComponent(String(id))}`;
}
