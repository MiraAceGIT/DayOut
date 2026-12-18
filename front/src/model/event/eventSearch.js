import { distanceKm, isLatLng } from "../../shared/geo.js";
import { isUpcoming } from "./event.js";
import { matchesCriteria } from "./eventFilters.js";

/** @typedef {import("./event.js").Event} Event */
/** @typedef {{ event: Event, distanceKm: number|null }} SearchItem */

/** @param {{ lat: number, lng: number } | undefined} origin @returns {(event: Event) => SearchItem} */
export function measureFrom(origin) {
  return (event) => ({
    event,
    distanceKm: isLatLng(event.position) && isLatLng(origin) ? distanceKm(origin, event.position) : null,
  });
}

/** @param {number|undefined} radiusKm @returns {(item: SearchItem) => boolean} */
export function withinLoadedRadius(radiusKm) {
  return ({ distanceKm: km }) => km === null || km <= /** @type {number} */ (radiusKm);
}

/** @param {SearchItem[]} items */
export function countByPosition(items) {
  const inCircle = items.filter((item) => item.distanceKm !== null).length;
  return { inCircle, withoutPosition: items.length - inCircle };
}

const startTime = (/** @type {SearchItem} */ item) => Date.parse(item.event.startAt) || 0;

/** @param {SearchItem} a @param {SearchItem} b */
const byDate = (a, b) => startTime(a) - startTime(b);

/** Les plus proches d'abord, ceux sans position a la fin ; a distance egale, par date. @param {SearchItem} a @param {SearchItem} b */
const byDistance = (a, b) => (a.distanceKm ?? Infinity) - (b.distanceKm ?? Infinity) || byDate(a, b);

/**
 * @param {Event[]} events
 * @param {{ origin?: { lat: number, lng: number }, radiusKm?: number, sort?: string } & import("./eventFilters.js").Criteria} [options]
 * @returns {{ items: SearchItem[], inCircle: number, withoutPosition: number }}
 */
export function searchEvents(events, { origin, radiusKm, sort = "date", now = new Date(), ...criteria } = {}) {
  const matches = matchesCriteria({ ...criteria, now });
  const items = events
    .filter((event) => isUpcoming(event, now) && matches(event))
    .map(measureFrom(origin))
    .filter(withinLoadedRadius(radiusKm))
    .sort(sort === "distance" ? byDistance : byDate);
  return { items, ...countByPosition(items) };
}
