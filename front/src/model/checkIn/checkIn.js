/**
 * Entree validee : qui, de quelle ecole, a quelle heure.
 * @typedef {object} CheckIn
 * @property {string} registrationId
 * @property {string} checkedInAt
 * @property {{ firstName: string, lastName: string, school: string|null }} participant
 */

/**
 * Resultat d'un scan, tel que le createur le voit a l'entree.
 * @typedef {{ outcome: "present", checkIn: CheckIn }
 *   | { outcome: "alreadyCheckedIn", checkIn: CheckIn }
 *   | { outcome: "invalid" }
 *   | { outcome: "notOpen" }} CheckInResult
 */

export {};
