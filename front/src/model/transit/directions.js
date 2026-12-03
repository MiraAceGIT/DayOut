/** @typedef {"transit"|"walking"|"bicycling"|"driving"} TravelMode */

export const TRAVEL_MODES = /** @type {const} */ (["transit", "walking", "bicycling", "driving"]);

const GOOGLE_MAPS_DIRECTIONS = "https://www.google.com/maps/dir/";
// ~10 m : assez pour l'itineraire, sans transmettre la position exacte de l'utilisateur.
const ORIGIN_DECIMALS = 4;

/** @param {{ lat: number, lng: number }} point */
const latLng = ({ lat, lng }) => `${lat},${lng}`;

/**
 * Coordonnees si l'organisateur les a renseignees, sinon l'adresse.
 * @param {import("../event/event.js").Event} event
 * @returns {string|null}
 */
export function eventDestination(event) {
  if (event.position) return latLng(event.position);
  const address = [event.venueName, event.addressLine, event.postalCode, event.city].filter(Boolean).join(", ");
  return address || null;
}

/**
 * Sans origine, Google Maps part de la position de l'appareil (ou la demande) ; l'utilisateur peut la changer.
 * @param {string} destination
 * @param {{ mode: TravelMode, origin?: { lat: number, lng: number } | null }} options
 */
export function directionsUrl(destination, { mode, origin = null }) {
  const url = new URL(GOOGLE_MAPS_DIRECTIONS);
  url.searchParams.set("api", "1");
  if (origin) {
    url.searchParams.set("origin", latLng({ lat: Number(origin.lat.toFixed(ORIGIN_DECIMALS)), lng: Number(origin.lng.toFixed(ORIGIN_DECIMALS)) }));
  }
  url.searchParams.set("destination", destination);
  url.searchParams.set("travelmode", mode);
  return url.href;
}

/**
 * @param {import("../event/event.js").Event} event
 * @param {{ lat: number, lng: number } | null} [origin]
 * @returns {{ mode: TravelMode, url: string }[]}
 */
export function directionLinks(event, origin = null) {
  const destination = eventDestination(event);
  if (destination === null) return [];
  return TRAVEL_MODES.map((mode) => ({ mode, url: directionsUrl(destination, { mode, origin }) }));
}
