import { routeUrl } from "../../../core/routes.js";
import { EVENT_REGISTRATIONS_PATH } from "../../../model/domain/event/eventRegistrations.js";

/** @param {string} path @param {number|string} eventId */
function withEventId(path, eventId) {
  const url = new URL(routeUrl(path));
  url.searchParams.set("id", String(eventId));
  return url.href;
}

/** Lien « Voir les inscrits » d'un event. @param {number|string} eventId @returns {string} */
export function eventRegistrationsUrl(eventId) {
  return withEventId(EVENT_REGISTRATIONS_PATH, eventId);
}

/** Retour a la fiche de l'event depuis la liste des inscrits. @param {number|string} eventId @returns {string} */
export function eventDetailUrl(eventId) {
  return withEventId("/event", eventId);
}
