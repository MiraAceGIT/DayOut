// Miroir de back/src/Model/EventRegistration/EventRegistrationDto (schemas OpenAPI EventRegistration, EventRegistrationList).

/** @typedef {import("../event/eventDto.js").EventDto} EventDto */

/**
 * Reponse de POST et GET /v1/events/{id}/registration, element de GET /v1/me/registrations.
 * @typedef {object} EventRegistrationDto
 * @property {string} id
 * @property {string} status          - registered | attended | no_show
 * @property {string} registeredAt    - ISO 8601 UTC
 * @property {EventDto} event
 */

/**
 * Reponse de GET /v1/me/registrations.
 * @typedef {object} EventRegistrationListDto
 * @property {EventRegistrationDto[]} items
 */

export {};
