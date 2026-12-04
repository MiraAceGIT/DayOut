/**
 * Service d'itinéraire utilisant OSRM (Open Source Routing Machine)
 * API gratuite et sans clé requise.
 */

/** @typedef {"foot"|"car"|"bike"} RoutingProfile */
/** @typedef {{ lat: number, lng: number }} Position */

/**
 * @typedef {object} RouteStep
 * @property {string} instruction - Instruction de navigation
 * @property {number} distance - Distance en mètres
 * @property {number} duration - Durée en secondes
 * @property {string} maneuver - Type de manoeuvre
 */

/**
 * @typedef {object} Route
 * @property {number} distance - Distance totale en mètres
 * @property {number} duration - Durée totale en secondes
 * @property {Position[]} geometry - Points du tracé
 * @property {RouteStep[]} steps - Étapes de l'itinéraire
 */

const OSRM_BASE_URL = "https://router.project-osrm.org/route/v1";

/** Map des profils vers les modes OSRM */
const PROFILE_MAP = /** @type {Record<RoutingProfile, string>} */ ({
  foot: "foot",
  car: "car",
  bike: "bike",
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
 * Traduit les types de manoeuvres OSRM en instructions françaises
 * @param {string} type
 * @param {string} [modifier]
 * @returns {string}
 */
function translateManeuver(type, modifier) {
  const modifierMap = {
    left: "à gauche",
    right: "à droite",
    "slight left": "légèrement à gauche",
    "slight right": "légèrement à droite",
    "sharp left": "franchement à gauche",
    "sharp right": "franchement à droite",
    straight: "tout droit",
    uturn: "demi-tour",
  };

  const typeMap = {
    depart: "Départ",
    arrive: "Arrivée",
    turn: "Tournez",
    "new name": "Continuez",
    merge: "Rejoignez",
    "on ramp": "Prenez la bretelle",
    "off ramp": "Sortez",
    fork: "Prenez l'embranchement",
    "end of road": "Fin de route, tournez",
    continue: "Continuez",
    roundabout: "Au rond-point, prenez",
    rotary: "Au giratoire, prenez",
    "roundabout turn": "Au rond-point",
    notification: "",
  };

  const translatedType = typeMap[type] || type;
  const translatedModifier = modifier ? modifierMap[modifier] || modifier : "";

  if (type === "depart" || type === "arrive") {
    return translatedType;
  }
  return translatedModifier ? `${translatedType} ${translatedModifier}` : translatedType;
}

/**
 * Calcule un itinéraire entre deux points
 * @param {Position} origin - Point de départ
 * @param {Position} destination - Point d'arrivée
 * @param {{ profile?: RoutingProfile, signal?: AbortSignal }} [options]
 * @returns {Promise<Route|null>}
 */
export async function fetchRoute(origin, destination, { profile = "foot", signal } = {}) {
  const osrmProfile = PROFILE_MAP[profile] || "foot";
  const coords = `${origin.lng},${origin.lat};${destination.lng},${destination.lat}`;
  const url = `${OSRM_BASE_URL}/${osrmProfile}/${coords}?overview=full&geometries=polyline&steps=true`;

  try {
    const response = await fetch(url, { signal });
    if (!response.ok) return null;

    const data = await response.json();
    if (data.code !== "Ok" || !data.routes || data.routes.length === 0) {
      return null;
    }

    const route = data.routes[0];
    const geometry = decodePolyline(route.geometry);

    const steps = route.legs[0]?.steps?.map((step) => ({
      instruction: translateManeuver(step.maneuver.type, step.maneuver.modifier),
      distance: Math.round(step.distance),
      duration: Math.round(step.duration),
      maneuver: step.maneuver.type,
    })) || [];

    return {
      distance: Math.round(route.distance),
      duration: Math.round(route.duration),
      geometry,
      steps,
    };
  } catch (error) {
    if (error.name === "AbortError") throw error;
    console.error("Erreur de calcul d'itinéraire:", error);
    return null;
  }
}

/**
 * Formate une durée en minutes/heures
 * @param {number} seconds
 * @returns {string}
 */
export function formatDuration(seconds) {
  const minutes = Math.round(seconds / 60);
  if (minutes < 60) return `${minutes} min`;
  const hours = Math.floor(minutes / 60);
  const remainingMinutes = minutes % 60;
  return remainingMinutes > 0 ? `${hours} h ${remainingMinutes} min` : `${hours} h`;
}

/**
 * Formate une distance en mètres/km
 * @param {number} meters
 * @returns {string}
 */
export function formatDistance(meters) {
  if (meters < 1000) return `${Math.round(meters)} m`;
  return `${(meters / 1000).toFixed(1)} km`;
}
