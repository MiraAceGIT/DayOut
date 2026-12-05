/**
 * @typedef {object} JourneySectionDto
 * @property {"walk"|"transit"|"transfer"|"wait"} type
 * @property {number} durationSeconds
 * @property {"metro"|"train"|"tram"|"bus"|null} mode
 * @property {string|null} line
 * @property {string|null} color
 * @property {string|null} textColor
 * @property {string|null} direction
 * @property {string|null} from
 * @property {string|null} to
 * @property {number} stopCount
 * @property {number[][]} path
 */

/**
 * @typedef {object} JourneyDto
 * @property {number} durationSeconds
 * @property {string} departureAt
 * @property {string} arrivalAt
 * @property {number} transfers
 * @property {JourneySectionDto[]} sections
 */

export {};
