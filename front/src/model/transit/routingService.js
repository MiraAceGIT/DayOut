/**
 * Itinéraires à pied, à vélo et en voiture : OSRM de routing.openstreetmap.de (gratuit, sans clé).
 * router.project-osrm.org ne calcule que des trajets en voiture, quel que soit le profil demandé.
 */

/** @typedef {"foot"|"car"|"bike"} RoutingProfile */
/** @typedef {{ lat: number, lng: number }} Position */

/**
 * @typedef {object} Route
 * @property {number} distance - Distance totale en mètres
 * @property {number} duration - Durée totale en secondes
 * @property {Position[]} geometry - Points du tracé
 */

const OSRM_BASE_URL = "https://routing.openstreetmap.de";

/** Un serveur par profil ; le segment "driving" de l'URL est imposé par l'API OSRM, pas par le profil. */
const PROFILE_SERVERS = /** @type {Record<RoutingProfile, string>} */ ({
  foot: "routed-foot",
  car: "routed-car",
  bike: "routed-bike",
});

/**
 * Décode une polyline encodée en coordonnées
 * @param {string} encoded - Polyline encodée
 * @returns {Position[]}
 */
function decodePolyline(encoded) {
  const points = [];
  let index = 0;
  let lat = 0;
  let lng = 0;

  while (index < encoded.length) {
    let shift = 0;
    let result = 0;
    let byte;
    do {
      byte = encoded.charCodeAt(index++) - 63;
      result |= (byte & 0x1f) << shift;
      shift += 5;
    } while (byte >= 0x20);
    const dlat = result & 1 ? ~(result >> 1) : result >> 1;
    lat += dlat;

    shift = 0;
    result = 0;
    do {
      byte = encoded.charCodeAt(index++) - 63;
      result |= (byte & 0x1f) << shift;
      shift += 5;
    } while (byte >= 0x20);
    const dlng = result & 1 ? ~(result >> 1) : result >> 1;
    lng += dlng;

    points.push({ lat: lat / 1e5, lng: lng / 1e5 });
  }
  return points;
}

/**
 * Calcule un itinéraire entre deux points
 * @param {Position} origin - Point de départ
 * @param {Position} destination - Point d'arrivée
 * @param {{ profile?: RoutingProfile, signal?: AbortSignal }} [options]
 * @returns {Promise<Route|null>}
 */
export async function fetchRoute(origin, destination, { profile = "foot", signal } = {}) {
  const server = PROFILE_SERVERS[profile] ?? PROFILE_SERVERS.foot;
  const coords = `${origin.lng},${origin.lat};${destination.lng},${destination.lat}`;
  const url = `${OSRM_BASE_URL}/${server}/route/v1/driving/${coords}?overview=full&geometries=polyline`;

  try {
    const response = await fetch(url, { signal });
    if (!response.ok) return null;

    const data = await response.json();
    if (data.code !== "Ok" || !data.routes || data.routes.length === 0) {
      return null;
    }

    const route = data.routes[0];
    return {
      distance: Math.round(route.distance),
      duration: Math.round(route.duration),
      geometry: decodePolyline(route.geometry),
    };
  } catch (error) {
    if (error.name === "AbortError") throw error;
    console.error("Erreur de calcul d'itinéraire:", error);
    return null;
  }
}
