// Miroir de back/src/Model/Dto/User (UserCreateDto, RegisteredUserDto, EmailVerificationDto).

/**
 * Corps de POST /v1/users (UserCreateDto::RULES).
 * @typedef {object} UserCreateDto
 * @property {"participant" | "creator"} profile
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {number} schoolId
 * @property {string} password
 * @property {boolean} termsAccepted
 * @property {string[]} interests              - slugs de categories
 * @property {number} searchRadiusKm
 * @property {string|null} organizationName    - createur, sauf a titre individuel
 * @property {boolean} individual
 * @property {string} website                 - piege a robots, toujours vide
 */

/**
 * Reponse de POST /v1/users.
 * @typedef {object} RegisteredUserDto
 * @property {string} email
 * @property {string} firstName
 * @property {string} role
 * @property {string} creatorStatus
 * @property {boolean} emailVerified
 * @property {string|null} demoConfirmationUrl  - mode demo du back seulement
 */

/**
 * Corps de POST /v1/email-verifications.
 * @typedef {object} EmailVerificationCreateDto
 * @property {string} token
 */

/**
 * Reponse de POST /v1/email-verifications.
 * @typedef {object} EmailVerificationDto
 * @property {boolean} emailVerified
 * @property {string} creatorStatus
 */

export {};
