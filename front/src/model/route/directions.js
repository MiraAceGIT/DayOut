import { ORIGIN_DECIMALS } from "./routeMapper.js";

/** @typedef {import("./routeMapper.js").TravelMode} TravelMode */

const GOOGLE_MAPS_DIRECTIONS = "https://www.google.com/maps/dir/";

/** Google Maps nomme le vélo `bicycling`. */
const GOOGLE_TRAVEL_MODES = /** @type {Record<TravelMode, string>} */ ({ transit: "transit", walking: "walking", cycling: "bicycling", driving: "driving" });

/** @param {{ lat: number, lng: number }} point */
const latLng = ({ lat, lng }) => `${lat},${lng}`;

/**
 * Coordonnées si l'organisateur les a renseignées, sinon l'adresse.
 * @param {import("../event/event.js").Event} event
 * @returns {string|null}
 */
export function eventDestination(event) {
  if (event.position) return latLng(event.position);
  const address = [event.venueName, event.addressLine, event.postalCode, event.city].filter(Boolean).join(", ");
  return address || null;
}

/**
 * Lien Google Maps pour le mode choisi ; sans origine, Google Maps part de la position de l'appareil.
 * @param {import("../event/event.js").Event} event
 * @param {{ mode: TravelMode, origin?: { lat: number, lng: number } | null }} options
 * @returns {string|null} null si l'événement n'a ni coordonnées ni adresse
 */
export function directionsUrl(event, { mode, origin = null }) {
  const destination = eventDestination(event);
  if (destination === null) return null;
  const url = new URL(GOOGLE_MAPS_DIRECTIONS);
  url.searchParams.set("api", "1");
  if (origin) {
    url.searchParams.set("origin", latLng({ lat: Number(origin.lat.toFixed(ORIGIN_DECIMALS)), lng: Number(origin.lng.toFixed(ORIGIN_DECIMALS)) }));
  }
  url.searchParams.set("destination", destination);
  url.searchParams.set("travelmode", GOOGLE_TRAVEL_MODES[mode]);
  return url.href;
}
