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
 * Un inscrit vu par le createur de l'evenement (schema OpenAPI Registrant) : jamais l'e-mail ni le compte ;
 * son niveau et son score de fiabilite (D14) d'apres le score enregistre.
 * @typedef {object} RegistrantDto
 * @property {string} id              - id de l'inscription
 * @property {string} firstName
 * @property {string} lastName
 * @property {string|null} school
 * @property {string} registeredAt    - ISO 8601 UTC
 * @property {"present"|"absent"|null} presence - apres un evenement gratuit termine, null sinon
 * @property {string|null} reliabilityLevel - exemplary, reliable, newcomer, irregular ou paused
 * @property {number|null} reliabilityScore  - de 0 a 100
 */

/**
 * Reponse de GET /v1/events/{id}/registrations (suivi des inscrits, SCRUM-77).
 * @typedef {object} EventRegistrantsDto
 * @property {EventDto} event
 * @property {boolean} presenceRecorded - evenement gratuit termine et non annule : chaque inscrit a sa presence
 * @property {RegistrantDto[]} items
 */

export {};
