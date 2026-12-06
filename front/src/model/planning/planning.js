import { MAX_PLANNING_EVENTS } from "../../core/apiLimits.js";

/** @typedef {import("../route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../route/routeMapper.js").Position} Position */
/** @typedef {import("../event/event.js").Event} Event */
/** @typedef {"ok"|"tight"|"late"|"overlap"|"unknown"} LegStatus */

/**
 * @typedef {object} TravelTime
 * @property {TravelMode} mode
 * @property {number} duration - secondes
 * @property {number} distance - mètres
 * @property {"routing"|"estimate"} source
 * @property {Position[]} path - vide pour une estimation
 */

/**
 * Trajet entre deux événements consécutifs (non annulés), calculé par le serveur.
 * @typedef {object} PlanningLeg
 * @property {string} fromEventId
 * @property {string} toEventId
 * @property {number} gap - secondes entre la fin du premier et le début du second, négatif s'ils se chevauchent
 * @property {TravelTime|null} travel
 * @property {number|null} margin - secondes d'avance à l'arrivée, négatif = retard
 * @property {LegStatus} status
 * @property {boolean} conflict
 */

/**
 * @typedef {object} PlanningSummary
 * @property {string} id
 * @property {string} name
 * @property {string} day - YYYY-MM-DD, heure de Paris
 * @property {TravelMode} travelMode
 * @property {number} eventCount
 */

/**
 * @typedef {object} Planning
 * @property {string} id
 * @property {string} name
 * @property {string} day
 * @property {TravelMode} travelMode
 * @property {Event[]} events - ordre chronologique
 * @property {PlanningLeg[]} legs
 */

/** Même fuseau que le serveur (PlanningDay) : la journée d'un planning va de minuit à minuit à Paris. */
export const PLANNING_TIME_ZONE = "Europe/Paris";

/** Assez pour un festival ; au-delà, seuls les premiers jours sont proposés. */
const MAX_EVENT_DAYS = 14;

const dayFormat = new Intl.DateTimeFormat("en-CA", { timeZone: PLANNING_TIME_ZONE, year: "numeric", month: "2-digit", day: "2-digit" });

/** @param {Date|string|number} value @returns {string} YYYY-MM-DD à Paris */
export function parisDay(value) {
  return dayFormat.format(new Date(value));
}

/** @param {string} day YYYY-MM-DD @returns {string} le lendemain (calendrier, insensible aux changements d'heure) */
function nextDay(day) {
  const date = new Date(`${day}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);
  return date.toISOString().slice(0, 10);
}

/**
 * Jours (heure de Paris) où l'événement a lieu : une soirée qui finit à 2 h compte pour les deux jours,
 * une qui finit à minuit pile pour un seul.
 * @param {Pick<Event, "startAt" | "endAt">} event
 * @returns {string[]}
 */
export function eventDays(event) {
  const start = new Date(event.startAt).getTime();
  const end = new Date(event.endAt).getTime() - 1;
  if (!Number.isFinite(start) || !Number.isFinite(end)) return [];
  const last = parisDay(Math.max(start, end));
  const days = [];
  for (let day = parisDay(start); day <= last && days.length < MAX_EVENT_DAYS; day = nextDay(day)) days.push(day);
  return days;
}

/**
 * Plannings du jour de l'événement ; un planning plein reste listé (la view le désactive, isFull).
 * @param {PlanningSummary[]} plannings
 * @param {Pick<Event, "startAt" | "endAt">} event
 * @returns {PlanningSummary[]}
 */
export function planningsForEvent(plannings, event) {
  const days = eventDays(event);
  return plannings.filter((planning) => days.includes(planning.day));
}

/** @param {PlanningSummary} planning */
export function isFull(planning) {
  return planning.eventCount >= MAX_PLANNING_EVENTS;
}

/** @param {Pick<Planning, "legs">} planning */
export function conflictCount(planning) {
  return planning.legs.filter((leg) => leg.conflict).length;
}

/** @param {Pick<Planning, "legs">} planning */
export function isRouted(planning) {
  return planning.legs.some((leg) => leg.travel?.source === "routing");
}

/**
 * Le planning à ouvrir par défaut : le prochain à venir, sinon le plus récent.
 * @param {PlanningSummary[]} plannings
 * @param {string} today - YYYY-MM-DD
 * @returns {PlanningSummary|null}
 */
export function defaultPlanning(plannings, today) {
  const byDay = [...plannings].sort((a, b) => a.day.localeCompare(b.day));
  return byDay.find((planning) => planning.day >= today) ?? byDay.at(-1) ?? null;
}
