// Miroir de back/src/Model/EventRegistration/Attendance (schemas OpenAPI CheckInCreate, CheckIn, CheckInParticipant).

/**
 * Corps de POST /v1/events/{id}/check-ins.
 * @typedef {object} CheckInCreateDto
 * @property {string} token
 */

/**
 * Reponse 201 de POST /v1/events/{id}/check-ins, et membre `checkIn` du 409 ALREADY_CHECKED_IN.
 * @typedef {object} CheckInDto
 * @property {string} registrationId
 * @property {string} checkedInAt     - ISO 8601 UTC
 * @property {CheckInParticipantDto} participant
 */

/**
 * @typedef {object} CheckInParticipantDto
 * @property {string} firstName
 * @property {string} lastName
 * @property {string|null} school
 */

export {};
