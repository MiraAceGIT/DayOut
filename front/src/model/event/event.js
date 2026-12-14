/** @typedef {{ slug: string, label: string }} Category */

/**
 * @typedef {object} Creator
 * @property {string} id
 * @property {string} displayName
 * @property {string|null} description
 * @property {string|null} avatarUrl
 * @property {string|null} schoolName
 */

/** @typedef {{ id: string, shortName: string }} EventSchool ecole a laquelle l'evenement est reserve */

/**
 * @typedef {object} Event
 * @property {string} id
 * @property {string} title
 * @property {string} slug
 * @property {string} description
 * @property {string|null} coverImageUrl
 * @property {string} startAt
 * @property {string} endAt
 * @property {string|null} venueName
 * @property {string|null} addressLine
 * @property {string|null} city
 * @property {string|null} postalCode
 * @property {number} priceCents
 * @property {boolean} isPaid
 * @property {string} currency
 * @property {number} registeredCount
 * @property {number|null} capacity
 * @property {number|null} remainingPlaces
 * @property {Availability|null} availability
 * @property {{ lat: number, lng: number }|null} position
 * @property {string|null} externalTicketUrl
 * @property {EventSchool|null} schoolRestricted  null : ouvert a toutes les ecoles, sinon l'ecole a laquelle il est reserve
 * @property {boolean} isOutdoor
 * @property {string} status
 * @property {Category[]} categories
 * @property {Creator|null} creator
 * @property {number} ticketClicksCount
 * @property {number} participationsEstimees
 */

/** @typedef {"full"|"last"|"open"} Availability */

export const LAST_PLACES_THRESHOLD = 5;

/** @param {number|string|null|undefined} capacity @param {number|string|null|undefined} registeredCount @returns {number|null} */
export function remainingPlaces(capacity, registeredCount) {
  if (capacity === null || capacity === undefined) return null;
  return Math.max(0, Number(capacity) - Number(registeredCount || 0));
}

/** @param {number|null} remaining @returns {Availability|null} */
export function availabilityOf(remaining) {
  if (remaining === null) return null;
  if (remaining === 0) return "full";
  return remaining <= LAST_PLACES_THRESHOLD ? "last" : "open";
}

/** @param {{ startAt: string, endAt?: string|null }} event @param {Date} [now] */
export function isUpcoming(event, now = new Date()) {
  const last = Date.parse(event.endAt ?? event.startAt);
  return !(Number.isFinite(last) && last < now.getTime());
}
