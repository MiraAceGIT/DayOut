/**
 * @typedef {object} TravelTimeDto
 * @property {"transit"|"walking"|"cycling"|"driving"} mode
 * @property {number} durationSeconds
 * @property {number} distanceMeters
 * @property {"routing"|"estimate"} source
 * @property {number[][]} path
 */

/**
 * @typedef {object} PlanningLegDto
 * @property {string} fromEventId
 * @property {string} toEventId
 * @property {number} gapSeconds
 * @property {TravelTimeDto|null} travel
 * @property {number|null} marginSeconds
 * @property {"ok"|"tight"|"late"|"overlap"|"unknown"} status
 * @property {boolean} conflict
 */

/**
 * @typedef {object} PlanningSummaryDto
 * @property {string} id
 * @property {string} name
 * @property {string} day
 * @property {"transit"|"walking"|"cycling"|"driving"} travelMode
 * @property {number} eventCount
 */

/**
 * @typedef {object} PlanningPageDto
 * @property {PlanningSummaryDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number} total
 */

/**
 * @typedef {object} PlanningDto
 * @property {string} id
 * @property {string} name
 * @property {string} day
 * @property {"transit"|"walking"|"cycling"|"driving"} travelMode
 * @property {import("../event/eventDto.js").EventDto[]} events
 * @property {PlanningLegDto[]} legs
 */

/**
 * @typedef {object} PlanningCreateDto
 * @property {string} name
 * @property {string} day
 * @property {"transit"|"walking"|"cycling"|"driving"} travelMode
 */

/**
 * @typedef {object} PlanningUpdateDto
 * @property {string} [name]
 * @property {"transit"|"walking"|"cycling"|"driving"} [travelMode]
 */

export {};
