/** @typedef {import("../../model/transit/directions.js").TravelMode} TravelMode */
/** @typedef {import("../../model/transit/journeyMapper.js").Journey} Journey */
/** @typedef {import("../../model/transit/journeyMapper.js").JourneySection} JourneySection */

export const TRAVEL_MODE_LABELS = /** @type {Record<TravelMode, string>} */ ({
  transit: "Transports en commun",
  walking: "À pied",
  bicycling: "Vélo",
  driving: "Voiture",
});

const TRANSIT_MODE_LABELS = { metro: "Métro", train: "RER / Train", tram: "Tram", bus: "Bus" };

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

/** Noms d'icônes de view/components/icon. */
export const TRAVEL_MODE_ICONS = /** @type {Record<TravelMode, string>} */ ({
  transit: "train-front",
  walking: "footprints",
  bicycling: "bike",
  driving: "car",
});

const TRANSIT_MODE_ICONS = { metro: "train-front", train: "train-front", tram: "tram-front", bus: "bus" };

/** @param {number} seconds */
export function formatMinutes(seconds) {
  const minutes = Math.max(1, Math.round(seconds / 60));
  if (minutes < 60) return `${minutes} min`;
  const rest = minutes % 60;
  return rest > 0 ? `${Math.floor(minutes / 60)} h ${rest} min` : `${Math.floor(minutes / 60)} h`;
}

/** @param {Date} date */
function formatClock(date) {
  return date.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit", timeZone: "Europe/Paris" });
}

/** @param {Journey} journey */
export function presentJourney(journey) {
  const transfers = journey.transfers === 0 ? "direct" : `${journey.transfers} correspondance${journey.transfers > 1 ? "s" : ""}`;
  return {
    duration: formatMinutes(journey.duration),
    schedule: `${formatClock(journey.departureAt)} → ${formatClock(journey.arrivalAt)} · ${transfers}`,
  };
}

/** @param {JourneySection} section */
export function presentJourneySection(section) {
  const duration = formatMinutes(section.duration);
  switch (section.type) {
    case "transit": {
      const mode = section.mode ? TRANSIT_MODE_LABELS[section.mode] : "Ligne";
      const stops = section.stopCount > 0 ? `${section.stopCount} arrêt${section.stopCount > 1 ? "s" : ""}` : null;
      return {
        icon: section.mode ? TRANSIT_MODE_ICONS[section.mode] : "train-front",
        badge: section.line ? `${mode} ${section.line}` : mode,
        title: [section.from, section.to].filter(Boolean).join(" → "),
        detail: [section.direction ? `Direction ${section.direction}` : null, stops].filter(Boolean).join(" · "),
        duration,
      };
    }
    case "walk":
      return { icon: "footprints", badge: null, title: section.to ? `Marche jusqu’à ${section.to}` : "Marche", detail: "", duration };
    case "transfer":
      return { icon: "arrow-right-left", badge: null, title: "Correspondance à pied", detail: "", duration };
    default:
      return { icon: "clock", badge: null, title: "Attente", detail: "", duration };
  }
}

/** @param {number} meters */
export function formatRouteDistance(meters) {
  return meters < 1000 ? `${Math.round(meters)} m` : `${(meters / 1000).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} km`;
}
