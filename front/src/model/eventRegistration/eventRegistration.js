/** @typedef {import("../event/event.js").Event} Event */

/**
 * Inscription du compte connecte a un evenement, avec l'evenement a jour (places comprises).
 * @typedef {object} EventRegistration
 * @property {string} id
 * @property {string} status
 * @property {string} registeredAt
 * @property {string} checkInToken  code d'entree, a presenter en QR code le jour J
 * @property {Event} event
 */

/**
 * Ce que le bloc d'inscription propose. Sert a l'affichage seulement : l'API reste juge (ecole, score, e-mail...).
 * @typedef {"paid"|"visitor"|"own"|"registered"|"registeredLocked"|"closed"|"restricted"|"full"|"open"} RegistrationState
 */

/**
 * @param {Event} event
 * @param {{ id: string, school?: { id: string } | null } | null} user  compte connecte (avec son ecole), null pour un visiteur
 * @param {boolean} registered          inscription active du compte a cet evenement
 * @param {Date} [now]
 * @returns {RegistrationState}
 */
export function registrationState(event, user, registered, now = new Date()) {
  if (event.isPaid) return "paid";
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
