const EARTH_RADIUS_KM = 6371;

const toRad = (/** @type {number} */ deg) => (deg * Math.PI) / 180;

/** @param {any} point @returns {point is { lat: number, lng: number }} */
export function isLatLng(point) {
  return Boolean(point)
    && Number.isFinite(point.lat) && Math.abs(point.lat) <= 90
    && Number.isFinite(point.lng) && Math.abs(point.lng) <= 180;
}

/** @param {{ lat: number, lng: number }} a @param {{ lat: number, lng: number }} b */
export function distanceKm(a, b) {
  const dLat = toRad(b.lat - a.lat);
  const dLng = toRad(b.lng - a.lng);
  const s = Math.sin(dLat / 2) ** 2
    + Math.cos(toRad(a.lat)) * Math.cos(toRad(b.lat)) * Math.sin(dLng / 2) ** 2;
  return 2 * EARTH_RADIUS_KM * Math.asin(Math.min(1, Math.sqrt(s)));
}

