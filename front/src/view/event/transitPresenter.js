/** @typedef {import("../../model/transit/transitStopMapper.js").TransitStop} TransitStop */
/** @typedef {import("../../model/transit/directions.js").TravelMode} TravelMode */

export const TRAVEL_MODE_LABELS = /** @type {Record<TravelMode, string>} */ ({
  transit: "Transports en commun",
  walking: "À pied",
  bicycling: "Vélo",
  driving: "Voiture",
});

const STOP_MODE_LABELS = { metro: "Métro", train: "RER / Train", tram: "Tram", bus: "Bus" };

export const STOPS_MESSAGES = {
  loading: "Recherche des arrêts proches…",
  none: "Aucun arrêt de transport en commun trouvé à moins de 800 m.",
  noPosition: "Arrêts proches indisponibles : la position exacte du lieu n’est pas renseignée.",
  unavailable: "Les arrêts proches ne sont pas disponibles pour le moment. L’itinéraire reste accessible ci-dessus.",
};

export const ORIGIN_MESSAGES = {
  device: "Départ : ta position, à confirmer dans Google Maps (modifiable).",
  located: "Départ : ta position actuelle (modifiable dans Google Maps).",
  locating: "Recherche de ta position…",
  failed: "Position indisponible : choisis ton point de départ dans Google Maps.",
  school: "Départ : ton école ({school}) — modifiable dans Google Maps.",
};

/** @param {"device"|"located"|"locating"|"failed"|"school"} mode @param {string|null} [schoolName] */
export function originMessage(mode, schoolName = null) {
  if (mode === "school" && schoolName) {
    return ORIGIN_MESSAGES.school.replace("{school}", schoolName);
  }
  return ORIGIN_MESSAGES[mode];
}

/** @param {number} meters */
function formatWalkingDistance(meters) {
  if (meters < 1000) return `${meters} m`;
  return `${(meters / 1000).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} km`;
}

/** @param {TransitStop} stop */
export function presentStop(stop) {
  const mode = STOP_MODE_LABELS[stop.mode];
  return {
    name: stop.name,
    mode: stop.mode,
    service: stop.lines.length > 0 ? `${mode} ${stop.lines.join(", ")}` : mode,
    walk: `≈ ${formatWalkingDistance(stop.walkingDistanceMeters)} · ${stop.walkingMinutes} min à pied`,
  };
}
