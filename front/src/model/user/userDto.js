/**
 * @typedef {object} UserCreateDto
 * @property {"participant" | "creator"} profile
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {string} schoolId
 * @property {string} password
 * @property {boolean} termsAccepted
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 * @property {string|null} organizationName
 * @property {boolean} individual
 * @property {string} website
 */

/**
 * @typedef {object} RegisteredUserDto
 * @property {string} email
 * @property {string} firstName
 * @property {string} role
 * @property {string} creatorStatus
 * @property {boolean} emailVerified
 * @property {string|null} demoConfirmationUrl
 */

/**
 * @typedef {object} EmailVerificationCreateDto
 * @property {string} token
 */

/**
 * @typedef {object} EmailVerificationDto
 * @property {boolean} emailVerified
 * @property {string} creatorStatus
 */

export {};
