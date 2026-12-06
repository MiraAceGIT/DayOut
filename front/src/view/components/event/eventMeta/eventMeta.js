import { formatDistance } from "../../../../shared/format.js";

/** @param {...(string|null|undefined|false)} parts */
export function joinMeta(...parts) {
  return parts.filter(Boolean).join(" · ");
}

/** @param {number|null} distanceKm @param {{ unknown?: string }} [options] */
export function distanceText(distanceKm, { unknown = "" } = {}) {
  return distanceKm === null ? unknown : formatDistance(distanceKm);
}
