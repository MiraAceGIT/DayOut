import { EVENT_TIME_ZONE } from "../../shared/format.js";

/** @typedef {import("../event/event.js").Event} Event */

// en-CA : AAAA-MM-JJ, comparable comme une chaine.
const PARIS_DAY = new Intl.DateTimeFormat("en-CA", { timeZone: EVENT_TIME_ZONE, year: "numeric", month: "2-digit", day: "2-digit" });

/**
 * Miroir de CheckInWindow (back) : le controle des entrees ouvre le jour J a minuit (heure de Paris) et ferme a la
 * fin de l'evenement. Sert a l'affichage seulement : l'API reste juge.
 * @param {Pick<Event, "isPaid" | "status" | "startAt" | "endAt">} event
 * @param {Date} [now]
 */
export function isCheckInOpen(event, now = new Date()) {
  if (event.isPaid || event.status !== "published") return false;
  return PARIS_DAY.format(now) >= PARIS_DAY.format(new Date(event.startAt)) && now.getTime() < Date.parse(event.endAt);
}
