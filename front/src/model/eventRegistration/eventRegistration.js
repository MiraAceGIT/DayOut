/** @typedef {import("../event/event.js").Event} Event */

/**
 * Inscription du compte connecte a un evenement, avec l'evenement a jour (places comprises).
 * @typedef {object} EventRegistration
 * @property {string} id
 * @property {string} status
 * @property {string} registeredAt
 * @property {Event} event
 */

/**
 * Un inscrit a un de mes evenements (suivi des inscrits).
 * @typedef {object} Registrant
 * @property {string} id
 * @property {string} firstName
 * @property {string} lastName
 * @property {string|null} school
 * @property {string} registeredAt
 * @property {"present"|"absent"|null} presence
 * @property {import("../reliability/reliability.js").ReliabilityLevel|null} reliabilityLevel
 * @property {number|null} reliabilityScore - de 0 a 100
 */

/**
 * @typedef {object} EventRegistrants
 * @property {Event} event
 * @property {boolean} presenceRecorded
 * @property {Registrant[]} items
 */

/**
 * Ce que le bloc d'inscription propose. Sert a l'affichage seulement : l'API reste juge (ecole, score, e-mail...).
 * @typedef {"paid"|"visitor"|"admin"|"own"|"registered"|"registeredLocked"|"closed"|"restricted"|"full"|"open"} RegistrationState
 */

/**
 * @param {Event} event
 * @param {{ id: string, role?: string, school?: { id: string } | null } | null} user  compte connecte (avec son ecole), null pour un visiteur
 * @param {boolean} registered          inscription active du compte a cet evenement
 * @param {Date} [now]
 * @returns {RegistrationState}
 */
export function registrationState(event, user, registered, now = new Date()) {
  if (event.isPaid) return "paid";
  if (user?.role === "admin") return "admin";
  if (user && event.creator?.id === user.id) return "own";
  const started = new Date(event.startAt).getTime() <= now.getTime();
  if (registered) return started ? "registeredLocked" : "registered";
  // Commence ou complet : meme reponse pour un visiteur, se connecter n'y changerait rien.
  if (started) return "closed";
  // Reserve a une autre ecole : avant « complet », car meme avec une place libre ce compte ne pourrait pas s'inscrire.
  if (user && event.schoolRestricted && user.school?.id !== event.schoolRestricted.id) return "restricted";
  if (event.availability === "full") return "full";
  return user ? "open" : "visitor";
}

/** Delai sous lequel une desinscription compte pour la fiabilite (D14, comme ReliabilityRules::LATE_CANCELLATION_HOURS). */
export const LATE_UNREGISTRATION_HOURS = 24;

/**
 * Desinscription d'un evenement gratuit moins de 24 h avant son debut : elle coute un peu de fiabilite (l'API decide).
 * @param {Event} event @param {Date} [now]
 */
export function isLateUnregistration(event, now = new Date()) {
  return !event.isPaid && new Date(event.startAt).getTime() - now.getTime() < LATE_UNREGISTRATION_HOURS * 3_600_000;
}

/**
 * Verifie si deux evenements se chevauchent dans le temps.
 * @param {Pick<Event, "startAt" | "endAt">} eventA
 * @param {Pick<Event, "startAt" | "endAt">} eventB
 * @returns {boolean}
 */
export function eventsOverlap(eventA, eventB) {
  const startA = new Date(eventA.startAt).getTime();
  const endA = new Date(eventA.endAt).getTime();
  const startB = new Date(eventB.startAt).getTime();
  const endB = new Date(eventB.endAt).getTime();
  // Chevauchement si A commence avant la fin de B ET B commence avant la fin de A
  return startA < endB && startB < endA;
}

/**
 * Trouve les evenements qui entrent en conflit avec l'evenement cible.
 * @param {Pick<Event, "startAt" | "endAt">} targetEvent
 * @param {EventRegistration[]} registrations
 * @returns {EventRegistration[]}
 */
export function findConflicts(targetEvent, registrations) {
  return registrations.filter((reg) => eventsOverlap(targetEvent, reg.event));
}
