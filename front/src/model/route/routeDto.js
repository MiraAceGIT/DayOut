/**
 * @typedef {object} RouteSectionDto
 * @property {"walk"|"cycle"|"drive"|"transit"|"transfer"|"wait"} type
 * @property {number} durationSeconds
 * @property {number|null} distanceMeters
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
 * @typedef {object} RouteDto
 * @property {"transit"|"walking"|"cycling"|"driving"} mode
 * @property {number} durationSeconds
 * @property {number|null} distanceMeters
 * @property {string} departureAt
 * @property {string} arrivalAt
 * @property {number} transfers
 * @property {RouteSectionDto[]} sections
 */

export {};
