/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../../model/route/routeMapper.js").Route} Route */
/** @typedef {import("../../model/route/routeMapper.js").RouteSection} RouteSection */
/** @typedef {"none"|"device"|"point"|"school"} OriginKind */
/** @typedef {"locating"|"failed"} LocatingState */
/** @typedef {"unavailable"|"notFound"|"noLocation"|"noOrigin"|"failed"} RouteErrorKind */

export const TRAVEL_MODE_LABELS = /** @type {Record<TravelMode, string>} */ ({
  transit: "Transports",
  driving: "Voiture",
  cycling: "Vélo",
  walking: "À pied",
});

/** Noms d'icônes de view/components/icon. */
export const TRAVEL_MODE_ICONS = /** @type {Record<TravelMode, string>} */ ({
  transit: "train-front",
  walking: "footprints",
  cycling: "bike",
  driving: "car",
});

const TRANSIT_MODE_LABELS = { metro: "Métro", train: "RER / Train", tram: "Tram", bus: "Bus" };

const TRANSIT_MODE_ICONS = { metro: "train-front", train: "train-front", tram: "tram-front", bus: "bus" };

const STREET_SECTIONS = {
  walk: { icon: "footprints", verb: "Marche" },
  cycle: { icon: "bike", verb: "Vélo" },
  drive: { icon: "car", verb: "Voiture" },
};

export const ORIGIN_MESSAGES = {
  none: "Indique ton point de départ pour calculer l’itinéraire.",
  device: "Départ : ta position actuelle.",
  point: "Départ : le point choisi sur la carte.",
  school: "Départ : ton école ({label}).",
  named: "Départ : {label}.",
};

export const LOCATING_MESSAGES = /** @type {Record<LocatingState, string>} */ ({
  locating: "Recherche de ta position…",
  failed: "Position indisponible : vérifie l’autorisation de géolocalisation du navigateur.",
});

export const ROUTE_ERROR_MESSAGES = /** @type {Record<RouteErrorKind, string>} */ ({
  unavailable: "Calcul d’itinéraire indisponible pour le moment. Réessaie dans une minute ou essaie un autre mode.",
  notFound: "Aucun itinéraire trouvé pour ce mode depuis ce point de départ.",
  noLocation: "Le lieu exact de l’événement n’est pas renseigné : utilise le lien Google Maps.",
  noOrigin: "Utilise ta position pour voir l’itinéraire.",
  failed: "Impossible de calculer l’itinéraire.",
});

export const ROUTE_LOADING_MESSAGE = "Calcul de l’itinéraire…";

export const NO_ADDRESS_MESSAGE = "Itinéraire indisponible : l’adresse n’est pas renseignée.";

/** Adresse du point quand elle est connue ; sinon un libellé générique. */
/** @param {OriginKind} kind @param {string|null} [label] adresse, ou nom de l'école */
export function originMessage(kind, label = null) {
  if (!label || kind === "none") return ORIGIN_MESSAGES[kind];
  return (kind === "school" ? ORIGIN_MESSAGES.school : ORIGIN_MESSAGES.named).replace("{label}", label);
}

/** @param {number} seconds */
export function formatMinutes(seconds) {
  const minutes = Math.max(1, Math.round(seconds / 60));
  if (minutes < 60) return `${minutes} min`;
  const rest = minutes % 60;
  return rest > 0 ? `${Math.floor(minutes / 60)} h ${rest} min` : `${Math.floor(minutes / 60)} h`;
}

/** @param {number} meters */
export function formatRouteDistance(meters) {
  return meters < 1000 ? `${Math.round(meters)} m` : `${(meters / 1000).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} km`;
}

/** @param {Date} date */
function formatClock(date) {
  return date.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit", timeZone: "Europe/Paris" });
}

/** Résumé : durée et, en transports, horaires et correspondances ; sinon la distance. */
/** @param {Route} route */
export function presentRoute(route) {
  if (route.mode !== "transit") {
    return { icon: TRAVEL_MODE_ICONS[route.mode], duration: formatMinutes(route.duration), detail: route.distance === null ? "" : formatRouteDistance(route.distance) };
  }
  const transfers = route.transfers === 0 ? "direct" : `${route.transfers} correspondance${route.transfers > 1 ? "s" : ""}`;
  return {
    icon: TRAVEL_MODE_ICONS.transit,
    duration: formatMinutes(route.duration),
    detail: `${formatClock(route.departureAt)} → ${formatClock(route.arrivalAt)} · ${transfers}`,
  };
}

/** Les étapes n'ont de sens qu'en transports (quelle ligne prendre) ; à pied, vélo ou voiture, le résumé suffit. */
/** @param {Route} route */
export function routeSteps(route) {
  return route.mode === "transit" ? route.sections.map(presentRouteSection) : [];
}

/** @param {RouteSection} section */
export function presentRouteSection(section) {
  const duration = formatMinutes(section.duration);
  switch (section.type) {
    case "transit": {
      const mode = section.mode ? TRANSIT_MODE_LABELS[section.mode] : "Ligne";
      const stops = section.stopCount > 0 ? `${section.stopCount} arrêt${section.stopCount > 1 ? "s" : ""}` : null;
      return {
        type: section.type, color: section.color, textColor: section.textColor,
        icon: section.mode ? TRANSIT_MODE_ICONS[section.mode] : "train-front",
        badge: section.line ? `${mode} ${section.line}` : mode,
        title: [section.from, section.to].filter(Boolean).join(" → "),
        detail: [section.direction ? `Direction ${section.direction}` : null, stops].filter(Boolean).join(" · "),
        duration,
      };
    }
    case "walk":
    case "cycle":
    case "drive": {
      const { icon, verb } = STREET_SECTIONS[section.type];
      return { type: section.type, color: null, textColor: null, icon, badge: null,
        title: section.to ? `${verb} jusqu’à ${section.to}` : verb, detail: "", duration };
    }
    case "transfer":
      return { type: section.type, color: null, textColor: null, icon: "arrow-right-left", badge: null, title: "Correspondance à pied", detail: "", duration };
    default:
      return { type: section.type, color: null, textColor: null, icon: "clock", badge: null, title: "Attente", detail: "", duration };
  }
}
