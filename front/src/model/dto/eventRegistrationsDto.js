// Miroir de back/src/Model/Dto/Event/EventRegistrationsDto.php et RegistrantDto.php.

/**
 * @typedef {object} RegistrantDto
 * @property {string} last_name
 * @property {string} first_name
 * @property {string|null} school
 * @property {string} registered_at
 * @property {"present"|"absent"|null} presence
 */

/**
 * Reponse de GET /events/{id}/registrations (EventRegistrationController::findMany).
 * @typedef {object} EventRegistrationsDto
 * @property {number} event_id
 * @property {string} title
 * @property {"draft"|"published"|"cancelled"|"archived"} status
 * @property {string} start_at
 * @property {string} end_at
 * @property {boolean} ended
 * @property {boolean} is_paid
 * @property {number} registered_count
 * @property {number|null} capacity
 * @property {number|null} ticket_clicks
 * @property {number|null} estimated_participants
 * @property {RegistrantDto[]} registrations
 */

export {};
