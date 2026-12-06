import { EVENT_TIME_ZONE, formatHour, pluralize } from "../../shared/format.js";
import { formatMinutes, formatRouteDistance, TRAVEL_MODE_ICONS, TRAVEL_MODE_LABELS } from "../event/routePresenter.js";

/** @typedef {import("../../model/planning/planning.js").Planning} Planning */
/** @typedef {import("../../model/planning/planning.js").PlanningLeg} PlanningLeg */
/** @typedef {import("../../model/planning/planning.js").PlanningSummary} PlanningSummary */
/** @typedef {import("../../model/planning/planning.js").LegStatus} LegStatus */
/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {"pending"|"routing"|"estimate"} LegsSource */
/** @typedef {"full"|"outsideDay"|"eventGone"|"nameRequired"|"signedOut"|"unavailable"|"failed"} PickerErrorKind */

export const LEG_STATUS_LABELS = /** @type {Record<LegStatus, string>} */ ({
  ok: "À l’heure",
  tight: "Juste",
  late: "Conflit",
  overlap: "Conflit",
  unknown: "Trajet inconnu",
});

export const LEGS_SOURCE_MESSAGES = /** @type {Record<LegsSource, string>} */ ({
  pending: "Durées estimées à vol d’oiseau ; calcul des itinéraires en cours…",
  routing: "Durées calculées avec les itinéraires (Île-de-France Mobilités, OSRM).",
  estimate: "Durées estimées à vol d’oiseau (itinéraires indisponibles pour le moment).",
});

export const PICKER_ERROR_MESSAGES = /** @type {Record<PickerErrorKind, string>} */ ({
  full: "Ce planning est complet : retire un événement ou crée un nouveau planning.",
  outsideDay: "Cet événement n’a pas lieu le jour de ce planning.",
  eventGone: "Cet événement n’est plus disponible.",
  nameRequired: "Donne un nom à ton nouveau planning.",
  signedOut: "Ta session a expiré : reconnecte-toi pour ajouter cet événement.",
  unavailable: "Impossible de joindre le serveur. Réessaie dans un instant.",
  failed: "L’ajout n’a pas abouti. Réessaie plus tard.",
});

const dayKey = new Intl.DateTimeFormat("en-CA", { timeZone: EVENT_TIME_ZONE, year: "numeric", month: "2-digit", day: "2-digit" });

/** @param {string} text */
const capitalize = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/** Midi UTC : le même jour calendaire dans tous les fuseaux d'Europe. @param {string} day YYYY-MM-DD */
const noonOf = (day) => new Date(`${day}T12:00:00Z`);

/** @param {string} day YYYY-MM-DD @returns {string} « Samedi 16 janvier 2027 » */
export function formatPlanningDay(day) {
  return capitalize(noonOf(day).toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: "UTC" }));
}

/** @param {string} day @returns {string} « sam. 16 janv. » */
export function formatShortDay(day) {
  return noonOf(day).toLocaleDateString("fr-FR", { weekday: "short", day: "numeric", month: "short", timeZone: "UTC" });
}

/** @param {string} day @returns {string} nom proposé pour un nouveau planning */
export function defaultPlanningName(day) {
  return `Ma journée du ${noonOf(day).toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long", timeZone: "UTC" })}`;
}

/** @param {PlanningSummary} planning */
export function planningOptionLabel(planning) {
  return `${planning.name} — ${formatShortDay(planning.day)} (${pluralize(planning.eventCount, "événement")})`;
}

/** @param {Planning} planning @param {number} conflicts */
export function planningSummaryText(planning, conflicts) {
  const events = planning.events.length === 0 ? "Aucun événement" : pluralize(planning.events.length, "événement");
  if (planning.events.length < 2) return events;
  return `${events} · ${conflicts === 0 ? "aucun conflit d’horaire" : pluralize(conflicts, "conflit") + " d’horaire"}`;
}

/** @param {number} conflicts */
export function conflictBadge(conflicts) {
  return conflicts === 0 ? "" : `${pluralize(conflicts, "conflit")}`;
}

/**
 * Horaires dans la journée du planning ; un jour différent (soirée qui finit le lendemain, festival) est précisé.
 * @param {Pick<Event, "startAt" | "endAt">} event @param {string} day
 */
export function stopTime(event, day) {
  const part = (/** @type {string} */ iso) => {
    const date = new Date(iso);
    const other = dayKey.format(date) !== day;
    return other ? `${formatShortDay(dayKey.format(date))} ${formatHour(date)}` : formatHour(date);
  };
  return `${part(event.startAt)} – ${part(event.endAt)}`;
}

/** @param {Pick<Event, "venueName" | "city">} event */
export function stopPlace(event) {
  return [event.venueName, event.city].filter(Boolean).join(", ") || "Lieu à préciser";
}

/**
 * @param {PlanningLeg} leg
 * @returns {{ status: LegStatus, label: string, icon: string, travel: string, message: string, conflict: boolean }}
 */
export function presentLeg(leg) {
  const travel = leg.travel;
  const mode = travel?.mode ?? "transit";
  const duration = travel === null ? "" : travel.duration === 0 ? "Même lieu" : formatMinutes(travel.duration);
  const distance = travel === null || travel.duration === 0 ? "" : formatRouteDistance(travel.distance);
  const estimated = travel?.source === "estimate" && travel.duration > 0 ? "estimation" : "";
  return {
    status: leg.status,
    label: LEG_STATUS_LABELS[leg.status],
    icon: TRAVEL_MODE_ICONS[mode],
    travel: [duration && `${TRAVEL_MODE_LABELS[mode]} · ${duration}`, distance, estimated].filter(Boolean).join(" · "),
    message: legMessage(leg),
    conflict: leg.conflict,
  };
}

/** @param {PlanningLeg} leg */
function legMessage(leg) {
  const margin = leg.margin ?? 0;
  switch (leg.status) {
    case "overlap":
      return `L’événement suivant commence ${formatMinutes(-leg.gap)} avant la fin de celui-ci.`;
    case "late":
      return `Trajet trop long : tu arriverais environ ${formatMinutes(-margin)} après le début.`;
    case "tight":
      return `Seulement ${formatMinutes(margin)} de marge à l’arrivée.`;
    case "unknown":
      return "Lieu non renseigné : durée du trajet inconnue.";
    default:
      return margin > 0 ? `${formatMinutes(margin)} de marge à l’arrivée.` : "Les deux événements s’enchaînent sur place.";
  }
}

/** @param {string} title */
export function removedMessage(title) {
  return `« ${title} » a été retiré du planning.`;
}

/** @param {{ name: string, conflicts: number }} added */
export function addedMessage({ name, conflicts }) {
  const warning = conflicts > 0 ? ` Attention : ${pluralize(conflicts, "conflit")} d’horaire dans ce planning.` : "";
  return `Ajouté à « ${name} ».${warning}`;
}
