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

/**
 * Un inscrit vu par le createur de l'evenement (schema OpenAPI Registrant) : jamais l'e-mail ni le compte.
 * @typedef {object} RegistrantDto
 * @property {string} id              - id de l'inscription
 * @property {string} firstName
 * @property {string} lastName
 * @property {string|null} school
 * @property {string} registeredAt    - ISO 8601 UTC
 * @property {"present"|"absent"|null} presence - apres un evenement gratuit termine, null sinon
 */

/**
 * Reponse de GET /v1/events/{id}/registrations (suivi des inscrits, SCRUM-77).
 * @typedef {object} EventRegistrantsDto
 * @property {EventDto} event
 * @property {boolean} presenceRecorded - evenement gratuit termine et non annule : chaque inscrit a sa presence
 * @property {RegistrantDto[]} items
 */

export {};
